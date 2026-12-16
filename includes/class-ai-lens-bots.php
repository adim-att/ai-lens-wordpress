<?php
/**
 * The list of known AI crawlers and how to recognise them.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registry of AI bots.
 *
 * Each bot has:
 * - operator: the company behind it.
 * - type:     training (collects data to train models), search (indexes pages
 *             for an AI search engine) or assistant (fetches a page because a
 *             user asked an AI about it).
 * - ua:       true if the bot sends this token in its User-Agent header, so it
 *             can be recognised and blocked. false for robots.txt-only tokens.
 * - desc:     a one-line explanation for the admin screen.
 */
class AI_Lens_Bots {

	const TYPE_TRAINING  = 'training';
	const TYPE_SEARCH    = 'search';
	const TYPE_ASSISTANT = 'assistant';

	/**
	 * Cached result of detect() for the current request.
	 *
	 * @var string|false|null
	 */
	private static $detected = null;

	/**
	 * All known AI bots, keyed by their robots.txt / User-Agent token.
	 *
	 * Developers can add or remove bots with the `ai_lens_bots` filter.
	 *
	 * @return array<string, array>
	 */
	public static function all() {
		$bots = array(
			'GPTBot'             => array(
				'operator' => 'OpenAI',
				'type'     => self::TYPE_TRAINING,
				'ua'       => true,
				'ip_list'  => 'https://openai.com/gptbot.json',
				'desc'     => __( 'Collects web content to train OpenAI models.', 'ai-lens' ),
			),
			'OAI-SearchBot'      => array(
				'operator' => 'OpenAI',
				'type'     => self::TYPE_SEARCH,
				'ua'       => true,
				'ip_list'  => 'https://openai.com/searchbot.json',
				'desc'     => __( 'Indexes pages so they can appear in ChatGPT search results.', 'ai-lens' ),
			),
			'ChatGPT-User'       => array(
				'operator' => 'OpenAI',
				'type'     => self::TYPE_ASSISTANT,
				'ua'       => true,
				'ip_list'  => 'https://openai.com/chatgpt-user.json',
				'desc'     => __( 'Opens a page when a ChatGPT user asks about it.', 'ai-lens' ),
			),
			'ClaudeBot'          => array(
				'operator' => 'Anthropic',
				'type'     => self::TYPE_TRAINING,
				'ua'       => true,
				'ip_list'  => 'https://claude.com/crawling/bots.json',
				'desc'     => __( 'Collects web content to train Anthropic\'s Claude models.', 'ai-lens' ),
			),
			'Claude-SearchBot'   => array(
				'operator' => 'Anthropic',
				'type'     => self::TYPE_SEARCH,
				'ua'       => true,
				'ip_list'  => 'https://claude.com/crawling/bots.json',
				'desc'     => __( 'Indexes pages so Claude can cite them in search answers.', 'ai-lens' ),
			),
			'Claude-User'        => array(
				'operator' => 'Anthropic',
				'type'     => self::TYPE_ASSISTANT,
				'ua'       => true,
				'desc'     => __( 'Opens a page when a Claude user asks about it.', 'ai-lens' ),
			),
			'PerplexityBot'      => array(
				'operator' => 'Perplexity',
				'type'     => self::TYPE_SEARCH,
				'ua'       => true,
				'ip_list'  => 'https://www.perplexity.com/perplexitybot.json',
				'desc'     => __( 'Indexes pages for Perplexity\'s AI search engine.', 'ai-lens' ),
			),
			'Perplexity-User'    => array(
				'operator' => 'Perplexity',
				'type'     => self::TYPE_ASSISTANT,
				'ua'       => true,
				'ip_list'  => 'https://www.perplexity.com/perplexity-user.json',
				'desc'     => __( 'Opens a page when a Perplexity user asks about it.', 'ai-lens' ),
			),
			'Google-Extended'    => array(
				'operator' => 'Google',
				'type'     => self::TYPE_TRAINING,
				'ua'       => false,
				'desc'     => __( 'robots.txt switch for using your content in Gemini training. Does not affect Google Search.', 'ai-lens' ),
			),
			'Applebot-Extended'  => array(
				'operator' => 'Apple',
				'type'     => self::TYPE_TRAINING,
				'ua'       => false,
				'desc'     => __( 'robots.txt switch for using your content in Apple Intelligence training. Does not affect Siri or Spotlight search.', 'ai-lens' ),
			),
			'Meta-ExternalAgent' => array(
				'operator' => 'Meta',
				'type'     => self::TYPE_TRAINING,
				'ua'       => true,
				'desc'     => __( 'Collects web content to train Meta\'s AI models.', 'ai-lens' ),
			),
			'Amazonbot'          => array(
				'operator' => 'Amazon',
				'type'     => self::TYPE_TRAINING,
				'ua'       => true,
				'desc'     => __( 'Crawls for Alexa answers and Amazon AI models.', 'ai-lens' ),
			),
			'CCBot'              => array(
				'operator' => 'Common Crawl',
				'type'     => self::TYPE_TRAINING,
				'ua'       => true,
				'desc'     => __( 'Builds a free web archive that many AI companies train on.', 'ai-lens' ),
			),
			'Bytespider'         => array(
				'operator' => 'ByteDance',
				'type'     => self::TYPE_TRAINING,
				'ua'       => true,
				'desc'     => __( 'Collects web content for ByteDance (TikTok) AI models. Known for heavy crawling.', 'ai-lens' ),
			),
			'MistralAI-User'     => array(
				'operator' => 'Mistral AI',
				'type'     => self::TYPE_ASSISTANT,
				'ua'       => true,
				'desc'     => __( 'Opens a page when a Le Chat user asks about it.', 'ai-lens' ),
			),
			'DuckAssistBot'      => array(
				'operator' => 'DuckDuckGo',
				'type'     => self::TYPE_ASSISTANT,
				'ua'       => true,
				'desc'     => __( 'Fetches pages for DuckDuckGo\'s AI-assisted answers.', 'ai-lens' ),
			),
			'cohere-ai'          => array(
				'operator' => 'Cohere',
				'type'     => self::TYPE_TRAINING,
				'ua'       => true,
				'desc'     => __( 'Collects web content for Cohere\'s AI models.', 'ai-lens' ),
			),
			'Diffbot'            => array(
				'operator' => 'Diffbot',
				'type'     => self::TYPE_TRAINING,
				'ua'       => true,
				'desc'     => __( 'Extracts structured data from pages and sells it, including for AI.', 'ai-lens' ),
			),
			'AI2Bot'             => array(
				'operator' => 'Allen Institute for AI',
				'type'     => self::TYPE_TRAINING,
				'ua'       => true,
				'desc'     => __( 'Collects web content to train open research models.', 'ai-lens' ),
			),
		);

		/**
		 * Filters the list of AI bots AI Lens knows about.
		 *
		 * @param array $bots Bots keyed by token.
		 */
		return apply_filters( 'ai_lens_bots', $bots );
	}

	/**
	 * AI assistants that send visitors to websites, with the domains their
	 * links come from and the utm_source values they add.
	 *
	 * @return array<string, string[]> Source name => domains / utm values.
	 */
	public static function referral_sources() {
		return apply_filters(
			'ai_lens_referral_sources',
			array(
				'ChatGPT'    => array( 'chatgpt.com', 'chat.openai.com' ),
				'Perplexity' => array( 'perplexity.ai', 'www.perplexity.ai', 'perplexity.com', 'www.perplexity.com' ),
				'Claude'     => array( 'claude.ai', 'claude.com' ),
				'Gemini'     => array( 'gemini.google.com' ),
				'Copilot'    => array( 'copilot.microsoft.com' ),
				'Le Chat'    => array( 'chat.mistral.ai' ),
				'DeepSeek'   => array( 'chat.deepseek.com' ),
				'Grok'       => array( 'grok.com' ),
				'Meta AI'    => array( 'meta.ai', 'www.meta.ai' ),
			)
		);
	}

	/**
	 * Search engine crawlers. AI Lens never blocks, hides content from or
	 * counts these as unknown bots.
	 *
	 * @return string[] Lowercase User-Agent fragments.
	 */
	public static function search_engines() {
		return array( 'googlebot', 'google-inspectiontool', 'googleother', 'adsbot-google', 'mediapartners-google', 'bingbot', 'adidxbot', 'bingpreview', 'duckduckbot', 'yandex', 'baiduspider', 'applebot', 'slurp', 'qwantbot', 'seznambot', 'ecosia', 'mojeekbot' );
	}

	/**
	 * Finds a self-declared bot name in a User-Agent that is neither a known
	 * AI bot nor a search engine, e.g. "SomeCrawler/2.1" => "SomeCrawler".
	 *
	 * @param string $user_agent User-Agent.
	 * @return string|false
	 */
	public static function other_bot_name( $user_agent ) {
		$user_agent = (string) $user_agent;
		if ( '' === $user_agent || false !== self::detect( $user_agent ) ) {
			return false;
		}
		$lower = strtolower( $user_agent );
		foreach ( self::search_engines() as $engine ) {
			if ( false !== strpos( $lower, $engine ) ) {
				return false;
			}
		}
		if ( preg_match( '/([A-Za-z0-9][A-Za-z0-9._-]{0,40}(?:bot|crawler|spider|scraper|fetcher))\b/i', $user_agent, $m ) ) {
			return substr( $m[1], 0, 64 );
		}
		return false;
	}

	/**
	 * Human-readable labels for bot types.
	 *
	 * @return array<string, string>
	 */
	public static function type_labels() {
		return array(
			self::TYPE_TRAINING  => __( 'AI training', 'ai-lens' ),
			self::TYPE_SEARCH    => __( 'AI search', 'ai-lens' ),
			self::TYPE_ASSISTANT => __( 'AI assistant', 'ai-lens' ),
		);
	}

	/**
	 * Works out which AI bot (if any) is making a request.
	 *
	 * Only matches bots that identify themselves in their User-Agent. Search
	 * engines such as Googlebot and Bingbot are never matched, so normal
	 * search indexing is never affected.
	 *
	 * @param string|null $user_agent User-Agent to test. Defaults to the current request's.
	 * @return string|false The bot token, or false if it isn't a known AI bot.
	 */
	public static function detect( $user_agent = null ) {
		$use_cache = ( null === $user_agent );

		if ( $use_cache && null !== self::$detected ) {
			return self::$detected;
		}

		if ( null === $user_agent ) {
			// Only compared against fixed strings, never output or stored.
			$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		$found = false;
		if ( '' !== $user_agent ) {
			foreach ( self::all() as $token => $bot ) {
				if ( ! empty( $bot['ua'] ) && false !== stripos( $user_agent, $token ) ) {
					$found = $token;
					break;
				}
			}
		}

		if ( $use_cache ) {
			self::$detected = $found;
		}

		return $found;
	}
}
