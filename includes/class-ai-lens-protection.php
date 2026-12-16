<?php
/**
 * Front-end protection: robots.txt rules, blocking and content hiding.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Everything AI Lens does on the public side of the site.
 *
 * Design rules, to keep the site safe:
 * - Nothing runs for logged-in admin screens, cron, AJAX or WP-CLI.
 * - Search engines (Googlebot, Bingbot...) are never matched.
 * - robots.txt itself is always reachable, so bots can read the rules.
 * - No output buffering or HTML rewriting: content is hidden through
 *   WordPress's own block and shortcode filters.
 */
class AI_Lens_Protection {

	/** Post meta key for "block AI bots from this page". */
	const META_BLOCK = '_ai_lens_block';

	/** CSS class that hides a block from AI bots. */
	const HIDE_CLASS = 'ailens-hide';

	/**
	 * Hooks everything up.
	 */
	public static function init() {
		// Every callback is wrapped: if AI Lens fails, the page is served as if
		// AI Lens were not installed.
		add_filter(
			'robots_txt',
			function ( $output, $public ) {
				return AI_Lens::safely( fn() => self::filter_robots_txt( $output, $public ), $output );
			},
			99,
			2
		);
		add_action( 'init', fn() => AI_Lens::safely( array( __CLASS__, 'maybe_block_request' ) ), 1 );
		add_action( 'template_redirect', fn() => AI_Lens::safely( array( __CLASS__, 'maybe_block_singular' ) ), 1 );
		add_filter(
			'wp_robots',
			function ( $robots ) {
				return AI_Lens::safely( fn() => self::filter_wp_robots( $robots ), $robots );
			}
		);
		add_filter(
			'render_block',
			function ( $content, $block ) {
				return AI_Lens::safely( fn() => self::filter_render_block( $content, $block ), $content );
			},
			10,
			2
		);
		add_shortcode(
			'ailens_hide',
			function ( $atts, $content = null ) {
				return AI_Lens::safely( fn() => self::shortcode_hide( $atts, $content ), do_shortcode( (string) $content ) );
			}
		);
	}

	/**
	 * Set when AI Lens refused the current request (read by the tracker).
	 *
	 * @var string
	 */
	public static $denied = '';

	/**
	 * True when the current request is one AI Lens should never touch.
	 *
	 * @return bool
	 */
	private static function is_excluded_request() {
		if ( is_admin() || wp_doing_cron() || wp_doing_ajax() ) {
			return true;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return true;
		}
		return self::is_robots_request();
	}

	/**
	 * True when the request is for robots.txt.
	 *
	 * @return bool
	 */
	private static function is_robots_request() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		return '/robots.txt' === substr( $path, -11 );
	}

	/**
	 * Hard-blocks bots set to "Block" with a 403, site-wide.
	 */
	public static function maybe_block_request() {
		if ( self::is_excluded_request() ) {
			return;
		}
		$bot = AI_Lens_Bots::detect();
		if ( ! $bot ) {
			return;
		}
		if ( AI_Lens_Settings::MODE_BLOCK === AI_Lens_Settings::bot_mode( $bot ) ) {
			self::deny( $bot, 'blocked' );
		}

		// Impostors: claims to be a bot with a published IP list, but is not
		// on it. Only when the admin switched this on.
		$settings = AI_Lens_Settings::get();
		if ( ! empty( $settings['verify_ips'] ) && ! empty( $settings['block_fakes'] ) && ! AI_Lens::is_own_scan() && AI_Lens_IP::FAKE === AI_Lens_IP::verify( $bot ) ) {
			self::deny( $bot, 'fake' );
		}
	}

	/**
	 * Blocks every AI bot from single pages marked "Block AI bots from this page".
	 */
	public static function maybe_block_singular() {
		if ( self::is_excluded_request() || ! is_singular() ) {
			return;
		}
		$bot = AI_Lens_Bots::detect();
		if ( $bot && self::is_post_blocked( get_queried_object_id() ) ) {
			self::deny( $bot, 'blocked' );
		}
	}

	/**
	 * Whether a post is marked as blocked from AI bots.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_post_blocked( $post_id ) {
		return $post_id && '1' === (string) get_post_meta( $post_id, self::META_BLOCK, true );
	}

	/**
	 * Sends a 403 and stops.
	 *
	 * @param string $bot    Bot token (always one of ours, never user input).
	 * @param string $reason 'blocked' or 'fake'.
	 */
	private static function deny( $bot, $reason ) {
		self::$denied = $reason;
		self::no_page_cache();
		if ( ! headers_sent() ) {
			status_header( 403 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
		}
		if ( 'fake' === $reason ) {
			echo "403 Forbidden.\n";
		} else {
			echo '403 Forbidden: this website does not allow ' . esc_html( $bot ) . " to access this content.\n";
		}
		exit;
	}

	/**
	 * Tells page-caching plugins not to store this response, so a version
	 * made for a bot is never served to people (and the other way round).
	 * WP Super Cache, W3 Total Cache, WP Rocket and others respect this.
	 */
	private static function no_page_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by caching plugins.
		}
	}

	/**
	 * Adds AI Lens's rules to the robots.txt WordPress generates.
	 *
	 * AI Lens never writes a robots.txt file. These rules only exist in the
	 * version WordPress builds on the fly, so they disappear the moment the
	 * plugin is deactivated. When the site has a physical robots.txt file,
	 * the web server sends that file instead and this filter never runs.
	 *
	 * @param string $output Existing robots.txt content (WordPress core and
	 *                       other plugins).
	 * @param string $public Value of the blog_public option ('1' or '0').
	 * @return string
	 */
	public static function filter_robots_txt( $output, $public ) {
		$rules = self::robots_rules( (bool) $public, (string) $output );
		if ( '' === $rules ) {
			return $output;
		}
		return rtrim( (string) $output ) . "\n\n" . $rules;
	}

	/**
	 * Builds the robots.txt lines for the current settings.
	 *
	 * @param bool   $public   Whether the site allows search engines.
	 * @param string $existing The robots.txt content AI Lens is added to.
	 * @return string Empty when there is nothing to add.
	 */
	public static function robots_rules( $public = true, $existing = '' ) {
		$blocked = array();
		$allowed = array();

		foreach ( AI_Lens_Bots::all() as $token => $bot ) {
			if ( AI_Lens_Settings::MODE_ALLOW === AI_Lens_Settings::bot_mode( $token ) ) {
				$allowed[] = $token;
			} else {
				$blocked[] = $token;
			}
		}

		$paths = self::blocked_paths();
		$lines = array();

		if ( $blocked ) {
			foreach ( $blocked as $token ) {
				$lines[] = 'User-agent: ' . $token;
			}
			$lines[] = 'Disallow: /';
			$lines[] = '';
		}

		// A bot with its own group ignores the general "User-agent: *" group,
		// so the general rules already in robots.txt (from WordPress, an SEO
		// plugin or the site owner) are copied into this group to keep
		// applying. Skipped when the site is hidden from search engines,
		// because a named group would then grant access.
		if ( $paths && $allowed && $public ) {
			$parser  = new AI_Lens_Robots_Parser( $existing );
			$general = $parser->star_lines();
			if ( ! $general ) {
				$general = array( 'Disallow: /wp-admin/', 'Allow: /wp-admin/admin-ajax.php' );
			}
			foreach ( $allowed as $token ) {
				$lines[] = 'User-agent: ' . $token;
			}
			foreach ( $general as $line ) {
				$lines[] = $line;
			}
			foreach ( $paths as $path ) {
				if ( ! in_array( 'Disallow: ' . $path, $general, true ) ) {
					$lines[] = 'Disallow: ' . $path;
				}
			}
			$lines[] = '';
		}

		if ( ! $lines ) {
			return '';
		}

		array_unshift( $lines, '# AI Lens: AI crawler rules' );
		$lines[] = '# End AI Lens';
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * The robots.txt crawlers actually read: always at the top of the
	 * domain, even when WordPress lives in a subfolder.
	 *
	 * @return string
	 */
	public static function root_robots_url() {
		$home = wp_parse_url( home_url() );
		$url  = ( isset( $home['scheme'] ) ? $home['scheme'] : 'https' ) . '://' . $home['host'];
		if ( ! empty( $home['port'] ) ) {
			$url .= ':' . (int) $home['port'];
		}
		return $url . '/robots.txt';
	}

	/**
	 * The subfolder WordPress lives in ('' when at the top of the domain).
	 *
	 * @return string e.g. "/wp".
	 */
	public static function subfolder() {
		$path = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		return untrailingslashit( $path );
	}

	/**
	 * Checks the live robots.txt and reports whether AI Lens's rules are in it.
	 *
	 * @return array fetched (bool), code (int), has_rules (bool), body (string).
	 */
	public static function live_robots() {
		$response = wp_remote_get(
			self::root_robots_url(),
			array(
				'timeout'     => 6,
				'redirection' => 2,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
				'headers'     => array( 'X-AI-Lens-Scan' => AI_Lens::scan_token() ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return array(
				'fetched'   => false,
				'code'      => 0,
				'has_rules' => false,
				'body'      => '',
			);
		}
		$body = (string) wp_remote_retrieve_body( $response );
		return array(
			'fetched'   => true,
			'code'      => (int) wp_remote_retrieve_response_code( $response ),
			'has_rules' => false !== strpos( $body, '# AI Lens: AI crawler rules' ),
			'body'      => $body,
		);
	}

	/**
	 * Whether a physical robots.txt file exists where WordPress would be
	 * bypassed (the WordPress folder or the site's top folder).
	 *
	 * @return bool
	 */
	public static function has_physical_robots() {
		if ( file_exists( ABSPATH . 'robots.txt' ) ) {
			return true;
		}
		if ( function_exists( 'get_home_path' ) ) {
			return file_exists( trailingslashit( get_home_path() ) . 'robots.txt' );
		}
		return false;
	}

	/**
	 * URL paths of published posts marked "Block AI bots from this page".
	 *
	 * @return string[]
	 */
	public static function blocked_paths() {
		$ids = self::blocked_post_ids();
		$out = array();

		foreach ( $ids as $id ) {
			$link  = (string) get_permalink( $id );
			$path  = (string) wp_parse_url( $link, PHP_URL_PATH );
			$query = (string) wp_parse_url( $link, PHP_URL_QUERY );
			$path  = '' === $path ? '/' : $path;

			if ( '' !== $query ) {
				// Plain permalinks, e.g. /?page_id=12.
				$path .= '?' . $query;
			} elseif ( '/' === $path ) {
				// The front page: "Disallow: /" would block the whole site,
				// so match the root address only.
				$path = '/$';
			}
			$out[] = str_replace( array( "\r", "\n" ), '', $path );
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * IDs of published posts marked as blocked (up to 200).
	 *
	 * @return int[]
	 */
	public static function blocked_post_ids() {
		return get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::META_BLOCK, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
	}

	/**
	 * Adds noai / noimageai to the robots meta tag when enabled, and on
	 * pages marked as blocked.
	 *
	 * @param array $robots Robots directives.
	 * @return array
	 */
	public static function filter_wp_robots( $robots ) {
		$settings = AI_Lens_Settings::get();
		$add      = ! empty( $settings['noai_meta'] );

		if ( ! $add && is_singular() && self::is_post_blocked( get_queried_object_id() ) ) {
			$add = true;
		}

		if ( $add ) {
			$robots['noai']      = true;
			$robots['noimageai'] = true;
		}
		return $robots;
	}

	/**
	 * Whether marked content should be hidden in this request.
	 *
	 * @return bool
	 */
	private static function should_hide_content() {
		if ( is_admin() || wp_doing_ajax() ) {
			return false;
		}
		$settings = AI_Lens_Settings::get();
		return ! empty( $settings['hide_content'] ) && false !== AI_Lens_Bots::detect();
	}

	/**
	 * Removes blocks that carry the "ailens-hide" CSS class when an AI bot
	 * is reading the page.
	 *
	 * @param string $content Rendered block HTML.
	 * @param array  $block   Block data.
	 * @return string
	 */
	public static function filter_render_block( $content, $block ) {
		if ( empty( $block['attrs']['className'] ) || ! is_string( $block['attrs']['className'] ) ) {
			return $content;
		}
		$classes = preg_split( '/\s+/', $block['attrs']['className'] );
		if ( ! in_array( self::HIDE_CLASS, $classes, true ) ) {
			return $content;
		}
		if ( self::should_hide_content() ) {
			self::no_page_cache();
			return '';
		}
		return $content;
	}

	/**
	 * [ailens_hide]...[/ailens_hide] shows its content to people and hides
	 * it from AI bots.
	 *
	 * @param array|string $atts    Shortcode attributes (unused).
	 * @param string|null  $content Enclosed content.
	 * @return string
	 */
	public static function shortcode_hide( $atts, $content = null ) {
		if ( self::should_hide_content() ) {
			self::no_page_cache();
			return '';
		}
		return do_shortcode( (string) $content );
	}
}
