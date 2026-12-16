<?php
/**
 * Weekly email summary.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * A plain-text email once a week: AI bot visits, impostors, visitors sent
 * by AI, new unknown bots, robots.txt changes and weak pages from the last
 * site scan. Off by default.
 */
class AI_Lens_Report {

	/**
	 * Builds the email text.
	 *
	 * @return string
	 */
	public static function build() {
		$since = AI_Lens_DB::since( 7 );
		$lines = array();
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: %s: site name */
		$lines[] = sprintf( __( 'AI Lens weekly summary for %s', 'ai-lens' ), $site );
		$lines[] = home_url( '/' );
		$lines[] = '';

		$bots = AI_Lens_DB::by_name( 'bot', $since );
		/* translators: %s: number */
		$lines[] = sprintf( __( 'AI bot visits: %s', 'ai-lens' ), number_format_i18n( array_sum( $bots ) ) );
		foreach ( array_slice( $bots, 0, 10, true ) as $name => $hits ) {
			$lines[] = '  - ' . $name . ': ' . number_format_i18n( $hits );
		}

		$blocked = AI_Lens_DB::total( 'blocked', $since );
		/* translators: %s: number */
		$lines[] = sprintf( __( 'Requests blocked by AI Lens: %s', 'ai-lens' ), number_format_i18n( $blocked ) );

		$fakes = AI_Lens_DB::by_name( 'fake', $since );
		/* translators: %s: number */
		$lines[] = sprintf( __( 'Fake AI bots (not from the company\'s addresses): %s', 'ai-lens' ), number_format_i18n( array_sum( $fakes ) ) );
		foreach ( array_slice( $fakes, 0, 5, true ) as $name => $hits ) {
			/* translators: 1: bot name, 2: number */
			$lines[] = '  - ' . sprintf( __( 'pretending to be %1$s: %2$s', 'ai-lens' ), $name, number_format_i18n( $hits ) );
		}

		$refs = AI_Lens_DB::by_name( 'ref', $since );
		$lines[] = '';
		/* translators: %s: number */
		$lines[] = sprintf( __( 'Visitors sent by AI assistants: %s', 'ai-lens' ), number_format_i18n( array_sum( $refs ) ) );
		foreach ( $refs as $name => $hits ) {
			$lines[] = '  - ' . $name . ': ' . number_format_i18n( $hits );
		}

		$first = AI_Lens_DB::first_seen( 'other' );
		$new   = array();
		foreach ( $first as $name => $day ) {
			if ( $day >= $since ) {
				$new[] = $name;
			}
		}
		if ( $new ) {
			$lines[] = '';
			$lines[] = __( 'New bots seen for the first time:', 'ai-lens' ) . ' ' . implode( ', ', array_slice( $new, 0, 15 ) );
		}

		$change = self::robots_change();
		if ( '' !== $change ) {
			$lines[] = '';
			$lines[] = $change;
		}

		$scan = AI_Lens_Site_Scan::state();
		if ( $scan['results'] ) {
			$weak = 0;
			foreach ( $scan['results'] as $result ) {
				if ( null !== $result['score'] && $result['score'] < 50 ) {
					++$weak;
				}
			}
			$lines[] = '';
			/* translators: 1: number of pages, 2: total pages scanned */
			$lines[] = sprintf( __( 'Last site scan: %1$d of %2$d pages scored below 50.', 'ai-lens' ), $weak, count( $scan['results'] ) );
		}

		$lines[] = '';
		$lines[] = __( 'Details:', 'ai-lens' ) . ' ' . admin_url( 'admin.php?page=ai-lens-activity' );
		$lines[] = __( 'Turn this email off on the AI Lens Settings page.', 'ai-lens' );

		return implode( "\n", $lines );
	}

	/**
	 * Notes whether robots.txt changed since last week.
	 *
	 * @return string Message, or '' if unchanged / unknown.
	 */
	private static function robots_change() {
		$response = wp_remote_get(
			AI_Lens_Protection::root_robots_url(),
			array(
				'timeout'   => 10,
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
				'headers'   => array( 'X-AI-Lens-Scan' => AI_Lens::scan_token() ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}
		$hash     = md5( wp_remote_retrieve_body( $response ) );
		$previous = get_option( 'ai_lens_robots_hash', '' );
		update_option( 'ai_lens_robots_hash', $hash, false );

		if ( '' !== $previous && $previous !== $hash ) {
			return __( 'Your robots.txt changed this week. If you did not change it, another plugin may have. Check it on the Bot Access page.', 'ai-lens' );
		}
		return '';
	}

	/**
	 * Recipient address.
	 *
	 * @return string
	 */
	public static function recipient() {
		$settings = AI_Lens_Settings::get();
		return '' !== $settings['email_to'] ? $settings['email_to'] : (string) get_option( 'admin_email' );
	}

	/**
	 * Sends the summary.
	 *
	 * @return bool Whether WordPress accepted the email for sending.
	 */
	public static function send() {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] AI Lens weekly summary', 'ai-lens' ), $site );
		return wp_mail( self::recipient(), $subject, self::build() );
	}
}
