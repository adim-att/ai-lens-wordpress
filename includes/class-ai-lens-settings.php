<?php
/**
 * Settings storage.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and saves the plugin's settings (one option, an array).
 */
class AI_Lens_Settings {

	const OPTION     = 'ai_lens_settings';
	const KEY_OPTION = 'ai_lens_api_key';

	const MODE_ALLOW  = 'allow';
	const MODE_ROBOTS = 'robots';
	const MODE_BLOCK  = 'block';

	/**
	 * Per-request cache of the merged settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default settings. Activating the plugin changes nothing visible on the
	 * site: every bot is allowed, and features that add anything to pages
	 * (quick fixes, emails) start switched off.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Bot Access.
			'bots'            => array(),
			'noai_meta'       => false,
			// Content Controls.
			'hide_content'    => true,
			// Activity.
			'track_bots'      => true,
			'track_other'     => true,
			'track_referrals' => true,
			'retention_days'  => 90,
			'verify_ips'      => false,
			'block_fakes'     => false,
			'ip_source'       => 'remote',
			// Quick fixes.
			'quick_fixes'     => false,
			'fix_description' => true,
			'fix_og'          => true,
			'fix_schema'      => true,
			// AI content label.
			'ai_label'        => true,
			'label_position'  => 'bottom',
			'label_assisted'  => '',
			'label_generated' => '',
			// Weekly email.
			'weekly_email'    => false,
			'email_to'        => '',
			// Ask AI.
			'ask_provider'    => function_exists( 'wp_ai_client_prompt' ) ? 'wordpress' : 'anthropic',
			'ask_model'       => '',
			// Safety.
			'paused'          => false,
		);
	}

	/**
	 * Valid bot access modes.
	 *
	 * @return string[]
	 */
	public static function modes() {
		return array( self::MODE_ALLOW, self::MODE_ROBOTS, self::MODE_BLOCK );
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
		}
		return self::$cache;
	}

	/**
	 * Clears the per-request cache (after saving).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Saves a complete settings array directly (used by the Tools page).
	 *
	 * @param array $settings Settings.
	 */
	public static function save( $settings ) {
		update_option( self::OPTION, $settings );
		self::flush();
	}

	/**
	 * The access mode for one bot.
	 *
	 * @param string $token Bot token.
	 * @return string One of allow, robots, block.
	 */
	public static function bot_mode( $token ) {
		$settings = self::get();
		$bots     = AI_Lens_Bots::all();
		$mode     = isset( $settings['bots'][ $token ] ) ? $settings['bots'][ $token ] : self::MODE_ALLOW;

		if ( ! in_array( $mode, self::modes(), true ) ) {
			$mode = self::MODE_ALLOW;
		}
		if ( self::MODE_BLOCK === $mode && empty( $bots[ $token ]['ua'] ) ) {
			$mode = self::MODE_ROBOTS;
		}
		return $mode;
	}

	/**
	 * Sanitizes settings submitted from any AI Lens settings form.
	 *
	 * Several pages save the same option, so each form sends a hidden
	 * `_page` field and only that page's fields are updated.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		self::flush();
		$current = self::get();

		if ( ! is_array( $input ) ) {
			return $current;
		}

		$page = isset( $input['_page'] ) ? sanitize_key( $input['_page'] ) : '';

		if ( 'access' === $page ) {
			$current['bots']      = self::clean_bots( isset( $input['bots'] ) ? $input['bots'] : array() );
			$current['noai_meta'] = ! empty( $input['noai_meta'] );
			return $current;
		}

		if ( 'content' === $page ) {
			$current['hide_content'] = ! empty( $input['hide_content'] );
			return $current;
		}

		if ( 'settings' === $page ) {
			foreach ( array( 'track_bots', 'track_other', 'track_referrals', 'verify_ips', 'block_fakes', 'quick_fixes', 'fix_description', 'fix_og', 'fix_schema', 'ai_label', 'weekly_email' ) as $flag ) {
				$current[ $flag ] = ! empty( $input[ $flag ] );
			}
			$current['retention_days']  = self::clean_retention( isset( $input['retention_days'] ) ? $input['retention_days'] : 90 );
			$current['ip_source']       = self::clean_choice( isset( $input['ip_source'] ) ? $input['ip_source'] : '', array( 'remote', 'cloudflare', 'forwarded' ), 'remote' );
			$current['label_position']  = self::clean_choice( isset( $input['label_position'] ) ? $input['label_position'] : '', array( 'top', 'bottom' ), 'bottom' );
			$current['label_assisted']  = isset( $input['label_assisted'] ) ? sanitize_text_field( $input['label_assisted'] ) : '';
			$current['label_generated'] = isset( $input['label_generated'] ) ? sanitize_text_field( $input['label_generated'] ) : '';
			$current['email_to']        = isset( $input['email_to'] ) ? sanitize_email( $input['email_to'] ) : '';
			$current['ask_provider']    = self::clean_choice( isset( $input['ask_provider'] ) ? $input['ask_provider'] : '', array_keys( AI_Lens_Ask::providers() ), self::defaults()['ask_provider'] );
			$current['ask_model']       = isset( $input['ask_model'] ) ? preg_replace( '/[^A-Za-z0-9._:\/-]/', '', (string) $input['ask_model'] ) : '';
			return $current;
		}

		// No _page: a complete settings array. WordPress passes the
		// already-cleaned value through this filter a second time when the
		// stored option still equals its defaults, and code may call
		// update_option() directly. Clean it as a whole and keep it.
		$input = wp_parse_args( $input, self::defaults() );
		$clean = self::defaults();
		foreach ( $clean as $key => $default ) {
			if ( is_bool( $default ) ) {
				$clean[ $key ] = ! empty( $input[ $key ] );
			}
		}
		$clean['bots']            = self::clean_bots( $input['bots'] );
		$clean['retention_days']  = self::clean_retention( $input['retention_days'] );
		$clean['ip_source']       = self::clean_choice( $input['ip_source'], array( 'remote', 'cloudflare', 'forwarded' ), 'remote' );
		$clean['label_position']  = self::clean_choice( $input['label_position'], array( 'top', 'bottom' ), 'bottom' );
		$clean['label_assisted']  = sanitize_text_field( (string) $input['label_assisted'] );
		$clean['label_generated'] = sanitize_text_field( (string) $input['label_generated'] );
		$clean['email_to']        = sanitize_email( (string) $input['email_to'] );
		$clean['ask_provider']    = self::clean_choice( $input['ask_provider'], array_keys( AI_Lens_Ask::providers() ), self::defaults()['ask_provider'] );
		$clean['ask_model']       = preg_replace( '/[^A-Za-z0-9._:\/-]/', '', (string) $input['ask_model'] );
		return $clean;
	}

	/**
	 * Sanitizes the API key option. An empty submission keeps the saved key,
	 * so the key never has to be shown in the form again.
	 *
	 * @param mixed $input Submitted key.
	 * @return string
	 */
	public static function sanitize_key_option( $input ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php has verified the nonce.
		if ( ! empty( $_POST['ai_lens_api_key_remove'] ) ) {
			return '';
		}
		$input = is_string( $input ) ? trim( $input ) : '';
		if ( '' === $input ) {
			return (string) get_option( self::KEY_OPTION, '' );
		}
		return preg_replace( '/[^A-Za-z0-9._\-]/', '', $input );
	}

	/**
	 * Cleans a token => mode map against the known bot list.
	 *
	 * @param mixed $submitted Raw map.
	 * @return array<string, string>
	 */
	private static function clean_bots( $submitted ) {
		$submitted = is_array( $submitted ) ? $submitted : array();
		$clean     = array();

		foreach ( AI_Lens_Bots::all() as $token => $bot ) {
			$mode = isset( $submitted[ $token ] ) ? sanitize_key( $submitted[ $token ] ) : self::MODE_ALLOW;
			if ( ! in_array( $mode, self::modes(), true ) ) {
				$mode = self::MODE_ALLOW;
			}
			if ( self::MODE_BLOCK === $mode && empty( $bot['ua'] ) ) {
				$mode = self::MODE_ROBOTS;
			}
			$clean[ $token ] = $mode;
		}
		return $clean;
	}

	/**
	 * Allowed retention periods in days.
	 *
	 * @return int[]
	 */
	public static function retention_choices() {
		return array( 30, 60, 90, 180, 365 );
	}

	/**
	 * Cleans the retention setting.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	private static function clean_retention( $value ) {
		$value = (int) $value;
		return in_array( $value, self::retention_choices(), true ) ? $value : 90;
	}

	/**
	 * Returns $value if it is one of $allowed, else $default.
	 *
	 * @param mixed    $value   Value.
	 * @param string[] $allowed Allowed values.
	 * @param string   $default Fallback.
	 * @return string
	 */
	private static function clean_choice( $value, $allowed, $default ) {
		$value = sanitize_key( (string) $value );
		return in_array( $value, $allowed, true ) ? $value : $default;
	}
}
