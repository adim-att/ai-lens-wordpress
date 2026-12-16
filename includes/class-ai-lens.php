<?php
/**
 * Core: start-up, safety layer, scheduled tasks, upgrades.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires the plugin together and keeps it isolated from the rest of the site.
 *
 * Safety rules every part of AI Lens follows:
 * - Every callback that runs on the public site goes through safely(): if
 *   AI Lens throws an error, the error is recorded and the page carries on
 *   as if AI Lens were not there.
 * - Safe mode (a wp-config.php constant or a button on the Tools page)
 *   switches off every public-side feature at once.
 * - AI Lens only writes to its own table and its own options, all named
 *   ai_lens_*, so they can be reset or removed without touching anything else.
 */
class AI_Lens {

	/** Database schema version. Bump when the table changes. */
	const DB_VERSION = '1';

	/** Options AI Lens owns (removed on uninstall / reset). */
	const OPTIONS = array(
		'ai_lens_settings',
		'ai_lens_api_key',
		'ai_lens_db_version',
		'ai_lens_ip_ranges',
		'ai_lens_site_scan',
		'ai_lens_last_error',
		'ai_lens_robots_hash',
	);

	/** Scheduled task hooks AI Lens owns. */
	const CRON_HOOKS = array( 'ai_lens_daily', 'ai_lens_weekly', 'ai_lens_site_scan_batch' );

	/**
	 * Starts the plugin.
	 */
	public static function init() {
		// Scheduled tasks run in the background; they never affect visitors.
		add_action( 'ai_lens_daily', array( __CLASS__, 'run_daily' ) );
		add_action( 'ai_lens_weekly', array( __CLASS__, 'run_weekly' ) );
		add_action( 'ai_lens_site_scan_batch', array( __CLASS__, 'run_site_scan_batch' ) );

		if ( self::is_safe_mode() ) {
			return; // Public-side features stay off. Admin pages still work.
		}

		AI_Lens_Protection::init();
		AI_Lens_Tracker::init();
		AI_Lens_Quick_Fixes::init();
		AI_Lens_Label::init();
	}

	/**
	 * Whether public-side features are switched off.
	 *
	 * Add `define( 'AI_LENS_SAFE_MODE', true );` to wp-config.php to switch
	 * them off without logging in.
	 *
	 * @return bool
	 */
	public static function is_safe_mode() {
		if ( defined( 'AI_LENS_SAFE_MODE' ) && AI_LENS_SAFE_MODE ) {
			return true;
		}
		$settings = AI_Lens_Settings::get();
		return ! empty( $settings['paused'] );
	}

	/**
	 * Secret value AI Lens's scanner sends with its own requests, so they are
	 * not counted as bot visits. Derived from the site's secret salts, so
	 * outsiders cannot copy it.
	 *
	 * @return string
	 */
	public static function scan_token() {
		return substr( wp_hash( 'ai_lens_scan_request' ), 0, 24 );
	}

	/**
	 * Whether the current request is one of AI Lens's own scans.
	 *
	 * @return bool
	 */
	public static function is_own_scan() {
		$sent = isset( $_SERVER['HTTP_X_AI_LENS_SCAN'] ) ? (string) wp_unslash( $_SERVER['HTTP_X_AI_LENS_SCAN'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return '' !== $sent && hash_equals( self::scan_token(), $sent );
	}

	/**
	 * Runs a callback and swallows any error, so AI Lens can never break a page.
	 *
	 * @param callable $callback Code to run.
	 * @param mixed    $fallback Returned if the callback fails.
	 * @return mixed
	 */
	public static function safely( $callback, $fallback = null ) {
		try {
			return call_user_func( $callback );
		} catch ( Throwable $e ) {
			self::record_error( $e );
			return $fallback;
		}
	}

	/**
	 * Stores the most recent error for the Tools page.
	 *
	 * @param Throwable $e Error.
	 */
	public static function record_error( $e ) {
		try {
			update_option(
				'ai_lens_last_error',
				array(
					'time'    => time(),
					'message' => substr( $e->getMessage(), 0, 500 ),
					'where'   => basename( $e->getFile() ) . ':' . $e->getLine(),
				),
				false
			);
		} catch ( Throwable $ignored ) {
			// Nothing else to do; never let error logging cause an error.
			unset( $ignored );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Install, upgrade, uninstall                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * Plugin activation.
	 */
	public static function activate() {
		self::install();
	}

	/**
	 * Creates or updates everything AI Lens needs. Safe to run repeatedly.
	 */
	public static function install() {
		add_option( 'ai_lens_settings', AI_Lens_Settings::defaults() );
		add_option( 'ai_lens_api_key', '', '', false );
		AI_Lens_DB::create_table();
		update_option( 'ai_lens_db_version', self::DB_VERSION, false );
		self::schedule();
	}

	/**
	 * Runs install() after the plugin is updated by uploading a new zip
	 * (WordPress does not fire the activation hook in that case).
	 * Called from admin_init only.
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'ai_lens_db_version' ) !== self::DB_VERSION || ! AI_Lens_DB::table_exists() ) {
			self::install();
		} else {
			self::schedule();
		}
	}

	/**
	 * Makes sure the recurring tasks are scheduled.
	 */
	public static function schedule() {
		if ( ! wp_next_scheduled( 'ai_lens_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ai_lens_daily' );
		}
		if ( ! wp_next_scheduled( 'ai_lens_weekly' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'weekly', 'ai_lens_weekly' );
		}
	}

	/**
	 * Plugin deactivation: stops scheduled tasks, keeps data.
	 */
	public static function deactivate() {
		foreach ( self::CRON_HOOKS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/* ------------------------------------------------------------------ */
	/* Scheduled tasks                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Daily: delete old statistics and refresh the AI companies' IP lists.
	 */
	public static function run_daily() {
		self::safely(
			function () {
				$settings = AI_Lens_Settings::get();
				AI_Lens_DB::prune( (int) $settings['retention_days'] );
				if ( ! empty( $settings['verify_ips'] ) ) {
					AI_Lens_IP::refresh();
				}
			}
		);
	}

	/**
	 * Weekly: send the summary email if it is switched on.
	 */
	public static function run_weekly() {
		self::safely(
			function () {
				$settings = AI_Lens_Settings::get();
				if ( ! empty( $settings['weekly_email'] ) ) {
					AI_Lens_Report::send();
				}
			}
		);
	}

	/**
	 * Background step of a whole-site scan.
	 */
	public static function run_site_scan_batch() {
		self::safely(
			function () {
				AI_Lens_Site_Scan::process_batch( 3 );
			}
		);
	}
}
