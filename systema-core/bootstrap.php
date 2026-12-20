<?php
/**
 * Systema Core — Bootstrap (entry point)
 *
 * Each Systema plugin bundles its own copy of systemaCore/. WordPress loads
 * plugins in alphabetical directory order, which means whichever plugin
 * happens to load first would win the version-arbitration if we naively
 * `require_once`'d the loader on every plugin load. To ensure the *highest*
 * bundled version actually runs (regardless of load order), every copy
 * registers itself with this Bootstrap registry and the actual loader is
 * required exactly once, from the winning copy, on `plugins_loaded`.
 *
 * Public surface:
 *   - Class \SystemaCore_Bootstrap
 *       ::register( $core_dir, $version )
 *       ::load_winner()
 *       ::get_candidates()
 *       ::get_winner()
 *
 * IMPORTANT: This file's signature is API. NEVER change its public shape
 * without coordinating across every Systema plugin in the wild. Add new
 * functionality in loader.php instead.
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

// Idempotent registry. The first systemaCore copy to load defines this class;
// every later copy just calls ::register() on the existing class.
if ( ! class_exists( 'SystemaCore_Bootstrap' ) ) {

    final class SystemaCore_Bootstrap {

        /**
         * Registered systemaCore directories and their versions.
         * Used for version arbitration.
         *
         * @var array<string, string>  [absolute_dir => version]
         */
        private static $candidates = array();

        /**
         * Whether load_winner() has run.
         *
         * @var bool
         */
        private static $loaded = false;

        /**
         * The chosen winner — set after load_winner() runs.
         *
         * @var array{dir:string, version:string}|null
         */
        private static $winner = null;

        /**
         * Register a systemaCore copy as a candidate.
         *
         * Called by every bundled bootstrap.php as it loads. In production
         * each plugin has its own real systemaCore/ directory at a distinct
         * path, so this gets called once per plugin. In dev (when plugins
         * symlink to a canonical systemaCore/) require_once dedupes by
         * resolved path and this is called only once per request — that's
         * fine, candidate-tracking is for arbitration; host plugins are
         * discovered via active_plugins by loader.php.
         *
         * @param string $core_dir Absolute path to this systemaCore/ directory.
         * @param string $version  Version string (e.g. "2.0.0").
         */
        public static function register( $core_dir, $version ) {
            $core_dir = rtrim( $core_dir, '/\\' );
            $version  = (string) $version;
            if ( $version === '' ) {
                $version = '0.0.0';
            }

            // Dedupe by core_dir; if the same dir reports a different version,
            // keep the higher one. (Shouldn't happen in practice — defensive.)
            if ( ! isset( self::$candidates[ $core_dir ] )
                 || version_compare( $version, self::$candidates[ $core_dir ], '>' ) ) {
                self::$candidates[ $core_dir ] = $version;
            }
        }

        /**
         * Pick the highest-versioned candidate and require its loader.php.
         * Hooked to plugins_loaded with priority -999 so it runs before
         * everything else (including the menu registration on priority 20).
         */
        public static function load_winner() {
            if ( self::$loaded ) {
                return;
            }
            self::$loaded = true;

            if ( empty( self::$candidates ) ) {
                return; // No copies registered — nothing to load. Should never happen.
            }

            // version_compare-based sort, descending.
            $sorted = self::$candidates;
            uasort( $sorted, function ( $a, $b ) {
                return version_compare( $b, $a );
            } );

            $winner_dir     = (string) key( $sorted );
            $winner_version = (string) current( $sorted );

            self::$winner = array(
                'dir'     => $winner_dir,
                'version' => $winner_version,
            );

            $loader = $winner_dir . '/loader.php';
            if ( file_exists( $loader ) ) {
                require_once $loader;
            }
        }

        /**
         * Returns the [core_dir => version] map. Useful for diagnostics.
         *
         * @return array<string, string>
         */
        public static function get_candidates() {
            return self::$candidates;
        }

        /**
         * Returns the winner [dir, version] after load_winner() has run, else null.
         *
         * @return array{dir:string, version:string}|null
         */
        public static function get_winner() {
            return self::$winner;
        }
    }

    // Schedule the winner pick. -999 runs before all default and named priorities.
    add_action( 'plugins_loaded', array( 'SystemaCore_Bootstrap', 'load_winner' ), -999 );
}

// Read THIS bundled copy's version and register it as a candidate.
$systema_core_my_dir     = __DIR__;
$systema_core_my_version = (string) ( @include __DIR__ . '/version.php' );
if ( $systema_core_my_version === '' || $systema_core_my_version === '1' ) {
    // version.php missing or returned `true` instead of a string — fall back.
    $systema_core_my_version = '0.0.0';
}
SystemaCore_Bootstrap::register( $systema_core_my_dir, $systema_core_my_version );
unset( $systema_core_my_dir, $systema_core_my_version );

// Edge case: if plugins_loaded already fired (extremely rare — e.g., plugin
// loaded mid-request via late activation), trigger the winner pick now.
if ( did_action( 'plugins_loaded' ) ) {
    SystemaCore_Bootstrap::load_winner();
}
