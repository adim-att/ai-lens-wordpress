<?php
/**
 * Admin screens.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * The "AI Lens" section of the admin panel.
 */
class AI_Lens_Admin {

	const SLUG_SCAN     = 'ai-lens';
	const SLUG_SITE     = 'ai-lens-site';
	const SLUG_ACTIVITY = 'ai-lens-activity';
	const SLUG_ACCESS   = 'ai-lens-access';
	const SLUG_CONTENT  = 'ai-lens-content';
	const SLUG_SETTINGS = 'ai-lens-settings';
	const SLUG_TOOLS    = 'ai-lens-tools';

	/** Project home. */
	const REPO_URL = 'https://github.com/adim-att/ai-lens-wordpress';

	/**
	 * Hooks everything up.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_init', fn() => AI_Lens::safely( array( 'AI_Lens', 'maybe_upgrade' ) ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_ai_lens_scan', array( __CLASS__, 'handle_scan' ) );
		add_action( 'admin_post_ai_lens_ask', array( __CLASS__, 'handle_ask' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_meta_box' ) );
		AI_Lens_Admin_Pages::init();
		add_filter( 'plugin_action_links_' . plugin_basename( AI_LENS_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Adds the menu and its pages.
	 */
	public static function menu() {
		add_menu_page(
			__( 'AI Lens', 'ai-lens' ),
			__( 'AI Lens', 'ai-lens' ),
			'manage_options',
			self::SLUG_SCAN,
			array( __CLASS__, 'page_scan' ),
			'dashicons-visibility',
			81
		);
		foreach ( self::tabs() as $slug => $label ) {
			$callback = in_array( $slug, array( self::SLUG_SCAN, self::SLUG_ACCESS, self::SLUG_CONTENT ), true )
				? array( __CLASS__, self::page_method( $slug ) )
				: array( 'AI_Lens_Admin_Pages', self::page_method( $slug ) );
			add_submenu_page( self::SLUG_SCAN, $label, $label, 'manage_options', $slug, $callback );
		}
	}

	/**
	 * Registers the settings option.
	 */
	public static function register_settings() {
		register_setting(
			'ai_lens',
			AI_Lens_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'AI_Lens_Settings', 'sanitize' ),
			)
		);
		register_setting(
			'ai_lens',
			AI_Lens_Settings::KEY_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( 'AI_Lens_Settings', 'sanitize_key_option' ),
			)
		);
	}

	/**
	 * Loads CSS and JS on AI Lens pages only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'ai-lens' ) ) {
			return;
		}
		wp_enqueue_style( 'ai-lens-admin', AI_LENS_URL . 'assets/admin.css', array(), AI_LENS_VERSION );
		wp_enqueue_script( 'ai-lens-admin', AI_LENS_URL . 'assets/admin.js', array(), AI_LENS_VERSION, true );
	}

	/**
	 * Adds a "Scan" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG_SCAN ) ) . '">' . esc_html__( 'Scan', 'ai-lens' ) . '</a>' );
		return $links;
	}

	/* ------------------------------------------------------------------ */
	/* Shared layout                                                      */
	/* ------------------------------------------------------------------ */

	/**
	 * Page header with tabs.
	 *
	 * @param string $active Active page slug.
	 */
	public static function header( $active ) {
		$tabs = self::tabs();
		?>
		<div class="wrap ai-lens">
			<h1 class="ai-lens-title"><span class="dashicons dashicons-visibility" aria-hidden="true"></span> <?php esc_html_e( 'AI Lens', 'ai-lens' ); ?> <span class="ai-lens-beta"><?php esc_html_e( 'Beta', 'ai-lens' ); ?></span></h1>
			<p class="ai-lens-tagline"><?php esc_html_e( 'See your site the way AI sees it, and decide what AI may read.', 'ai-lens' ); ?></p>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="nav-tab <?php echo $slug === $active ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php if ( AI_Lens::is_safe_mode() ) : ?>
				<div class="notice notice-warning inline ai-lens-safe-notice"><p>
					<strong><?php esc_html_e( 'Safe mode is on.', 'ai-lens' ); ?></strong>
					<?php esc_html_e( 'AI Lens is not doing anything on your public site: no blocking, hiding, counting or quick fixes. Scans and settings still work.', 'ai-lens' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG_TOOLS ) ); ?>"><?php esc_html_e( 'Tools', 'ai-lens' ); ?></a>
				</p></div>
			<?php endif; ?>
		<?php
	}

	/**
	 * Admin pages in menu order.
	 *
	 * @return array<string, string> slug => label.
	 */
	public static function tabs() {
		return array(
			self::SLUG_SCAN     => __( 'Scan a page', 'ai-lens' ),
			self::SLUG_SITE     => __( 'Site Scan', 'ai-lens' ),
			self::SLUG_ACTIVITY => __( 'Activity', 'ai-lens' ),
			self::SLUG_ACCESS   => __( 'Bot Access', 'ai-lens' ),
			self::SLUG_CONTENT  => __( 'Content Controls', 'ai-lens' ),
			self::SLUG_SETTINGS => __( 'Settings', 'ai-lens' ),
			self::SLUG_TOOLS    => __( 'Tools', 'ai-lens' ),
		);
	}

	/**
	 * Method that renders a page.
	 *
	 * @param string $slug Page slug.
	 * @return string
	 */
	private static function page_method( $slug ) {
		$map = array(
			self::SLUG_SCAN     => 'page_scan',
			self::SLUG_SITE     => 'page_site',
			self::SLUG_ACTIVITY => 'page_activity',
			self::SLUG_ACCESS   => 'page_access',
			self::SLUG_CONTENT  => 'page_content',
			self::SLUG_SETTINGS => 'page_settings',
			self::SLUG_TOOLS    => 'page_tools',
		);
		return $map[ $slug ];
	}

	/**
	 * Page footer with credit.
	 */
	public static function footer() {
		?>
			<p class="ai-lens-credit">
				<?php
				printf(
					/* translators: 1: version, 2: link to the project on GitHub */
					esc_html__( 'AI Lens %1$s (beta), free and open source. %2$s', 'ai-lens' ),
					esc_html( AI_LENS_VERSION ),
					'<a href="' . esc_url( self::REPO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Source code, issues and documentation on GitHub', 'ai-lens' ) . '</a>'
				);
				?>
				<br />
				<?php esc_html_e( 'Beta software: so far tested on test sites only. Provided as is, without warranty. Keep backups and try new settings on a staging site first.', 'ai-lens' ); ?>
			</p>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------ */
	/* Scan page                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Transient key holding the current user's last report.
	 *
	 * @return string
	 */
	private static function report_key() {
		return 'ai_lens_report_' . get_current_user_id();
	}

	/**
	 * Runs a scan from the form, stores the result and redirects back.
	 */
	public static function handle_scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ai-lens' ), 403 );
		}
		check_admin_referer( 'ai_lens_scan' );

		$choice = isset( $_POST['ai_lens_url'] ) ? esc_url_raw( wp_unslash( $_POST['ai_lens_url'] ) ) : '';
		$custom = isset( $_POST['ai_lens_custom_url'] ) ? trim( esc_url_raw( wp_unslash( $_POST['ai_lens_custom_url'] ) ) ) : '';
		$bot    = isset( $_POST['ai_lens_bot'] ) ? sanitize_text_field( wp_unslash( $_POST['ai_lens_bot'] ) ) : 'GPTBot';

		$url = '' !== $custom ? $custom : $choice;
		if ( '' === $url ) {
			$url = home_url( '/' );
		}

		$report = AI_Lens_Scanner::scan( $url, $bot );
		if ( is_wp_error( $report ) ) {
			$report = array(
				'error' => $report->get_error_message(),
				'url'   => $url,
				'bot'   => $bot,
			);
		}
		set_transient( self::report_key(), $report, DAY_IN_SECONDS );

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG_SCAN . '#ai-lens-report' ) );
		exit;
	}

	/**
	 * Pages offered in the scan dropdown.
	 *
	 * @return array<string, string> URL => label.
	 */
	private static function scan_targets() {
		$targets = array( home_url( '/' ) => __( 'Home page', 'ai-lens' ) );

		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		$posts = get_posts(
			array(
				'post_type'      => array_values( $types ),
				'post_status'    => 'publish',
				'posts_per_page' => 40,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);
		foreach ( $posts as $post ) {
			$type_obj = get_post_type_object( $post->post_type );
			$label    = get_the_title( $post );
			$label    = '' === $label ? __( '(no title)', 'ai-lens' ) : $label;
			$targets[ get_permalink( $post ) ] = $label . ( $type_obj ? ' (' . $type_obj->labels->singular_name . ')' : '' );
		}
		return $targets;
	}

	/**
	 * The Scan page.
	 */
	public static function page_scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$report = get_transient( self::report_key() );
		$last   = is_array( $report ) && ! empty( $report['url'] ) ? $report['url'] : '';
		$bot    = is_array( $report ) && ! empty( $report['bot'] ) ? $report['bot'] : 'GPTBot';
		// "Scan in detail" links from the Site Scan page pass ?url=.
		$prefill = isset( $_GET['url'] ) ? esc_url_raw( wp_unslash( $_GET['url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$prefill = ( '' !== $prefill && AI_Lens_Scanner::is_own_url( $prefill ) ) ? $prefill : '';

		self::header( self::SLUG_SCAN );
		?>
		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'Scan a page', 'ai-lens' ); ?></h2>
			<p><?php esc_html_e( 'AI Lens loads the page twice, once as an AI crawler and once as a normal visitor, and shows you what the crawler can actually read. Most AI crawlers do not run JavaScript, so they only see the HTML your server sends.', 'ai-lens' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ai-lens-scan-form">
				<input type="hidden" name="action" value="ai_lens_scan" />
				<?php wp_nonce_field( 'ai_lens_scan' ); ?>
				<p>
					<label for="ai-lens-url"><strong><?php esc_html_e( 'Page', 'ai-lens' ); ?></strong></label><br />
					<select id="ai-lens-url" name="ai_lens_url">
						<?php foreach ( self::scan_targets() as $url => $label ) : ?>
							<option value="<?php echo esc_url( $url ); ?>" <?php selected( $url, $last ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="ai-lens-custom-url"><?php esc_html_e( 'Or paste any address on this site', 'ai-lens' ); ?></label><br />
					<input type="url" id="ai-lens-custom-url" name="ai_lens_custom_url" class="regular-text" value="<?php echo esc_attr( $prefill ); ?>" placeholder="<?php echo esc_attr( home_url( '/shop/' ) ); ?>" />
				</p>
				<p>
					<label for="ai-lens-bot"><strong><?php esc_html_e( 'Look through the eyes of', 'ai-lens' ); ?></strong></label><br />
					<select id="ai-lens-bot" name="ai_lens_bot">
						<?php foreach ( array_keys( AI_Lens_Scanner::simulated_agents() ) as $token ) : ?>
							<option value="<?php echo esc_attr( $token ); ?>" <?php selected( $token, $bot ); ?>><?php echo esc_html( $token ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p><button type="submit" class="button button-primary button-hero ai-lens-scan-button"><?php esc_html_e( 'Scan page', 'ai-lens' ); ?></button></p>
				<p class="description ai-lens-scanning" hidden><?php esc_html_e( 'Scanning... this can take up to 30 seconds.', 'ai-lens' ); ?></p>
			</form>
		</div>
		<?php
		if ( is_array( $report ) ) {
			self::render_report( $report );
		}
		self::footer();
	}

	/**
	 * Labels and order for finding levels.
	 *
	 * @return array<string, string>
	 */
	private static function levels() {
		return array(
			'critical' => __( 'Critical', 'ai-lens' ),
			'warning'  => __( 'Improve', 'ai-lens' ),
			'info'     => __( 'Note', 'ai-lens' ),
			'good'     => __( 'Good', 'ai-lens' ),
		);
	}

	/**
	 * Renders a scan report.
	 *
	 * @param array $r Report.
	 */
	private static function render_report( $r ) {
		echo '<div id="ai-lens-report">';

		if ( ! empty( $r['error'] ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $r['error'] ) . '</p></div></div>';
			return;
		}

		$levels = self::levels();
		$checks = $r['checks'];
		usort(
			$checks,
			function ( $a, $b ) use ( $levels ) {
				$order = array_keys( $levels );
				return array_search( $a['level'], $order, true ) - array_search( $b['level'], $order, true );
			}
		);
		$counts = array_fill_keys( array_keys( $levels ), 0 );
		foreach ( $checks as $check ) {
			++$counts[ $check['level'] ];
		}

		$score = $r['score'];
		$tone  = null === $score ? 'blocked' : ( $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'bad' ) );
		$page  = $r['page'];
		?>
		<div class="ai-lens-card ai-lens-summary">
			<div class="ai-lens-score ai-lens-score-<?php echo esc_attr( $tone ); ?>" style="--score: <?php echo esc_attr( null === $score ? 0 : $score ); ?>;">
				<span><?php echo null === $score ? '&#x1F6AB;' : esc_html( $score ); ?></span>
			</div>
			<div class="ai-lens-summary-text">
				<h2>
					<?php
					/* translators: %s: bot name */
					echo esc_html( sprintf( __( 'What %s sees', 'ai-lens' ), $r['bot'] ) );
					?>
				</h2>
				<p class="ai-lens-url"><a href="<?php echo esc_url( $r['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $r['url'] ); ?></a></p>
				<p class="ai-lens-meta">
					<?php
					/* translators: 1: HTTP status, 2: milliseconds, 3: date and time */
					echo esc_html( sprintf( __( 'HTTP %1$d · %2$s ms · scanned %3$s', 'ai-lens' ), $r['status'], number_format_i18n( $r['ms'] ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $r['time'] ) ) );
					?>
				</p>
				<p class="ai-lens-counts">
					<?php foreach ( $levels as $level => $label ) : ?>
						<span class="ai-lens-badge ai-lens-<?php echo esc_attr( $level ); ?>"><?php echo esc_html( $counts[ $level ] . ' ' . $label ); ?></span>
					<?php endforeach; ?>
				</p>
			</div>
			<?php if ( $page ) : ?>
				<div class="ai-lens-compare">
					<div><strong><?php echo esc_html( number_format_i18n( $page['words'] ) ); ?></strong><span><?php echo esc_html( sprintf( /* translators: %s: bot name */ __( 'words %s reads', 'ai-lens' ), $r['bot'] ) ); ?></span></div>
					<?php if ( isset( $r['human']['words'] ) ) : ?>
						<div><strong><?php echo esc_html( number_format_i18n( $r['human']['words'] ) ); ?></strong><span><?php esc_html_e( 'words a visitor gets', 'ai-lens' ); ?></span></div>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>

		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'Findings and fixes', 'ai-lens' ); ?></h2>
			<ul class="ai-lens-checks">
				<?php foreach ( $checks as $check ) : ?>
					<li class="ai-lens-check ai-lens-<?php echo esc_attr( $check['level'] ); ?>">
						<span class="ai-lens-badge ai-lens-<?php echo esc_attr( $check['level'] ); ?>"><?php echo esc_html( $levels[ $check['level'] ] ); ?></span>
						<div>
							<strong><?php echo esc_html( $check['title'] ); ?></strong>
							<?php if ( '' !== $check['detail'] ) : ?>
								<p><?php echo esc_html( $check['detail'] ); ?></p>
							<?php endif; ?>
							<?php if ( '' !== $check['fix'] ) : ?>
								<p class="ai-lens-fix"><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span> <?php echo esc_html( $check['fix'] ); ?></p>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>

		<?php if ( $page ) : ?>
			<div class="ai-lens-columns">
				<div class="ai-lens-card">
					<h2><?php esc_html_e( 'Page details', 'ai-lens' ); ?></h2>
					<table class="widefat striped ai-lens-details">
						<tbody>
							<?php
							$rows = array(
								__( 'Title', 'ai-lens' )           => $page['title'],
								__( 'Description', 'ai-lens' )     => $page['description'],
								__( 'Canonical URL', 'ai-lens' )   => $page['canonical'],
								__( 'Language', 'ai-lens' )        => $page['lang'],
								__( 'Robots tags', 'ai-lens' )     => trim( implode( '; ', $page['robots_meta'] ) . ( '' !== $r['x_robots'] ? '; X-Robots-Tag: ' . $r['x_robots'] : '' ), '; ' ),
								__( 'Structured data', 'ai-lens' ) => implode( ', ', $page['schema_types'] ),
								__( 'Headings', 'ai-lens' )        => sprintf( 'H1: %d · H2: %d', $page['h1'], $page['h2'] ),
								__( 'Images', 'ai-lens' )          => sprintf( /* translators: 1: total, 2: missing alt */ __( '%1$d total, %2$d without alt text', 'ai-lens' ), $page['images'], $page['images_noalt'] ),
								__( 'Links', 'ai-lens' )           => (string) $page['links'],
								__( 'Scripts', 'ai-lens' )         => (string) $page['scripts'],
							);
							foreach ( $rows as $label => $value ) :
								?>
								<tr>
									<th scope="row"><?php echo esc_html( $label ); ?></th>
									<td><?php echo '' === $value ? '<span class="ai-lens-missing">' . esc_html__( 'missing', 'ai-lens' ) . '</span>' : esc_html( $value ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<div class="ai-lens-card">
					<h2><?php esc_html_e( 'Heading outline', 'ai-lens' ); ?></h2>
					<?php if ( empty( $page['headings'] ) ) : ?>
						<p class="ai-lens-missing"><?php esc_html_e( 'No headings found.', 'ai-lens' ); ?></p>
					<?php else : ?>
						<ol class="ai-lens-outline">
							<?php foreach ( $page['headings'] as $heading ) : ?>
								<li class="ai-lens-h<?php echo esc_attr( $heading['level'] ); ?>"><span>H<?php echo esc_html( $heading['level'] ); ?></span> <?php echo esc_html( $heading['text'] ); ?></li>
							<?php endforeach; ?>
						</ol>
					<?php endif; ?>
				</div>
			</div>

			<div class="ai-lens-card">
				<h2>
					<?php
					/* translators: %s: bot name */
					echo esc_html( sprintf( __( 'Reading view: the text %s gets', 'ai-lens' ), $r['bot'] ) );
					?>
				</h2>
				<p class="description"><?php esc_html_e( 'This is your page with all design, scripts and images stripped away. If something important is missing here, AI does not know about it.', 'ai-lens' ); ?></p>
				<div class="ai-lens-reading">
					<?php if ( empty( $page['preview'] ) ) : ?>
						<p class="ai-lens-missing"><?php esc_html_e( 'Nothing readable.', 'ai-lens' ); ?></p>
					<?php else : ?>
						<?php foreach ( $page['preview'] as $block ) : ?>
							<div class="ai-lens-block ai-lens-tag-<?php echo esc_attr( $block['tag'] ); ?>"><code><?php echo esc_html( $block['tag'] ); ?></code> <?php echo esc_html( $block['text'] ); ?></div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>

			<?php self::render_ask( $r ); ?>
		<?php endif; ?>
		<?php
		echo '</div>';
	}

	/**
	 * The "Ask an AI about this page" card.
	 *
	 * @param array $r Report.
	 */
	private static function render_ask( $r ) {
		$providers = AI_Lens_Ask::providers();
		$settings  = AI_Lens_Settings::get();
		$provider  = $providers[ AI_Lens_Ask::provider() ];
		?>
		<div class="ai-lens-card ai-lens-ask" id="ai-lens-ask">
			<h2><span class="dashicons dashicons-format-chat" aria-hidden="true"></span> <?php esc_html_e( 'Ask an AI about this page', 'ai-lens' ); ?></h2>
			<?php if ( ! AI_Lens_Ask::is_configured() ) : ?>
				<p><?php esc_html_e( 'See how an AI assistant would summarise this page, which questions it answers, and what is missing.', 'ai-lens' ); ?></p>
				<p>
					<?php
					if ( 'wordpress' === AI_Lens_Ask::provider() ) {
						esc_html_e( 'Connect an AI provider in Settings > Connectors (WordPress 7.0 and newer), or choose another service with your own API key on the AI Lens Settings page.', 'ai-lens' );
					} else {
						esc_html_e( 'Add an API key from Anthropic, OpenAI or Mistral on the Settings page to use this. Each question costs a fraction of a cent on your own account.', 'ai-lens' );
					}
					?>
				</p>
				<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG_SETTINGS . '#ai-lens-ask-settings' ) ); ?>"><?php esc_html_e( 'Set up', 'ai-lens' ); ?></a></p>
			<?php else : ?>
				<?php if ( ! empty( $r['ask_error'] ) ) : ?>
					<div class="notice notice-error inline"><p><?php echo esc_html( $r['ask_error'] ); ?></p></div>
				<?php endif; ?>
				<?php if ( ! empty( $r['ask'] ) ) : ?>
					<?php $a = $r['ask']; ?>
					<div class="ai-lens-answer">
						<p class="ai-lens-answer-summary"><?php echo esc_html( $a['summary'] ); ?></p>
						<div class="ai-lens-answer-grid">
							<?php if ( $a['clarity'] ) : ?>
								<div class="ai-lens-clarity"><strong><?php echo esc_html( $a['clarity'] ); ?>/10</strong><span><?php esc_html_e( 'clarity for AI', 'ai-lens' ); ?></span><?php if ( '' !== $a['clarity_reason'] ) : ?><em><?php echo esc_html( $a['clarity_reason'] ); ?></em><?php endif; ?></div>
							<?php endif; ?>
							<?php if ( $a['questions_answered'] ) : ?>
								<div><h3><?php esc_html_e( 'Questions it answers', 'ai-lens' ); ?></h3><ul><?php foreach ( $a['questions_answered'] as $q ) : ?><li><?php echo esc_html( $q ); ?></li><?php endforeach; ?></ul></div>
							<?php endif; ?>
							<?php if ( $a['questions_missing'] ) : ?>
								<div><h3><?php esc_html_e( 'Questions readers may ask that it does not answer', 'ai-lens' ); ?></h3><ul><?php foreach ( $a['questions_missing'] as $q ) : ?><li><?php echo esc_html( $q ); ?></li><?php endforeach; ?></ul></div>
							<?php endif; ?>
							<?php if ( $a['suggestions'] ) : ?>
								<div><h3><?php esc_html_e( 'Suggestions', 'ai-lens' ); ?></h3><ul><?php foreach ( $a['suggestions'] as $q ) : ?><li><?php echo esc_html( $q ); ?></li><?php endforeach; ?></ul></div>
							<?php endif; ?>
						</div>
						<p class="description">
							<?php
							/* translators: 1: provider, 2: model */
							echo esc_html( sprintf( __( 'Answer from %1$s, model %2$s. AI answers can be wrong; treat them as a second opinion.', 'ai-lens' ), $a['provider'], $a['model'] ) );
							?>
						</p>
					</div>
				<?php else : ?>
					<p><?php esc_html_e( 'See how an AI assistant would summarise this page, which questions it answers, and what is missing.', 'ai-lens' ); ?></p>
				<?php endif; ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ai-lens-ask-form">
					<input type="hidden" name="action" value="ai_lens_ask" />
					<?php wp_nonce_field( 'ai_lens_ask' ); ?>
					<button type="submit" class="button button-secondary"><?php echo ! empty( $r['ask'] ) ? esc_html__( 'Ask again', 'ai-lens' ) : esc_html__( 'Ask the AI', 'ai-lens' ); ?></button>
					<span class="description">
						<?php
						/* translators: %s: provider name */
						echo esc_html( sprintf( __( 'Sends the reading-view text above (nothing else) to %s using your API key.', 'ai-lens' ), $provider['label'] ) );
						?>
					</span>
					<p class="description ai-lens-asking" hidden><?php esc_html_e( 'Asking... this can take up to a minute.', 'ai-lens' ); ?></p>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Sends the last report's page text to the AI service.
	 */
	public static function handle_ask() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ai-lens' ), 403 );
		}
		check_admin_referer( 'ai_lens_ask' );

		$report = get_transient( self::report_key() );
		if ( is_array( $report ) && ! empty( $report['page'] ) ) {
			$answer = AI_Lens::safely(
				fn() => AI_Lens_Ask::ask( $report['url'], $report['page']['title'], AI_Lens_Ask::page_text( $report['page'] ) ),
				new WP_Error( 'ai_lens_ask_crash', __( 'Something went wrong while asking the AI. Details are on the Tools page.', 'ai-lens' ) )
			);
			unset( $report['ask'], $report['ask_error'] );
			if ( is_wp_error( $answer ) ) {
				$report['ask_error'] = $answer->get_error_message();
			} else {
				$report['ask'] = $answer;
			}
			set_transient( self::report_key(), $report, DAY_IN_SECONDS );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG_SCAN . '#ai-lens-ask' ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Bot Access page                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * The Bot Access page.
	 */
	public static function page_access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings     = AI_Lens_Settings::get();
		$types        = AI_Lens_Bots::type_labels();
		$public       = (bool) get_option( 'blog_public' );
		$option       = AI_Lens_Settings::OPTION;
		$mode_labels  = array(
			AI_Lens_Settings::MODE_ALLOW  => __( 'Allow', 'ai-lens' ),
			AI_Lens_Settings::MODE_ROBOTS => __( 'Ask not to crawl (robots.txt)', 'ai-lens' ),
			AI_Lens_Settings::MODE_BLOCK  => __( 'Block (robots.txt + 403)', 'ai-lens' ),
		);

		self::header( self::SLUG_ACCESS );
		settings_errors();

		if ( ! $public ) {
			?>
			<div class="notice notice-info inline"><p>
				<?php esc_html_e( '"Discourage search engines" is on in Settings > Reading, so your robots.txt already asks every crawler to stay away.', 'ai-lens' ); ?>
			</p></div>
			<?php
		}
		?>
		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'Which AI bots may read your site?', 'ai-lens' ); ?></h2>
			<ul class="ai-lens-explain">
				<li><strong><?php esc_html_e( 'Allow:', 'ai-lens' ); ?></strong> <?php esc_html_e( 'the bot can read your site as normal.', 'ai-lens' ); ?></li>
				<li><strong><?php esc_html_e( 'Ask not to crawl:', 'ai-lens' ); ?></strong> <?php esc_html_e( 'adds a rule to robots.txt. The major AI companies say they respect it, but it is a request, not a lock.', 'ai-lens' ); ?></li>
				<li><strong><?php esc_html_e( 'Block:', 'ai-lens' ); ?></strong> <?php esc_html_e( 'the robots.txt rule, plus your server answers the bot with "403 Forbidden". Bots that hide their identity cannot be recognised by any plugin.', 'ai-lens' ); ?></li>
			</ul>
			<p class="description"><?php esc_html_e( 'Search engines (Googlebot, Bingbot) are never affected, so your normal search rankings stay safe. Blocking "AI search" and "AI assistant" bots means your site will not be cited in those AI answers.', 'ai-lens' ); ?></p>

			<p class="ai-lens-presets">
				<strong><?php esc_html_e( 'Quick presets:', 'ai-lens' ); ?></strong>
				<button type="button" class="button" data-ai-lens-preset="allow-all"><?php esc_html_e( 'Allow everything', 'ai-lens' ); ?></button>
				<button type="button" class="button" data-ai-lens-preset="no-training"><?php esc_html_e( 'Block training, allow AI search', 'ai-lens' ); ?></button>
				<button type="button" class="button" data-ai-lens-preset="block-all"><?php esc_html_e( 'Block all AI', 'ai-lens' ); ?></button>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( 'ai_lens' ); ?>
				<input type="hidden" name="<?php echo esc_attr( $option ); ?>[_page]" value="access" />
				<table class="widefat striped ai-lens-bots">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Bot', 'ai-lens' ); ?></th>
							<th><?php esc_html_e( 'Purpose', 'ai-lens' ); ?></th>
							<th><?php esc_html_e( 'What it does', 'ai-lens' ); ?></th>
							<th><?php esc_html_e( 'Access', 'ai-lens' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( AI_Lens_Bots::all() as $token => $bot ) : ?>
							<?php $mode = AI_Lens_Settings::bot_mode( $token ); ?>
							<tr>
								<td><strong><?php echo esc_html( $token ); ?></strong><br /><span class="description"><?php echo esc_html( $bot['operator'] ); ?></span></td>
								<td><span class="ai-lens-type ai-lens-type-<?php echo esc_attr( $bot['type'] ); ?>"><?php echo esc_html( isset( $types[ $bot['type'] ] ) ? $types[ $bot['type'] ] : $bot['type'] ); ?></span></td>
								<td><?php echo esc_html( $bot['desc'] ); ?></td>
								<td>
									<select name="<?php echo esc_attr( $option . '[bots][' . $token . ']' ); ?>" data-ai-lens-type="<?php echo esc_attr( $bot['type'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: bot name */ __( 'Access for %s', 'ai-lens' ), $token ) ); ?>">
										<?php foreach ( $mode_labels as $value => $label ) : ?>
											<?php
											if ( AI_Lens_Settings::MODE_BLOCK === $value && empty( $bot['ua'] ) ) {
												continue;
											}
											?>
											<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $mode, $value ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<p>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[noai_meta]" value="1" <?php checked( ! empty( $settings['noai_meta'] ) ); ?> />
						<?php esc_html_e( 'Add "noai, noimageai" to every page\'s robots meta tag', 'ai-lens' ); ?>
					</label><br />
					<span class="description"><?php esc_html_e( 'An extra, unofficial signal that some AI tools and image sites respect. It does not affect search engines.', 'ai-lens' ); ?></span>
				</p>

				<?php submit_button( __( 'Save bot access', 'ai-lens' ) ); ?>
			</form>
		</div>

		<?php
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$live      = AI_Lens_Protection::live_robots();
		$rules     = AI_Lens_Protection::robots_rules( $public, $live['body'] );
		$subfolder = AI_Lens_Protection::subfolder();
		$root_url  = AI_Lens_Protection::root_robots_url();
		$seo       = AI_Lens_Quick_Fixes::seo_plugin();
		?>
		<div class="ai-lens-card" id="ai-lens-robots">
			<h2><?php esc_html_e( 'robots.txt', 'ai-lens' ); ?></h2>
			<p class="description"><?php esc_html_e( 'AI Lens never creates, edits or deletes a robots.txt file. Its rules are added to the version WordPress builds on the fly, and disappear as soon as AI Lens is deactivated.', 'ai-lens' ); ?></p>

			<?php if ( '' === $rules ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'AI Lens adds nothing to robots.txt right now: every AI bot is allowed and no page is blocked.', 'ai-lens' ); ?></p></div>
			<?php elseif ( $live['has_rules'] ) : ?>
				<div class="notice notice-success inline"><p>
					<?php
					/* translators: %s: robots.txt address */
					echo esc_html( sprintf( __( 'Live: AI Lens\'s rules are in %s, where crawlers read them.', 'ai-lens' ), $root_url ) );
					?>
				</p></div>
			<?php else : ?>
				<div class="notice notice-warning inline"><p>
					<strong><?php esc_html_e( 'Not live: crawlers do not see AI Lens\'s rules yet.', 'ai-lens' ); ?></strong>
					<?php
					if ( '' !== $subfolder ) {
						/* translators: 1: subfolder, 2: robots.txt address */
						echo esc_html( sprintf( __( 'WordPress lives in the subfolder %1$s, but crawlers only read robots.txt at the top of the domain (%2$s), which WordPress cannot provide. Copy the rules below into a robots.txt file at the top of the domain, or use "Block", which works without robots.txt.', 'ai-lens' ), $subfolder, $root_url ) );
					} elseif ( AI_Lens_Protection::has_physical_robots() ) {
						esc_html_e( 'Your site has a robots.txt file, which the web server sends instead of the version WordPress builds. AI Lens leaves your file untouched. Copy the rules below into it, or delete the file to let WordPress and AI Lens manage it. "Block" works either way.', 'ai-lens' );
					} elseif ( ! $live['fetched'] || 200 !== $live['code'] ) {
						/* translators: %d: HTTP status code */
						echo esc_html( sprintf( __( 'AI Lens could not read your robots.txt (HTTP %d). Your host\'s security may be blocking the request; open it in your browser to check.', 'ai-lens' ), $live['code'] ) );
					} else {
						esc_html_e( 'Another plugin may be replacing robots.txt completely, or a cache or CDN may be serving an old copy. Clear your caches and reload this page.', 'ai-lens' );
					}
					?>
				</p></div>
			<?php endif; ?>

			<?php if ( '' !== $seo ) : ?>
				<p>
					<?php
					/* translators: %s: SEO plugin name */
					echo esc_html( sprintf( __( '%s also manages robots.txt. AI Lens adds its rules after its rules and copies your general rules into its own section, so nothing of theirs is lost. Where both mention the same bot, crawlers combine the rules and the stricter one wins for each page.', 'ai-lens' ), $seo ) );
					?>
				</p>
			<?php endif; ?>

			<?php if ( '' !== $rules ) : ?>
				<h3><?php esc_html_e( 'Rules AI Lens adds', 'ai-lens' ); ?></h3>
				<pre class="ai-lens-pre"><?php echo esc_html( $rules ); ?></pre>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( $root_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open your live robots.txt', 'ai-lens' ); ?></a></p>
		</div>
		<?php
		self::footer();
	}

	/* ------------------------------------------------------------------ */
	/* Content Controls page                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * The Content Controls page.
	 */
	public static function page_content() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = AI_Lens_Settings::get();
		$option   = AI_Lens_Settings::OPTION;
		$blocked  = AI_Lens_Protection::blocked_post_ids();

		self::header( self::SLUG_CONTENT );
		settings_errors();
		?>
		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'Show AI only what you choose', 'ai-lens' ); ?></h2>
			<p><?php esc_html_e( 'Keep parts of a page visible to people but invisible to AI bots, for example prices, contact details or premium content.', 'ai-lens' ); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields( 'ai_lens' ); ?>
				<input type="hidden" name="<?php echo esc_attr( $option ); ?>[_page]" value="content" />
				<label>
					<input type="checkbox" name="<?php echo esc_attr( $option ); ?>[hide_content]" value="1" <?php checked( ! empty( $settings['hide_content'] ) ); ?> />
					<?php esc_html_e( 'Hide marked content from AI bots', 'ai-lens' ); ?>
				</label>
				<?php submit_button( __( 'Save', 'ai-lens' ) ); ?>
			</form>
		</div>

		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'How to mark content', 'ai-lens' ); ?></h2>
			<ol class="ai-lens-howto">
				<li>
					<strong><?php esc_html_e( 'Hide a block', 'ai-lens' ); ?></strong><br />
					<?php esc_html_e( 'In the block editor, select the block (a paragraph, image, group...), open Advanced in the sidebar and add this to "Additional CSS class(es)":', 'ai-lens' ); ?>
					<code><?php echo esc_html( AI_Lens_Protection::HIDE_CLASS ); ?></code>
				</li>
				<li>
					<strong><?php esc_html_e( 'Hide part of the text', 'ai-lens' ); ?></strong><br />
					<?php esc_html_e( 'Wrap it in the shortcode (works in classic editor and page builders too):', 'ai-lens' ); ?>
					<code>[ailens_hide]<?php esc_html_e( 'Only people will see this.', 'ai-lens' ); ?>[/ailens_hide]</code>
				</li>
				<li>
					<strong><?php esc_html_e( 'Block a whole page', 'ai-lens' ); ?></strong><br />
					<?php esc_html_e( 'Tick "Block AI bots from this page" in the AI Lens box of the page editor. AI bots get "403 Forbidden", the page is added to robots.txt and it gets noai tags.', 'ai-lens' ); ?>
				</li>
			</ol>
			<p class="description"><?php esc_html_e( 'Use the Scan page afterwards to check the result: the reading view shows exactly what is left for AI.', 'ai-lens' ); ?></p>
		</div>

		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'Pages blocked from AI bots', 'ai-lens' ); ?></h2>
			<?php if ( empty( $blocked ) ) : ?>
				<p><?php esc_html_e( 'None yet.', 'ai-lens' ); ?></p>
			<?php else : ?>
				<ul class="ai-lens-blocked">
					<?php foreach ( $blocked as $id ) : ?>
						<li><a href="<?php echo esc_url( (string) get_edit_post_link( $id ) ); ?>"><?php echo esc_html( get_the_title( $id ) ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>

		<div class="ai-lens-card ai-lens-good-to-know">
			<h2><?php esc_html_e( 'Good to know', 'ai-lens' ); ?></h2>
			<ul>
				<li><?php esc_html_e( 'Only recognised AI bots are affected. Googlebot and Bingbot always see the full page, so this is not "cloaking" in the eyes of search engines. That also means Google\'s own AI features, which use Googlebot, still see hidden content.', 'ai-lens' ); ?></li>
				<li><?php esc_html_e( 'Pages that hide content are not saved by page-caching plugins that respect the standard DONOTCACHEPAGE flag (WP Super Cache, W3 Total Cache, WP Rocket and most others). If you use server or CDN caching (Cloudflare, Varnish, LiteSpeed), check the result with a scan.', 'ai-lens' ); ?></li>
				<li><?php esc_html_e( 'Hiding keeps content away from bots that identify themselves. Anything published on the open web can still be copied by bots that pretend to be browsers.', 'ai-lens' ); ?></li>
			</ul>
		</div>
		<?php
		self::footer();
	}

	/* ------------------------------------------------------------------ */
	/* Editor meta box                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Adds the AI Lens box to public post types.
	 */
	public static function add_meta_box() {
		$types = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );
		add_meta_box( 'ai-lens', __( 'AI Lens', 'ai-lens' ), array( __CLASS__, 'render_meta_box' ), array_values( $types ), 'side', 'low' );
	}

	/**
	 * Renders the meta box.
	 *
	 * @param WP_Post $post Post.
	 */
	public static function render_meta_box( $post ) {
		wp_nonce_field( 'ai_lens_meta', 'ai_lens_meta_nonce' );
		$checked = AI_Lens_Protection::is_post_blocked( $post->ID );
		?>
		<label>
			<input type="checkbox" name="ai_lens_block" value="1" <?php checked( $checked ); ?> />
			<?php esc_html_e( 'Block AI bots from this page', 'ai-lens' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'People and search engines still see it.', 'ai-lens' ); ?></p>
		<p>
			<label for="ai-lens-label"><strong><?php esc_html_e( 'AI content label', 'ai-lens' ); ?></strong></label><br />
			<select id="ai-lens-label" name="ai_lens_ai_label">
				<option value=""><?php esc_html_e( 'None', 'ai-lens' ); ?></option>
				<option value="assisted" <?php selected( AI_Lens_Label::get( $post->ID ), 'assisted' ); ?>><?php esc_html_e( 'Written with AI help', 'ai-lens' ); ?></option>
				<option value="generated" <?php selected( AI_Lens_Label::get( $post->ID ), 'generated' ); ?>><?php esc_html_e( 'Generated by AI', 'ai-lens' ); ?></option>
			</select>
		</p>
		<?php
	}

	/**
	 * Saves the meta box.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_meta_box( $post_id ) {
		if ( ! isset( $_POST['ai_lens_meta_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['ai_lens_meta_nonce'] ) ), 'ai_lens_meta' ) ) {
			return;
		}
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( ! empty( $_POST['ai_lens_block'] ) ) {
			update_post_meta( $post_id, AI_Lens_Protection::META_BLOCK, '1' );
		} else {
			delete_post_meta( $post_id, AI_Lens_Protection::META_BLOCK );
		}
		$label = isset( $_POST['ai_lens_ai_label'] ) ? sanitize_key( wp_unslash( $_POST['ai_lens_ai_label'] ) ) : '';
		if ( array_key_exists( $label, AI_Lens_Label::types() ) ) {
			update_post_meta( $post_id, AI_Lens_Label::META, $label );
		} else {
			delete_post_meta( $post_id, AI_Lens_Label::META );
		}
	}
}
