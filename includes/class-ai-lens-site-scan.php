<?php
/**
 * Whole-site scan: checks every page in small batches.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * Pages are scanned a few at a time: while the Site Scan page is open in
 * the admin (fast), or in the background through WordPress's scheduler
 * (slower, about one batch a minute while the site has visitors). A lock
 * makes sure two batches never run at once, so the site is never flooded
 * with its own requests.
 *
 * All state lives in one option, ai_lens_site_scan, which the Tools page
 * can clear.
 */
class AI_Lens_Site_Scan {

	const OPTION    = 'ai_lens_site_scan';
	const LOCK      = 'ai_lens_site_scan_lock';
	const MAX_PAGES = 300;

	/**
	 * Current state.
	 *
	 * @return array
	 */
	public static function state() {
		$state = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'status'   => 'idle',
				'bot'      => 'GPTBot',
				'started'  => 0,
				'finished' => 0,
				'total'    => 0,
				'queue'    => array(),
				'results'  => array(),
			)
		);
	}

	/**
	 * Saves state.
	 *
	 * @param array $state State.
	 */
	private static function save( $state ) {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Pages to scan: the home page plus published content, newest first.
	 *
	 * @return array<string, string> URL => title.
	 */
	public static function targets() {
		$targets = array( home_url( '/' ) => __( 'Home page', 'ai-lens' ) );
		$types   = get_post_types( array( 'public' => true ), 'names' );
		unset( $types['attachment'] );

		$ids = get_posts(
			array(
				'post_type'      => array_values( $types ),
				'post_status'    => 'publish',
				'posts_per_page' => self::MAX_PAGES - 1,
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'has_password'   => false,
			)
		);
		foreach ( $ids as $id ) {
			$url = get_permalink( $id );
			if ( $url && ! isset( $targets[ $url ] ) ) {
				$title           = get_the_title( $id );
				$targets[ $url ] = '' === $title ? __( '(no title)', 'ai-lens' ) : $title;
			}
		}
		return $targets;
	}

	/**
	 * Starts a new scan.
	 *
	 * @param string $bot Bot to imitate.
	 */
	public static function start( $bot ) {
		$agents  = AI_Lens_Scanner::simulated_agents();
		$targets = self::targets();
		$queue   = array();
		foreach ( $targets as $url => $title ) {
			$queue[] = array(
				'url'   => $url,
				'title' => wp_strip_all_tags( $title ),
			);
		}

		self::save(
			array(
				'status'   => 'running',
				'bot'      => isset( $agents[ $bot ] ) ? $bot : 'GPTBot',
				'started'  => time(),
				'finished' => 0,
				'total'    => count( $queue ),
				'queue'    => $queue,
				'results'  => array(),
			)
		);
		delete_transient( self::LOCK );
		wp_clear_scheduled_hook( 'ai_lens_site_scan_batch' );
		wp_schedule_single_event( time() + 60, 'ai_lens_site_scan_batch' );
	}

	/**
	 * Stops a running scan (keeps results so far).
	 */
	public static function stop() {
		$state           = self::state();
		$state['status'] = $state['results'] ? 'done' : 'idle';
		$state['queue']  = array();
		if ( ! $state['finished'] ) {
			$state['finished'] = time();
		}
		self::save( $state );
		wp_clear_scheduled_hook( 'ai_lens_site_scan_batch' );
		delete_transient( self::LOCK );
	}

	/**
	 * Deletes all site scan data.
	 */
	public static function clear() {
		delete_option( self::OPTION );
		delete_transient( self::LOCK );
		wp_clear_scheduled_hook( 'ai_lens_site_scan_batch' );
	}

	/**
	 * Scans the next few pages.
	 *
	 * @param int $count Pages in this batch.
	 * @return array State after the batch.
	 */
	public static function process_batch( $count = 2 ) {
		$state = self::state();
		if ( 'running' !== $state['status'] ) {
			return $state;
		}
		if ( get_transient( self::LOCK ) ) {
			return $state; // Another batch is running.
		}
		set_transient( self::LOCK, 1, 2 * MINUTE_IN_SECONDS );

		for ( $i = 0; $i < $count && $state['queue']; $i++ ) {
			$item   = array_shift( $state['queue'] );
			$report = AI_Lens_Scanner::scan( $item['url'], $state['bot'], true );

			if ( is_wp_error( $report ) ) {
				$state['results'][ $item['url'] ] = array(
					'title'    => $item['title'],
					'score'    => 0,
					'status'   => 0,
					'words'    => 0,
					'critical' => 1,
					'warnings' => 0,
					'issue'    => $report->get_error_message(),
				);
				continue;
			}

			$critical = 0;
			$warnings = 0;
			$issue    = '';
			foreach ( $report['checks'] as $check ) {
				if ( 'critical' === $check['level'] ) {
					++$critical;
					if ( '' === $issue ) {
						$issue = $check['title'];
					}
				} elseif ( 'warning' === $check['level'] ) {
					++$warnings;
				}
			}
			if ( '' === $issue ) {
				foreach ( $report['checks'] as $check ) {
					if ( 'warning' === $check['level'] ) {
						$issue = $check['title'];
						break;
					}
				}
			}

			$state['results'][ $item['url'] ] = array(
				'title'    => $item['title'],
				'score'    => $report['score'],
				'status'   => $report['status'],
				'words'    => $report['page'] ? $report['page']['words'] : 0,
				'critical' => $critical,
				'warnings' => $warnings,
				'issue'    => $issue,
			);
		}

		if ( ! $state['queue'] ) {
			$state['status']   = 'done';
			$state['finished'] = time();
			wp_clear_scheduled_hook( 'ai_lens_site_scan_batch' );
		} elseif ( ! wp_next_scheduled( 'ai_lens_site_scan_batch' ) ) {
			wp_schedule_single_event( time() + 60, 'ai_lens_site_scan_batch' );
		}

		self::save( $state );
		delete_transient( self::LOCK );
		return $state;
	}

	/**
	 * Average score of scanned pages (null if none or all blocked).
	 *
	 * @param array $state State.
	 * @return int|null
	 */
	public static function average( $state ) {
		$scores = array();
		foreach ( $state['results'] as $result ) {
			if ( null !== $result['score'] ) {
				$scores[] = (int) $result['score'];
			}
		}
		return $scores ? (int) round( array_sum( $scores ) / count( $scores ) ) : null;
	}
}
