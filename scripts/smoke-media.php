<?php
// Disposable CI only. Synthetic fixture; never act on customer media.
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || getenv( 'GITHUB_ACTIONS' ) !== 'true' || wp_parse_url( home_url(), PHP_URL_HOST ) !== 'media-purge.test' ) {
	exit( 1 );
}
function wpmp_ci_assert( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
}
function wpmp_ci_attachment( $name ) {
	$bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aZ0kAAAAASUVORK5CYII=' );
	$upload = wp_upload_bits( $name . '.png', null, $bytes );
	wpmp_ci_assert( empty( $upload['error'] ), 'Synthetic fixture upload failed' );
	$id = wp_insert_attachment( array(
		'post_title' => $name,
		'post_mime_type' => 'image/png',
		'post_status' => 'inherit',
	), $upload['file'], 0, true );
	wpmp_ci_assert( is_int( $id ) && $id > 0, 'Could not create attachment' );
	return $id;
}
function wpmp_ci_rest( $method, $route, $ids = null ) {
	$request = new WP_REST_Request( $method, '/wpmp/v1' . $route );
	if ( $ids !== null ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'ids' => $ids ) ) );
	}
	return rest_do_request( $request );
}
global $wpdb;
$used = wpmp_ci_attachment( 'fixture-in-use' );
$unused = wpmp_ci_attachment( 'fixture-unattached' );
$protected = wpmp_ci_attachment( 'fixture-protected' );
$blocked = wpmp_ci_attachment( 'fixture-blocked' );
$external = wpmp_ci_attachment( 'fixture-external-restore' );
$to_delete = wpmp_ci_attachment( 'fixture-delete' );
$file = get_attached_file( $unused );
$shared = wpmp_ci_attachment( 'fixture-shared-source' );
$shared_alias = wp_insert_attachment( array(
	'post_title' => 'Shared physical-path alias',
	'post_mime_type' => 'image/png',
	'post_status' => 'inherit',
), get_attached_file( $shared ), 0, true );
wpmp_ci_assert( is_int( $shared_alias ) && $shared_alias > 0, 'Shared attachment fixture failed' );
$post = wp_insert_post( array(
	'post_title' => 'Synthetic reference',
	'post_status' => 'publish',
	'post_content' => '<img class="wp-image-' . $used . '" src="' . esc_url( wp_get_attachment_url( $used ) ) . '" alt="">',
), true );
wpmp_ci_assert( is_int( $post ) && $post > 0, 'Fixture post creation failed' );
// An excluded image remains in the Media Library but has no scan record.
$excluded_upload = wp_upload_bits( 'fixture-excluded.gif', null, base64_decode( 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7' ) );
wpmp_ci_assert( empty( $excluded_upload['error'] ), 'Excluded image fixture upload failed' );
$excluded = wp_insert_attachment( array(
	'post_title' => 'fixture-excluded',
	'post_mime_type' => 'image/gif',
	'post_status' => 'inherit',
), $excluded_upload['file'], 0, true );
wpmp_ci_assert( is_int( $excluded ) && $excluded > 0, 'Excluded image fixture attachment failed' );
$pre_scan_stats = wpmp_ci_rest( 'GET', '/storage/stats' )->get_data();
WPMP_Settings::update( array( 'skip_recent' => false, 'exclude_file_types' => array( 'gif' ) ) );
WPMP_Scanner::run();
$table = $wpdb->prefix . 'wpmp_scan_results';
$status = static function( $id ) use ( $wpdb, $table ) {
	return $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE attachment_id = %d LIMIT 1", $id ) );
};
$post_scan_stats = wpmp_ci_rest( 'GET', '/storage/stats' )->get_data();
wpmp_ci_assert( $status( $excluded ) === null && get_post( $excluded ) && is_file( get_attached_file( $excluded ) ), 'Excluded image was indexed or altered' );
wpmp_ci_assert( $post_scan_stats['library_count'] === $pre_scan_stats['library_count'], 'Scanning changed the current Media Library count' );
wpmp_ci_assert( $post_scan_stats['library_count'] > $post_scan_stats['recorded_count'], 'Excluded attachment was not separated from indexed records' );
wpmp_ci_assert( $post_scan_stats['recorded_count'] === array_sum( array_column( $post_scan_stats['by_type'], 'count' ) ), 'Recorded count and storage breakdown disagree' );
wpmp_ci_assert( $status( $used ) === 'used', 'Referenced attachment not protected' );
wpmp_ci_assert( $status( $unused ) === 'unused', 'Unused fixture not detected' );
wpmp_ci_assert( $status( $protected ) === 'unused', 'Unattached fixture not detected' );
wpmp_ci_assert( $status( $shared ) === 'used' && $status( $shared_alias ) === 'used', 'Shared physical attachment path was not protected' );
$admin = get_current_user_id();
wp_set_current_user( 0 );
wpmp_ci_assert( wpmp_ci_rest( 'GET', '/media/duplicates' )->get_status() >= 400, 'Anonymous media endpoint accessible' );
wp_set_current_user( $admin );
$duplicates = wpmp_ci_rest( 'GET', '/media/duplicates' );
wpmp_ci_assert( $duplicates->get_status() === 200 && $duplicates->get_data()['total_groups'] >= 1, 'Duplicate detection unavailable' );
$shared_groups = array_filter( $duplicates->get_data()['groups'], static function( $group ) {
	return $group['shared_path'];
} );
wpmp_ci_assert( count( $shared_groups ) >= 1, 'Duplicate viewer did not indicate shared paths' );
$group = reset( $shared_groups );
wpmp_ci_assert( count( array_unique( array_column( $group['items'], 'attachment_id' ) ) ) === $group['count'], 'Duplicate viewer contains repeated attachment records' );
wpmp_ci_assert( ! empty( $group['items'][0]['preview_url'] ) && isset( $group['items'][0]['status'] ), 'Duplicate preview and status missing' );
$wpdb->update( $table, array( 'status' => 'unused' ), array( 'attachment_id' => $shared ) );
wpmp_ci_assert( wpmp_ci_rest( 'POST', '/media/trash', array( $shared ) )->get_status() === 409, 'Stale scan status authorized trashing shared file' );
$whitelist = wpmp_ci_rest( 'POST', '/media/whitelist', array( $protected ) );
wpmp_ci_assert( $whitelist->get_status() === 200 && $status( $protected ) === 'whitelisted', 'Whitelist failed' );
$coverage = wpmp_ci_rest( 'GET', '/scan/status' )->get_data()['coverage'];
wpmp_ci_assert( $coverage['skip_recent'] === false && is_array( $coverage['builders'] ), 'Scan coverage does not reflect configuration' );
$used_items = wpmp_ci_rest( 'GET', '/media/used' )->get_data()['items'];
$used_details = array_values( array_filter( $used_items, static function( $item ) use ( $used ) { return (int) $item['attachment_id'] === $used; } ) );
wpmp_ci_assert( count( $used_details ) === 1 && ! empty( $used_details[0]['used_in_data'] ), 'Used attachment details are missing' );
$unused_items = wpmp_ci_rest( 'GET', '/media/unused' )->get_data()['items'];
$preview_items = array_values( array_filter( $unused_items, static function( $item ) use ( $unused ) { return (int) $item['attachment_id'] === $unused; } ) );
wpmp_ci_assert( count( $preview_items ) === 1 && ! empty( $preview_items[0]['preview_url'] ), 'Full-size preview URL missing' );

// Reproduce the legacy duplicate-whitelist problem.
$wpdb->insert( $table, array( 'attachment_id' => $protected, 'file_path' => get_attached_file( $protected ), 'status' => 'whitelisted' ) );
wpmp_ci_rest( 'POST', '/media/whitelist', array( $protected ) );
$block_trash = static function( $result, $post ) use ( $blocked ) {
	return (int) $post->ID === $blocked ? false : $result;
};
$storage_before_trash = wpmp_ci_rest( 'GET', '/storage/stats' )->get_data();
add_filter( 'pre_trash_post', $block_trash, 10, 2 );
$trashed = wpmp_ci_rest( 'POST', '/media/trash', array( $used, $unused, $protected, $blocked ) );
remove_filter( 'pre_trash_post', $block_trash, 10 );
wpmp_ci_assert( $status( $blocked ) === 'unused' && get_post_status( $blocked ) !== 'trash', 'Blocked trash was counted as success' );
wpmp_ci_assert( $trashed->get_data()['trashed_ids'] === array( $unused ) && $trashed->get_data()['saved'] === 0 && $trashed->get_data()['skipped'] === 3, 'Trash result accounting is incorrect' );
wpmp_ci_assert( $trashed->get_status() === 200 && $trashed->get_data()['trashed'] === 1, 'Trash selection or protection failed' );
wpmp_ci_assert( get_post_status( $used ) !== 'trash' && get_post_status( $protected ) !== 'trash', 'Protected media moved to trash' );
wpmp_ci_assert( get_post_status( $unused ) === 'trash' && is_file( $file ), 'Trash was not reversible' );
$storage_after_trash = wpmp_ci_rest( 'GET', '/storage/stats' )->get_data();
wpmp_ci_assert( $storage_after_trash['library_count'] === $storage_before_trash['library_count'] - 1, 'Current Media Library count did not reflect trash' );
wpmp_ci_assert( $storage_after_trash['recorded_count'] === $storage_before_trash['recorded_count'], 'Trash unexpectedly removed a recoverable scan record' );
wpmp_ci_assert( $storage_after_trash['total_size'] === $storage_before_trash['total_size'], 'Trash incorrectly reduced recorded storage' );
wpmp_ci_assert( array_sum( array_column( $storage_after_trash['by_type'], 'size' ) ) === $storage_after_trash['total_size'], 'Storage breakdown excludes files still on disk' );
wpmp_ci_assert( $storage_after_trash['unused_count'] === $storage_before_trash['unused_count'] - 1, 'Trashed file remains a review candidate' );
WPMP_Scanner::run();
wpmp_ci_assert( $status( $unused ) === 'trashed', 'Rescan erased the recovery ledger' );
wpmp_ci_assert( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE attachment_id = %d AND status = 'whitelisted'", $protected ) ) === 1, 'Rescan duplicated whitelist rows' );
$recovery = wpmp_ci_rest( 'GET', '/media/trashed' )->get_data();
wpmp_ci_assert( $recovery['total'] === 1 && (int) $recovery['items'][0]['attachment_id'] === $unused, 'Recovery list lost the trashed attachment' );
$block_restore = static function( $result, $post ) use ( $unused ) {
	return (int) $post->ID === $unused ? false : $result;
};
add_filter( 'pre_untrash_post', $block_restore, 10, 2 );
wpmp_ci_assert( wpmp_ci_rest( 'POST', '/media/restore', array( $unused ) )->get_status() === 409 && $status( $unused ) === 'trashed', 'Blocked restore erased the recovery record' );
remove_filter( 'pre_untrash_post', $block_restore, 10 );
$restored = wpmp_ci_rest( 'POST', '/media/restore', array( $unused ) );
wpmp_ci_assert( $restored->get_status() === 200 && $restored->get_data()['restored'] === 1, 'Restore failed' );
wpmp_ci_assert( get_post_status( $unused ) !== 'trash' && is_file( $file ), 'Restored attachment or original file missing' );
wpmp_ci_assert( $status( $unused ) === null, 'Restored attachment remains a stale cleanup candidate' );

// A row from the plugin must never authorize deletion of externally restored media.
wpmp_ci_assert( wpmp_ci_rest( 'POST', '/media/trash', array( $external, $to_delete ) )->get_data()['trashed'] === 2, 'Could not create trash fixtures' );
wpmp_ci_assert( (bool) wp_untrash_post( $external ), 'External restoration fixture failed' );
$old = wp_date( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS );
$wpdb->update( $table, array( 'trashed_date' => $old ), array( 'attachment_id' => $external ) );
$wpdb->update( $table, array( 'trashed_date' => $old ), array( 'attachment_id' => $to_delete ) );
wpmp_ci_assert( wpmp_ci_rest( 'POST', '/media/delete', array( $external ) )->get_status() === 409, 'Stale row authorized permanent deletion' );
WPMP_Cron::purge_old_trash();
wpmp_ci_assert( get_post( $external ) && get_post_status( $to_delete ) === 'trash', 'Cron deleted restored or recently re-trashed media' );
// The former UI represented "Never" using 365. Preserve the user's choice.
WPMP_Settings::update( array( 'trash_retention_days' => 365 ) );
wpmp_ci_assert( WPMP_Settings::get( 'trash_retention_days' ) === 0, 'Legacy disabled auto-purge choice not preserved' );
$request = new WP_REST_Request( 'POST', '/wpmp/v1/settings' );
$request->set_header( 'Content-Type', 'application/json' );
$request->set_body( wp_json_encode( array( 'trash_retention_days' => 0 ) ) );
wpmp_ci_assert( rest_do_request( $request )->get_data()['trash_retention_days'] === 0, 'Disabled auto-purge not saved' );
update_post_meta( $to_delete, '_wp_trash_meta_time', time() - 60 * DAY_IN_SECONDS );
WPMP_Cron::purge_old_trash();
wpmp_ci_assert( get_post_status( $to_delete ) === 'trash', 'Disabled auto-purge removed a file' );
WPMP_Settings::update( array( 'trash_retention_days' => 30 ) );
$block_delete = static function( $result, $post ) use ( $to_delete ) {
	return (int) $post->ID === $to_delete ? false : $result;
};
add_filter( 'pre_delete_attachment', $block_delete, 10, 2 );
wpmp_ci_assert( wpmp_ci_rest( 'POST', '/media/delete', array( $to_delete ) )->get_status() === 409 && $status( $to_delete ) === 'trashed', 'Failed permanent delete removed recovery record' );
remove_filter( 'pre_delete_attachment', $block_delete, 10 );
$deleted = wpmp_ci_rest( 'POST', '/media/delete', array( $to_delete ) );
wpmp_ci_assert( $deleted->get_status() === 200 && $deleted->get_data()['deleted'] === 1 && ! get_post( $to_delete ), 'Explicit deletion of actual trash failed' );
WPMP_Scanner::run();
wpmp_ci_assert( $status( $external ) === 'unused' && get_post( $external ), 'Rescan did not reconcile external restoration' );
echo "Synthetic media scan, coverage, preview, duplicates, permissions, repeated whitelist, trash-rescan-restore, failure handling and stale deletion protection tests passed.\n";
