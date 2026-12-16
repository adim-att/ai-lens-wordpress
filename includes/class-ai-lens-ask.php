<?php
/**
 * "Ask an AI about this page": sends the reading-view text to an AI service.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs only when an admin clicks the button, using the site owner's own API
 * key. Nothing is sent anywhere automatically, and visitors are never
 * affected.
 *
 * The key can be saved on the Settings page or, more safely, defined in
 * wp-config.php: define( 'AI_LENS_API_KEY', '...' );
 */
class AI_Lens_Ask {

	/** Maximum characters of page text sent to the AI service. */
	const MAX_CHARS = 15000;

	/**
	 * Supported providers.
	 *
	 * @return array<string, array>
	 */
	public static function providers() {
		$providers = array();
		// WordPress 7.0+ has its own AI client: the site owner connects a
		// provider once in Settings > Connectors and every plugin can use it.
		if ( function_exists( 'wp_ai_client_prompt' ) ) {
			$providers['wordpress'] = array(
				'label'   => __( 'WordPress AI (Settings > Connectors)', 'ai-lens' ),
				'url'     => '',
				'model'   => '',
				'console' => '',
			);
		}
		return $providers + array(
			'anthropic' => array(
				'label'   => 'Anthropic (Claude)',
				'url'     => 'https://api.anthropic.com/v1/messages',
				'model'   => 'claude-haiku-5-5',
				'console' => 'https://console.anthropic.com/',
			),
			'openai'    => array(
				'label'   => 'OpenAI (ChatGPT)',
				'url'     => 'https://api.openai.com/v1/chat/completions',
				'model'   => 'gpt-5.6-luna',
				'console' => 'https://platform.openai.com/api-keys',
			),
			'mistral'   => array(
				'label'   => 'Mistral AI (EU)',
				'url'     => 'https://api.mistral.ai/v1/chat/completions',
				'model'   => 'mistral-small-latest',
				'console' => 'https://console.mistral.ai/',
			),
		);
	}

	/**
	 * The API key in use (wp-config.php constant first).
	 *
	 * @return string
	 */
	public static function api_key() {
		if ( defined( 'AI_LENS_API_KEY' ) && is_string( AI_LENS_API_KEY ) && '' !== AI_LENS_API_KEY ) {
			return AI_LENS_API_KEY;
		}
		return (string) get_option( AI_Lens_Settings::KEY_OPTION, '' );
	}

	/**
	 * Whether a key is available.
	 *
	 * @return bool
	 */
	public static function is_configured() {
		if ( 'wordpress' === self::provider() ) {
			return self::wordpress_ai_ready();
		}
		return '' !== self::api_key();
	}

	/**
	 * The provider in use.
	 *
	 * @return string
	 */
	public static function provider() {
		$settings  = AI_Lens_Settings::get();
		$providers = self::providers();
		return isset( $providers[ $settings['ask_provider'] ] ) ? $settings['ask_provider'] : 'anthropic';
	}

	/**
	 * Whether WordPress's own AI client has a provider connected.
	 *
	 * @return bool
	 */
	public static function wordpress_ai_ready() {
		if ( ! function_exists( 'wp_ai_client_prompt' ) || ( function_exists( 'wp_supports_ai' ) && ! wp_supports_ai() ) ) {
			return false;
		}
		try {
			return (bool) wp_ai_client_prompt( 'test' )->is_supported_for_text_generation();
		} catch ( Throwable $e ) {
			return false;
		}
	}

	/**
	 * Model in use.
	 *
	 * @return string
	 */
	public static function model() {
		$settings  = AI_Lens_Settings::get();
		$providers = self::providers();
		$provider  = self::provider();
		return '' !== $settings['ask_model'] ? $settings['ask_model'] : $providers[ $provider ]['model'];
	}

	/**
	 * Builds the page text from a scan report's reading view.
	 *
	 * @param array $page Page analysis.
	 * @return string
	 */
	public static function page_text( $page ) {
		$lines = array();
		foreach ( (array) $page['preview'] as $block ) {
			$prefix  = preg_match( '/^h([1-6])$/', $block['tag'], $m ) ? str_repeat( '#', (int) $m[1] ) . ' ' : '';
			$lines[] = $prefix . $block['text'];
		}
		$text = implode( "\n", $lines );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_CHARS ) : substr( $text, 0, self::MAX_CHARS );
	}

	/**
	 * Asks the AI service how it understands the page.
	 *
	 * @param string $url   Page URL.
	 * @param string $title Page title.
	 * @param string $text  Page text as AI crawlers see it.
	 * @return array|WP_Error Parsed answer.
	 */
	public static function ask( $url, $title, $text ) {
		if ( '' === trim( $text ) ) {
			return new WP_Error( 'ai_lens_no_text', __( 'The page has no readable text to send.', 'ai-lens' ) );
		}
		$providers = self::providers();
		$provider  = self::provider();
		$key       = self::api_key();
		if ( 'wordpress' !== $provider && '' === $key ) {
			return new WP_Error( 'ai_lens_no_key', __( 'Add an API key on the Settings page first.', 'ai-lens' ) );
		}
		$model = self::model();

		$prompt = "You are helping a website owner understand how AI assistants read their page.\n"
			. "Below is exactly the text an AI crawler extracted from the page (headings are marked with #).\n"
			. "Reply with JSON only, no other text, in this format:\n"
			. '{"summary":"2-3 sentence summary as an AI assistant would give it","main_topic":"a few words",'
			. '"questions_answered":["up to 5 questions this page answers well"],'
			. '"questions_missing":["up to 3 questions a reader would likely ask that the page does not answer"],'
			. '"clarity":7,"clarity_reason":"one sentence","suggestions":["up to 3 concrete improvements so AI can understand and cite the page better"]}' . "\n"
			. "clarity is a whole number from 1 (confusing) to 10 (very clear). Write in the same language as the page.\n\n"
			. 'URL: ' . $url . "\nTitle: " . $title . "\n\n---\n" . $text . "\n---";

		if ( 'wordpress' === $provider ) {
			return self::ask_wordpress( $prompt );
		}

		if ( 'anthropic' === $provider ) {
			$headers = array(
				'x-api-key'         => $key,
				'anthropic-version' => '2023-06-01',
				'content-type'      => 'application/json',
			);
			$body    = array(
				'model'      => $model,
				'max_tokens' => 1200,
				'messages'   => array(
					array(
						'role'    => 'user',
						'content' => $prompt,
					),
				),
			);
		} else {
			$headers = array(
				'Authorization' => 'Bearer ' . $key,
				'Content-Type'  => 'application/json',
			);
			$body    = array(
				'model'    => $model,
				'messages' => array(
					array(
						'role'    => 'user',
						'content' => $prompt,
					),
				),
			);
			if ( 'openai' === $provider ) {
				$body['max_completion_tokens'] = 4000;
			} else {
				$body['max_tokens'] = 1200;
			}
		}

		$response = wp_remote_post(
			$providers[ $provider ]['url'],
			array(
				'timeout' => 90,
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'ai_lens_ask_failed', sprintf( /* translators: %s: error */ __( 'Could not reach the AI service: %s', 'ai-lens' ), $response->get_error_message() ) );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$json = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 ) {
			$message = '';
			if ( isset( $json['error']['message'] ) ) {
				$message = (string) $json['error']['message'];
			} elseif ( isset( $json['message'] ) && is_string( $json['message'] ) ) {
				$message = $json['message'];
			}
			return new WP_Error(
				'ai_lens_ask_http',
				/* translators: 1: HTTP status, 2: provider error message */
				sprintf( __( 'The AI service answered with an error (HTTP %1$d): %2$s', 'ai-lens' ), $code, '' !== $message ? $message : __( 'no details given', 'ai-lens' ) )
			);
		}

		$answer = '';
		if ( 'anthropic' === $provider && isset( $json['content'] ) && is_array( $json['content'] ) ) {
			foreach ( $json['content'] as $part ) {
				if ( isset( $part['type'], $part['text'] ) && 'text' === $part['type'] ) {
					$answer .= $part['text'];
				}
			}
		} elseif ( isset( $json['choices'][0]['message']['content'] ) ) {
			$answer = (string) $json['choices'][0]['message']['content'];
		}

		$parsed = self::parse_answer( $answer );
		if ( null === $parsed ) {
			return new WP_Error( 'ai_lens_ask_parse', __( 'The AI service replied, but not in the expected format. Try again or choose another model.', 'ai-lens' ) );
		}

		$parsed['provider'] = $providers[ $provider ]['label'];
		$parsed['model']    = $model;
		$parsed['time']     = time();
		return $parsed;
	}

	/**
	 * Asks through WordPress's own AI client (WordPress 7.0+).
	 *
	 * @param string $prompt Prompt.
	 * @return array|WP_Error
	 */
	private static function ask_wordpress( $prompt ) {
		if ( ! self::wordpress_ai_ready() ) {
			return new WP_Error( 'ai_lens_no_connector', __( 'No AI provider is connected in Settings > Connectors. Connect one there, or choose another service on the AI Lens Settings page.', 'ai-lens' ) );
		}
		$answer = wp_ai_client_prompt( $prompt )->using_max_tokens( 2000 )->generate_text();
		if ( is_wp_error( $answer ) ) {
			return new WP_Error( 'ai_lens_ask_wp', sprintf( /* translators: %s: error message */ __( 'WordPress AI returned an error: %s', 'ai-lens' ), $answer->get_error_message() ) );
		}
		$parsed = self::parse_answer( (string) $answer );
		if ( null === $parsed ) {
			return new WP_Error( 'ai_lens_ask_parse', __( 'The AI service replied, but not in the expected format. Try again or choose another model.', 'ai-lens' ) );
		}
		$parsed['provider'] = __( 'WordPress AI', 'ai-lens' );
		$parsed['model']    = __( 'the model chosen in Settings > Connectors', 'ai-lens' );
		$parsed['time']     = time();
		return $parsed;
	}

	/**
	 * Extracts and cleans the JSON answer.
	 *
	 * @param string $answer Raw model output.
	 * @return array|null
	 */
	public static function parse_answer( $answer ) {
		$start = strpos( $answer, '{' );
		$end   = strrpos( $answer, '}' );
		if ( false === $start || false === $end || $end <= $start ) {
			return null;
		}
		$data = json_decode( substr( $answer, $start, $end - $start + 1 ), true );
		if ( ! is_array( $data ) || empty( $data['summary'] ) ) {
			return null;
		}

		$list = function ( $key, $max ) use ( $data ) {
			$items = isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : array();
			$items = array_filter( array_map( fn( $item ) => is_string( $item ) ? sanitize_text_field( $item ) : '', $items ) );
			return array_slice( array_values( $items ), 0, $max );
		};

		return array(
			'summary'            => sanitize_textarea_field( (string) $data['summary'] ),
			'main_topic'         => isset( $data['main_topic'] ) ? sanitize_text_field( (string) $data['main_topic'] ) : '',
			'questions_answered' => $list( 'questions_answered', 5 ),
			'questions_missing'  => $list( 'questions_missing', 3 ),
			'clarity'            => isset( $data['clarity'] ) ? max( 1, min( 10, (int) $data['clarity'] ) ) : 0,
			'clarity_reason'     => isset( $data['clarity_reason'] ) ? sanitize_text_field( (string) $data['clarity_reason'] ) : '',
			'suggestions'        => $list( 'suggestions', 3 ),
		);
	}
}
