<?php
/**
 * Systema Core — Loader (the winning copy's actual logic)
 *
 * Shared administration library bundled inside every Systema-family plugin.
 * Provides a unified "Systema" top-level admin menu so all installed Systema
 * plugins appear under one menu item instead of each registering separately.
 * Also handles admin page rendering and plugin-registration bookkeeping
 * shared across the family.
 *
 * This file is required exactly once per request, by SystemaCore_Bootstrap,
 * from whichever bundled copy has the highest version. Anything that needs
 * to be defined globally (constants, classes, functions) lives here.
 *
 * NEVER `require` this file directly from a plugin's main file. Always go
 * through bootstrap.php (or the systema-core.php compat shim) so the version
 * arbitration runs.
 *
 * Prefix note: Systema Core uses the `systema_core_` / `Systema_` namespace
 * rather than any individual plugin's slug-prefix. This is intentional:
 * the library is shared and its namespace must be consistent across the
 * family. `function_exists()` version-arbitration guards ensure only one
 * copy runs on any given request, so no cross-plugin conflicts arise.
 *
 * @phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
 * @phpcs:disable WordPress.WP.I18n.TextDomainMismatch -- Shared module uses its own text domain
 *
 * @package    Systema
 * @subpackage Core
 * @author     SystemaObscura
 * @copyright  2026 SystemaObscura
 * @license    GPL-2.0-or-later
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ---------------------------------------------------------------------------
// Version + identity constants. Defined from this loader's perspective —
// __DIR__ is the winning systemaCore/ directory.
// ---------------------------------------------------------------------------

if ( ! defined( 'SYSTEMA_CORE_VERSION' ) ) {
    $systema_core_loader_version = (string) ( @include __DIR__ . '/version.php' );
    if ( $systema_core_loader_version === '' || $systema_core_loader_version === '1' ) {
        $systema_core_loader_version = '0.0.0';
    }
    define( 'SYSTEMA_CORE_VERSION', $systema_core_loader_version );
    unset( $systema_core_loader_version );
}

// The winning systemaCore/ directory (not the plugin dir).
if ( ! defined( 'SYSTEMA_CORE_LOADED_FROM' ) ) {
    define( 'SYSTEMA_CORE_LOADED_FROM', __DIR__ );
}

// Backward-compat: pre-2.0 code reads SYSTEMA_CORE_LOADED_BY as the plugin
// directory of the "controlling plugin". Under the new pattern there is no
// single controlling plugin — every active Systema plugin participates. We
// keep the constant defined for compat, pointing it at the parent of this
// loader's directory (i.e., the dir that contains the canonical systemaCore/
// — usually the plugins root in dev, or a single plugin's dir in production).
if ( ! defined( 'SYSTEMA_CORE_LOADED_BY' ) ) {
    define( 'SYSTEMA_CORE_LOADED_BY', dirname( __DIR__ ) );
}

if ( ! function_exists( 'systema_core_url' ) ) {
	/**
	 * Resolve a URL inside the bundled systemaCore directory.
	 *
	 * Uses the owning plugin's registered plugin_url (WordPress resolves that
	 * correctly even when the plugin or the bundled core is symlinked, such as
	 * on the dev fleet). Falls back to this file's own location for the normal
	 * real-directory install.
	 *
	 * @param string $rel Path relative to the systema-core directory.
	 * @return string Absolute URL.
	 */
	function systema_core_url( $rel = '' ) {
		static $base = null;
		if ( null === $base ) {
			$base  = '';
			$owner = defined( 'SYSTEMA_CORE_LOADED_BY' ) ? basename( SYSTEMA_CORE_LOADED_BY ) : '';
			global $systema_core_registrations;
			if ( is_array( $systema_core_registrations ) ) {
				// Prefer the plugin whose bundled core won arbitration; otherwise
				// any registered plugin's bundled core serves identical assets.
				$pick = '';
				foreach ( $systema_core_registrations as $slug => $reg ) {
					if ( empty( $reg['plugin_url'] ) ) {
						continue;
					}
					if ( '' === $pick ) {
						$pick = $reg['plugin_url'];
					}
					if ( $slug === $owner ) {
						$pick = $reg['plugin_url'];
						break;
					}
				}
				if ( '' !== $pick ) {
					$base = trailingslashit( $pick ) . 'systema-core/';
				}
			}
			if ( '' === $base ) {
				$base = trailingslashit( plugins_url( '', __FILE__ ) );
			}
		}
		return $base . ltrim( $rel, '/' );
	}
}

// ---------------------------------------------------------------------------
// Menu manager (shared parent menu across all Systema plugins).
// ---------------------------------------------------------------------------

require_once __DIR__ . '/class-systema-menu-manager.php';

// Channel adapter layer (additive, side-effect-free). Lets one codebase ship
// to multiple sales channels; the active channel is the SYSTEMA_CHANNEL build
// constant (default 'direct'). Safe no-op for plugins that don't opt in.
require_once __DIR__ . '/class-channel.php';

// Shared logging framework (file logger + "Systema -> Logging" viewer). Every
// Systema plugin inherits it: subclass Systema_Core_Log with its own source(),
// or call systema_core_log(). Self-wires its admin menu; no per-plugin setup.
require_once __DIR__ . '/class-log.php';

// Channel-aware licence gating: resolve each plugin's `systema_license_status`
// per distribution channel (woo -> entitled, direct/envato -> pass through).
// Priority 20 runs before any plugin-specific
// integrity override (e.g. SWOM's priority-9999 force-invalid). No-op on the
// default 'direct' channel, so existing license-key behaviour is unchanged.
if ( function_exists( 'add_filter' ) && function_exists( 'systema_core_filter_channel_license_status' ) ) {
    add_filter( 'systema_license_status', 'systema_core_filter_channel_license_status', 20, 2 );
}

// ---------------------------------------------------------------------------
// Plugin registration helpers. These were previously file-scope-guarded with
// if (!function_exists()) because every bundled copy of systema-core.php
// would attempt to define them. With the bootstrap pattern only the winner's
// loader.php runs, so the guards are belt-and-braces — kept for safety.
// ---------------------------------------------------------------------------

if ( ! function_exists( 'systema_core_queue_registration' ) ) {
    /**
     * Queue a plugin for auto-registration with the menu manager.
     *
     * Stored against the plugin directory; deferred until plugins_loaded
     * priority 20 so all plugin classes are available when registration runs.
     *
     * @since 1.2.0
     */
    function systema_core_queue_registration() {
        $core_dir = dirname( __DIR__ );

        global $systema_core_queued_plugins;
        if ( ! isset( $systema_core_queued_plugins ) ) {
            $systema_core_queued_plugins = array();
        }
        if ( ! in_array( $core_dir, $systema_core_queued_plugins, true ) ) {
            $systema_core_queued_plugins[] = $core_dir;
        }

        if ( ! has_action( 'plugins_loaded', 'systema_core_process_registrations' ) ) {
            add_action( 'plugins_loaded', 'systema_core_process_registrations', 20 );
        }
    }
}

if ( ! function_exists( 'systema_core_process_registrations' ) ) {
    /**
     * Process all queued plugin registrations.
     *
     * Runs on plugins_loaded priority 20 — after all plugin classes have
     * been loaded by their respective main files.
     *
     * @since 1.2.0
     */
    function systema_core_process_registrations() {
        global $systema_core_queued_plugins;
        if ( empty( $systema_core_queued_plugins ) ) {
            return;
        }
        foreach ( $systema_core_queued_plugins as $core_dir ) {
            systema_core_register_plugin( $core_dir );
        }
    }
}

if ( ! function_exists( 'systema_core_register_plugin' ) ) {
    /**
     * Register a single plugin with the menu manager.
     *
     * @since 1.2.0
     *
     * @param string $core_dir Absolute path to the plugin directory (NOT the
     *                         systemaCore/ subdirectory inside it).
     */
    function systema_core_register_plugin( $core_dir ) {
        $plugin_file = null;

        // Find the main plugin file (any *.php with a "Plugin Name:" header).
        $files = glob( $core_dir . '/*.php' );
        if ( ! $files ) {
            return;
        }
        foreach ( $files as $file ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local filesystem read to discover plugin header; URL wrappers disabled
            $content = file_get_contents( $file, false, null, 0, 8192 );
            if ( strpos( $content, 'Plugin Name:' ) !== false ) {
                $plugin_file = $file;
                break;
            }
        }
        if ( ! $plugin_file ) {
            return;
        }

        if ( ! function_exists( 'get_plugin_data' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $plugin_data = get_plugin_data( $plugin_file, false, false );

        // Only register Systema-prefixed plugins.
        if ( empty( $plugin_data['Name'] ) || strpos( $plugin_data['Name'], 'Systema' ) !== 0 ) {
            return;
        }

        $plugin_name = $plugin_data['Name'];
        $menu_slug   = sanitize_title( $plugin_name );
        $text_domain = ! empty( $plugin_data['TextDomain'] ) ? $plugin_data['TextDomain'] : $menu_slug;
        $short_name  = preg_replace( '/^Systema\s+/i', '', $plugin_name );
        $icon        = systema_core_get_plugin_icon( $plugin_name, $core_dir );
        $config      = systema_core_get_plugin_config( $core_dir );

        // Per-plugin systema-config.php overrides.
        if ( ! empty( $config['menu_slug'] ) ) {
            $menu_slug = $config['menu_slug'];
        }
        if ( ! empty( $config['menu_title'] ) ) {
            $short_name = $config['menu_title'];
        }
        if ( ! empty( $config['icon'] ) ) {
            $icon = $config['icon'];
        }

        global $systema_core_registrations;
        if ( ! isset( $systema_core_registrations ) ) {
            $systema_core_registrations = array();
        }
        $systema_core_registrations[ $menu_slug ] = array(
            'plugin_file' => $plugin_file,
            'plugin_dir'  => $core_dir,
            'plugin_url'  => plugin_dir_url( $plugin_file ),
            'name'        => $plugin_name,
            'short_name'  => $short_name,
            'slug'        => $menu_slug,
            'text_domain' => $text_domain,
            'icon'        => $icon,
            'config'      => $config,
        );

        $menu_manager = systema_menu_manager( SYSTEMA_CORE_VERSION );

        $callback = array( 'Systema_Core_Page_Renderer', 'render_page' );
        if ( ! empty( $config['callback'] ) ) {
            $callback = $config['callback'];
        }

        $menu_manager->register_plugin(
            $menu_slug,
            $short_name,
            $callback,
            ! empty( $config['capability'] ) ? $config['capability'] : 'manage_options',
            $icon
        );
        $menu_manager->init();
    }
}

if ( ! function_exists( 'systema_core_get_plugin_icon' ) ) {
    /**
     * Resolve an icon for a plugin — file in plugin dir, or keyword-mapped dashicon.
     *
     * @since 1.1.0
     *
     * @param string $plugin_name The plugin name.
     * @param string $plugin_dir  The plugin directory.
     * @return string Icon URL or dashicon class.
     */
    function systema_core_get_plugin_icon( $plugin_name, $plugin_dir ) {
        $icon_dirs = array(
            $plugin_dir . '/image',
            $plugin_dir . '/images',
            $plugin_dir . '/assets/images',
            $plugin_dir . '/assets',
            $plugin_dir,
        );
        $icon_extensions = array( 'png', 'jpg', 'jpeg', 'svg', 'gif' );

        foreach ( $icon_dirs as $dir ) {
            if ( ! is_dir( $dir ) ) {
                continue;
            }
            foreach ( $icon_extensions as $ext ) {
                $files = glob( $dir . '/*.' . $ext );
                if ( ! empty( $files ) ) {
                    $icon_file     = $files[0];
                    $plugin_url    = plugin_dir_url( $plugin_dir . '/dummy.php' );
                    $relative_path = str_replace( $plugin_dir . '/', '', $icon_file );
                    return $plugin_url . $relative_path;
                }
            }
        }

        $name_lower = strtolower( $plugin_name );
        $icon_map = array(
            'pricing'   => 'dashicons-tag',
            'payment'   => 'dashicons-money-alt',
            'order'     => 'dashicons-clipboard',
            'wholesale' => 'dashicons-store',
            'customer'  => 'dashicons-groups',
            'account'   => 'dashicons-id-alt',
            'dev'       => 'dashicons-admin-tools',
            'admin'     => 'dashicons-admin-tools',
            'test'      => 'dashicons-hammer',
            'data'      => 'dashicons-database',
            'system'    => 'dashicons-dashboard',
            'dashboard' => 'dashicons-dashboard',
            'status'    => 'dashicons-flag',
        );
        foreach ( $icon_map as $keyword => $dashicon ) {
            if ( strpos( $name_lower, $keyword ) !== false ) {
                return $dashicon;
            }
        }
        return 'dashicons-admin-plugins';
    }
}

if ( ! function_exists( 'systema_core_get_plugin_config' ) ) {
    /**
     * Read systema-config.php from the plugin dir if it exists.
     *
     * @since 1.1.0
     *
     * @param string $plugin_dir The plugin directory.
     * @return array Configuration array (empty if no config).
     */
    function systema_core_get_plugin_config( $plugin_dir ) {
        $config_file = $plugin_dir . '/systema-config.php';
        if ( file_exists( $config_file ) ) {
            $config = include $config_file;
            if ( is_array( $config ) ) {
                return $config;
            }
        }
        return array();
    }
}

if ( ! function_exists( 'systema_core_version' ) ) {
    /**
     * Get the version of the systemaCore copy that won arbitration.
     *
     * @since 1.0.0
     *
     * @return string The active core module version.
     */
    function systema_core_version() {
        return SYSTEMA_CORE_VERSION;
    }
}

if ( ! function_exists( 'systema_core_get_controlling_plugin' ) ) {
    /**
     * Get info about the plugin whose bundled systemaCore won arbitration.
     *
     * @since 1.10.0
     *
     * @return array Array with 'path', 'name', and 'version' of the plugin
     *               whose bundled copy is currently controlling.
     */
    function systema_core_get_controlling_plugin() {
        $plugin_dir = defined( 'SYSTEMA_CORE_LOADED_BY' ) ? SYSTEMA_CORE_LOADED_BY : '';
        if ( empty( $plugin_dir ) || ! is_dir( $plugin_dir ) ) {
            return array(
                'path'    => '',
                'name'    => __( 'Unknown', 'systema-order-address-rejection' ),
                'version' => '',
            );
        }
        $files = glob( $plugin_dir . '/*.php' );
        if ( ! $files ) {
            return array(
                'path'    => $plugin_dir,
                'name'    => basename( $plugin_dir ),
                'version' => '',
            );
        }
        foreach ( $files as $file ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local filesystem read to discover plugin header; URL wrappers disabled
            $content = file_get_contents( $file, false, null, 0, 8192 );
            if ( strpos( $content, 'Plugin Name:' ) !== false ) {
                if ( ! function_exists( 'get_plugin_data' ) ) {
                    require_once ABSPATH . 'wp-admin/includes/plugin.php';
                }
                $plugin_data = get_plugin_data( $file, false, false );
                return array(
                    'path'    => $plugin_dir,
                    'name'    => $plugin_data['Name'],
                    'version' => $plugin_data['Version'],
                );
            }
        }
        return array(
            'path'    => $plugin_dir,
            'name'    => basename( $plugin_dir ),
            'version' => '',
        );
    }
}

if ( ! function_exists( 'systema_core_get_registration' ) ) {
    /**
     * Look up the registration record for a plugin by its menu slug.
     *
     * @since 1.1.0
     *
     * @param string $slug The plugin's menu slug.
     * @return array|null Registration info or null if not found.
     */
    function systema_core_get_registration( $slug ) {
        global $systema_core_registrations;
        return isset( $systema_core_registrations[ $slug ] ) ? $systema_core_registrations[ $slug ] : null;
    }
}

if ( ! class_exists( 'Systema_Core_Page_Renderer' ) ) {
    /**
     * Default page renderer for plugins that don't supply a custom callback.
     *
     * Looks for includes/admin-page.php (or admin/admin-page.php, or
     * templates/admin-page.php) inside the host plugin and includes it.
     *
     * @since 1.1.0
     */
    class Systema_Core_Page_Renderer {
        /**
         * Render the admin page for whichever plugin's menu was clicked.
         *
         * @since 1.1.0
         */
        public static function render_page() {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- menu page routing, not form processing
            $page_slug = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

            global $systema_core_registrations;
            if ( empty( $systema_core_registrations[ $page_slug ] ) ) {
                echo '<div class="wrap"><h1>' . esc_html__( 'Page Not Found', 'systema-order-address-rejection' ) . '</h1></div>';
                return;
            }
            $registration = $systema_core_registrations[ $page_slug ];
            $plugin_dir   = $registration['plugin_dir'];

            $capability = ! empty( $registration['config']['capability'] )
                ? $registration['config']['capability']
                : 'manage_options';
            if ( ! current_user_can( $capability ) ) {
                wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'systema-order-address-rejection' ) );
            }

            $admin_page_paths = array(
                $plugin_dir . '/includes/admin-page.php',
                $plugin_dir . '/admin/admin-page.php',
                $plugin_dir . '/templates/admin-page.php',
            );
            foreach ( $admin_page_paths as $path ) {
                if ( file_exists( $path ) ) {
                    $systema_plugin = $registration; // available to the included template
                    include $path;
                    return;
                }
            }

            ?>
            <div class="wrap">
                <h1><?php echo esc_html( $registration['name'] ); ?></h1>
                <p><?php esc_html_e( 'This plugin is registered with Systema but has no admin page template.', 'systema-order-address-rejection' ); ?></p>
                <p><?php esc_html_e( 'Create includes/admin-page.php in the plugin directory to add content.', 'systema-order-address-rejection' ); ?></p>
            </div>
            <?php
        }
    }
}

// ---------------------------------------------------------------------------
// Discover host plugins by scanning WordPress's active-plugins option.
//
// Why scan instead of relying on bootstrap-time host registration: when
// plugins symlink their systemaCore/ to a canonical copy (the dev pattern),
// PHP's require_once dedupes by resolved path, so bootstrap.php only runs
// once per request. Active-plugins scanning works identically regardless of
// whether bundled copies are real or symlinked — the source of truth is
// always WordPress's own active_plugins option.
//
// We pick up:
//   - Single-site active plugins (active_plugins option)
//   - Network-activated plugins (active_sitewide_plugins option) on multisite
// A plugin counts as a "Systema host" if it has a systema-core/bootstrap.php
// (or systema-core/systema-core.php for pre-2.0 plugins) inside its dir.
// ---------------------------------------------------------------------------

global $systema_core_queued_plugins;
if ( ! isset( $systema_core_queued_plugins ) ) {
    $systema_core_queued_plugins = array();
}

$systema_core_active_paths = (array) get_option( 'active_plugins', array() );
if ( is_multisite() ) {
    // Network-activated plugins are stored as keys with timestamp values.
    $sitewide = (array) get_site_option( 'active_sitewide_plugins', array() );
    $systema_core_active_paths = array_merge(
        $systema_core_active_paths,
        array_keys( $sitewide )
    );
}

foreach ( $systema_core_active_paths as $plugin_path ) {
    $plugin_dir = WP_PLUGIN_DIR . '/' . dirname( (string) $plugin_path );
    // Cheap filter: only directories that actually contain a systemaCore copy.
    if ( ! file_exists( $plugin_dir . '/systema-core/bootstrap.php' )
         && ! file_exists( $plugin_dir . '/systema-core/systema-core.php' ) ) {
        continue;
    }
    if ( ! in_array( $plugin_dir, $systema_core_queued_plugins, true ) ) {
        $systema_core_queued_plugins[] = $plugin_dir;
    }
}
unset( $systema_core_active_paths );

// Schedule the deferred registration.
if ( ! has_action( 'plugins_loaded', 'systema_core_process_registrations' ) ) {
    add_action( 'plugins_loaded', 'systema_core_process_registrations', 20 );
}

// ---------------------------------------------------------------------------
// "Check for updates" row-action link — standard across ALL Systema plugins.
//
// WordPress caches plugin-update results (site transient `update_plugins`,
// ~12h) and each Systema plugin's self-hosted updater caches its own response
// (convention: a `*_update_check_*` transient, ~6h), so a fresh release can
// take hours to surface on the Plugins screen. This adds a "Check for updates"
// link to every registered Systema plugin row that clears those caches and
// forces an immediate re-check.
//
// Zero per-plugin wiring: the links are attached from the winning core copy
// using the family registry ($systema_core_registrations), so any single
// installed plugin bundling this core lights up the link on every Systema row.
// ---------------------------------------------------------------------------

if ( ! function_exists( 'systema_core_register_update_check_links' ) ) {
	/**
	 * Attach a "Check for updates" action link to every registered Systema plugin.
	 *
	 * Runs on admin_init (after the plugins_loaded:20 registration pass has
	 * populated $systema_core_registrations), so the plugin_action_links_*
	 * filters are in place before the Plugins screen renders.
	 *
	 * @since 2.3.0
	 */
	function systema_core_register_update_check_links() {
		global $systema_core_registrations;
		if ( empty( $systema_core_registrations ) || ! is_array( $systema_core_registrations ) ) {
			return;
		}
		foreach ( $systema_core_registrations as $reg ) {
			if ( empty( $reg['plugin_file'] ) ) {
				continue;
			}
			$basename = plugin_basename( $reg['plugin_file'] );
			add_filter(
				'plugin_action_links_' . $basename,
				function ( $links ) use ( $basename ) {
					return systema_core_add_update_check_link( $links, $basename );
				}
			);
		}
	}
	add_action( 'admin_init', 'systema_core_register_update_check_links' );
}

if ( ! function_exists( 'systema_core_add_update_check_link' ) ) {
	/**
	 * Append the "Check for updates" link to a plugin row's action links.
	 *
	 * @since 2.3.0
	 *
	 * @param array  $links    Existing action links.
	 * @param string $basename Plugin basename (e.g. "slug/slug.php").
	 * @return array
	 */
	function systema_core_add_update_check_link( $links, $basename ) {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return $links;
		}
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'systema_core_check_updates',
					'plugin' => rawurlencode( $basename ),
				),
				self_admin_url( 'plugins.php' )
			),
			'systema_core_check_updates_' . $basename
		);
		$links['systema_core_check_updates'] = '<a href="' . esc_url( $url ) . '">'
			. esc_html__( 'Check for updates', 'systema-order-address-rejection' ) . '</a>';
		return $links;
	}
}

if ( ! function_exists( 'systema_core_handle_check_updates' ) ) {
	/**
	 * Handle the "Check for updates" click: flush update caches and re-check.
	 *
	 * @since 2.3.0
	 */
	function systema_core_handle_check_updates() {
		if ( ! is_admin() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked below once we know this is our action
		if ( ! isset( $_GET['action'] ) || 'systema_core_check_updates' !== $_GET['action'] ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked below
		$basename = isset( $_GET['plugin'] ) ? sanitize_text_field( wp_unslash( $_GET['plugin'] ) ) : '';
		if ( '' === $basename ) {
			return;
		}
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You do not have permission to check for updates.', 'systema-order-address-rejection' ) );
		}
		check_admin_referer( 'systema_core_check_updates_' . $basename );

		systema_core_flush_update_caches();

		wp_safe_redirect( add_query_arg( array( 'systema_update_checked' => '1' ), self_admin_url( 'plugins.php' ) ) );
		exit;
	}
	add_action( 'admin_init', 'systema_core_handle_check_updates' );
}

if ( ! function_exists( 'systema_core_flush_update_caches' ) ) {
	/**
	 * Clear WordPress's plugin-update cache plus every Systema updater's own
	 * cached response, then force an immediate re-check.
	 *
	 * Systema self-hosted updaters cache under a `*_update_check_*` transient
	 * (e.g. swom_update_check_<hash>, sup_update_check_<hash>). We delete all
	 * of them so the forced re-check reaches the store instead of returning a
	 * stale cached "no update".
	 *
	 * @since 2.3.0
	 */
	function systema_core_flush_update_caches() {
		global $wpdb;

		// Remove Systema updater response caches (both the value and timeout rows).
		$needle = '%' . $wpdb->esc_like( 'update_check' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cache flush on explicit admin action
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				'_transient_' . $needle,
				'_transient_timeout_' . $needle
			)
		);

		// Force WordPress to re-run all plugin update checks now.
		delete_site_transient( 'update_plugins' );
		if ( function_exists( 'wp_update_plugins' ) ) {
			wp_update_plugins();
		}
	}
}

if ( ! function_exists( 'systema_core_check_updates_notice' ) ) {
	/**
	 * Confirmation notice after a manual update check.
	 *
	 * @since 2.3.0
	 */
	function systema_core_check_updates_notice() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display flag, no state change
		if ( isset( $_GET['systema_update_checked'] ) && '1' === $_GET['systema_update_checked'] ) {
			echo '<div class="notice notice-success is-dismissible"><p>'
				. esc_html__( 'Systema: update check complete. Any available plugin updates now appear below.', 'systema-order-address-rejection' )
				. '</p></div>';
		}
	}
	add_action( 'admin_notices', 'systema_core_check_updates_notice' );
}

// ---------------------------------------------------------------------------
// Systema user-profile tabs — a shared tabbed section on the WP user profile
// screen that any Systema plugin can add a tab to.
//
// A plugin registers a tab via systema_core_register_user_profile_tab():
//   systema_core_register_user_profile_tab( array(
//     'id'       => 'wholesale',
//     'label'    => 'Wholesale',
//     'render'   => 'my_render_cb',   // callable( WP_User $user ) — echoes panel HTML
//     'save'     => 'my_save_cb',     // optional callable( int $user_id )
//     'priority' => 10,
//   ) );
// Register on 'init' (or earlier); core renders on edit_user_profile /
// show_user_profile and dispatches saves on the *_update hooks (one shared
// nonce). Zero output when no tabs are registered.
// ---------------------------------------------------------------------------

if ( ! function_exists( 'systema_core_register_user_profile_tab' ) ) {
	function systema_core_register_user_profile_tab( $args ) {
		if ( empty( $args['id'] ) || empty( $args['render'] ) || ! is_callable( $args['render'] ) ) {
			return;
		}
		global $systema_core_user_tabs;
		if ( ! is_array( $systema_core_user_tabs ) ) {
			$systema_core_user_tabs = array();
		}
		$id = sanitize_key( $args['id'] );
		$systema_core_user_tabs[ $id ] = array(
			'id'       => $id,
			'label'    => isset( $args['label'] ) ? (string) $args['label'] : $id,
			'render'   => $args['render'],
			'save'     => ( isset( $args['save'] ) && is_callable( $args['save'] ) ) ? $args['save'] : null,
			'priority' => isset( $args['priority'] ) ? (int) $args['priority'] : 10,
		);
	}
}

if ( ! function_exists( 'systema_core_user_tabs_sorted' ) ) {
	function systema_core_user_tabs_sorted() {
		global $systema_core_user_tabs;
		$tabs = ( is_array( $systema_core_user_tabs ) ) ? $systema_core_user_tabs : array();
		uasort( $tabs, function ( $a, $b ) { return $a['priority'] - $b['priority']; } );
		return $tabs;
	}
}

if ( ! function_exists( 'systema_core_enqueue_user_tabs_assets' ) ) {
	/**
	 * Enqueue the user-profile tab assets on profile screens only.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	function systema_core_enqueue_user_tabs_assets( $hook ) {
		if ( 'profile.php' !== $hook && 'user-edit.php' !== $hook ) {
			return;
		}
		if ( empty( systema_core_user_tabs_sorted() ) ) {
			return;
		}
		wp_enqueue_style( 'systema-core-user-tabs', systema_core_url( 'assets/css/user-tabs.css' ), array(), SYSTEMA_CORE_VERSION );
		wp_enqueue_script( 'systema-core-user-tabs', systema_core_url( 'assets/js/user-tabs.js' ), array(), SYSTEMA_CORE_VERSION, true );
	}
}

if ( ! function_exists( 'systema_core_render_user_profile_tabs' ) ) {
	/** @param WP_User $user */
	function systema_core_render_user_profile_tabs( $user ) {
		$tabs = systema_core_user_tabs_sorted();
		if ( empty( $tabs ) ) {
			return;
		}
		echo '<h2 class="systema-user-tabs-title">' . esc_html__( 'Systema', 'systema-order-address-rejection' ) . '</h2>';
		wp_nonce_field( 'systema_core_user_tabs', 'systema_core_user_tabs_nonce' );
		echo '<div class="systema-user-tabs">';
		echo '<div class="systema-ut-nav">';
		$first = true;
		foreach ( $tabs as $t ) {
			echo '<button type="button" class="systema-ut-tab' . ( $first ? ' active' : '' ) . '" data-target="systema-ut-' . esc_attr( $t['id'] ) . '">' . esc_html( $t['label'] ) . '</button>';
			$first = false;
		}
		echo '</div>';
		$first = true;
		foreach ( $tabs as $t ) {
			echo '<div class="systema-ut-panel' . ( $first ? ' active' : '' ) . '" id="systema-ut-' . esc_attr( $t['id'] ) . '">';
			call_user_func( $t['render'], $user );
			echo '</div>';
			$first = false;
		}
		echo '</div>';
	}
	add_action( 'edit_user_profile', 'systema_core_render_user_profile_tabs' );
	add_action( 'show_user_profile', 'systema_core_render_user_profile_tabs' );
	add_action( 'admin_enqueue_scripts', 'systema_core_enqueue_user_tabs_assets' );
}

if ( ! function_exists( 'systema_core_save_user_profile_tabs' ) ) {
	function systema_core_save_user_profile_tabs( $user_id ) {
		if ( ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		if ( ! isset( $_POST['systema_core_user_tabs_nonce'] )
			|| ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['systema_core_user_tabs_nonce'] ) ), 'systema_core_user_tabs' ) ) {
			return;
		}
		foreach ( systema_core_user_tabs_sorted() as $t ) {
			if ( $t['save'] ) {
				call_user_func( $t['save'], (int) $user_id );
			}
		}
	}
	add_action( 'edit_user_profile_update', 'systema_core_save_user_profile_tabs' );
	add_action( 'personal_options_update', 'systema_core_save_user_profile_tabs' );
}

