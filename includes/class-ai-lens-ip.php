<?php
/**
 * Fake-bot detection using the IP lists AI companies publish.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Anyone can put "GPTBot" in their User-Agent. OpenAI, Anthropic and
 * Perplexity publish the IP addresses their real crawlers use, so a
 * request that claims to be one of their bots but comes from elsewhere is
 * an impostor.
 *
 * The lists are downloaded once a day in the background and stored in one
 * option. Checking a visit is a fast in-memory comparison: no network
 * request happens while a page loads, and the visitor's IP address is
 * never stored.
 */
class AI_Lens_IP {

	const OPTION = 'ai_lens_ip_ranges';

	const VERIFIED = 'verified';
	const FAKE     = 'fake';
	const UNKNOWN  = 'unknown';

	/**
	 * Per-request cache of verdicts.
	 *
	 * @var array<string, string>
	 */
	private static $verdicts = array();

	/**
	 * Per-request cache of the stored lists.
	 *
	 * @var array|null
	 */
	private static $lists = null;

	/**
	 * The visitor's IP address, read the way the admin chose.
	 *
	 * @return string Empty if no valid address was found.
	 */
	public static function client_ip() {
		$settings = AI_Lens_Settings::get();
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated with FILTER_VALIDATE_IP below.
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
		$ip     = $remote;

		if ( 'cloudflare' === $settings['ip_source'] && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip = (string) wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] );
		} elseif ( 'forwarded' === $settings['ip_source'] && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			// The last address is the one your own proxy added. Earlier entries
			// come from the visitor and can be made up.
			$parts = explode( ',', (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
			$ip    = trim( (string) end( $parts ) );
		}
		// phpcs:enable

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * Checks whether a request claiming to be $bot really comes from it.
	 *
	 * @param string      $bot Bot token.
	 * @param string|null $ip  IP address (defaults to the current visitor).
	 * @return string verified, fake or unknown (no list to check against).
	 */
	public static function verify( $bot, $ip = null ) {
		$ip  = null === $ip ? self::client_ip() : $ip;
		$key = $bot . '|' . $ip;
		if ( isset( self::$verdicts[ $key ] ) ) {
			return self::$verdicts[ $key ];
		}

		$verdict = self::UNKNOWN;
		$bots    = AI_Lens_Bots::all();
		$url     = isset( $bots[ $bot ]['ip_list'] ) ? $bots[ $bot ]['ip_list'] : '';
		$lists   = self::lists();

		if ( '' !== $ip && '' !== $url && ! empty( $lists[ $url ]['prefixes'] ) ) {
			$verdict = self::FAKE;
			foreach ( $lists[ $url ]['prefixes'] as $prefix ) {
				if ( self::in_range( $ip, $prefix ) ) {
					$verdict = self::VERIFIED;
					break;
				}
			}
		}

		self::$verdicts[ $key ] = $verdict;
		return $verdict;
	}

	/**
	 * Stored lists, keyed by URL.
	 *
	 * @return array
	 */
	public static function lists() {
		if ( null === self::$lists ) {
			$stored      = get_option( self::OPTION, array() );
			self::$lists = ( is_array( $stored ) && isset( $stored['lists'] ) && is_array( $stored['lists'] ) ) ? $stored['lists'] : array();
		}
		return self::$lists;
	}

	/**
	 * Unique list URLs from the bot registry.
	 *
	 * @return string[]
	 */
	public static function list_urls() {
		$urls = array();
		foreach ( AI_Lens_Bots::all() as $bot ) {
			if ( ! empty( $bot['ip_list'] ) ) {
				$urls[] = $bot['ip_list'];
			}
		}
		return array_values( array_unique( $urls ) );
	}

	/**
	 * Downloads every published list. A list that fails to download keeps
	 * its previous copy, so a temporary outage never causes false alarms.
	 *
	 * @return array<string, bool> URL => success.
	 */
	public static function refresh() {
		$stored = get_option( self::OPTION, array() );
		$lists  = ( is_array( $stored ) && isset( $stored['lists'] ) && is_array( $stored['lists'] ) ) ? $stored['lists'] : array();
		$result = array();

		foreach ( self::list_urls() as $url ) {
			$response = wp_remote_get(
				$url,
				array(
					'timeout'    => 15,
					'user-agent' => 'AI-Lens/' . AI_LENS_VERSION . ' (WordPress plugin; +https://github.com/adim-att/ai-lens-wordpress)',
				)
			);
			$prefixes = array();
			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$json = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( is_array( $json ) ) {
					self::collect_prefixes( $json, $prefixes );
				}
			}
			$prefixes = array_values( array_unique( $prefixes ) );

			if ( $prefixes ) {
				$lists[ $url ] = array(
					'prefixes' => $prefixes,
					'fetched'  => time(),
				);
				$result[ $url ] = true;
			} else {
				$result[ $url ] = false;
				if ( isset( $lists[ $url ] ) ) {
					$lists[ $url ]['failed'] = time();
				}
			}
		}

		update_option(
			self::OPTION,
			array(
				'updated' => time(),
				'lists'   => $lists,
			),
			false
		);
		self::$lists = $lists;
		return $result;
	}

	/**
	 * Collects IP prefixes from a list in any of the common formats:
	 * {"prefixes":[{"ipv4Prefix":"1.2.3.0/24"}]} or plain strings.
	 *
	 * @param array    $json     Decoded JSON.
	 * @param string[] $prefixes Collected prefixes (by reference).
	 * @param int      $depth    Recursion depth.
	 */
	private static function collect_prefixes( $json, &$prefixes, $depth = 0 ) {
		if ( $depth > 6 ) {
			return;
		}
		foreach ( $json as $value ) {
			if ( is_array( $value ) ) {
				self::collect_prefixes( $value, $prefixes, $depth + 1 );
			} elseif ( is_string( $value ) && self::is_prefix( $value ) ) {
				$prefixes[] = trim( $value );
			}
			if ( count( $prefixes ) > 20000 ) {
				return;
			}
		}
	}

	/**
	 * Whether a string is an IP address or CIDR prefix.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function is_prefix( $value ) {
		$parts = explode( '/', trim( $value ) );
		if ( count( $parts ) > 2 || ! filter_var( $parts[0], FILTER_VALIDATE_IP ) ) {
			return false;
		}
		return 1 === count( $parts ) || ctype_digit( $parts[1] );
	}

	/**
	 * Whether an IP address is inside a prefix such as 20.42.10.0/24.
	 *
	 * @param string $ip     IP address.
	 * @param string $prefix Prefix or single address.
	 * @return bool
	 */
	public static function in_range( $ip, $prefix ) {
		$parts  = explode( '/', $prefix, 2 );
		$ip_bin = inet_pton( $ip );
		$net    = inet_pton( $parts[0] );

		if ( false === $ip_bin || false === $net || strlen( $ip_bin ) !== strlen( $net ) ) {
			return false;
		}

		$max  = strlen( $net ) * 8;
		$bits = isset( $parts[1] ) ? (int) $parts[1] : $max;
		$bits = max( 0, min( $max, $bits ) );

		$whole = intdiv( $bits, 8 );
		if ( substr( $ip_bin, 0, $whole ) !== substr( $net, 0, $whole ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $ip_bin[ $whole ] ) & $mask ) === ( ord( $net[ $whole ] ) & $mask );
	}
}
