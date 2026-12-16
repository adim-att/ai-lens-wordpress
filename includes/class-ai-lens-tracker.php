<?php
/**
 * Counts AI bot visits and visitors sent by AI assistants.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Privacy by design: AI Lens stores daily counters only (see AI_Lens_DB).
 * No IP address, cookie, user agent or visitor identifier is ever saved.
 *
 * Performance: ordinary visitors cost nothing beyond a string comparison.
 * One small database write happens only for AI bots, other bots and
 * visitors arriving from an AI assistant, and it happens at the very end
 * of the request, after the page has been sent.
 *
 * Limitation: if a page cache serves a page without starting WordPress,
 * that visit cannot be counted.
 */
class AI_Lens_Tracker {

	/**
	 * What to record at shutdown: array( kind, name, record_path ).
	 *
	 * @var array|null
	 */
	private static $pending = null;

	/**
	 * Hooks up.
	 */
	public static function init() {
		add_action( 'init', fn() => AI_Lens::safely( array( __CLASS__, 'on_init' ) ), 0 );
		add_action( 'template_redirect', fn() => AI_Lens::safely( array( __CLASS__, 'on_template_redirect' ) ), 99 );
		add_action( 'shutdown', fn() => AI_Lens::safely( array( __CLASS__, 'on_shutdown' ) ), 0 );
	}

	/**
	 * Whether this request should be ignored entirely.
	 *
	 * @return bool
	 */
	private static function ignored_request() {
		if ( is_admin() || wp_doing_cron() || wp_doing_ajax() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return true;
		}
		// AI Lens's own scans must not inflate the statistics.
		return AI_Lens::is_own_scan();
	}

	/**
	 * Recognises bots as early as possible.
	 */
	public static function on_init() {
		if ( self::ignored_request() ) {
			return;
		}
		$settings = AI_Lens_Settings::get();
		$bot      = AI_Lens_Bots::detect();

		if ( $bot ) {
			if ( ! empty( $settings['track_bots'] ) ) {
				self::$pending = array( 'bot', $bot, true );
			}
			return;
		}

		if ( ! empty( $settings['track_other'] ) ) {
			$ua    = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$other = AI_Lens_Bots::other_bot_name( $ua );
			if ( $other ) {
				self::$pending = array( 'other', sanitize_text_field( $other ), false );
			}
		}
	}

	/**
	 * Recognises visitors arriving from an AI assistant (front-end pages only).
	 */
	public static function on_template_redirect() {
		if ( null !== self::$pending || self::ignored_request() ) {
			return;
		}
		$settings = AI_Lens_Settings::get();
		if ( empty( $settings['track_referrals'] ) || is_feed() || is_robots() ) {
			return;
		}
		// Don't count the site's own editors.
		if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return;
		}
		$source = self::referral_source();
		if ( $source ) {
			self::$pending = array( 'ref', $source, true );
		}
	}

	/**
	 * Works out which AI assistant (if any) sent the visitor.
	 *
	 * @return string|false Source name.
	 */
	public static function referral_source() {
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Recommended -- only compared to fixed strings.
		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : '';
		$utm     = isset( $_GET['utm_source'] ) ? strtolower( (string) wp_unslash( $_GET['utm_source'] ) ) : '';
		// phpcs:enable
		$host = strtolower( (string) wp_parse_url( $referer, PHP_URL_HOST ) );

		foreach ( AI_Lens_Bots::referral_sources() as $name => $domains ) {
			foreach ( $domains as $domain ) {
				if ( '' !== $host && ( $host === $domain || '.' . $domain === substr( $host, -strlen( '.' . $domain ) ) ) ) {
					return $name;
				}
				if ( '' !== $utm && ( $utm === $domain || false !== strpos( $utm, strtolower( $name ) ) ) ) {
					return $name;
				}
			}
		}
		return false;
	}

	/**
	 * Writes the counter after the page has been sent.
	 */
	public static function on_shutdown() {
		if ( null === self::$pending ) {
			return;
		}
		list( $kind, $name, $with_path ) = self::$pending;
		self::$pending                   = null;

		if ( 'bot' === $kind ) {
			if ( 'blocked' === AI_Lens_Protection::$denied ) {
				$kind = 'blocked';
			} else {
				$settings = AI_Lens_Settings::get();
				if ( 'fake' === AI_Lens_Protection::$denied || ( ! empty( $settings['verify_ips'] ) && AI_Lens_IP::FAKE === AI_Lens_IP::verify( $name ) ) ) {
					$kind = 'fake';
				}
			}
		}

		// A refused request has no page, so no path is stored (made-up URLs
		// sent by a blocked bot can never create rows).
		if ( '' !== AI_Lens_Protection::$denied ) {
			$with_path = false;
		}
		AI_Lens_DB::hit( $kind, $name, $with_path ? self::current_path() : '' );
	}

	/**
	 * The requested page path, without query string. Requests for pages
	 * that do not exist are grouped, so random URLs cannot flood the table.
	 *
	 * @return string
	 */
	private static function current_path() {
		if ( function_exists( 'is_404' ) && isset( $GLOBALS['wp_query'] ) && is_404() ) {
			return '(not found)';
		}
		// Redirects and errors are grouped too: only pages that really loaded
		// get their own row.
		$status = (int) http_response_code();
		if ( $status && 200 !== $status ) {
			return '(redirect or error)';
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$path = '' === $path ? '/' : $path;
		return substr( sanitize_text_field( rawurldecode( $path ) ), 0, 255 );
	}
}
