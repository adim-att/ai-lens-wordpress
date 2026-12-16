<?php
/**
 * The scanner: fetches a page as an AI bot and reports what it sees.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Scans one page of this site.
 *
 * Most AI crawlers do not run JavaScript, so "what AI sees" is the raw HTML
 * your server sends. The scanner requests the page twice (once as a bot,
 * once as a normal browser), reads robots.txt, and turns the differences
 * into a list of findings with fixes.
 *
 * The scanner only reads. It never changes anything on the site, and it
 * only accepts URLs on this site's own domain.
 */
class AI_Lens_Scanner {

	/** Seconds to wait for each request. */
	const TIMEOUT = 10;

	/** User-Agent used for the "human visitor" comparison request. */
	const HUMAN_UA = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';

	/**
	 * Bots the scanner can imitate, with realistic User-Agent strings.
	 *
	 * @return array<string, string>
	 */
	public static function simulated_agents() {
		return array(
			'GPTBot'        => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; GPTBot/1.2; +https://openai.com/gptbot)',
			'ClaudeBot'     => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)',
			'PerplexityBot' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)',
			'OAI-SearchBot' => 'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot)',
			'CCBot'         => 'CCBot/2.0 (https://commoncrawl.org/faq/)',
		);
	}

	/**
	 * Whether a URL belongs to this site.
	 *
	 * @param string $url URL to test.
	 * @return bool
	 */
	public static function is_own_url( $url ) {
		$target = wp_parse_url( $url );
		$home   = wp_parse_url( home_url() );

		if ( empty( $target['host'] ) || empty( $home['host'] ) || empty( $target['scheme'] ) ) {
			return false;
		}
		// Same host and same port only, so the scanner can never be pointed at
		// another service running on the server.
		$target_port = isset( $target['port'] ) ? (int) $target['port'] : 0;
		$home_port   = isset( $home['port'] ) ? (int) $home['port'] : 0;
		$default     = array(
			'http'  => 80,
			'https' => 443,
		);
		$scheme      = strtolower( $target['scheme'] );
		if ( ! isset( $default[ $scheme ] ) ) {
			return false;
		}
		$target_port = $target_port ? $target_port : $default[ $scheme ];
		$home_port   = $home_port ? $home_port : $default[ strtolower( (string) $home['scheme'] ) ] ?? 80;

		return strtolower( $target['host'] ) === strtolower( $home['host'] )
			&& ( $target_port === $home_port || ( ! isset( $target['port'] ) && ! isset( $home['port'] ) ) )
			&& empty( $target['user'] ) && empty( $target['pass'] );
	}

	/**
	 * robots.txt bodies already fetched in this request (site scans reuse them).
	 *
	 * @var array<string, string>
	 */
	private static $robots_cache = array();

	/**
	 * Scans a page.
	 *
	 * @param string $url   URL on this site.
	 * @param string $bot   Bot to imitate (key of simulated_agents()).
	 * @param bool   $light Skip the "normal visitor" comparison (site scans).
	 * @return array|WP_Error Report.
	 */
	public static function scan( $url, $bot, $light = false ) {
		if ( ! self::is_own_url( $url ) ) {
			return new WP_Error( 'ai_lens_foreign_url', __( 'AI Lens only scans pages on this website.', 'ai-lens' ) );
		}
		if ( ! class_exists( 'DOMDocument' ) ) {
			return new WP_Error( 'ai_lens_no_dom', __( 'Your server is missing the PHP "dom" extension, which AI Lens needs to read pages. Ask your host to enable it.', 'ai-lens' ) );
		}

		$agents = self::simulated_agents();
		if ( ! isset( $agents[ $bot ] ) ) {
			$bot = 'GPTBot';
		}

		$as_bot = self::fetch( $url, $agents[ $bot ] );
		if ( is_wp_error( $as_bot ) ) {
			return new WP_Error(
				'ai_lens_fetch_failed',
				sprintf(
					/* translators: %s: error message */
					__( 'Your site could not request its own page (%s). Some hosts block a site from connecting to itself; Tools > Site Health shows whether "loopback requests" work.', 'ai-lens' ),
					$as_bot->get_error_message()
				)
			);
		}

		$as_human = $light ? null : self::fetch( $url, self::HUMAN_UA );

		if ( ! isset( self::$robots_cache[ $bot ] ) ) {
			$robots                     = self::fetch( AI_Lens_Protection::root_robots_url(), $agents[ $bot ] );
			self::$robots_cache[ $bot ] = ( ! is_wp_error( $robots ) && 200 === $robots['code'] ) ? $robots['body'] : '';
		}
		$robots_txt = self::$robots_cache[ $bot ];

		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path = '' === $path ? '/' : $path;
		$qs   = (string) wp_parse_url( $url, PHP_URL_QUERY );
		if ( '' !== $qs ) {
			$path .= '?' . $qs;
		}

		$parser       = new AI_Lens_Robots_Parser( $robots_txt );
		$robots_check = $parser->check( $bot, $path );

		$page = null;
		if ( $as_bot['code'] >= 200 && $as_bot['code'] < 300 && '' !== $as_bot['body'] ) {
			$page = self::analyze_html( $as_bot['body'] );
		}

		// Who is turning the bot away, or showing it a robot check?
		$blocker = null;
		if ( $as_bot['code'] < 200 || $as_bot['code'] >= 300 || ( $page && $page['words'] < 40 ) ) {
			$blocker = self::identify_blocker( $as_bot );
			if ( $blocker && $page && empty( $blocker['challenge'] ) && $as_bot['code'] >= 200 && $as_bot['code'] < 300 ) {
				$blocker = null; // A short page, not a block.
			}
		}

		$human = null;
		if ( $as_human && ! is_wp_error( $as_human ) ) {
			$human = array( 'code' => $as_human['code'] );
			if ( $as_human['code'] >= 200 && $as_human['code'] < 300 && '' !== $as_human['body'] ) {
				$human['words'] = self::analyze_html( $as_human['body'] )['words'];
			}
		}

		$post_id = url_to_postid( $url );

		$report = array(
			'url'          => $url,
			'bot'          => $bot,
			'page_blocked' => $post_id && AI_Lens_Protection::is_post_blocked( $post_id ),
			'time'         => time(),
			'status'       => $as_bot['code'],
			'ms'           => $as_bot['ms'],
			'x_robots'     => self::header_value( $as_bot['headers'], 'x-robots-tag' ),
			'robots_found' => '' !== $robots_txt,
			'robots'       => $robots_check,
			'human'        => $human,
			'blocker'      => $blocker,
			'page'         => $page,
		);

		$report['checks'] = self::build_checks( $report );
		$report['score']  = self::score( $report );

		return $report;
	}

	/**
	 * Recognises the security tool behind a refused request or robot check,
	 * from the response's headers and text.
	 *
	 * @param array $response Response from fetch().
	 * @return array|null name, hint, challenge (bool), excerpt.
	 */
	public static function identify_blocker( $response ) {
		$body    = strtolower( substr( (string) $response['body'], 0, 200000 ) );
		$headers = $response['headers'];
		$server  = strtolower( self::header_value( $headers, 'server' ) );
		$has     = function ( $needle ) use ( $body ) {
			return false !== strpos( $body, $needle );
		};

		$signatures = array(
			array(
				'test'      => '' !== self::header_value( $headers, 'cf-ray' ) || false !== strpos( $server, 'cloudflare' ) || '' !== self::header_value( $headers, 'cf-mitigated' ),
				'name'      => 'Cloudflare',
				'hint'      => __( 'Check Security > Bots and "AI Crawl Control" in your Cloudflare dashboard.', 'ai-lens' ),
				'challenge' => $has( 'just a moment' ) || $has( 'challenge-platform' ) || $has( 'cf-chl' ),
			),
			array(
				'test'      => $has( 'imunify' ) || '' !== self::header_value( $headers, 'x-imunify' ),
				'name'      => 'Imunify360',
				'hint'      => __( 'Imunify360 bot protection, usually managed by your hosting company. Ask them to allow verified AI crawlers.', 'ai-lens' ),
				'challenge' => $has( 'captcha' ) || $has( 'javascript' ),
			),
			array(
				'test'      => $has( 'aes.js' ) || $has( 'slowaes' ),
				'name'      => __( 'your host (JavaScript cookie test)', 'ai-lens' ),
				'hint'      => __( 'Your host serves a JavaScript test that browsers pass and bots fail. This is common on some free and budget hosts and usually cannot be switched off by you. Ask your host, or consider other hosting if AI visibility matters.', 'ai-lens' ),
				'challenge' => true,
			),
			array(
				'test'      => $has( 'sgcaptcha' ),
				'name'      => 'SiteGround Anti-Bot',
				'hint'      => __( 'SiteGround\'s bot protection. Contact SiteGround support to allow AI crawlers.', 'ai-lens' ),
				'challenge' => true,
			),
			array(
				'test'      => $has( 'wordfence' ),
				'name'      => 'Wordfence',
				'hint'      => __( 'Check Wordfence > Firewall > Blocking and Rate Limiting rules.', 'ai-lens' ),
				'challenge' => false,
			),
			array(
				'test'      => $has( 'sucuri' ) || '' !== self::header_value( $headers, 'x-sucuri-id' ),
				'name'      => 'Sucuri Firewall',
				'hint'      => __( 'Check the access-control settings in your Sucuri dashboard.', 'ai-lens' ),
				'challenge' => false,
			),
			array(
				'test'      => $has( 'solid security' ) || $has( 'ithemes security' ),
				'name'      => 'Solid Security',
				'hint'      => __( 'Check Solid Security\'s banned users and user-agent rules.', 'ai-lens' ),
				'challenge' => false,
			),
			array(
				'test'      => $has( 'all in one wp security' ) || $has( 'aiowps' ),
				'name'      => 'All-In-One Security',
				'hint'      => __( 'Check the firewall and blacklist settings of All-In-One Security.', 'ai-lens' ),
				'challenge' => false,
			),
			array(
				'test'      => $has( 'mod_security' ) || $has( 'modsecurity' ) || ( 406 === (int) $response['code'] && $has( 'not acceptable' ) ),
				'name'      => 'ModSecurity',
				'hint'      => __( 'A ModSecurity firewall rule on your server. Your host can tell you which rule and add an exception.', 'ai-lens' ),
				'challenge' => false,
			),
			array(
				'test'      => false !== strpos( $server, 'litespeed' ) && ( $has( 'recaptcha' ) || $has( 'captcha' ) ),
				'name'      => __( 'LiteSpeed bot protection', 'ai-lens' ),
				'hint'      => __( 'LiteSpeed\'s reCAPTCHA or anti-bot feature. Check your host\'s LiteSpeed settings.', 'ai-lens' ),
				'challenge' => true,
			),
			array(
				'test'      => $has( 'captcha' ) || $has( 'checking your browser' ) || $has( 'verify you are human' ),
				'name'      => __( 'a captcha tool', 'ai-lens' ),
				'hint'      => __( 'A security tool asks visitors to prove they are human. AI bots cannot pass it.', 'ai-lens' ),
				'challenge' => true,
			),
			array(
				'test'      => $has( "you don't have permission to access" ) || $has( 'nginx</center>' ) || ( 403 === (int) $response['code'] && '' !== $server ),
				'name'      => __( 'a web server rule', 'ai-lens' ),
				'hint'      => __( 'The web server itself refused the request, often an .htaccess rule or a firewall at your host.', 'ai-lens' ),
				'challenge' => false,
			),
		);

		foreach ( $signatures as $signature ) {
			if ( $signature['test'] ) {
				$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( preg_replace( '/<[^>]+>/', ' ', preg_replace( '#<(script|style)[^>]*>.*?</\1>#is', ' ', (string) $response['body'] ) ) ) ) );
				return array(
					'name'      => $signature['name'],
					'hint'      => $signature['hint'],
					'challenge' => (bool) $signature['challenge'],
					'excerpt'   => self::shorten( $text, 200 ),
				);
			}
		}
		return null;
	}

	/**
	 * Requests a URL.
	 *
	 * @param string $url URL.
	 * @param string $ua  User-Agent.
	 * @return array|WP_Error code, body, headers, ms.
	 */
	private static function fetch( $url, $ua ) {
		$start    = microtime( true );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 3,
				'user-agent'          => $ua,
				'limit_response_size' => 3 * MB_IN_BYTES,
				// Same setting WordPress core uses for requests to itself.
				'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter.
				'headers'             => array(
					'Accept'          => 'text/html,application/xhtml+xml',
					// Marks AI Lens's own requests so they are not counted as visits.
					'X-AI-Lens-Scan' => AI_Lens::scan_token(),
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return array(
			'code'    => (int) wp_remote_retrieve_response_code( $response ),
			'body'    => (string) wp_remote_retrieve_body( $response ),
			'headers' => wp_remote_retrieve_headers( $response ),
			'ms'      => (int) round( ( microtime( true ) - $start ) * 1000 ),
		);
	}

	/**
	 * Reads one response header as a string.
	 *
	 * @param mixed  $headers Headers object or array.
	 * @param string $name    Header name.
	 * @return string
	 */
	private static function header_value( $headers, $name ) {
		if ( empty( $headers ) ) {
			return '';
		}
		$value = isset( $headers[ $name ] ) ? $headers[ $name ] : '';
		return is_array( $value ) ? implode( ', ', $value ) : (string) $value;
	}

	/**
	 * Reads an HTML document the way a crawler that doesn't run JavaScript would.
	 *
	 * @param string $html HTML.
	 * @return array
	 */
	public static function analyze_html( $html ) {
		$data = array(
			'title'        => '',
			'description'  => '',
			'canonical'    => '',
			'lang'         => '',
			'robots_meta'  => array(),
			'og_tags'      => 0,
			'schema_types' => array(),
			'scripts'      => 0,
			'app_root'     => false,
			'images'       => 0,
			'images_noalt' => 0,
			'semantic'     => 0,
			'links'        => 0,
			'headings'     => array(),
			'h1'           => 0,
			'h2'           => 0,
			'words'        => 0,
			'preview'      => array(),
		);

		$previous = libxml_use_internal_errors( true );
		$dom      = new DOMDocument();
		$loaded   = $dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded ) {
			return $data;
		}

		$xp    = new DOMXPath( $dom );
		$lower = "translate(%s,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')";
		$name  = sprintf( $lower, '@name' );

		$node          = $xp->query( '//title' )->item( 0 );
		$data['title'] = $node ? self::clean( $node->textContent ) : '';

		$node                = $xp->query( "//meta[$name='description']/@content" )->item( 0 );
		$data['description'] = $node ? self::clean( $node->nodeValue ) : '';

		$node              = $xp->query( "//link[contains(concat(' '," . sprintf( $lower, '@rel' ) . ",' '),' canonical ')]/@href" )->item( 0 );
		$data['canonical'] = $node ? trim( $node->nodeValue ) : '';

		$node         = $xp->query( '//html/@lang' )->item( 0 );
		$data['lang'] = $node ? trim( $node->nodeValue ) : '';

		$robot_names = array( 'robots' );
		foreach ( array_keys( AI_Lens_Bots::all() ) as $token ) {
			$robot_names[] = strtolower( $token );
		}
		foreach ( $xp->query( '//meta[@name and @content]' ) as $meta ) {
			$meta_name = strtolower( trim( $meta->getAttribute( 'name' ) ) );
			if ( in_array( $meta_name, $robot_names, true ) ) {
				$data['robots_meta'][] = $meta_name . ': ' . self::clean( $meta->getAttribute( 'content' ) );
			}
		}

		$data['og_tags'] = $xp->query( "//meta[starts-with(@property,'og:')]" )->length;

		foreach ( $xp->query( "//script[@type='application/ld+json']" ) as $script ) {
			$json = json_decode( trim( $script->textContent ), true );
			if ( is_array( $json ) ) {
				self::collect_schema_types( $json, $data['schema_types'] );
			}
		}
		$data['schema_types'] = array_values( array_unique( $data['schema_types'] ) );

		$data['scripts']  = $xp->query( '//script' )->length;
		$data['app_root'] = $xp->query( "//*[@id='root' or @id='app' or @id='__next' or @id='__nuxt' or @id='svelte']" )->length > 0;
		$data['images']   = $xp->query( '//body//img' )->length;
		// alt="" is fine (decorative image); a missing alt attribute is not.
		$data['images_noalt'] = $xp->query( '//body//img[not(@alt)]' )->length;
		$data['semantic']     = $xp->query( '//main | //article' )->length;
		$data['links']        = $xp->query( '//body//a[@href]' )->length;

		// Remove things a text reader ignores.
		$remove = array();
		foreach ( $xp->query( '//script | //style | //noscript | //template | //svg | //iframe | //canvas' ) as $junk ) {
			$remove[] = $junk;
		}
		foreach ( $remove as $junk ) {
			if ( $junk->parentNode ) {
				$junk->parentNode->removeChild( $junk );
			}
		}

		foreach ( $xp->query( '//h1 | //h2 | //h3 | //h4' ) as $heading ) {
			$text = self::clean( $heading->textContent );
			if ( '' === $text ) {
				continue;
			}
			$level = (int) substr( strtolower( $heading->nodeName ), 1 );
			if ( 1 === $level ) {
				++$data['h1'];
			} elseif ( 2 === $level ) {
				++$data['h2'];
			}
			if ( count( $data['headings'] ) < 80 ) {
				$data['headings'][] = array(
					'level' => $level,
					'text'  => self::shorten( $text, 140 ),
				);
			}
		}

		$body = $xp->query( '//body' )->item( 0 );
		if ( $body ) {
			$text          = self::clean( $body->textContent );
			$data['words'] = '' === $text ? 0 : count( preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY ) );

			$block = 'self::h1 or self::h2 or self::h3 or self::h4 or self::h5 or self::h6 or self::p or self::li or self::blockquote or self::figcaption or self::td or self::th or self::dt or self::dd or self::pre';
			foreach ( $xp->query( "//body//*[($block) and not(ancestor::*[$block])]" ) as $el ) {
				$text = self::clean( $el->textContent );
				if ( '' === $text ) {
					continue;
				}
				$data['preview'][] = array(
					'tag'  => strtolower( $el->nodeName ),
					'text' => self::shorten( $text, 400 ),
				);
				if ( count( $data['preview'] ) >= 150 ) {
					break;
				}
			}
		}

		return $data;
	}

	/**
	 * Collects schema.org @type values from decoded JSON-LD (handles @graph).
	 *
	 * @param array $json  Decoded JSON.
	 * @param array $types Collected types (by reference).
	 * @param int   $depth Recursion depth.
	 */
	private static function collect_schema_types( $json, &$types, $depth = 0 ) {
		if ( $depth > 5 || ! is_array( $json ) ) {
			return;
		}
		if ( isset( $json['@type'] ) ) {
			foreach ( (array) $json['@type'] as $type ) {
				if ( is_string( $type ) ) {
					$types[] = $type;
				}
			}
		}
		foreach ( $json as $key => $value ) {
			if ( is_array( $value ) && ( '@graph' === $key || is_int( $key ) ) ) {
				self::collect_schema_types( $value, $types, $depth + 1 );
			}
		}
	}

	/**
	 * Collapses whitespace.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function clean( $text ) {
		return trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
	}

	/**
	 * Shortens text to a maximum length.
	 *
	 * @param string $text Text.
	 * @param int    $max  Max characters.
	 * @return string
	 */
	private static function shorten( $text, $max ) {
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text ) > $max ) {
			return rtrim( mb_substr( $text, 0, $max - 1 ) ) . '…';
		}
		return $text;
	}

	/**
	 * Turns a report into findings: critical, warning, info or good.
	 *
	 * @param array $r Report.
	 * @return array[]
	 */
	public static function build_checks( $r ) {
		$checks = array();
		$bot    = $r['bot'];
		$mode   = AI_Lens_Settings::bot_mode( $bot );

		$add = function ( $level, $title, $detail = '', $fix = '' ) use ( &$checks ) {
			$checks[] = compact( 'level', 'title', 'detail', 'fix' );
		};

		// 1. robots.txt.
		if ( ! $r['robots_found'] ) {
			$add( 'info', __( 'No robots.txt found', 'ai-lens' ), __( 'Without robots.txt every crawler assumes it may read everything.', 'ai-lens' ) );
		} elseif ( ! $r['robots']['allowed'] ) {
			if ( AI_Lens_Settings::MODE_ALLOW !== $mode || ! empty( $r['page_blocked'] ) ) {
				/* translators: %s: bot name */
				$add( 'info', sprintf( __( 'robots.txt asks %s not to read this page, as you set in Bot Access', 'ai-lens' ), $bot ), $r['robots']['rule'] );
			} else {
				$add(
					'warning',
					/* translators: %s: bot name */
					sprintf( __( 'robots.txt tells %s not to read this page', 'ai-lens' ), $bot ),
					/* translators: %s: robots.txt rule */
					sprintf( __( 'Rule that decides it: %s', 'ai-lens' ), $r['robots']['rule'] ),
					__( 'If you want this page to appear in AI answers, remove that rule. It usually comes from an SEO plugin, a security plugin or a robots.txt file in your site\'s root folder.', 'ai-lens' )
				);
			}
		} else {
			/* translators: %s: bot name */
			$add( 'good', sprintf( __( 'robots.txt allows %s to read this page', 'ai-lens' ), $bot ) );
		}

		// 2. Can the bot get the page at all?
		$code = (int) $r['status'];
		if ( 403 === $code && AI_Lens_Settings::MODE_BLOCK === $mode ) {
			/* translators: %s: bot name */
			$add( 'info', sprintf( __( '%s is blocked (403 Forbidden) by AI Lens, as you set in Bot Access', 'ai-lens' ), $bot ), __( 'It cannot read any page on your site, so there is nothing else to check.', 'ai-lens' ) );
			return $checks;
		}
		if ( 403 === $code && ! empty( $r['page_blocked'] ) ) {
			$add( 'info', __( 'This page is blocked for all AI bots (403 Forbidden), as you set in the page editor', 'ai-lens' ), __( 'Untick "Block AI bots from this page" in the editor to allow them again.', 'ai-lens' ) );
			return $checks;
		}
		$blocker    = isset( $r['blocker'] ) ? $r['blocker'] : null;
		$human_note = '';
		if ( ! empty( $r['human']['code'] ) && $r['human']['code'] >= 200 && $r['human']['code'] < 300 ) {
			$human_note = ' ' . __( 'A normal visitor gets the page, so the block targets bots specifically.', 'ai-lens' );
		}

		if ( $code < 200 || $code >= 300 ) {
			if ( $blocker ) {
				$add(
					'critical',
					/* translators: 1: bot name, 2: HTTP status code, 3: name of the blocking tool */
					sprintf( __( '%1$s is turned away (HTTP %2$d) by %3$s', 'ai-lens' ), $bot, $code, $blocker['name'] ),
					( '' !== $blocker['excerpt'] ? sprintf( /* translators: %s: text of the block page */ __( 'The bot sees: "%s"', 'ai-lens' ), $blocker['excerpt'] ) : '' ) . $human_note,
					$blocker['hint']
				);
			} else {
				$add(
					'critical',
					/* translators: 1: bot name, 2: HTTP status code */
					sprintf( __( '%1$s gets an error (HTTP %2$d) instead of the page', 'ai-lens' ), $bot, $code ),
					__( 'Something other than your AI Lens settings is turning this bot away.', 'ai-lens' ) . $human_note,
					__( 'Check security plugins (Wordfence, Solid Security...), your host\'s firewall and Cloudflare\'s "Block AI bots" setting. Turn those off for AI bots if you want them to see your site.', 'ai-lens' )
				);
			}
			return $checks;
		}

		if ( $blocker && ! empty( $blocker['challenge'] ) ) {
			$add(
				'critical',
				/* translators: 1: bot name, 2: name of the blocking tool */
				sprintf( __( '%1$s gets a robot check from %2$s instead of your page', 'ai-lens' ), $bot, $blocker['name'] ),
				__( 'The page loads, but it only asks the visitor to prove it is human. AI bots cannot do that, so they never see your content.', 'ai-lens' ) . $human_note,
				$blocker['hint']
			);
			return $checks;
		}
		if ( empty( $r['page'] ) ) {
			$add( 'critical', __( 'The page came back empty', 'ai-lens' ) );
			return $checks;
		}

		$p = $r['page'];

		// 3. Indexing directives.
		$directives = strtolower( implode( ' ', $p['robots_meta'] ) . ' ' . $r['x_robots'] );
		if ( false !== strpos( $directives, 'noindex' ) ) {
			$add(
				'warning',
				__( 'This page is marked "noindex"', 'ai-lens' ),
				__( 'AI search engines generally respect noindex and leave the page out of their answers.', 'ai-lens' ),
				__( 'If that is not what you want, turn off "noindex" for this page in your SEO plugin.', 'ai-lens' )
			);
		}
		if ( false !== strpos( $directives, 'noai' ) ) {
			$add( 'info', __( 'The page asks AI not to use its content (noai / noimageai)', 'ai-lens' ), __( 'Some AI tools respect these tags. They are not an official standard.', 'ai-lens' ) );
		}

		// 4. Text without JavaScript.
		$words = (int) $p['words'];
		if ( $words < 50 ) {
			$js_built = $p['app_root'] || $p['scripts'] > 10;
			$add(
				'critical',
				/* translators: 1: bot name, 2: word count */
				sprintf( __( '%1$s finds almost no text (%2$d words)', 'ai-lens' ), $bot, $words ),
				$js_built
					? __( 'The page seems to build its content with JavaScript. Most AI crawlers do not run JavaScript, so to them the page is nearly empty.', 'ai-lens' )
					: __( 'There is very little readable text in the page\'s HTML.', 'ai-lens' ),
				$js_built
					? __( 'Use server-rendered content: standard WordPress blocks, or the "server-side rendering" option of your page builder or theme.', 'ai-lens' )
					: __( 'Add real text content: what the page is about, who it is for, key details.', 'ai-lens' )
			);
		} elseif ( $words < 300 ) {
			$add(
				'warning',
				/* translators: %d: word count */
				sprintf( __( 'Thin content: %d words', 'ai-lens' ), $words ),
				__( 'Short pages give AI little to understand or quote.', 'ai-lens' ),
				__( 'Expand the page with explanations, details or a short FAQ.', 'ai-lens' )
			);
		} else {
			/* translators: %s: formatted word count */
			$add( 'good', sprintf( __( '%s words of readable text', 'ai-lens' ), number_format_i18n( $words ) ) );
		}

		// 5. Bot vs human.
		if ( ! empty( $r['human']['words'] ) && $words < 0.7 * $r['human']['words'] ) {
			$settings = AI_Lens_Settings::get();
			$detail   = sprintf(
				/* translators: 1: human word count, 2: bot name, 3: bot word count */
				__( 'A normal visitor gets %1$s words; %2$s gets %3$s.', 'ai-lens' ),
				number_format_i18n( $r['human']['words'] ),
				$bot,
				number_format_i18n( $words )
			);
			if ( ! empty( $settings['hide_content'] ) ) {
				$add( 'info', __( 'AI bots see less text than people do', 'ai-lens' ), $detail . ' ' . __( 'That is expected if you hide content with AI Lens.', 'ai-lens' ) );
			} else {
				$add( 'warning', __( 'AI bots see less text than people do', 'ai-lens' ), $detail, __( 'A security, caching or other plugin may be serving bots a different page.', 'ai-lens' ) );
			}
		}

		// 6. Title.
		if ( '' === $p['title'] ) {
			$add( 'critical', __( 'No page title', 'ai-lens' ), '', __( 'Every page needs a <title>. Check that your theme supports "title-tag".', 'ai-lens' ) );
		} else {
			/* translators: %s: page title */
			$add( 'good', sprintf( __( 'Title: "%s"', 'ai-lens' ), $p['title'] ) );
		}

		// 7. Description.
		if ( '' === $p['description'] ) {
			$add(
				'warning',
				__( 'No meta description', 'ai-lens' ),
				__( 'AI tools often use the description as a ready-made summary of the page.', 'ai-lens' ),
				__( 'Write one in an SEO plugin such as Yoast SEO, Rank Math or The SEO Framework.', 'ai-lens' )
			);
		} else {
			$add( 'good', __( 'Has a meta description', 'ai-lens' ), $p['description'] );
		}

		// 8. Headings.
		if ( 0 === $p['h1'] ) {
			$add( 'warning', __( 'No H1 heading', 'ai-lens' ), '', __( 'Give the page one H1 that states its main topic.', 'ai-lens' ) );
		} elseif ( $p['h1'] > 1 ) {
			/* translators: %d: number of H1 headings */
			$add( 'warning', sprintf( __( '%d H1 headings', 'ai-lens' ), $p['h1'] ), '', __( 'Use exactly one H1 and turn the others into H2s, so the main topic is clear.', 'ai-lens' ) );
		} else {
			$add( 'good', __( 'One clear H1 heading', 'ai-lens' ) );
		}
		if ( $words > 600 && 0 === $p['h2'] ) {
			$add(
				'warning',
				__( 'Long page without H2 subheadings', 'ai-lens' ),
				__( 'AI systems use headings to find and quote the right part of a page.', 'ai-lens' ),
				__( 'Split the content into sections with H2 headings.', 'ai-lens' )
			);
		}

		// 9. Structured data.
		if ( empty( $p['schema_types'] ) ) {
			$add(
				'warning',
				__( 'No structured data (schema.org)', 'ai-lens' ),
				__( 'Structured data tells AI exactly what the page is: an article, a product, a recipe, a business, an FAQ.', 'ai-lens' ),
				__( 'Most SEO plugins add it automatically once set up. WooCommerce adds Product data to product pages.', 'ai-lens' )
			);
		} else {
			/* translators: %s: list of schema types */
			$add( 'good', sprintf( __( 'Structured data: %s', 'ai-lens' ), implode( ', ', array_slice( $p['schema_types'], 0, 8 ) ) ) );
		}

		// 10. Images.
		if ( $p['images_noalt'] > 0 ) {
			$add(
				'warning',
				/* translators: 1: images without alt, 2: total images */
				sprintf( __( '%1$d of %2$d images have no alt text', 'ai-lens' ), $p['images_noalt'], $p['images'] ),
				__( 'Text-based AI cannot see images. Alt text tells it what they show, and helps visitors who use screen readers.', 'ai-lens' ),
				__( 'Add alt text in Media > Library or in the image block settings.', 'ai-lens' )
			);
		}

		// 11. Smaller signals.
		if ( 0 === $p['semantic'] ) {
			$add( 'info', __( 'No <main> or <article> element', 'ai-lens' ), __( 'These help AI tell your content apart from menus, sidebars and footers.', 'ai-lens' ), __( 'Most modern themes include them. Consider a block theme or ask your theme developer.', 'ai-lens' ) );
		}
		if ( '' === $p['lang'] ) {
			$add( 'info', __( 'The page does not declare its language', 'ai-lens' ), '', __( 'Your theme should output <html lang="...">. Check Settings > General > Site Language.', 'ai-lens' ) );
		}
		if ( '' === $p['canonical'] ) {
			$add( 'info', __( 'No canonical URL', 'ai-lens' ), __( 'A canonical link tells crawlers which address is the original when the same content is reachable at several URLs.', 'ai-lens' ) );
		}
		if ( 0 === $p['og_tags'] ) {
			$add( 'info', __( 'No Open Graph tags', 'ai-lens' ), __( 'Open Graph tags give a title, description and image that AI tools and social sites use for previews.', 'ai-lens' ) );
		}
		if ( $r['ms'] > 3000 ) {
			$add(
				'warning',
				/* translators: %s: seconds */
				sprintf( __( 'Slow response: %s seconds', 'ai-lens' ), number_format_i18n( $r['ms'] / 1000, 1 ) ),
				__( 'Crawlers give up on slow pages or visit them less often.', 'ai-lens' ),
				__( 'Use a caching plugin and check your hosting.', 'ai-lens' )
			);
		}

		return $checks;
	}

	/**
	 * Score from 0 to 100, or null when the bot is blocked on purpose.
	 *
	 * @param array $r Report with checks.
	 * @return int|null
	 */
	public static function score( $r ) {
		if ( empty( $r['page'] ) && 403 === (int) $r['status'] && ( ! empty( $r['page_blocked'] ) || AI_Lens_Settings::MODE_BLOCK === AI_Lens_Settings::bot_mode( $r['bot'] ) ) ) {
			return null;
		}
		$score = 100;
		foreach ( $r['checks'] as $check ) {
			if ( 'critical' === $check['level'] ) {
				$score -= 25;
			} elseif ( 'warning' === $check['level'] ) {
				$score -= 8;
			}
		}
		return max( 0, $score );
	}
}
