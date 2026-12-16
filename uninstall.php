<?php
/**
 * Removes everything AI Lens stored when the plugin is deleted.
 *
 * @package AI_Lens
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Options (all named ai_lens_*).
foreach ( array( 'ai_lens_settings', 'ai_lens_api_key', 'ai_lens_db_version', 'ai_lens_ip_ranges', 'ai_lens_site_scan', 'ai_lens_last_error', 'ai_lens_robots_hash' ) as $ai_lens_option ) {
	delete_option( $ai_lens_option );
}

// Per-page choices.
delete_post_meta_by_key( '_ai_lens_block' );
delete_post_meta_by_key( '_ai_lens_ai_label' );

// Saved scan reports and locks.
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_ai_lens_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_ai_lens_' ) . '%'
	)
);

// Scheduled tasks.
foreach ( array( 'ai_lens_daily', 'ai_lens_weekly', 'ai_lens_site_scan_batch' ) as $ai_lens_hook ) {
	wp_clear_scheduled_hook( $ai_lens_hook );
}

// Statistics table.
$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . 'ai_lens_stats' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
