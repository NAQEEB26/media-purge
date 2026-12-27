<?php
/**
 * Plugin Name: Media Purge
 * Plugin URI:  https://getmediapurge.com/
 * Description: Find and safely remove unused media, detect duplicates, and reclaim disk space — free to use, with advanced features planned.
 * Version:     1.4.8
 * Author:      Naqeeb Ul Rehman
 * Author URI:  https://profiles.wordpress.org/naqeeb026/
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: media-purge
 * Domain Path: /languages
 * Tested up to:     7.1
 * Requires at least: 5.8
 * Requires PHP: 7.4
 *
 * @package WP_Media_Purge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Initialize the Freemius SDK for optional connection and future licensing.
 * Keep the free cleanup functionality independent of Freemius availability.
 *
 * @return Freemius|null
 */
if ( ! function_exists( 'wpmp_fs' ) ) {
	function wpmp_fs() {
		global $wpmp_fs;

		if ( ! isset( $wpmp_fs ) ) {
			$autoload = __DIR__ . '/vendor/autoload.php';
			if ( ! is_readable( $autoload ) ) {
				// A source checkout without Composer dependencies can still run.
				return null;
			}

			require_once $autoload;

			if ( ! function_exists( 'fs_dynamic_init' ) ) {
				return null;
			}

			$wpmp_fs = fs_dynamic_init( array(
				'id'                => '51336',
				'slug'              => 'media-purge',
				'type'              => 'plugin',
				'public_key'        => 'pk_9ab5cb79b78709ff0552d7a6e5fa3',
				'is_premium'        => false,
				'has_addons'        => false,
				'has_paid_plans'    => false,
				'is_org_compliant'  => true,
				'menu'              => array(
					'slug'    => 'media-purge',
					'account' => false,
					'contact' => false,
					'support' => false,
					'parent'  => array( 'slug' => 'upload.php' ),
				),
			) );
		}

		return $wpmp_fs;
	}
}

/**
 * Idempotent uninstall cleanup; also works when the SDK is offline.
 */
function wpmp_uninstall_cleanup() {
	static $done = false;
	if ( $done ) {
		return;
	}

	$done = true;
	require_once __DIR__ . '/includes/class-wpmp-uninstaller.php';
	WPMP_Uninstaller::uninstall();
}

/**
 * Preserve the SDK's uninstall lifecycle when available, while ensuring
 * local cleanup does not depend on an account, connectivity or WP-CLI user.
 */
function wpmp_handle_uninstall() {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$fs = wpmp_fs();

	// Never remove shared data if the other edition is still active.
	if ( $fs && ( is_plugin_active( $fs->get_plugin_basename() ) ||
		is_plugin_active( $fs->premium_plugin_basename() ) ) ) {
		return;
	}

	try {
		if ( $fs && is_callable( array( 'Freemius', '_uninstall_plugin_hook' ) ) ) {
			Freemius::_uninstall_plugin_hook();
		}
	} finally {
		wpmp_uninstall_cleanup();
	}
}

/**
 * Register our native fallback after the SDK registers its own hook.
 */
function wpmp_register_uninstall_hook() {
	register_uninstall_hook( __FILE__, 'wpmp_handle_uninstall' );
}

if ( wpmp_fs() ) {
	wpmp_fs()->add_action( 'after_uninstall', 'wpmp_uninstall_cleanup' );
	do_action( 'wpmp_fs_loaded' );
} else {
	wpmp_register_uninstall_hook();
}

register_activation_hook( __FILE__, 'wpmp_register_uninstall_hook' );
add_action( 'deactivate_' . plugin_basename( __FILE__ ), 'wpmp_register_uninstall_hook', 999 );

/**
 * Plugin global constants.
 * Use these throughout the plugin for consistency.
 */
define( 'WPMP_VERSION', '1.4.8' );
define( 'WPMP_PLUGIN_FILE', __FILE__ );
define( 'WPMP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'WPMP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPMP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPMP_PREFIX', 'wpmp_' );
define( 'WPMP_REST_NAMESPACE', 'wpmp/v1' );
define( 'WPMP_DB_VERSION', '1.0' );

/**
 * Activate plugin.
 */
function wpmp_activate() {
	require_once WPMP_PLUGIN_DIR . 'includes/class-wpmp-activator.php';
	WPMP_Activator::activate();
}

/**
 * Deactivate plugin.
 */
function wpmp_deactivate() {
	require_once WPMP_PLUGIN_DIR . 'includes/class-wpmp-deactivator.php';
	WPMP_Deactivator::deactivate();
}

register_activation_hook( __FILE__, 'wpmp_activate' );
register_deactivation_hook( __FILE__, 'wpmp_deactivate' );

/**
 * Bootstrap the plugin.
 */
function wpmp_init() {
	// Register custom cron schedules.
	add_filter( 'cron_schedules', 'wpmp_add_cron_schedules' );

	// Plugin action links on Plugins page.
	add_filter( 'plugin_action_links_' . WPMP_PLUGIN_BASENAME, 'wpmp_plugin_action_links' );

	// Core includes.
	require_once WPMP_PLUGIN_DIR . 'includes/class-wpmp-loader.php';
	require_once WPMP_PLUGIN_DIR . 'includes/class-wpmp-settings.php';
	require_once WPMP_PLUGIN_DIR . 'includes/class-wpmp-cron.php';

	// Scanners.
	require_once WPMP_PLUGIN_DIR . 'scanner/class-wpmp-filesystem-scanner.php';
	require_once WPMP_PLUGIN_DIR . 'scanner/class-wpmp-content-scanner.php';
	require_once WPMP_PLUGIN_DIR . 'scanner/class-wpmp-meta-scanner.php';
	require_once WPMP_PLUGIN_DIR . 'scanner/class-wpmp-options-scanner.php';
	require_once WPMP_PLUGIN_DIR . 'scanner/class-wpmp-pagebuilder-scanner.php';
	require_once WPMP_PLUGIN_DIR . 'scanner/class-wpmp-scanner.php';

	WPMP_Cron::init();

	// Review prompt counts successful cleanups on REST requests (is_admin() is false there).
	require_once WPMP_PLUGIN_DIR . 'admin/class-wpmp-review-prompt.php';
	WPMP_Review_Prompt::init();

	// REST API must load on ALL requests (fetch hits frontend, not admin).
	require_once WPMP_PLUGIN_DIR . 'admin/class-wpmp-rest-api.php';
	new WPMP_REST_API();

	if ( is_admin() ) {
		require_once WPMP_PLUGIN_DIR . 'includes/class-wpmp-ajax.php';
		require_once WPMP_PLUGIN_DIR . 'admin/class-wpmp-admin.php';
		WPMP_Ajax::init();
		new WPMP_Admin();
	}

	// Scanner runs on scan start (admin or cron).
	add_action( 'wpmp_start_scan', array( 'WPMP_Scanner', 'run' ) );

	// Run a silent DB upgrade check — creates any missing tables added in new versions.
	wpmp_maybe_upgrade_db();

	$loader = new WPMP_Loader();
	$loader->run();
}

add_action( 'plugins_loaded', 'wpmp_init' );

/**
 * Add custom cron intervals.
 *
 * @param array $schedules Existing schedules.
 * @return array
 */
function wpmp_add_cron_schedules( $schedules ) {
	if ( ! isset( $schedules['monthly'] ) ) {
		$schedules['monthly'] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => __( 'Once Monthly', 'media-purge' ),
		);
	}
	return $schedules;
}

/**
 * Add Settings link to plugin action links on Plugins page.
 *
 * @param array $links Existing plugin action links.
 * @return array
 */
function wpmp_plugin_action_links( $links ) {
	$settings_link = '<a href="' . esc_url( admin_url( 'upload.php?page=media-purge' ) ) . '">'
		. esc_html__( 'Settings', 'media-purge' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}

/**
 * Run silent DB upgrade when the stored DB version is behind the current one.
 * This ensures new tables are created for existing installs without requiring
 * a manual deactivate/reactivate cycle.
 */
function wpmp_maybe_upgrade_db() {
	if ( get_option( 'wpmp_db_version' ) !== WPMP_DB_VERSION ) {
		require_once WPMP_PLUGIN_DIR . 'includes/class-wpmp-activator.php';
		WPMP_Activator::create_tables();
	}
}
