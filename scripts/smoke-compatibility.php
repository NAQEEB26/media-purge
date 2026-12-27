<?php
/**
 * Disposable integration fixtures for current free scanner paths.
 * This test does not claim comprehensive support for any page builder or
 * premium addon. No customer data or paid plugin is used.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || getenv( 'GITHUB_ACTIONS' ) !== 'true' || wp_parse_url( home_url(), PHP_URL_HOST ) !== 'media-purge.test' ) {
	exit( 1 );
}
function wpmp_compat_assert( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
}
function wpmp_compat_attachment( $name ) {
	$bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aZ0kAAAAASUVORK5CYII=' );
	$upload = wp_upload_bits( $name . '.png', null, $bytes );
	wpmp_compat_assert( empty( $upload['error'] ), 'Synthetic image upload failed' );
	$id = wp_insert_attachment( array(
		'post_title' => $name,
		'post_mime_type' => 'image/png',
		'post_status' => 'inherit',
	), $upload['file'], 0, true );
	wpmp_compat_assert( is_int( $id ) && $id > 0, 'Fixture attachment creation failed' );
	return $id;
}
wpmp_compat_assert( defined( 'ELEMENTOR_VERSION' ) && class_exists( 'WooCommerce' ) && function_exists( 'acf_add_local_field_group' ), 'Compatibility plugins did not load' );
echo 'Compatibility environment: WordPress ' . get_bloginfo( 'version' ) . ', PHP ' . PHP_VERSION . ', Elementor ' . ELEMENTOR_VERSION . ', WooCommerce ' . WC_VERSION . ', ACF ' . ACF_VERSION . PHP_EOL;

$gutenberg = wpmp_compat_attachment( 'fixture-gutenberg-block' );
$elementor_image = wpmp_compat_attachment( 'fixture-elementor-image' );
$elementor_bg = wpmp_compat_attachment( 'fixture-elementor-background' );
$woo_featured = wpmp_compat_attachment( 'fixture-woo-featured' );
$woo_gallery = wpmp_compat_attachment( 'fixture-woo-gallery' );
$acf_image = wpmp_compat_attachment( 'fixture-acf-image' );
$unreferenced = wpmp_compat_attachment( 'fixture-no-reference' );

$page = wp_insert_post( array(
	'post_title' => 'Compatibility fixture page',
	'post_type' => 'page',
	'post_status' => 'publish',
	'post_content' => '<!-- wp:image {"id":' . $gutenberg . '} --><figure class="wp-block-image"><img class="wp-image-' . $gutenberg . '" src="' . esc_url( wp_get_attachment_url( $gutenberg ) ) . '" /></figure><!-- /wp:image -->',
), true );
wpmp_compat_assert( is_int( $page ) && $page > 0, 'Compatibility page creation failed' );

// Actual Elementor plugin is active; exercise its existing classic-widget
// storage schema, including nested elements and media controls.
$elementor_data = array(
	array(
		'id' => 'fixture1',
		'elType' => 'container',
		'settings' => array( 'background_image' => array( 'id' => $elementor_bg, 'url' => wp_get_attachment_url( $elementor_bg ) ) ),
		'elements' => array(
			array(
				'id' => 'fixture2',
				'elType' => 'widget',
				'widgetType' => 'image',
				'settings' => array( 'image' => array( 'id' => $elementor_image, 'url' => wp_get_attachment_url( $elementor_image ) ) ),
				'elements' => array(),
			),
		),
	),
);
update_post_meta( $page, '_elementor_edit_mode', 'builder' );
update_post_meta( $page, '_elementor_data', wp_slash( wp_json_encode( $elementor_data ) ) );

// Use WooCommerce product APIs, not invented fake product metadata.
$product = new WC_Product_Simple();
$product->set_name( 'Synthetic compatibility product' );
$product->set_status( 'publish' );
$product->set_regular_price( '10.00' );
$product->set_image_id( $woo_featured );
$product->set_gallery_image_ids( array( $woo_gallery ) );
wpmp_compat_assert( $product->save() > 0, 'WooCommerce fixture product save failed' );

// ACF free image field with a non-media-like field name tests the existing
// generic ACF companion-meta detection rather than a name-based shortcut.
acf_add_local_field_group( array(
	'key' => 'group_wpmp_ci',
	'title' => 'Synthetic compatibility',
	'fields' => array(
		array( 'key' => 'field_wpmp_ci_visual', 'label' => 'Visual', 'name' => 'primary_visual', 'type' => 'image', 'return_format' => 'id' ),
	),
	'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ) ),
) );
update_field( 'field_wpmp_ci_visual', $acf_image, $page );
wpmp_compat_assert( (int) get_post_meta( $page, 'primary_visual', true ) === $acf_image && get_post_meta( $page, '_primary_visual', true ) === 'field_wpmp_ci_visual', 'ACF did not save the fixture field' );

WPMP_Settings::update( array( 'skip_recent' => false, 'scan_woocommerce' => true ) );
WPMP_Scanner::run();

global $wpdb;
$table = $wpdb->prefix . 'wpmp_scan_results';
foreach ( array( $gutenberg, $elementor_image, $elementor_bg, $woo_featured, $woo_gallery, $acf_image ) as $id ) {
	$status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE attachment_id = %d LIMIT 1", $id ) );
	wpmp_compat_assert( 'used' === $status, 'Existing free reference path failed for attachment ' . $id );
}
wpmp_compat_assert( 'unused' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE attachment_id = %d LIMIT 1", $unreferenced ) ), 'Unreferenced control was not detected' );

// Confirm the builder-specific scanner itself detected the controls,
// independently of the generic URL scanner.
$builder_refs = WPMP_PageBuilder_Scanner::get_references();
foreach ( array( $elementor_image, $elementor_bg ) as $id ) {
	wpmp_compat_assert( in_array( $id, $builder_refs['ids'], true ), 'Elementor-specific media reader missed a fixture' );
}
$meta_refs = WPMP_Meta_Scanner::get_references();
wpmp_compat_assert( in_array( $woo_gallery, $meta_refs['ids'], true ) && in_array( $acf_image, $meta_refs['ids'], true ), 'Gallery or ACF ID reference is missing' );

WPMP_Settings::update( array( 'scan_woocommerce' => false ) );
$without_gallery = WPMP_Meta_Scanner::get_references();
wpmp_compat_assert( ! in_array( $woo_gallery, $without_gallery['ids'], true ) && in_array( $woo_featured, $without_gallery['ids'], true ), 'Gallery toggle removed featured-image protection or failed to disable gallery reader' );
WPMP_Settings::update( array( 'scan_woocommerce' => true ) );
$status = rest_do_request( new WP_REST_Request( 'GET', '/wpmp/v1/scan/status' ) );
$coverage = $status->get_data()['coverage'];
wpmp_compat_assert( in_array( 'Elementor', $coverage['builders'], true ) && $coverage['woocommerce_active'] && $coverage['woocommerce_galleries'], 'Scan coverage does not report active compatibility plugins' );
echo "Current free Gutenberg, Elementor classic image/background, WooCommerce featured/gallery and ACF free image field fixtures passed.\n";
