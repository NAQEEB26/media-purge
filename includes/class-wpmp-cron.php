<?php
/**
 * Cron job handlers.
 *
 * @package WP_Media_Purge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class WPMP_Cron
 */
class WPMP_Cron {

	/**
	 * Initialize cron handlers.
	 */
	public static function init() {
		add_action( 'wpmp_purge_old_trash', array( __CLASS__, 'purge_old_trash' ) );
	}

	/**
	 * Permanently delete files trashed 30+ days ago.
	 */
	public static function purge_old_trash() {
		global $wpdb;

		if ( get_transient( 'wpmp_scan_running' ) ) {
			return;
		}

		$retention_days = (int) WPMP_Settings::get( 'trash_retention_days', 30 );
		if ( $retention_days < 1 ) {
			return;
		}
		$cutoff_time    = time() - $retention_days * DAY_IN_SECONDS;
		$cutoff         = wp_date( 'Y-m-d H:i:s', $cutoff_time );
		$table          = $wpdb->prefix . 'wpmp_scan_results';

		$trashed = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT attachment_id, id FROM {$table}
				WHERE status = 'trashed'
				AND trashed_date < %s",
				$cutoff
			),
			ARRAY_A
		);

		foreach ( $trashed as $row ) {
			$attachment_id = (int) $row['attachment_id'];
			$post          = get_post( $attachment_id );

			// A stale ledger entry must never delete a restored attachment.
			if ( ! $post || 'attachment' !== $post->post_type || 'trash' !== $post->post_status ) {
				continue;
			}

			// Respect the actual WordPress trash time. An attachment may have
			// been restored and then trashed again outside Media Purge.
			$trashed_at = (int) get_post_meta( $attachment_id, '_wp_trash_meta_time', true );
			if ( $trashed_at <= 0 || $trashed_at >= $cutoff_time ) {
				continue;
			}

			if ( WPMP_Scanner::shares_attached_path( $attachment_id ) ) {
				continue;
			}

			$result = wp_delete_attachment( $attachment_id, true );
			if ( $result && ! is_wp_error( $result ) && ! get_post( $attachment_id ) ) {
				$wpdb->delete( $table, array( 'attachment_id' => $attachment_id, 'status' => 'trashed' ), array( '%d', '%s' ) );
			}
		}
	}
}
