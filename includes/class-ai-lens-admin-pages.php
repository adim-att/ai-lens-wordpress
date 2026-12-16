<?php
/**
 * Admin pages: Site Scan, Activity, Settings, Tools.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * The newer AI Lens admin pages and their form handlers.
 */
class AI_Lens_Admin_Pages {

	/**
	 * Hooks up form handlers.
	 */
	public static function init() {
		add_action( 'admin_post_ai_lens_site_scan', array( __CLASS__, 'handle_site_scan' ) );
		add_action( 'wp_ajax_ai_lens_site_scan_step', array( __CLASS__, 'ajax_site_scan_step' ) );
		add_action( 'admin_post_ai_lens_tool', array( __CLASS__, 'handle_tool' ) );
	}

	/**
	 * Checks permission and nonce for a form action.
	 *
	 * @param string $nonce Nonce action.
	 */
	private static function guard( $nonce ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ai-lens' ), 403 );
		}
		check_admin_referer( $nonce );
	}

	/**
	 * Redirects back to a page with a notice code.
	 *
	 * @param string $slug   Page slug.
	 * @param string $notice Notice code.
	 */
	private static function back( $slug, $notice = '' ) {
		$url = admin_url( 'admin.php?page=' . $slug );
		if ( '' !== $notice ) {
			$url = add_query_arg( 'ai_lens_notice', $notice, $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Shows a notice passed by back().
	 *
	 * @param array<string, string> $messages Code => message.
	 */
	private static function notice( $messages ) {
		$code = isset( $_GET['ai_lens_notice'] ) ? sanitize_key( wp_unslash( $_GET['ai_lens_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $messages[ $code ] ) ) {
			$error = 0 === strpos( $code, 'err' );
			echo '<div class="notice ' . ( $error ? 'notice-error' : 'notice-success' ) . ' inline is-dismissible"><p>' . esc_html( $messages[ $code ] ) . '</p></div>';
		}
	}

	/* ------------------------------------------------------------------ */
	/* Site Scan                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Starts or stops a site scan.
	 */
	public static function handle_site_scan() {
		self::guard( 'ai_lens_site_scan' );
		check_admin_referer( 'ai_lens_site_scan' );
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$bot = isset( $_POST['bot'] ) ? sanitize_text_field( wp_unslash( $_POST['bot'] ) ) : 'GPTBot';

		if ( 'start' === $do ) {
			AI_Lens_Site_Scan::start( $bot );
		} elseif ( 'stop' === $do ) {
			AI_Lens_Site_Scan::stop();
		}
		self::back( AI_Lens_Admin::SLUG_SITE );
	}

	/**
	 * Scans the next pages while the Site Scan page is open.
	 */
	public static function ajax_site_scan_step() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		check_ajax_referer( 'ai_lens_site_scan_step' );

		$state = AI_Lens::safely( fn() => AI_Lens_Site_Scan::process_batch( 2 ), AI_Lens_Site_Scan::state() );
		wp_send_json_success(
			array(
				'status' => $state['status'],
				'done'   => count( $state['results'] ),
				'total'  => (int) $state['total'],
			)
		);
	}

	/**
	 * The Site Scan page.
	 */
	public static function page_site() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$state   = AI_Lens_Site_Scan::state();
		$results = $state['results'];
		uasort(
			$results,
			function ( $a, $b ) {
				$sa = null === $a['score'] ? 101 : $a['score'];
				$sb = null === $b['score'] ? 101 : $b['score'];
				return $sa <=> $sb;
			}
		);
		$running = 'running' === $state['status'];
		$average = AI_Lens_Site_Scan::average( $state );

		AI_Lens_Admin::header( AI_Lens_Admin::SLUG_SITE );
		?>
		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'Scan your whole site', 'ai-lens' ); ?></h2>
			<p>
				<?php
				printf(
					/* translators: %d: maximum number of pages */
					esc_html__( 'Checks your home page and up to %d of your most recently updated posts and pages, a few at a time, and ranks them from weakest to strongest for AI. Pages are scanned quickly while this page is open, and more slowly in the background if you leave.', 'ai-lens' ),
					(int) AI_Lens_Site_Scan::MAX_PAGES - 1
				);
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="ai_lens_site_scan" />
				<?php wp_nonce_field( 'ai_lens_site_scan' ); ?>
				<?php if ( $running ) : ?>
					<input type="hidden" name="do" value="stop" />
					<div class="ai-lens-progress" data-ai-lens-site-scan data-nonce="<?php echo esc_attr( wp_create_nonce( 'ai_lens_site_scan_step' ) ); ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">
						<div class="ai-lens-progress-bar"><span style="width: <?php echo esc_attr( $state['total'] ? round( 100 * count( $state['results'] ) / $state['total'] ) : 0 ); ?>%"></span></div>
						<p class="ai-lens-progress-text">
							<?php
							/* translators: 1: pages done, 2: total pages */
							echo esc_html( sprintf( __( '%1$d of %2$d pages scanned', 'ai-lens' ), count( $state['results'] ), $state['total'] ) );
							?>
						</p>
					</div>
					<?php submit_button( __( 'Stop scan', 'ai-lens' ), 'secondary', 'submit', false ); ?>
				<?php else : ?>
					<input type="hidden" name="do" value="start" />
					<label for="ai-lens-site-bot"><?php esc_html_e( 'Look through the eyes of', 'ai-lens' ); ?></label>
					<select id="ai-lens-site-bot" name="bot">
						<?php foreach ( array_keys( AI_Lens_Scanner::simulated_agents() ) as $token ) : ?>
							<option value="<?php echo esc_attr( $token ); ?>" <?php selected( $token, $state['bot'] ); ?>><?php echo esc_html( $token ); ?></option>
						<?php endforeach; ?>
					</select>
					<?php submit_button( $results ? __( 'Scan again', 'ai-lens' ) : __( 'Start site scan', 'ai-lens' ), 'primary', 'submit', false ); ?>
				<?php endif; ?>
			</form>
		</div>

		<?php if ( $results ) : ?>
			<div class="ai-lens-card">
				<h2>
					<?php
					if ( null !== $average ) {
						/* translators: 1: average score, 2: bot name */
						echo esc_html( sprintf( __( 'Average score %1$d for %2$s', 'ai-lens' ), $average, $state['bot'] ) );
					} else {
						esc_html_e( 'Results', 'ai-lens' );
					}
					?>
				</h2>
				<?php if ( $state['finished'] ) : ?>
					<p class="description">
						<?php
						/* translators: %s: date and time */
						echo esc_html( sprintf( __( 'Finished %s. Weakest pages first.', 'ai-lens' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $state['finished'] ) ) );
						?>
					</p>
				<?php endif; ?>
				<table class="widefat striped ai-lens-site-results">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Score', 'ai-lens' ); ?></th>
							<th><?php esc_html_e( 'Page', 'ai-lens' ); ?></th>
							<th><?php esc_html_e( 'Words', 'ai-lens' ); ?></th>
							<th><?php esc_html_e( 'Problems', 'ai-lens' ); ?></th>
							<th><?php esc_html_e( 'Main issue', 'ai-lens' ); ?></th>
							<th></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $results as $url => $result ) : ?>
							<?php
							$score = $result['score'];
							$tone  = null === $score ? 'blocked' : ( $score >= 80 ? 'good' : ( $score >= 50 ? 'ok' : 'bad' ) );
							?>
							<tr>
								<td><span class="ai-lens-pill ai-lens-pill-<?php echo esc_attr( $tone ); ?>"><?php echo null === $score ? '&#x1F6AB;' : esc_html( $score ); ?></span></td>
								<td><strong><?php echo esc_html( $result['title'] ); ?></strong><br /><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener" class="ai-lens-small"><?php echo esc_html( $url ); ?></a></td>
								<td><?php echo esc_html( number_format_i18n( $result['words'] ) ); ?></td>
								<td>
									<?php if ( $result['critical'] ) : ?>
										<span class="ai-lens-badge ai-lens-critical"><?php echo esc_html( $result['critical'] ); ?></span>
									<?php endif; ?>
									<?php if ( $result['warnings'] ) : ?>
										<span class="ai-lens-badge ai-lens-warning"><?php echo esc_html( $result['warnings'] ); ?></span>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $result['issue'] ); ?></td>
								<td><a class="button button-small" href="<?php echo esc_url( add_query_arg( array( 'page' => AI_Lens_Admin::SLUG_SCAN, 'url' => rawurlencode( $url ) ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Details', 'ai-lens' ); ?></a></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
		<?php
		AI_Lens_Admin::footer();
	}

	/* ------------------------------------------------------------------ */
	/* Activity                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Renders a small bar chart.
	 *
	 * @param array<string, int> $days  Y-m-d => value.
	 * @param string             $label Accessible label.
	 * @param string             $class Extra CSS class.
	 */
	private static function bars( $days, $label, $class = '' ) {
		$max = max( 1, max( $days ) );
		echo '<div class="ai-lens-bars ' . esc_attr( $class ) . '" role="img" aria-label="' . esc_attr( $label ) . '">';
		foreach ( $days as $day => $value ) {
			$height = $value ? max( 3, round( 100 * $value / $max ) ) : 0;
			/* translators: 1: date, 2: number */
			$title = sprintf( __( '%1$s: %2$s', 'ai-lens' ), wp_date( get_option( 'date_format' ), strtotime( $day . ' 12:00:00 UTC' ) ), number_format_i18n( $value ) );
			echo '<span title="' . esc_attr( $title ) . '"><i style="height:' . esc_attr( $height ) . '%"></i></span>';
		}
		echo '</div>';
	}

	/**
	 * The Activity page.
	 */
	public static function page_activity() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$period = isset( $_GET['period'] ) ? (int) $_GET['period'] : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$period = in_array( $period, array( 7, 30, 90 ), true ) ? $period : 30;
		$since  = AI_Lens_DB::since( $period );
		$table  = AI_Lens_DB::table_exists();

		$settings = AI_Lens_Settings::get();
		$bots     = $table ? AI_Lens_DB::by_name( 'bot', $since ) : array();
		$blocked  = $table ? AI_Lens_DB::by_name( 'blocked', $since ) : array();
		$fakes    = $table ? AI_Lens_DB::by_name( 'fake', $since ) : array();
		$refs     = $table ? AI_Lens_DB::by_name( 'ref', $since ) : array();
		$others   = $table ? AI_Lens_DB::by_name( 'other', $since, 30 ) : array();
		$first    = $table ? AI_Lens_DB::first_seen( 'other' ) : array();
		$types    = AI_Lens_Bots::type_labels();
		$registry = AI_Lens_Bots::all();

		AI_Lens_Admin::header( AI_Lens_Admin::SLUG_ACTIVITY );

		if ( ! $table ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'The AI Lens statistics table is missing, so visits are not being counted. Use "Repair database table" on the Tools page.', 'ai-lens' ) . '</p></div>';
		}
		if ( empty( $settings['track_bots'] ) && empty( $settings['track_referrals'] ) ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Counting is switched off on the Settings page.', 'ai-lens' ) . '</p></div>';
		}
		if ( 'remote' === $settings['ip_source'] && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && ! empty( $settings['verify_ips'] ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Your site appears to be behind Cloudflare. Set "Visitor IP address comes from" to Cloudflare on the Settings page, otherwise real AI bots may be counted as fakes.', 'ai-lens' ) . '</p></div>';
		}
		?>
		<p class="ai-lens-periods">
			<?php foreach ( array( 7, 30, 90 ) as $days ) : ?>
				<a class="button <?php echo $days === $period ? 'button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( array( 'page' => AI_Lens_Admin::SLUG_ACTIVITY, 'period' => $days ), admin_url( 'admin.php' ) ) ); ?>">
					<?php
					/* translators: %d: number of days */
					echo esc_html( sprintf( __( 'Last %d days', 'ai-lens' ), $days ) );
					?>
				</a>
			<?php endforeach; ?>
		</p>

		<div class="ai-lens-stats">
			<div class="ai-lens-stat"><strong><?php echo esc_html( number_format_i18n( array_sum( $bots ) ) ); ?></strong><span><?php esc_html_e( 'AI bot page visits', 'ai-lens' ); ?></span></div>
			<div class="ai-lens-stat"><strong><?php echo esc_html( number_format_i18n( array_sum( $blocked ) ) ); ?></strong><span><?php esc_html_e( 'blocked by AI Lens', 'ai-lens' ); ?></span></div>
			<div class="ai-lens-stat ai-lens-stat-warn"><strong><?php echo esc_html( number_format_i18n( array_sum( $fakes ) ) ); ?></strong><span><?php esc_html_e( 'fake AI bots', 'ai-lens' ); ?></span></div>
			<div class="ai-lens-stat ai-lens-stat-good"><strong><?php echo esc_html( number_format_i18n( array_sum( $refs ) ) ); ?></strong><span><?php esc_html_e( 'visitors sent by AI', 'ai-lens' ); ?></span></div>
		</div>

		<div class="ai-lens-columns">
			<div class="ai-lens-card">
				<h2><?php esc_html_e( 'AI bot visits per day', 'ai-lens' ); ?></h2>
				<?php self::bars( $table ? AI_Lens_DB::daily( 'bot', $period ) : array( gmdate( 'Y-m-d' ) => 0 ), __( 'AI bot visits per day', 'ai-lens' ) ); ?>
			</div>
			<div class="ai-lens-card">
				<h2><?php esc_html_e( 'Visitors sent by AI per day', 'ai-lens' ); ?></h2>
				<?php self::bars( $table ? AI_Lens_DB::daily( 'ref', $period ) : array( gmdate( 'Y-m-d' ) => 0 ), __( 'Visitors sent by AI per day', 'ai-lens' ), 'ai-lens-bars-good' ); ?>
			</div>
		</div>

		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'Which AI bots read your site', 'ai-lens' ); ?></h2>
			<?php if ( ! $bots && ! $blocked && ! $fakes ) : ?>
				<p><?php esc_html_e( 'No AI bot visits counted yet. They will appear here as bots visit your site.', 'ai-lens' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Bot', 'ai-lens' ); ?></th>
						<th><?php esc_html_e( 'Purpose', 'ai-lens' ); ?></th>
						<th><?php esc_html_e( 'Visits', 'ai-lens' ); ?></th>
						<th><?php esc_html_e( 'Blocked', 'ai-lens' ); ?></th>
						<th><?php esc_html_e( 'Fakes', 'ai-lens' ); ?></th>
						<th><?php esc_html_e( 'Most-read pages', 'ai-lens' ); ?></th>
					</tr></thead>
					<tbody>
						<?php
						$names = array_unique( array_merge( array_keys( $bots ), array_keys( $blocked ), array_keys( $fakes ) ) );
						foreach ( $names as $name ) :
							$type = isset( $registry[ $name ]['type'] ) ? $registry[ $name ]['type'] : '';
							?>
							<tr>
								<td><strong><?php echo esc_html( $name ); ?></strong><br /><span class="description"><?php echo esc_html( isset( $registry[ $name ]['operator'] ) ? $registry[ $name ]['operator'] : '' ); ?></span></td>
								<td><?php if ( $type ) : ?><span class="ai-lens-type ai-lens-type-<?php echo esc_attr( $type ); ?>"><?php echo esc_html( $types[ $type ] ); ?></span><?php endif; ?></td>
								<td><?php echo esc_html( number_format_i18n( isset( $bots[ $name ] ) ? $bots[ $name ] : 0 ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( isset( $blocked[ $name ] ) ? $blocked[ $name ] : 0 ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( isset( $fakes[ $name ] ) ? $fakes[ $name ] : 0 ) ); ?></td>
								<td class="ai-lens-small">
									<?php foreach ( AI_Lens_DB::top_paths( 'bot', $since, 3, $name ) as $path => $hits ) : ?>
										<?php echo esc_html( $path . ' (' . number_format_i18n( $hits ) . ')' ); ?><br />
									<?php endforeach; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<p class="description"><?php esc_html_e( '"Fakes" claimed to be this bot but did not come from the IP addresses its company publishes. Switch on fake bot detection on the Settings page to check. Only OpenAI, Anthropic and Perplexity publish such lists; other bots cannot be checked.', 'ai-lens' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="ai-lens-columns">
			<div class="ai-lens-card">
				<h2><?php esc_html_e( 'Pages AI bots read most', 'ai-lens' ); ?></h2>
				<?php $top = $table ? AI_Lens_DB::top_paths( 'bot', $since, 15 ) : array(); ?>
				<?php if ( ! $top ) : ?>
					<p><?php esc_html_e( 'Nothing yet.', 'ai-lens' ); ?></p>
				<?php else : ?>
					<ol class="ai-lens-toplist">
						<?php foreach ( $top as $path => $hits ) : ?>
							<li><span><?php echo esc_html( $path ); ?></span> <strong><?php echo esc_html( number_format_i18n( $hits ) ); ?></strong></li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
			</div>
			<div class="ai-lens-card">
				<h2><?php esc_html_e( 'Visitors sent by AI assistants', 'ai-lens' ); ?></h2>
				<?php if ( ! $refs ) : ?>
					<p><?php esc_html_e( 'No visitors from AI assistants counted yet. When someone clicks a link to your site in ChatGPT, Perplexity, Claude, Gemini or Copilot, it appears here.', 'ai-lens' ); ?></p>
				<?php else : ?>
					<ol class="ai-lens-toplist">
						<?php foreach ( $refs as $name => $hits ) : ?>
							<li><span><?php echo esc_html( $name ); ?></span> <strong><?php echo esc_html( number_format_i18n( $hits ) ); ?></strong></li>
						<?php endforeach; ?>
					</ol>
					<h3><?php esc_html_e( 'Pages they land on', 'ai-lens' ); ?></h3>
					<ol class="ai-lens-toplist">
						<?php foreach ( AI_Lens_DB::top_paths( 'ref', $since, 10 ) as $path => $hits ) : ?>
							<li><span><?php echo esc_html( $path ); ?></span> <strong><?php echo esc_html( number_format_i18n( $hits ) ); ?></strong></li>
						<?php endforeach; ?>
					</ol>
				<?php endif; ?>
				<p class="description"><?php esc_html_e( 'Some AI apps hide where their visitors come from, so the real number is usually higher.', 'ai-lens' ); ?></p>
			</div>
		</div>

		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'Other bots seen', 'ai-lens' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Bots that named themselves but are not in AI Lens\'s list of AI bots. Many are SEO tools or monitors; some may be new AI crawlers. Search engines are not listed.', 'ai-lens' ); ?></p>
			<?php if ( ! $others ) : ?>
				<p><?php esc_html_e( 'None yet.', 'ai-lens' ); ?></p>
			<?php else : ?>
				<table class="widefat striped ai-lens-narrow">
					<thead><tr><th><?php esc_html_e( 'Name', 'ai-lens' ); ?></th><th><?php esc_html_e( 'Requests', 'ai-lens' ); ?></th><th><?php esc_html_e( 'First seen', 'ai-lens' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $others as $name => $hits ) : ?>
							<tr>
								<td><?php echo esc_html( $name ); ?></td>
								<td><?php echo esc_html( number_format_i18n( $hits ) ); ?></td>
								<td><?php echo isset( $first[ $name ] ) ? esc_html( wp_date( get_option( 'date_format' ), strtotime( $first[ $name ] . ' 12:00:00 UTC' ) ) ) : ''; ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<div class="ai-lens-card ai-lens-good-to-know">
			<h2><?php esc_html_e( 'How counting works', 'ai-lens' ); ?></h2>
			<ul>
				<li><?php esc_html_e( 'AI Lens stores daily totals only: which bot or AI app, which page, how many times. No IP addresses, cookies or visitor details are saved.', 'ai-lens' ); ?></li>
				<li><?php esc_html_e( 'Pages served straight from a page cache never start WordPress, so those visits cannot be counted and the numbers here are a minimum.', 'ai-lens' ); ?></li>
				<li>
					<?php
					/* translators: %d: number of days */
					echo esc_html( sprintf( __( 'Totals older than %d days are deleted automatically. Change this on the Settings page.', 'ai-lens' ), (int) $settings['retention_days'] ) );
					?>
				</li>
			</ul>
		</div>
		<?php
		AI_Lens_Admin::footer();
	}

	/* ------------------------------------------------------------------ */
	/* Settings                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * A checkbox row.
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param string $help  Help text.
	 */
	private static function checkbox( $key, $label, $help = '' ) {
		$settings = AI_Lens_Settings::get();
		?>
		<label class="ai-lens-check-row">
			<input type="checkbox" name="<?php echo esc_attr( AI_Lens_Settings::OPTION . '[' . $key . ']' ); ?>" value="1" <?php checked( ! empty( $settings[ $key ] ) ); ?> />
			<?php echo esc_html( $label ); ?>
		</label>
		<?php if ( '' !== $help ) : ?>
			<p class="description ai-lens-indent"><?php echo esc_html( $help ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * The Settings page.
	 */
	public static function page_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings  = AI_Lens_Settings::get();
		$option    = AI_Lens_Settings::OPTION;
		$providers = AI_Lens_Ask::providers();
		$seo       = AI_Lens_Quick_Fixes::seo_plugin();
		$labels    = AI_Lens_Label::types();
		$const_key = defined( 'AI_LENS_API_KEY' ) && '' !== AI_LENS_API_KEY;
		$saved_key = '' !== (string) get_option( AI_Lens_Settings::KEY_OPTION, '' );

		AI_Lens_Admin::header( AI_Lens_Admin::SLUG_SETTINGS );
		settings_errors();
		self::notice(
			array(
				'mailsent' => __( 'Test email sent. If it does not arrive, check your spam folder and your site\'s email setup.', 'ai-lens' ),
				'errmail'  => __( 'WordPress could not send the email. Your site may need an SMTP plugin to send mail.', 'ai-lens' ),
			)
		);
		?>
		<form method="post" action="options.php" class="ai-lens-settings">
			<?php settings_fields( 'ai_lens' ); ?>
			<input type="hidden" name="<?php echo esc_attr( $option ); ?>[_page]" value="settings" />

			<div class="ai-lens-card">
				<h2><?php esc_html_e( 'Activity counting', 'ai-lens' ); ?></h2>
				<?php self::checkbox( 'track_bots', __( 'Count AI bot visits', 'ai-lens' ), __( 'One tiny database write per AI bot visit, after the page has been sent. Normal visitors are never counted.', 'ai-lens' ) ); ?>
				<?php self::checkbox( 'track_referrals', __( 'Count visitors sent by AI assistants', 'ai-lens' ), __( 'Counts clicks from ChatGPT, Perplexity, Claude, Gemini and others. No cookies, no IP addresses.', 'ai-lens' ) ); ?>
				<?php self::checkbox( 'track_other', __( 'List other bots that name themselves', 'ai-lens' ) ); ?>
				<p>
					<label for="ai-lens-retention"><?php esc_html_e( 'Keep daily totals for', 'ai-lens' ); ?></label>
					<select id="ai-lens-retention" name="<?php echo esc_attr( $option ); ?>[retention_days]">
						<?php foreach ( AI_Lens_Settings::retention_choices() as $days ) : ?>
							<option value="<?php echo esc_attr( $days ); ?>" <?php selected( (int) $settings['retention_days'], $days ); ?>>
								<?php
								/* translators: %d: number of days */
								echo esc_html( sprintf( __( '%d days', 'ai-lens' ), $days ) );
								?>
							</option>
						<?php endforeach; ?>
					</select>
				</p>
			</div>

			<div class="ai-lens-card">
				<h2><?php esc_html_e( 'Fake bot detection', 'ai-lens' ); ?></h2>
				<?php self::checkbox( 'verify_ips', __( 'Check AI bots against the IP addresses their companies publish', 'ai-lens' ), __( 'Off by default. When on, AI Lens downloads the public crawler address lists of OpenAI (openai.com), Anthropic (claude.com) and Perplexity (perplexity.com) once a day and compares visits locally. Nothing about your site or visitors is sent; visitor addresses are never stored.', 'ai-lens' ) ); ?>
				<?php self::checkbox( 'block_fakes', __( 'Block fake AI bots (403)', 'ai-lens' ), __( 'Off by default. The companies say their lists are "best effort", so a real bot could occasionally be refused after they add new addresses.', 'ai-lens' ) ); ?>
				<p>
					<label for="ai-lens-ip-source"><?php esc_html_e( 'Visitor IP address comes from', 'ai-lens' ); ?></label>
					<select id="ai-lens-ip-source" name="<?php echo esc_attr( $option ); ?>[ip_source]">
						<option value="remote" <?php selected( $settings['ip_source'], 'remote' ); ?>><?php esc_html_e( 'The connection (most sites)', 'ai-lens' ); ?></option>
						<option value="cloudflare" <?php selected( $settings['ip_source'], 'cloudflare' ); ?>><?php esc_html_e( 'Cloudflare (CF-Connecting-IP)', 'ai-lens' ); ?></option>
						<option value="forwarded" <?php selected( $settings['ip_source'], 'forwarded' ); ?>><?php esc_html_e( 'Another proxy or CDN (X-Forwarded-For)', 'ai-lens' ); ?></option>
					</select>
				</p>
				<p class="description"><?php esc_html_e( 'Only change this if your site sits behind Cloudflare or another proxy. Choosing a proxy setting on a site without one would let impostors fake their address.', 'ai-lens' ); ?></p>
			</div>

			<div class="ai-lens-card">
				<h2><?php esc_html_e( 'Quick fixes', 'ai-lens' ); ?></h2>
				<?php if ( '' !== $seo ) : ?>
					<div class="notice notice-info inline"><p>
						<?php
						/* translators: %s: SEO plugin name */
						echo esc_html( sprintf( __( '%s is active and already handles these tags, so quick fixes stay off automatically to avoid duplicates.', 'ai-lens' ), $seo ) );
						?>
					</p></div>
				<?php endif; ?>
				<?php self::checkbox( 'quick_fixes', __( 'Add the basic tags AI looks for', 'ai-lens' ), __( 'For sites without an SEO plugin. Adds lines to the page header only; your content and theme are not changed. Switch off any time.', 'ai-lens' ) ); ?>
				<div class="ai-lens-indent">
					<?php self::checkbox( 'fix_description', __( 'Meta description (from the excerpt or first words)', 'ai-lens' ) ); ?>
					<?php self::checkbox( 'fix_og', __( 'Open Graph tags (title, description, image)', 'ai-lens' ) ); ?>
					<?php self::checkbox( 'fix_schema', __( 'Structured data (Article, WebPage, WebSite)', 'ai-lens' ) ); ?>
				</div>
				<p class="description"><?php esc_html_e( 'If your theme already prints a description or Open Graph tags, leave those boxes unticked. A page scan shows what is already there.', 'ai-lens' ); ?></p>
			</div>

			<div class="ai-lens-card">
				<h2><?php esc_html_e( 'AI content label', 'ai-lens' ); ?></h2>
				<?php self::checkbox( 'ai_label', __( 'Show a note on posts marked as written with or by AI', 'ai-lens' ), __( 'Mark posts in the AI Lens box of the editor. Unmarked posts are never changed.', 'ai-lens' ) ); ?>
				<p>
					<label for="ai-lens-label-position"><?php esc_html_e( 'Position', 'ai-lens' ); ?></label>
					<select id="ai-lens-label-position" name="<?php echo esc_attr( $option ); ?>[label_position]">
						<option value="bottom" <?php selected( $settings['label_position'], 'bottom' ); ?>><?php esc_html_e( 'End of the post', 'ai-lens' ); ?></option>
						<option value="top" <?php selected( $settings['label_position'], 'top' ); ?>><?php esc_html_e( 'Start of the post', 'ai-lens' ); ?></option>
					</select>
				</p>
				<p>
					<label for="ai-lens-label-assisted"><?php esc_html_e( 'Text for "Written with AI help"', 'ai-lens' ); ?></label><br />
					<input type="text" class="large-text" id="ai-lens-label-assisted" name="<?php echo esc_attr( $option ); ?>[label_assisted]" value="<?php echo esc_attr( $settings['label_assisted'] ); ?>" placeholder="<?php echo esc_attr( $labels['assisted'] ); ?>" />
				</p>
				<p>
					<label for="ai-lens-label-generated"><?php esc_html_e( 'Text for "Generated by AI"', 'ai-lens' ); ?></label><br />
					<input type="text" class="large-text" id="ai-lens-label-generated" name="<?php echo esc_attr( $option ); ?>[label_generated]" value="<?php echo esc_attr( $settings['label_generated'] ); ?>" placeholder="<?php echo esc_attr( $labels['generated'] ); ?>" />
				</p>
			</div>

			<div class="ai-lens-card">
				<h2><?php esc_html_e( 'Weekly email', 'ai-lens' ); ?></h2>
				<?php self::checkbox( 'weekly_email', __( 'Email me a weekly summary', 'ai-lens' ), __( 'AI bot visits, fake bots, visitors sent by AI, new bots, robots.txt changes and weak pages.', 'ai-lens' ) ); ?>
				<p>
					<label for="ai-lens-email"><?php esc_html_e( 'Send to', 'ai-lens' ); ?></label><br />
					<input type="email" class="regular-text" id="ai-lens-email" name="<?php echo esc_attr( $option ); ?>[email_to]" value="<?php echo esc_attr( $settings['email_to'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" />
				</p>
			</div>

			<div class="ai-lens-card" id="ai-lens-ask-settings">
				<h2><?php esc_html_e( 'Ask an AI', 'ai-lens' ); ?></h2>
				<p><?php esc_html_e( 'Used only when you click "Ask the AI" on a scan report. It sends that page\'s reading-view text to the service you choose, using your own API key and account.', 'ai-lens' ); ?></p>
				<p>
					<label for="ai-lens-provider"><?php esc_html_e( 'Service', 'ai-lens' ); ?></label><br />
					<select id="ai-lens-provider" name="<?php echo esc_attr( $option ); ?>[ask_provider]">
						<?php foreach ( $providers as $id => $provider ) : ?>
							<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $settings['ask_provider'], $id ); ?>><?php echo esc_html( $provider['label'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<?php if ( isset( $providers['wordpress'] ) ) : ?>
					<p class="description"><?php esc_html_e( '"WordPress AI" uses the AI provider connected in Settings > Connectors (WordPress 7.0 and newer), so no key is needed here. The other services use the API key below.', 'ai-lens' ); ?></p>
				<?php endif; ?>
				<p>
					<label for="ai-lens-model"><?php esc_html_e( 'Model (leave empty for the default)', 'ai-lens' ); ?></label><br />
					<input type="text" class="regular-text" id="ai-lens-model" name="<?php echo esc_attr( $option ); ?>[ask_model]" value="<?php echo esc_attr( $settings['ask_model'] ); ?>" placeholder="<?php echo esc_attr( $providers[ isset( $providers[ $settings['ask_provider'] ] ) ? $settings['ask_provider'] : 'anthropic' ]['model'] ); ?>" />
				</p>
				<p>
					<label for="ai-lens-key"><?php esc_html_e( 'API key', 'ai-lens' ); ?></label><br />
					<?php if ( $const_key ) : ?>
						<em><?php esc_html_e( 'Set in wp-config.php (AI_LENS_API_KEY).', 'ai-lens' ); ?></em>
					<?php else : ?>
						<input type="password" class="regular-text" id="ai-lens-key" name="<?php echo esc_attr( AI_Lens_Settings::KEY_OPTION ); ?>" value="" autocomplete="new-password" placeholder="<?php echo $saved_key ? esc_attr__( 'Saved. Type a new key to replace it.', 'ai-lens' ) : ''; ?>" />
						<?php if ( $saved_key ) : ?>
							<br /><label><input type="checkbox" name="ai_lens_api_key_remove" value="1" /> <?php esc_html_e( 'Remove the saved key', 'ai-lens' ); ?></label>
						<?php endif; ?>
					<?php endif; ?>
				</p>
				<p class="description"><?php esc_html_e( 'Keys saved here are stored in your WordPress database, like other plugin settings. For extra safety, put define( \'AI_LENS_API_KEY\', \'your-key\' ); in wp-config.php instead.', 'ai-lens' ); ?></p>
			</div>

			<?php submit_button( __( 'Save settings', 'ai-lens' ) ); ?>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ai-lens-inline-form">
			<input type="hidden" name="action" value="ai_lens_tool" />
			<input type="hidden" name="tool" value="test_email" />
			<?php wp_nonce_field( 'ai_lens_tool' ); ?>
			<?php submit_button( __( 'Send a test summary email now', 'ai-lens' ), 'secondary', 'submit', false ); ?>
		</form>
		<?php
		AI_Lens_Admin::footer();
	}

	/* ------------------------------------------------------------------ */
	/* Tools                                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Runs a Tools page action.
	 */
	public static function handle_tool() {
		self::guard( 'ai_lens_tool' );
		check_admin_referer( 'ai_lens_tool' );
		$tool = isset( $_POST['tool'] ) ? sanitize_key( wp_unslash( $_POST['tool'] ) ) : '';

		switch ( $tool ) {
			case 'test_email':
				self::back( AI_Lens_Admin::SLUG_SETTINGS, AI_Lens::safely( array( 'AI_Lens_Report', 'send' ), false ) ? 'mailsent' : 'errmail' );
				break;
			case 'pause':
				$settings           = AI_Lens_Settings::get();
				$settings['paused'] = empty( $settings['paused'] );
				AI_Lens_Settings::save( $settings );
				self::back( AI_Lens_Admin::SLUG_TOOLS, $settings['paused'] ? 'paused' : 'resumed' );
				break;
			case 'refresh_ips':
				$result = AI_Lens::safely( array( 'AI_Lens_IP', 'refresh' ), array() );
				self::back( AI_Lens_Admin::SLUG_TOOLS, ( $result && ! in_array( false, $result, true ) ) ? 'ips' : 'errips' );
				break;
			case 'clear_stats':
				AI_Lens::safely( array( 'AI_Lens_DB', 'clear' ) );
				self::back( AI_Lens_Admin::SLUG_TOOLS, 'stats' );
				break;
			case 'repair_db':
				AI_Lens::safely( array( 'AI_Lens', 'install' ) );
				self::back( AI_Lens_Admin::SLUG_TOOLS, AI_Lens_DB::table_exists() ? 'repaired' : 'errdb' );
				break;
			case 'clear_scans':
				AI_Lens_Site_Scan::clear();
				delete_transient( 'ai_lens_report_' . get_current_user_id() );
				self::back( AI_Lens_Admin::SLUG_TOOLS, 'scans' );
				break;
			case 'reset_settings':
				AI_Lens_Settings::save( AI_Lens_Settings::defaults() );
				self::back( AI_Lens_Admin::SLUG_TOOLS, 'reset' );
				break;
			case 'clear_error':
				delete_option( 'ai_lens_last_error' );
				self::back( AI_Lens_Admin::SLUG_TOOLS, 'errcleared' );
				break;
		}
		self::back( AI_Lens_Admin::SLUG_TOOLS );
	}

	/**
	 * A button that posts a Tools action.
	 *
	 * @param string $tool    Action.
	 * @param string $label   Button text.
	 * @param string $confirm Confirmation question ('' for none).
	 * @param string $class   Button class.
	 */
	private static function tool_button( $tool, $label, $confirm = '', $class = 'secondary' ) {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ai-lens-inline-form" <?php echo '' !== $confirm ? 'data-ai-lens-confirm="' . esc_attr( $confirm ) . '"' : ''; ?>>
			<input type="hidden" name="action" value="ai_lens_tool" />
			<input type="hidden" name="tool" value="<?php echo esc_attr( $tool ); ?>" />
			<?php wp_nonce_field( 'ai_lens_tool' ); ?>
			<?php submit_button( $label, $class, 'submit', false ); ?>
		</form>
		<?php
	}

	/**
	 * The Tools page.
	 */
	public static function page_tools() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings  = AI_Lens_Settings::get();
		$constant  = defined( 'AI_LENS_SAFE_MODE' ) && AI_LENS_SAFE_MODE;
		$table     = AI_Lens_DB::table_exists();
		$ip_option = get_option( AI_Lens_IP::OPTION, array() );
		$lists     = AI_Lens_IP::lists();
		$error     = get_option( 'ai_lens_last_error' );
		$format    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		AI_Lens_Admin::header( AI_Lens_Admin::SLUG_TOOLS );
		self::notice(
			array(
				'paused'     => __( 'Safe mode is on. AI Lens is not doing anything on your public site.', 'ai-lens' ),
				'resumed'    => __( 'Safe mode is off. AI Lens features are active again.', 'ai-lens' ),
				'ips'        => __( 'IP lists downloaded.', 'ai-lens' ),
				'errips'     => __( 'Some IP lists could not be downloaded. The previous copies are kept.', 'ai-lens' ),
				'stats'      => __( 'All visit statistics deleted.', 'ai-lens' ),
				'repaired'   => __( 'Database table checked and repaired.', 'ai-lens' ),
				'errdb'      => __( 'The table could not be created. Your database user may not have permission to create tables; ask your host.', 'ai-lens' ),
				'scans'      => __( 'Scan results deleted.', 'ai-lens' ),
				'reset'      => __( 'All settings are back to their defaults. Every bot is allowed again.', 'ai-lens' ),
				'errcleared' => __( 'Error log cleared.', 'ai-lens' ),
			)
		);
		?>
		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'Safe mode', 'ai-lens' ); ?></h2>
			<p><?php esc_html_e( 'If anything on your site looks wrong and you suspect AI Lens, switch on safe mode. All public-side features stop at once (blocking, hiding, counting, quick fixes, labels, robots.txt rules), while your settings and data are kept.', 'ai-lens' ); ?></p>
			<?php if ( $constant ) : ?>
				<p><strong><?php esc_html_e( 'Safe mode is forced on by AI_LENS_SAFE_MODE in wp-config.php. Remove that line to switch it off.', 'ai-lens' ); ?></strong></p>
			<?php else : ?>
				<?php self::tool_button( 'pause', empty( $settings['paused'] ) ? __( 'Switch safe mode on', 'ai-lens' ) : __( 'Switch safe mode off', 'ai-lens' ), '', empty( $settings['paused'] ) ? 'secondary' : 'primary' ); ?>
			<?php endif; ?>
			<p class="description">
				<?php esc_html_e( 'Can\'t reach the admin? Add this line to wp-config.php:', 'ai-lens' ); ?>
				<code>define( 'AI_LENS_SAFE_MODE', true );</code>
				<?php esc_html_e( 'Or rename the plugin folder wp-content/plugins/ai-lens.', 'ai-lens' ); ?>
			</p>
		</div>

		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'Status', 'ai-lens' ); ?></h2>
			<table class="widefat striped ai-lens-details">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Version', 'ai-lens' ); ?></th>
						<td><?php echo esc_html( AI_LENS_VERSION ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Statistics table', 'ai-lens' ); ?></th>
						<td>
							<?php if ( $table ) : ?>
								<?php
								/* translators: 1: table name, 2: number of rows */
								echo esc_html( sprintf( __( 'OK: %1$s (%2$s rows)', 'ai-lens' ), AI_Lens_DB::table(), number_format_i18n( AI_Lens_DB::row_count() ) ) );
								?>
							<?php else : ?>
								<span class="ai-lens-missing"><?php esc_html_e( 'Missing. Use "Repair database table" below.', 'ai-lens' ); ?></span>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Fake bot IP lists', 'ai-lens' ); ?></th>
						<td>
							<?php if ( ! $lists ) : ?>
								<?php esc_html_e( 'Not downloaded yet (happens automatically once a day).', 'ai-lens' ); ?>
							<?php else : ?>
								<?php foreach ( $lists as $url => $list ) : ?>
									<?php
									/* translators: 1: list address, 2: number of address ranges, 3: date */
									echo esc_html( sprintf( __( '%1$s: %2$d ranges, %3$s', 'ai-lens' ), wp_parse_url( $url, PHP_URL_HOST ) . wp_parse_url( $url, PHP_URL_PATH ), count( $list['prefixes'] ), wp_date( $format, $list['fetched'] ) ) );
									?>
									<br />
								<?php endforeach; ?>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Scheduled tasks', 'ai-lens' ); ?></th>
						<td>
							<?php
							foreach ( array(
								'ai_lens_daily'  => __( 'Daily clean-up and IP lists', 'ai-lens' ),
								'ai_lens_weekly' => __( 'Weekly email', 'ai-lens' ),
							) as $hook => $label ) {
								$next = wp_next_scheduled( $hook );
								/* translators: 1: task, 2: date or "not scheduled" */
								echo esc_html( sprintf( __( '%1$s: %2$s', 'ai-lens' ), $label, $next ? wp_date( $format, $next ) : __( 'not scheduled', 'ai-lens' ) ) ) . '<br />';
							}
							?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Last error', 'ai-lens' ); ?></th>
						<td>
							<?php if ( is_array( $error ) && ! empty( $error['message'] ) ) : ?>
								<?php echo esc_html( wp_date( $format, $error['time'] ) . ': ' . $error['message'] . ' (' . $error['where'] . ')' ); ?>
								<p class="description"><?php esc_html_e( 'AI Lens caught this error and kept your site running. If it keeps happening, please report it with this text.', 'ai-lens' ); ?></p>
								<?php self::tool_button( 'clear_error', __( 'Clear', 'ai-lens' ) ); ?>
							<?php else : ?>
								<?php esc_html_e( 'None', 'ai-lens' ); ?>
							<?php endif; ?>
						</td>
					</tr>
				</tbody>
			</table>
		</div>

		<div class="ai-lens-card">
			<h2><?php esc_html_e( 'Repair and reset', 'ai-lens' ); ?></h2>
			<p><?php esc_html_e( 'AI Lens only stores data in its own table and its own settings (all named ai_lens). These buttons affect nothing else on your site.', 'ai-lens' ); ?></p>
			<div class="ai-lens-tools">
				<div>
					<?php self::tool_button( 'refresh_ips', __( 'Download IP lists now', 'ai-lens' ) ); ?>
					<p class="description"><?php esc_html_e( 'Gets the latest crawler addresses from OpenAI, Anthropic and Perplexity.', 'ai-lens' ); ?></p>
				</div>
				<div>
					<?php self::tool_button( 'repair_db', __( 'Repair database table', 'ai-lens' ) ); ?>
					<p class="description"><?php esc_html_e( 'Recreates the statistics table if it is missing or damaged. Existing data is kept where possible.', 'ai-lens' ); ?></p>
				</div>
				<div>
					<?php self::tool_button( 'clear_stats', __( 'Delete all visit statistics', 'ai-lens' ), __( 'Delete all AI Lens visit statistics? This cannot be undone.', 'ai-lens' ) ); ?>
					<p class="description"><?php esc_html_e( 'Empties the Activity page.', 'ai-lens' ); ?></p>
				</div>
				<div>
					<?php self::tool_button( 'clear_scans', __( 'Delete scan results', 'ai-lens' ), __( 'Delete all page and site scan results?', 'ai-lens' ) ); ?>
					<p class="description"><?php esc_html_e( 'Removes saved page and site scan reports.', 'ai-lens' ); ?></p>
				</div>
				<div>
					<?php self::tool_button( 'reset_settings', __( 'Reset all settings', 'ai-lens' ), __( 'Reset every AI Lens setting to its default? All bots will be allowed again and features return to their default state. Your API key and statistics are kept.', 'ai-lens' ) ); ?>
					<p class="description"><?php esc_html_e( 'Back to the state right after installing. Your API key, statistics and per-page choices are kept.', 'ai-lens' ); ?></p>
				</div>
			</div>
			<p class="description"><?php esc_html_e( 'To remove AI Lens completely, deactivate and delete it on the Plugins page: its table, settings, scheduled tasks and per-page choices are all deleted with it.', 'ai-lens' ); ?></p>
		</div>
		<?php
		AI_Lens_Admin::footer();
	}
}
