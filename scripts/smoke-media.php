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
$file = get_attached_file( $unused );
$post = wp_insert_post( array(
	'post_title' => 'Synthetic reference',
	'post_status' => 'publish',
	'post_content' => '<img class="wp-image-' . $used . '" src="' . esc_url( wp_get_attachment_url( $used ) ) . '" alt="">',
), true );
wpmp_ci_assert( is_int( $post ) && $post > 0, 'Fixture post creation failed' );
WPMP_Settings::update( array( 'skip_recent' => false ) );
WPMP_Scanner::run();
$table = $wpdb->prefix . 'wpmp_scan_results';
$status = static function( $id ) use ( $wpdb, $table ) {
	return $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE attachment_id = %d LIMIT 1", $id ) );
};
wpmp_ci_assert( $status( $used ) === 'used', 'Referenced attachment not protected' );
wpmp_ci_assert( $status( $unused ) === 'unused', 'Unused fixture not detected' );
wpmp_ci_assert( $status( $protected ) === 'unused', 'Unattached fixture not detected' );
$admin = get_current_user_id();
wp_set_current_user( 0 );
wpmp_ci_assert( wpmp_ci_rest( 'GET', '/media/duplicates' )->get_status() >= 400, 'Anonymous media endpoint accessible' );
wp_set_current_user( $admin );
$duplicates = wpmp_ci_rest( 'GET', '/media/duplicates' );
wpmp_ci_assert( $duplicates->get_status() === 200 && $duplicates->get_data()['total_groups'] >= 1, 'Duplicate detection unavailable' );
$whitelist = wpmp_ci_rest( 'POST', '/media/whitelist', array( $protected ) );
wpmp_ci_assert( $whitelist->get_status() === 200 && $status( $protected ) === 'whitelisted', 'Whitelist failed' );
$trashed = wpmp_ci_rest( 'POST', '/media/trash', array( $used, $unused, $protected ) );
wpmp_ci_assert( $trashed->get_status() === 200 && $trashed->get_data()['trashed'] === 1, 'Trash selection or protection failed' );
wpmp_ci_assert( get_post_status( $used ) !== 'trash' && get_post_status( $protected ) !== 'trash', 'Protected media moved to trash' );
wpmp_ci_assert( get_post_status( $unused ) === 'trash' && is_file( $file ), 'Trash was not reversible' );
$restored = wpmp_ci_rest( 'POST', '/media/restore', array( $unused ) );
wpmp_ci_assert( $restored->get_status() === 200 && $restored->get_data()['restored'] === 1, 'Restore failed' );
wpmp_ci_assert( get_post_status( $unused ) !== 'trash' && is_file( $file ), 'Restored attachment or original file missing' );
echo "Synthetic media scan, duplicate detection, permission, whitelist, trash and restore tests passed.\n";
