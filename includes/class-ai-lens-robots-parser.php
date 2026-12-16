<?php
/**
 * A small robots.txt parser (RFC 9309).
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Answers "may this bot fetch this path?" for a robots.txt file.
 */
class AI_Lens_Robots_Parser {

	/**
	 * Parsed groups: each has 'agents' (lowercase tokens) and 'rules'.
	 *
	 * @var array
	 */
	private $groups = array();

	/**
	 * Constructor.
	 *
	 * @param string $text robots.txt content.
	 */
	public function __construct( $text ) {
		$this->parse( (string) $text );
	}

	/**
	 * Splits the file into user-agent groups and their rules.
	 *
	 * @param string $text robots.txt content.
	 */
	private function parse( $text ) {
		$lines          = preg_split( '/\r\n|\r|\n/', $text );
		$current        = null;
		$last_was_agent = false;

		foreach ( $lines as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line ) {
				continue;
			}
			$colon = strpos( $line, ':' );
			if ( false === $colon ) {
				continue;
			}
			$key   = strtolower( trim( substr( $line, 0, $colon ) ) );
			$value = trim( substr( $line, $colon + 1 ) );

			if ( 'user-agent' === $key ) {
				if ( null === $current || ! $last_was_agent ) {
					$this->groups[] = array(
						'agents' => array(),
						'rules'  => array(),
					);
					$current        = count( $this->groups ) - 1;
				}
				$this->groups[ $current ]['agents'][] = strtolower( $value );
				$last_was_agent                       = true;
				continue;
			}

			$last_was_agent = false;

			if ( null === $current || ( 'allow' !== $key && 'disallow' !== $key ) ) {
				continue;
			}
			if ( '' === $value ) {
				continue; // "Disallow:" with no path allows everything.
			}
			$this->groups[ $current ]['rules'][] = array(
				'allow' => ( 'allow' === $key ),
				'path'  => $value,
			);
		}
	}

	/**
	 * The Allow/Disallow lines of the general "User-agent: *" group(s), as
	 * written, e.g. array( 'Disallow: /wp-admin/' ).
	 *
	 * @return string[]
	 */
	public function star_lines() {
		$lines = array();
		foreach ( $this->groups as $group ) {
			if ( in_array( '*', $group['agents'], true ) ) {
				foreach ( $group['rules'] as $rule ) {
					$lines[] = ( $rule['allow'] ? 'Allow: ' : 'Disallow: ' ) . $rule['path'];
				}
			}
		}
		return array_values( array_unique( $lines ) );
	}

	/**
	 * Checks whether a bot may fetch a path.
	 *
	 * @param string $token Bot token, e.g. GPTBot.
	 * @param string $path  URL path (with query string), e.g. /blog/post/.
	 * @return array {
	 *     @type bool        $allowed Whether the bot may fetch the path.
	 *     @type string|null $rule    The deciding rule, e.g. "Disallow: /".
	 *     @type string      $group   'specific', 'all' (User-agent: *) or 'none'.
	 * }
	 */
	public function check( $token, $path ) {
		$token    = strtolower( $token );
		$specific = array();
		$star     = array();
		$has_spec = false;
		$has_star = false;

		foreach ( $this->groups as $group ) {
			if ( in_array( $token, $group['agents'], true ) ) {
				$specific = array_merge( $specific, $group['rules'] );
				$has_spec = true;
			}
			if ( in_array( '*', $group['agents'], true ) ) {
				$star     = array_merge( $star, $group['rules'] );
				$has_star = true;
			}
		}

		if ( $has_spec ) {
			$rules = $specific;
			$group = 'specific';
		} elseif ( $has_star ) {
			$rules = $star;
			$group = 'all';
		} else {
			return array(
				'allowed' => true,
				'rule'    => null,
				'group'   => 'none',
			);
		}

		$best     = null;
		$best_len = -1;
		foreach ( $rules as $rule ) {
			if ( ! self::matches( $rule['path'], $path ) ) {
				continue;
			}
			$len = strlen( $rule['path'] );
			// Longest match wins; on a tie, Allow wins.
			if ( $len > $best_len || ( $len === $best_len && $rule['allow'] ) ) {
				$best     = $rule;
				$best_len = $len;
			}
		}

		return array(
			'allowed' => ( null === $best || $best['allow'] ),
			'rule'    => $best ? ( ( $best['allow'] ? 'Allow: ' : 'Disallow: ' ) . $best['path'] ) : null,
			'group'   => $group,
		);
	}

	/**
	 * Matches a robots.txt path pattern (supports * and $) against a path.
	 *
	 * @param string $pattern Rule path.
	 * @param string $path    Requested path.
	 * @return bool
	 */
	public static function matches( $pattern, $path ) {
		$anchored = ( '$' === substr( $pattern, -1 ) );
		if ( $anchored ) {
			$pattern = substr( $pattern, 0, -1 );
		}
		$regex = '#^' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . ( $anchored ? '$' : '' ) . '#';
		return 1 === preg_match( $regex, $path );
	}
}
