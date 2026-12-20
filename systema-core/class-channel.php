<?php
/**
 * Systema Core — Channel Adapter layer.
 *
 * Lets one plugin codebase ship to multiple sales channels (own store,
 * Envato/CodeCanyon, WooCommerce.com) by abstracting *how a licence
 * is activated/validated and how updates are delivered* behind a single
 * interface. Feature code stays identical; only the adapter differs per build.
 *
 * The active channel is chosen at build time via the SYSTEMA_CHANNEL constant
 * (default 'direct'). All adapters normalise to the same status array shape the
 * licence client already uses:
 *
 *   array(
 *     'valid'             => bool,
 *     'status'            => 'active'|'trial'|'expiring'|'grace'|'expired'|'revoked'|'suspended'|'inactive'|'error',
 *     'tier'              => string|null,
 *     'expires_at'        => string|null,
 *     'days_until_expiry' => int|null,
 *     ...
 *   )
 *
 * This file is ADDITIVE and side-effect-free: it only declares an interface,
 * classes, and helper functions. No hooks, no I/O at load time. Existing
 * plugins are unaffected until they opt in by selecting an adapter.
 *
 * @package Systema_Core
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// The release builder drops a sibling channel.php (defining SYSTEMA_CHANNEL)
// into systema-core/ for non-direct builds. Absent in dev and direct builds,
// where the channel defaults to 'direct'. Loaded here so the constant is set
// before any adapter is built.
if ( ! defined( 'SYSTEMA_CHANNEL' ) && file_exists( __DIR__ . '/channel.php' ) ) {
    include_once __DIR__ . '/channel.php';
}

if ( ! interface_exists( 'Systema_Channel_Adapter' ) ) {
    /**
     * Contract every sales-channel adapter implements.
     */
    interface Systema_Channel_Adapter {
        /** @return string Channel id: 'direct'|'envato'|'woo'. */
        public function channel_id();

        /**
         * Activate this site against the channel.
         *
         * @param string $proof Licence key (direct) or purchase code (envato); ignored where the channel SDK owns activation (woo).
         * @param string $email Purchase email (where applicable).
         * @param array  $args  Extra args.
         * @return array Normalised status array.
         */
        public function activate( $proof, $email, $args = array() );

        /** Validate the current licence. @return array Normalised status array. */
        public function validate( $proof, $email, $args = array() );

        /** Deactivate this site. @return array Result. */
        public function deactivate( $proof, $email, $args = array() );

        /** Current cached/fallback status without forcing a network call. @return array */
        public function get_status();

        /** @return bool True if the channel's own SDK delivers plugin updates (so the plugin should NOT run its self-hosted update checker). */
        public function handles_own_updates();

        /** @return string URL to send the customer to for renewal (empty if the channel owns renewals). */
        public function renewal_url( $status = array() );
    }
}

if ( ! class_exists( 'Systema_Direct_Adapter' ) ) {
    /**
     * Own-store channel: wraps the plugin's existing licence client (which
     * talks to https://systemaobscura.com/licence/api) and our self-hosted update
     * server. Also serves Lemon Squeezy / Paddle, since those are checkout/MoR
     * only and impose no in-plugin licensing.
     *
     * The client is duck-typed: it must expose validate_licence($key,$email),
     * activate_licence($key,$email), deactivate_licence($key,$email), and
     * (optionally) get_status().
     */
    class Systema_Direct_Adapter implements Systema_Channel_Adapter {

        /** @var object Licence client instance. */
        protected $client;

        /** @var string Store base URL for renewal links. */
        protected $store_url;

        public function __construct( $client, $store_url = 'https://systemaobscura.com' ) {
            $this->client    = $client;
            $this->store_url = untrailingslashit( $store_url );
        }

        public function channel_id() {
            return 'direct';
        }

        public function activate( $proof, $email, $args = array() ) {
            return $this->client->activate_licence( $proof, $email );
        }

        public function validate( $proof, $email, $args = array() ) {
            $use_cache = ! isset( $args['use_cache'] ) || (bool) $args['use_cache'];
            return $this->client->validate_licence( $proof, $email, $use_cache );
        }

        public function deactivate( $proof, $email, $args = array() ) {
            return $this->client->deactivate_licence( $proof, $email );
        }

        public function get_status() {
            if ( method_exists( $this->client, 'get_status' ) ) {
                return (array) $this->client->get_status();
            }
            return array( 'valid' => false, 'status' => 'unknown' );
        }

        public function handles_own_updates() {
            return false; // our own self-hosted update checker handles updates
        }

        public function renewal_url( $status = array() ) {
            $url = $this->store_url . '/account/renew';
            if ( ! empty( $status['licence_key'] ) && function_exists( 'add_query_arg' ) ) {
                $url = add_query_arg( 'key', rawurlencode( $status['licence_key'] ), $url );
            }
            return $url;
        }
    }
}

if ( ! class_exists( 'Systema_Envato_Adapter' ) ) {
    /**
     * CodeCanyon/Envato channel. Identical to Direct downstream (our update
     * server, our renewals), but activation proof is an Envato *purchase code*
     * that the licence server verifies via the Envato API. The client is asked
     * to send the channel so the server knows to verify a code rather than a
     * key; clients that don't accept the 3rd arg degrade to the 2-arg call.
     */
    class Systema_Envato_Adapter extends Systema_Direct_Adapter {

        public function channel_id() {
            return 'envato';
        }

        public function activate( $proof, $email, $args = array() ) {
            return $this->call_with_channel( 'activate_licence', $proof, $email );
        }

        public function validate( $proof, $email, $args = array() ) {
            return $this->call_with_channel( 'validate_licence', $proof, $email );
        }

        /**
         * Call a client method, passing channel='envato' as a trailing arg if
         * the client's signature accepts it.
         */
        protected function call_with_channel( $method, $proof, $email ) {
            if ( ! method_exists( $this->client, $method ) ) {
                return array( 'valid' => false, 'status' => 'error', 'message' => 'licence client missing ' . $method );
            }
            $ref = new ReflectionMethod( $this->client, $method );
            if ( $ref->getNumberOfParameters() >= 3 ) {
                return $this->client->{$method}( $proof, $email, 'envato' );
            }
            return $this->client->{$method}( $proof, $email );
        }
    }
}

if ( ! class_exists( 'Systema_Woo_Adapter' ) ) {
    /**
     * WooCommerce.com Marketplace channel. Licensing/updates are delivered via
     * the Woo Helper/connect; renewals stay on Woo.com. Placeholder until the
     * Woo Marketplace integration lands — reports inactive so feature gating
     * fails safe rather than granting access.
     *
     * TODO: integrate Woo Helper licence state when listed on woocommerce.com.
     */
    class Systema_Woo_Adapter implements Systema_Channel_Adapter {

        public function channel_id() {
            return 'woo';
        }

        public function activate( $proof, $email, $args = array() ) {
            return $this->get_status();
        }

        public function validate( $proof, $email, $args = array() ) {
            return $this->get_status();
        }

        public function deactivate( $proof, $email, $args = array() ) {
            return array( 'success' => true );
        }

        public function get_status() {
            // On a Woo build, distribution and updates are gated by the
            // customer's WooCommerce.com subscription (the Update Manager
            // won't install/update without it), so an installed copy is
            // entitled. Report Pro/active.
            return array( 'valid' => true, 'status' => 'active', 'tier' => 'pro' );
        }

        public function handles_own_updates() {
            return true; // Woo Helper delivers updates
        }

        public function renewal_url( $status = array() ) {
            return 'https://woocommerce.com/my-account/my-subscriptions/';
        }
    }
}

if ( ! function_exists( 'systema_core_channel' ) ) {
    /**
     * The build-stamped channel id (defaults to 'direct').
     *
     * @return string
     */
    function systema_core_channel() {
        $channel = defined( 'SYSTEMA_CHANNEL' ) ? (string) SYSTEMA_CHANNEL : 'direct';
        $channel = preg_replace( '/[^a-z0-9_-]/', '', strtolower( $channel ) );
        $allowed = array( 'direct', 'envato', 'woo' );
        return in_array( $channel, $allowed, true ) ? $channel : 'direct';
    }
}

if ( ! class_exists( 'Systema_Channel' ) ) {
    /**
     * Convenience accessor + factory for the active channel.
     */
    class Systema_Channel {

        /** @return string Active channel id. */
        public static function current() {
            return systema_core_channel();
        }

        /** @param string $id @return bool */
        public static function is( $id ) {
            return self::current() === $id;
        }

        /**
         * Build the adapter for the active channel.
         *
         * @param array $deps Optional dependencies: ['client' => licence client, 'store_url' => string].
         * @return Systema_Channel_Adapter
         */
        public static function adapter( $deps = array() ) {
            $store_url = isset( $deps['store_url'] ) ? $deps['store_url'] : 'https://systemaobscura.com';
            switch ( self::current() ) {
                case 'envato':
                    return new Systema_Envato_Adapter( isset( $deps['client'] ) ? $deps['client'] : null, $store_url );
                case 'woo':
                    return new Systema_Woo_Adapter();
                case 'direct':
                default:
                    return new Systema_Direct_Adapter( isset( $deps['client'] ) ? $deps['client'] : null, $store_url );
            }
        }
    }
}

if ( ! function_exists( 'systema_core_filter_channel_license_status' ) ) {
    /**
     * Channel-aware licence status. Hooked to the `systema_license_status`
     * filter so a plugin's binary Pro gate (e.g. swom_is_pro_licensed())
     * resolves correctly per distribution channel WITHOUT touching the
     * plugin's gate call sites:
     *
     *   - direct / envato : pass through the plugin's own (licence-key) status.
     *   - woo             : entitled by the WooCommerce.com subscription
     *                       (the Update Manager gates distribution) -> Pro/active.
     *
     * @param array  $status The plugin's resolved status array.
     * @param string $slug   Plugin slug (unused; the channel is build-wide).
     * @return array
     */
    function systema_core_filter_channel_license_status( $status, $slug = '' ) {
        unset( $slug );
        $channel = systema_core_channel();

        if ( 'woo' === $channel ) {
            $woo = new Systema_Woo_Adapter();
            return $woo->get_status();
        }

        // direct / envato: the plugin's own licence-key status is authoritative.
        return $status;
    }
}
