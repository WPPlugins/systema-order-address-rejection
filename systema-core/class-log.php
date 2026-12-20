<?php
/**
 * Systema Core - Logging framework.
 *
 * A shared, file-based logger for the whole Systema plugin family. Every plugin
 * inherits it from systemaCore (no per-plugin logging code required): either by
 * subclassing with its own source, or by calling the helper directly.
 *
 *   // 1. Inheritance (recommended) - a 3-line subclass in the plugin:
 *   class SUC_Log extends Systema_Core_Log {
 *       protected static function source() { return 'systema-under-construction'; }
 *   }
 *   SUC_Log::error( 'Checkout failed', array( 'order' => $id ) );
 *   SUC_Log::info( 'Gate bypassed', array( 'user' => $uid ) );
 *
 *   // 2. Ad-hoc, no subclass:
 *   systema_core_log( 'systema-ffl', 'error', 'Transfer rejected', $ctx );
 *
 * Levels are the 8 PSR-3 / RFC 5424 levels (emergency, alert, critical, error,
 * warning, notice, info, debug) with WooCommerce's severities. Each source has a
 * minimum threshold (its entry in the systema_core_log_threshold option, else
 * 'debug' when WP_DEBUG is on, else 'info'; the 'systema_log_threshold' filter
 * overrides). A message is recorded only when its severity is >= the threshold,
 * so e.g. a 'notice' threshold drops info and debug.
 *
 * Where it writes: wp-content/uploads/systema-logs/<source>-<hash>.log, one file
 * per source. The directory is protected (index.html + .htaccess deny) and each
 * filename carries a salted, site-specific hash so the files are not guessable
 * from the web. Files rotate to <name>.log.1 at SELF::MAX_BYTES.
 *
 * Forwarding: pass a $category and, when it routes somewhere, the same entry is
 * mirrored into other loggers the site already watches. Built-in routes send
 * WooCommerce-domain categories (order, payment, refund, product, cart, ...) to
 * the WooCommerce log (wc_get_logger, same source); 'wordpress' forwards to
 * error_log()/debug.log; any other target fires 'systema_log_forward_<target>'
 * for an audit-log plugin to catch. Routing is filterable ('systema_log_routes',
 * 'systema_log_forward_targets'); an empty/unmapped category forwards nowhere.
 *
 *   SSCN_Log::info( 'New campaign order', array( 'order' => $id ), 'order' );
 *   // -> Systema log (always) AND the WooCommerce log (because 'order' routes there)
 *
 * View, set the level, download or clear each log under Systema -> Logging.
 *
 * This file is part of systemaCore. Only the winning (highest-version) copy
 * runs, so the class/function guards are belt-and-braces. Prefix: Systema_ /
 * systema_core_ (the shared family namespace), not any one plugin's slug.
 *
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

if ( ! class_exists( 'Systema_Core_Log' ) ) {

	/**
	 * Shared file logger. Subclass it and override source(), or call its static
	 * write() / the systema_core_log() helper with an explicit source.
	 *
	 * @since 2.5.0
	 */
	class Systema_Core_Log {

		/** Rotate a log file once it reaches this size (bytes). */
		const MAX_BYTES = 5242880; // 5 MB.

		/** Option holding the source => log-file-basename index (for the viewer). */
		const INDEX_OPTION = 'systema_core_log_index';

		/** Option holding the per-source minimum threshold (source => level). */
		const THRESHOLD_OPTION = 'systema_core_log_threshold';

		/** Default minimum threshold for a source with no stored setting. */
		const DEFAULT_THRESHOLD = 'info';

		/**
		 * The PSR-3 / RFC 5424 levels and their severities (higher = more
		 * severe), matching WooCommerce's WC_Log_Levels. A message is recorded
		 * only when its severity is >= the source's threshold severity.
		 *
		 * @var array<string,int>
		 */
		const LEVELS = array(
			'emergency' => 800,
			'alert'     => 700,
			'critical'  => 600,
			'error'     => 500,
			'warning'   => 400,
			'notice'    => 300,
			'info'      => 200,
			'debug'     => 100,
		);

		/**
		 * The log source for a subclass. Override in the plugin's subclass to
		 * return the plugin slug. The default keeps un-subclassed static calls
		 * from exploding, but every plugin should set its own.
		 *
		 * @return string
		 */
		protected static function source() {
			return 'systema';
		}

		/** Public accessor for a subclass's source (source() is protected). */
		public static function get_source() {
			return self::clean_source( static::source() );
		}

		/* ----------------------------------------------------------------- */
		/* Static sugar (late static binding -> uses the subclass's source()). */
		/* One method per PSR-3 level; each records only when the level meets   */
		/* the source's threshold. The optional $category routes the entry to   */
		/* other loggers (e.g. 'order' -> the WooCommerce log); see forward().   */
		/* ----------------------------------------------------------------- */

		/** System is unusable. */
		public static function emergency( $message, $context = array(), $category = '' ) {
			self::write( static::source(), 'emergency', $message, $context, $category );
		}

		/** Action must be taken immediately. */
		public static function alert( $message, $context = array(), $category = '' ) {
			self::write( static::source(), 'alert', $message, $context, $category );
		}

		/** Critical condition. */
		public static function critical( $message, $context = array(), $category = '' ) {
			self::write( static::source(), 'critical', $message, $context, $category );
		}

		/** Runtime error. */
		public static function error( $message, $context = array(), $category = '' ) {
			self::write( static::source(), 'error', $message, $context, $category );
		}

		/** Recoverable problem. */
		public static function warning( $message, $context = array(), $category = '' ) {
			self::write( static::source(), 'warning', $message, $context, $category );
		}

		/** Normal but significant event. */
		public static function notice( $message, $context = array(), $category = '' ) {
			self::write( static::source(), 'notice', $message, $context, $category );
		}

		/** Informational message. */
		public static function info( $message, $context = array(), $category = '' ) {
			self::write( static::source(), 'info', $message, $context, $category );
		}

		/** Developer-level debug detail. */
		public static function debug( $message, $context = array(), $category = '' ) {
			self::write( static::source(), 'debug', $message, $context, $category );
		}

		/**
		 * Record a caught throwable as an error, with where it came from.
		 *
		 * @param \Throwable $e        The caught error/exception.
		 * @param string     $message  What was being attempted.
		 * @param array      $context  Extra key/values (e.g. order id).
		 * @param string     $category Optional forward category.
		 */
		public static function exception( $e, $message = '', $context = array(), $category = '' ) {
			if ( $e instanceof \Throwable ) {
				$context['exception'] = get_class( $e ) . ': ' . $e->getMessage();
				$context['at']        = $e->getFile() . ':' . $e->getLine();
				$context['trace']     = self::trim_trace( $e );
			}
			self::write( static::source(), 'error', '' !== $message ? $message : 'Unhandled exception', $context, $category );
		}

		/* ----------------------------------------------------------------- */
		/* Canonical entry point                                             */
		/* ----------------------------------------------------------------- */

		/**
		 * Write one line to a source's log file. The single place every path
		 * funnels through (the static sugar, the helper, the subclasses).
		 *
		 * @param string $source   Plugin slug / channel (e.g. 'systema-ffl').
		 * @param string $level    One of the 8 PSR-3 levels.
		 * @param string $message  The message.
		 * @param array  $context  Optional structured context (JSON-appended).
		 * @param string $category Optional category that routes the entry to
		 *                         other loggers (e.g. 'order' -> WooCommerce).
		 * @return bool True if the line was recorded.
		 */
		public static function write( $source, $level, $message, $context = array(), $category = '' ) {
			$source   = self::clean_source( $source );
			$level    = self::clean_level( $level );
			$category = self::clean_source( $category ); // same slug rules.
			if ( '' === $source ) {
				return false;
			}

			// Threshold gate: record only when this level is at least as severe
			// as the source's minimum threshold (PSR-3 severities).
			if ( self::severity( $level ) < self::severity( self::get_threshold( $source ) ) ) {
				return false;
			}

			// Surface the category in the entry (so it shows in the Systema log
			// and in any forwarded copy).
			if ( '' !== $category && ! isset( $context['category'] ) ) {
				$context['category'] = $category;
			}

			$text = (string) $message;
			if ( ! empty( $context ) ) {
				$text .= ' ' . wp_json_encode( $context );
			}
			// Keep each entry on a single line.
			$text = str_replace( array( "\r\n", "\r", "\n" ), ' ', $text );

			$line = gmdate( 'c' ) . ' ' . strtoupper( $level ) . ' ' . $text . "\n";

			$ok = self::append( $source, $line );

			// Mirror to other loggers (WooCommerce, WP debug.log, custom) when
			// the category routes somewhere. The Systema file stays the record
			// of truth; this just echoes relevant entries into sinks the site
			// already watches.
			self::forward( $source, $level, $text, $category );

			return $ok;
		}

		/* ----------------------------------------------------------------- */
		/* Forwarding to other loggers (WooCommerce / WP debug.log / custom)  */
		/* ----------------------------------------------------------------- */

		/**
		 * Default category -> targets routing. WooCommerce-domain categories go
		 * to the WC log; everything else forwards nowhere by default (Systema
		 * only). Filterable via 'systema_log_routes'.
		 *
		 * Targets: 'woocommerce' (wc_get_logger), 'wordpress' (error_log ->
		 * debug.log), or any custom key handled on 'systema_log_forward_<key>'.
		 *
		 * @return array<string,string[]>
		 */
		protected static function default_routes() {
			return array(
				'order'    => array( 'woocommerce' ),
				'payment'  => array( 'woocommerce' ),
				'refund'   => array( 'woocommerce' ),
				'product'  => array( 'woocommerce' ),
				'cart'     => array( 'woocommerce' ),
				'checkout' => array( 'woocommerce' ),
				'coupon'   => array( 'woocommerce' ),
				'shipping' => array( 'woocommerce' ),
				'tax'      => array( 'woocommerce' ),
			);
		}

		/**
		 * The forward targets for a category. Empty category, or one with no
		 * route, forwards nowhere ("only if the message is of a relevant
		 * category"). Both the routing table and the resolved target list are
		 * filterable.
		 *
		 * @param string $category Category slug.
		 * @param string $source   Source slug (for the filter).
		 * @param string $level    Level (for the filter).
		 * @return string[] Target keys.
		 */
		public static function forward_targets( $category, $source = '', $level = '' ) {
			$category = self::clean_source( $category );
			$routes   = apply_filters( 'systema_log_routes', self::default_routes() );
			$targets  = ( '' !== $category && is_array( $routes ) && isset( $routes[ $category ] ) )
				? (array) $routes[ $category ]
				: array();
			$targets  = (array) apply_filters( 'systema_log_forward_targets', $targets, $category, $source, $level );
			return array_values( array_unique( array_filter( array_map( 'strval', $targets ) ) ) );
		}

		/** Re-entry guard so a custom target can never loop back into forwarding. */
		private static $forwarding = false;

		/**
		 * Dispatch a recorded entry to each target its category routes to.
		 *
		 * @param string $source   Source slug.
		 * @param string $level    PSR-3 level.
		 * @param string $text     The composed message (message + context JSON).
		 * @param string $category Category slug.
		 */
		private static function forward( $source, $level, $text, $category ) {
			if ( self::$forwarding ) {
				return;
			}
			$targets = self::forward_targets( $category, $source, $level );
			if ( empty( $targets ) ) {
				return;
			}
			self::$forwarding = true;
			try {
				foreach ( $targets as $target ) {
					if ( 'woocommerce' === $target || 'wc' === $target ) {
						// WooCommerce uses the same 8 PSR-3 levels, so the level
						// passes straight through; it appears under this source in
						// WooCommerce -> Status -> Logs.
						if ( function_exists( 'wc_get_logger' ) ) {
							wc_get_logger()->log( $level, $text, array( 'source' => $source ) );
						}
					} elseif ( 'wordpress' === $target || 'core' === $target || 'error_log' === $target ) {
						// WordPress has no event log; its only sink is debug.log.
						error_log( '[' . $source . '] ' . strtoupper( $level ) . ': ' . $text ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- deliberate forward to WP debug.log by request.
					} else {
						/**
						 * Deliver a forwarded entry to a custom target (e.g. an
						 * audit-log plugin). Fired as systema_log_forward_<target>.
						 *
						 * @param string $source
						 * @param string $level
						 * @param string $text
						 * @param string $category
						 */
						do_action( 'systema_log_forward_' . $target, $source, $level, $text, $category );
					}
				}
			} finally {
				self::$forwarding = false;
			}
		}

		/* ----------------------------------------------------------------- */
		/* Threshold (minimum recorded level)                                */
		/* ----------------------------------------------------------------- */

		/** Severity number for a level (unknown -> info's severity). */
		public static function severity( $level ) {
			$level = strtolower( (string) $level );
			return isset( self::LEVELS[ $level ] ) ? self::LEVELS[ $level ] : self::LEVELS['info'];
		}

		/**
		 * The effective minimum threshold for a source. An explicit stored
		 * setting is authoritative; with none, the default is 'debug' when
		 * WP_DEBUG is on (capture everything out of the box) else
		 * DEFAULT_THRESHOLD. The 'systema_log_threshold' filter has the last say.
		 *
		 * @param string $source Source slug.
		 * @return string A level key.
		 */
		public static function get_threshold( $source ) {
			$source = self::clean_source( $source );
			$stored = get_option( self::THRESHOLD_OPTION, array() );
			if ( is_array( $stored ) && isset( $stored[ $source ] ) && isset( self::LEVELS[ $stored[ $source ] ] ) ) {
				$level = (string) $stored[ $source ];
			} else {
				$level = ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ? 'debug' : self::DEFAULT_THRESHOLD;
			}
			$level = (string) apply_filters( 'systema_log_threshold', $level, $source );
			return isset( self::LEVELS[ $level ] ) ? $level : self::DEFAULT_THRESHOLD;
		}

		/**
		 * Set (or clear) the persisted minimum threshold for a source.
		 *
		 * @param string $source Source slug.
		 * @param string $level  A level key, or '' to clear (revert to default).
		 */
		public static function set_threshold( $source, $level ) {
			$source = self::clean_source( $source );
			if ( '' === $source ) {
				return;
			}
			$stored = get_option( self::THRESHOLD_OPTION, array() );
			if ( ! is_array( $stored ) ) {
				$stored = array();
			}
			if ( isset( self::LEVELS[ $level ] ) ) {
				$stored[ $source ] = $level;
			} else {
				unset( $stored[ $source ] );
			}
			update_option( self::THRESHOLD_OPTION, $stored, false );
		}

		/* ----------------------------------------------------------------- */
		/* Files                                                             */
		/* ----------------------------------------------------------------- */

		/** The log directory (created + protected on demand). */
		public static function log_dir() {
			$uploads = wp_upload_dir();
			$base    = isset( $uploads['basedir'] ) ? $uploads['basedir'] : WP_CONTENT_DIR . '/uploads';
			return rtrim( $base, '/\\' ) . '/systema-logs';
		}

		/**
		 * Absolute path to a source's current log file. The salted hash suffix
		 * makes the filename unguessable from the web (defence in depth beside
		 * the directory's .htaccess deny).
		 *
		 * @param string $source Source slug.
		 * @return string
		 */
		public static function log_file( $source ) {
			$source = self::clean_source( $source );
			$hash   = substr( hash_hmac( 'sha256', $source, wp_salt( 'auth' ) ), 0, 20 );
			return self::log_dir() . '/' . $source . '-' . $hash . '.log';
		}

		/** Create and protect the log directory. Idempotent. */
		private static function ensure_dir() {
			$dir = self::log_dir();
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			if ( ! is_dir( $dir ) ) {
				return false;
			}
			// Block directory listing / direct download.
			$htaccess = $dir . '/.htaccess';
			if ( ! file_exists( $htaccess ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time guard file write into our own uploads subdir
				@file_put_contents( $htaccess, "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			}
			$index = $dir . '/index.html';
			if ( ! file_exists( $index ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- one-time guard file write into our own uploads subdir
				@file_put_contents( $index, '' );
			}
			return true;
		}

		/**
		 * Append a line to a source's log file, rotating first if oversized,
		 * and remember the source in the index. Falls back to error_log() when
		 * the file cannot be written.
		 *
		 * @param string $source Source slug.
		 * @param string $line   The fully formatted line (with trailing newline).
		 * @return bool
		 */
		private static function append( $source, $line ) {
			if ( ! self::ensure_dir() ) {
				error_log( '[' . $source . '] ' . trim( $line ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- fallback: log dir unavailable.
				return false;
			}
			$file = self::log_file( $source );

			// Size-based rotation: keep one previous generation.
			if ( file_exists( $file ) && filesize( $file ) >= self::MAX_BYTES ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- local rotate within our own uploads subdir
				@rename( $file, $file . '.1' );
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- appending to our own log file; WP_Filesystem would prompt for FTP creds on some hosts
			$ok = @file_put_contents( $file, $line, FILE_APPEND | LOCK_EX );
			if ( false === $ok ) {
				error_log( '[' . $source . '] ' . trim( $line ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- fallback: file write failed.
				return false;
			}

			self::remember_source( $source );
			return true;
		}

		/** Record a source in the viewer index (so the Logging page can list it). */
		private static function remember_source( $source ) {
			$index = get_option( self::INDEX_OPTION, array() );
			if ( ! is_array( $index ) ) {
				$index = array();
			}
			if ( ! isset( $index[ $source ] ) ) {
				$index[ $source ] = basename( self::log_file( $source ) );
				update_option( self::INDEX_OPTION, $index, false );
			}
		}

		/**
		 * Known sources for the viewer: those that have logged, merged with
		 * every registered Systema plugin slug.
		 *
		 * @return string[] Sorted unique source slugs.
		 */
		public static function known_sources() {
			$index   = get_option( self::INDEX_OPTION, array() );
			$sources = is_array( $index ) ? array_keys( $index ) : array();

			global $systema_core_registrations;
			if ( is_array( $systema_core_registrations ) ) {
				foreach ( $systema_core_registrations as $reg ) {
					if ( ! empty( $reg['text_domain'] ) ) {
						$sources[] = (string) $reg['text_domain'];
					} elseif ( ! empty( $reg['slug'] ) ) {
						$sources[] = (string) $reg['slug'];
					}
				}
			}
			$sources = array_map( array( __CLASS__, 'clean_source' ), $sources );
			$sources = array_values( array_unique( array_filter( $sources ) ) );
			sort( $sources );
			return $sources;
		}

		/**
		 * Read the tail of a source's log, newest line first.
		 *
		 * @param string $source Source slug.
		 * @param int    $lines  Max lines to return.
		 * @return string[] Lines, newest first.
		 */
		public static function tail( $source, $lines = 500 ) {
			$file = self::log_file( $source );
			if ( ! file_exists( $file ) ) {
				return array();
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading our own local log file
			$content = (string) @file_get_contents( $file );
			if ( '' === $content ) {
				return array();
			}
			$all = preg_split( '/\R/', rtrim( $content, "\r\n" ) );
			if ( ! is_array( $all ) ) {
				return array();
			}
			$all = array_slice( $all, -1 * max( 1, (int) $lines ) );
			return array_reverse( $all );
		}

		/** Delete a source's log files (current + rotated). */
		public static function clear( $source ) {
			$file = self::log_file( $source );
			foreach ( array( $file, $file . '.1' ) as $f ) {
				if ( file_exists( $f ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- removing our own log file on explicit admin action
					@unlink( $f );
				}
			}
		}

		/* ----------------------------------------------------------------- */
		/* Helpers                                                           */
		/* ----------------------------------------------------------------- */

		/** Normalise a source into a safe filename component. */
		public static function clean_source( $source ) {
			$source = strtolower( (string) $source );
			$source = preg_replace( '/[^a-z0-9_-]+/', '-', $source );
			$source = preg_replace( '/-+/', '-', (string) $source );
			return trim( (string) $source, '-' );
		}

		/** Clamp a level to the known PSR-3 set (unknown -> info). */
		private static function clean_level( $level ) {
			$level = strtolower( (string) $level );
			return isset( self::LEVELS[ $level ] ) ? $level : 'info';
		}

		/** First few frames of a throwable's trace, on one line. */
		private static function trim_trace( $e ) {
			$lines = explode( "\n", $e->getTraceAsString() );
			return implode( ' | ', array_slice( $lines, 0, 6 ) );
		}
	}
}

if ( ! function_exists( 'systema_core_log' ) ) {
	/**
	 * Ad-hoc logging without a subclass.
	 *
	 * @since 2.5.0
	 *
	 * @param string $source   Plugin slug / channel (e.g. 'systema-ffl').
	 * @param string $level    One of the 8 PSR-3 levels.
	 * @param string $message  The message.
	 * @param array  $context  Optional structured context.
	 * @param string $category Optional forward category (e.g. 'order').
	 * @return bool
	 */
	function systema_core_log( $source, $level = 'info', $message = '', $context = array(), $category = '' ) {
		return Systema_Core_Log::write( $source, $level, $message, $context, $category );
	}
}

/* ===================================================================== */
/* Admin: the "Logging" submenu under the shared Systema menu.           */
/* ===================================================================== */

if ( ! class_exists( 'Systema_Core_Log_Admin' ) ) {

	/**
	 * The Systema -> Logging viewer: pick a source, read its tail, toggle
	 * verbose, download or clear. Registered as a submenu of the shared
	 * 'systema' parent (added by the menu manager on admin_menu:999, so this
	 * runs at 1000, after the parent exists).
	 *
	 * @since 2.5.0
	 */
	final class Systema_Core_Log_Admin {

		const SLUG = 'systema-logging';
		const CAP  = 'manage_options';

		/** Wire the menu + admin-post handlers. */
		public static function init() {
			add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 1000 );
			add_action( 'admin_post_systema_core_log_action', array( __CLASS__, 'handle_action' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		}

		/** Enqueue the log-view CSS on the Logging page only. */
		public static function enqueue_admin_assets( $hook ) {
			if ( 'systema_page_systema-logging' !== $hook ) {
				return;
			}
			wp_enqueue_style( 'systema-core-log', systema_core_url( 'assets/css/log-view.css' ), array(), SYSTEMA_CORE_VERSION );
		}

		/** Add the Logging submenu, but only when the Systema parent exists. */
		public static function add_menu() {
			global $systema_core_registrations;
			if ( empty( $systema_core_registrations ) ) {
				return; // No Systema parent menu to hang under.
			}
			add_submenu_page(
				'systema',
				__( 'Logging', 'systema-order-address-rejection' ),
				__( 'Logging', 'systema-order-address-rejection' ),
				self::CAP,
				self::SLUG,
				array( __CLASS__, 'render' )
			);
		}

		/** Handle Clear / Download / verbose-toggle (admin-post, nonced + capped). */
		public static function handle_action() {
			if ( ! current_user_can( self::CAP ) ) {
				wp_die( esc_html__( 'You do not have permission to manage logs.', 'systema-order-address-rejection' ) );
			}
			check_admin_referer( 'systema_core_log_action' );

			$source = isset( $_POST['source'] ) ? Systema_Core_Log::clean_source( sanitize_text_field( wp_unslash( $_POST['source'] ) ) ) : '';
			$do     = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';

			if ( '' === $source ) {
				self::redirect( '' );
			}

			if ( 'download' === $do ) {
				self::download( $source ); // exits.
			}

			if ( 'clear' === $do ) {
				Systema_Core_Log::clear( $source );
			} elseif ( 'set_threshold' === $do ) {
				$level = isset( $_POST['level'] ) ? sanitize_key( wp_unslash( $_POST['level'] ) ) : '';
				Systema_Core_Log::set_threshold( $source, $level );
			}

			self::redirect( $source );
		}

		/** Stream a source's current log file as a download. */
		private static function download( $source ) {
			$file = Systema_Core_Log::log_file( $source );
			if ( ! file_exists( $file ) ) {
				self::redirect( $source );
			}
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $source . '.log"' );
			header( 'Content-Length: ' . filesize( $file ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streaming our own log file to the admin
			readfile( $file );
			exit;
		}

		/** Redirect back to the viewer for a source. */
		private static function redirect( $source ) {
			$args = array( 'page' => self::SLUG );
			if ( '' !== $source ) {
				$args['source'] = $source;
			}
			wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
			exit;
		}

		/** Render the viewer page. */
		public static function render() {
			if ( ! current_user_can( self::CAP ) ) {
				wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'systema-order-address-rejection' ) );
			}
			$sources = Systema_Core_Log::known_sources();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only source selection for display
			$current = isset( $_GET['source'] ) ? Systema_Core_Log::clean_source( sanitize_text_field( wp_unslash( $_GET['source'] ) ) ) : '';
			if ( '' === $current && ! empty( $sources ) ) {
				$current = $sources[0];
			}
			$lines     = ( '' !== $current ) ? Systema_Core_Log::tail( $current, 500 ) : array();
			$threshold = ( '' !== $current ) ? Systema_Core_Log::get_threshold( $current ) : Systema_Core_Log::DEFAULT_THRESHOLD;
			$action    = admin_url( 'admin-post.php' );
			?>
			<div class="wrap systema-logging">
				<h1><?php esc_html_e( 'Systema Logging', 'systema-order-address-rejection' ); ?></h1>
				<p class="description">
					<?php esc_html_e( 'Logs recorded by Systema plugins, using the standard PSR-3 levels. Each source has a minimum level: a message is recorded only when its level is at least as severe as that threshold. Lower the level to capture more detail; raise it to keep the log quiet.', 'systema-order-address-rejection' ); ?>
				</p>

				<?php if ( empty( $sources ) ) : ?>
					<div class="notice notice-info inline"><p><?php esc_html_e( 'No logs yet. Entries appear here once a Systema plugin records one.', 'systema-order-address-rejection' ); ?></p></div>
				<?php else : ?>
					<h2 class="nav-tab-wrapper">
						<?php foreach ( $sources as $src ) : ?>
							<a class="nav-tab <?php echo ( $src === $current ) ? 'nav-tab-active' : ''; ?>"
								href="<?php echo esc_url( add_query_arg( array( 'page' => self::SLUG, 'source' => $src ), admin_url( 'admin.php' ) ) ); ?>">
								<?php echo esc_html( $src ); ?>
							</a>
						<?php endforeach; ?>
					</h2>

					<div class="systema-log-toolbar">
						<form method="post" action="<?php echo esc_url( $action ); ?>" style="display:inline-flex;align-items:center;gap:6px">
							<?php wp_nonce_field( 'systema_core_log_action' ); ?>
							<input type="hidden" name="action" value="systema_core_log_action" />
							<input type="hidden" name="source" value="<?php echo esc_attr( $current ); ?>" />
							<input type="hidden" name="do" value="set_threshold" />
							<label for="systema-log-level"><?php esc_html_e( 'Minimum level', 'systema-order-address-rejection' ); ?></label>
							<select name="level" id="systema-log-level">
								<?php foreach ( Systema_Core_Log::LEVELS as $lkey => $lsev ) : ?>
									<option value="<?php echo esc_attr( $lkey ); ?>" <?php selected( $lkey, $threshold ); ?>>
										<?php echo esc_html( ucfirst( $lkey ) . ' (' . $lsev . ')' ); ?>
									</option>
								<?php endforeach; ?>
							</select>
							<button type="submit" class="button"><?php esc_html_e( 'Apply', 'systema-order-address-rejection' ); ?></button>
						</form>

						<form method="post" action="<?php echo esc_url( $action ); ?>" style="display:inline">
							<?php wp_nonce_field( 'systema_core_log_action' ); ?>
							<input type="hidden" name="action" value="systema_core_log_action" />
							<input type="hidden" name="source" value="<?php echo esc_attr( $current ); ?>" />
							<input type="hidden" name="do" value="download" />
							<button type="submit" class="button"><?php esc_html_e( 'Download', 'systema-order-address-rejection' ); ?></button>
						</form>

						<form method="post" action="<?php echo esc_url( $action ); ?>" style="display:inline"
							onsubmit="return confirm(<?php echo esc_js( wp_json_encode( __( 'Clear this log? This cannot be undone.', 'systema-order-address-rejection' ) ) ); ?>);">
							<?php wp_nonce_field( 'systema_core_log_action' ); ?>
							<input type="hidden" name="action" value="systema_core_log_action" />
							<input type="hidden" name="source" value="<?php echo esc_attr( $current ); ?>" />
							<input type="hidden" name="do" value="clear" />
							<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Clear log', 'systema-order-address-rejection' ); ?></button>
						</form>
					</div>

					<?php if ( empty( $lines ) ) : ?>
						<p><em><?php esc_html_e( 'This log is empty.', 'systema-order-address-rejection' ); ?></em></p>
					<?php else : ?>
						<div class="systema-log-view"><?php
							foreach ( $lines as $line ) {
								$level = 'info';
								if ( preg_match( '/^\S+\s+(EMERGENCY|ALERT|CRITICAL|ERROR|WARNING|NOTICE|INFO|DEBUG)\b/', $line, $m ) ) {
									$level = strtolower( $m[1] );
								}
								echo '<div class="sl-row sl-' . esc_attr( $level ) . '">' . esc_html( $line ) . '</div>';
							}
						?></div>
					<?php endif; ?>
				<?php endif; ?>
			</div>

			<?php
		}
	}

	Systema_Core_Log_Admin::init();
}
