<?php
/**
 * AI Lens's own database table for visit counters.
 *
 * @package AI_Lens
 */

defined( 'ABSPATH' ) || exit;

/**
 * One table, {prefix}ai_lens_stats, holding daily counters only:
 * day + kind + name + page path => number of hits.
 *
 * No IP addresses, cookies, user agents or other visitor details are
 * stored. Kinds:
 * - bot:     a known AI bot read a page.
 * - blocked: a known AI bot was refused by AI Lens (403).
 * - fake:    a request claimed to be an AI bot but did not come from the
 *            company's published IP addresses.
 * - ref:     a visitor arrived from an AI assistant (ChatGPT, Perplexity...).
 * - other:   some other self-declared bot that AI Lens does not know.
 *
 * Every method fails quietly: if the table is missing or the database
 * refuses a query, the visit is simply not counted.
 */
class AI_Lens_DB {

	const KINDS = array( 'bot', 'blocked', 'fake', 'ref', 'other' );

	/**
	 * At most this many counter rows per day. Beyond it, new pages and new
	 * bot names are grouped into one "(other)" row, so nobody can fill the
	 * database by sending made-up requests.
	 */
	const DAILY_ROW_BUDGET = 3000;

	/** Hard ceiling for the whole table, enforced by the daily clean-up. */
	const MAX_ROWS = 300000;

	/**
	 * Whether today's row budget is used up. Cached for five minutes so the
	 * check costs one small query at most every five minutes.
	 *
	 * @return bool
	 */
	public static function over_budget() {
		global $wpdb;
		$key   = 'ai_lens_rows_' . gmdate( 'Ymd' );
		$count = get_transient( $key );
		if ( false === $count ) {
			$suppress = $wpdb->suppress_errors( true );
			$count    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE day = %s', self::table(), gmdate( 'Y-m-d' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->suppress_errors( $suppress );
			set_transient( $key, $count, 5 * MINUTE_IN_SECONDS );
		}
		return (int) $count >= self::DAILY_ROW_BUDGET;
	}

	/**
	 * Full table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ai_lens_stats';
	}

	/**
	 * Creates or updates the table (dbDelta is safe to run repeatedly).
	 */
	public static function create_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		// path_hash keeps the unique index small enough for every MySQL version.
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			kind varchar(16) NOT NULL,
			name varchar(64) NOT NULL,
			path varchar(255) NOT NULL DEFAULT '',
			path_hash char(32) NOT NULL DEFAULT '',
			hits int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY day_kind_name_path (day,kind,name,path_hash),
			KEY day (day)
			) {$charset};"
		);
	}

	/**
	 * Whether the table exists.
	 *
	 * @return bool
	 */
	public static function table_exists() {
		global $wpdb;
		$table = self::table();
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Deletes the table.
	 */
	public static function drop_table() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}

	/**
	 * Adds one hit to a counter.
	 *
	 * @param string $kind One of KINDS.
	 * @param string $name Bot or source name.
	 * @param string $path Page path ('' when not relevant).
	 */
	public static function hit( $kind, $name, $path = '' ) {
		global $wpdb;

		if ( ! in_array( $kind, self::KINDS, true ) ) {
			return;
		}
		$name = substr( (string) $name, 0, 64 );
		$path = substr( (string) $path, 0, 255 );

		if ( self::over_budget() ) {
			$path = '' === $path ? '' : '(other pages)';
			if ( 'other' === $kind ) {
				$name = '(other)';
			}
		}

		$suppress = $wpdb->suppress_errors( true );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'INSERT INTO %i (day, kind, name, path, path_hash, hits) VALUES (%s, %s, %s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1',
				self::table(),
				gmdate( 'Y-m-d' ),
				$kind,
				$name,
				$path,
				md5( $path )
			)
		);
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * Deletes counters older than the retention period.
	 *
	 * @param int $days Days to keep.
	 */
	public static function prune( $days ) {
		global $wpdb;
		$days = max( 7, (int) $days );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Safety ceiling: drop the oldest days until the table is small enough.
		$guard = 0;
		while ( self::row_count() > self::MAX_ROWS && $guard++ < 400 ) {
			$oldest = $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(day) FROM %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( ! $oldest || gmdate( 'Y-m-d' ) === substr( (string) $oldest, 0, 10 ) ) {
				break;
			}
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day = %s', self::table(), $oldest ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	/**
	 * Deletes all counters (keeps the table).
	 */
	public static function clear() {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Number of rows in the table.
	 *
	 * @return int
	 */
	public static function row_count() {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$count    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->suppress_errors( $suppress );
		return $count;
	}

	/**
	 * First day included in a "last N days" period.
	 *
	 * @param int $days Days.
	 * @return string Y-m-d.
	 */
	public static function since( $days ) {
		return gmdate( 'Y-m-d', time() - ( max( 1, (int) $days ) - 1 ) * DAY_IN_SECONDS );
	}

	/**
	 * Total hits for a kind since a day.
	 *
	 * @param string $kind  Kind.
	 * @param string $since Y-m-d.
	 * @return int
	 */
	public static function total( $kind, $since ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$value    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(hits) FROM %i WHERE kind = %s AND day >= %s', self::table(), $kind, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->suppress_errors( $suppress );
		return $value;
	}

	/**
	 * Hits per name for a kind, highest first.
	 *
	 * @param string $kind  Kind.
	 * @param string $since Y-m-d.
	 * @param int    $limit Max rows.
	 * @return array<string, int>
	 */
	public static function by_name( $kind, $since, $limit = 50 ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$rows     = $wpdb->get_results( $wpdb->prepare( 'SELECT name, SUM(hits) AS hits FROM %i WHERE kind = %s AND day >= %s GROUP BY name ORDER BY hits DESC LIMIT %d', self::table(), $kind, $since, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->suppress_errors( $suppress );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->name ] = (int) $row->hits;
		}
		return $out;
	}

	/**
	 * Most-hit page paths for a kind (optionally for one name).
	 *
	 * @param string      $kind  Kind.
	 * @param string      $since Y-m-d.
	 * @param int         $limit Max rows.
	 * @param string|null $name  Only this bot/source.
	 * @return array<string, int>
	 */
	public static function top_paths( $kind, $since, $limit = 10, $name = null ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		if ( null === $name ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT path, SUM(hits) AS hits FROM %i WHERE kind = %s AND day >= %s AND path <> '' GROUP BY path ORDER BY hits DESC LIMIT %d", self::table(), $kind, $since, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT path, SUM(hits) AS hits FROM %i WHERE kind = %s AND day >= %s AND path <> '' AND name = %s GROUP BY path ORDER BY hits DESC LIMIT %d", self::table(), $kind, $since, $name, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$wpdb->suppress_errors( $suppress );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->path ] = (int) $row->hits;
		}
		return $out;
	}

	/**
	 * Hits per day for a kind.
	 *
	 * @param string $kind Kind.
	 * @param int    $days Days.
	 * @return array<string, int> Y-m-d => hits, every day present.
	 */
	public static function daily( $kind, $days ) {
		global $wpdb;
		$since    = self::since( $days );
		$suppress = $wpdb->suppress_errors( true );
		$rows     = $wpdb->get_results( $wpdb->prepare( 'SELECT day, SUM(hits) AS hits FROM %i WHERE kind = %s AND day >= %s GROUP BY day', self::table(), $kind, $since ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->suppress_errors( $suppress );

		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$out[ gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0;
		}
		foreach ( (array) $rows as $row ) {
			$day = substr( (string) $row->day, 0, 10 );
			if ( isset( $out[ $day ] ) ) {
				$out[ $day ] = (int) $row->hits;
			}
		}
		return $out;
	}

	/**
	 * First day each name was seen for a kind.
	 *
	 * @param string $kind Kind.
	 * @return array<string, string> name => Y-m-d.
	 */
	public static function first_seen( $kind ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$rows     = $wpdb->get_results( $wpdb->prepare( 'SELECT name, MIN(day) AS first FROM %i WHERE kind = %s GROUP BY name', self::table(), $kind ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->suppress_errors( $suppress );

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row->name ] = substr( (string) $row->first, 0, 10 );
		}
		return $out;
	}
}
