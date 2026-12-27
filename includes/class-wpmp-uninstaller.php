<?php
/**
 * Plugin uninstall cleanup, invoked by Freemius or the native fallback hook.
 *
 * @package WP_Media_Purge
 */

defined( 'ABSPATH' ) || exit;

class WPMP_Uninstaller {
	/**
	 * Preserve the existing uninstall behavior without deleting media files.
	 */
	public static function uninstall() {
		global $wpdb;

		$table_results = $wpdb->prefix . 'wpmp_scan_results';
		$table_log     = $wpdb->prefix . 'wpmp_scan_log';

		$wpdb->query( "DROP TABLE IF EXISTS {$table_results}" );
		$wpdb->query( "DROP TABLE IF EXISTS {$table_log}" );

		delete_option( 'wpmp_db_version' );
		delete_option( 'wpmp_scan_last_run' );
		delete_option( 'wpmp_settings' );

		require_once dirname( __DIR__ ) . '/admin/class-wpmp-review-prompt.php';
		WPMP_Review_Prompt::uninstall();

		delete_transient( 'wpmp_scan_status' );
		delete_transient( 'wpmp_storage_stats' );
		delete_transient( 'wpmp_scan_running' );
		delete_transient( 'wpmp_scan_progress' );
		delete_transient( 'wpmp_scan_phase' );
		delete_transient( 'wpmp_scan_token' );

		wp_clear_scheduled_hook( 'wpmp_purge_old_trash' );
	}
}
