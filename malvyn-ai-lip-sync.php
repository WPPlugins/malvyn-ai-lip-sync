<?php
/**
 * Plugin Name:       Malvyn AI Lip Sync
 * Plugin URI:        https://malvyn.ai/ai-video-plugin.html
 * Description:       Record once, sell in every language. Lip sync your talking videos to any voice or language from your WordPress dashboard and pages, powered by the Malvyn generation service. Finished clips land in your own Media Library. Failed jobs are refunded in full, automatically.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Malvyn
 * Author URI:        https://malvyn.ai
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       malvyn-ai-lip-sync
 * Domain Path:       /languages
 *
 * @package Malvyn_AI_Lip_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MALS_VERSION', '1.0.0' );
define( 'MALS_PLUGIN_FILE', __FILE__ );
define( 'MALS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MALS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MALS_OPTION_KEY', 'mals_options' );
define( 'MALS_DEFAULT_API_BASE', 'https://store.malvyn.ai/api/v1' );
define( 'MALS_CRON_HOOK', 'mals_poll_jobs' );
define( 'MALS_CRON_SCHEDULE', 'mals_every_two_minutes' );

require_once MALS_PLUGIN_DIR . 'includes/class-mals-api.php';
require_once MALS_PLUGIN_DIR . 'includes/class-mals-admin.php';
require_once MALS_PLUGIN_DIR . 'includes/class-mals-jobs.php';
require_once MALS_PLUGIN_DIR . 'includes/class-mals-widget.php';

/**
 * Add the two-minute cron schedule used for job polling.
 *
 * @param array $schedules Existing schedules.
 * @return array
 */
function mals_add_cron_schedule( $schedules ) {
	if ( ! isset( $schedules[ MALS_CRON_SCHEDULE ] ) ) {
		$schedules[ MALS_CRON_SCHEDULE ] = array(
			'interval' => 120,
			'display'  => __( 'Every Two Minutes (Malvyn AI Lip Sync)', 'malvyn-ai-lip-sync' ),
		);
	}
	return $schedules;
}
add_filter( 'cron_schedules', 'mals_add_cron_schedule' );

/**
 * Activation: seed default options and schedule the polling event.
 */
function mals_activate() {
	if ( false === get_option( MALS_OPTION_KEY ) ) {
		add_option( MALS_OPTION_KEY, Mals_Admin::default_options() );
	}
	// Make sure the custom post type exists before any flush.
	Mals_Jobs::register_post_type();
	flush_rewrite_rules();
	if ( ! wp_next_scheduled( MALS_CRON_HOOK ) ) {
		wp_schedule_event( time(), MALS_CRON_SCHEDULE, MALS_CRON_HOOK );
	}
}
register_activation_hook( __FILE__, 'mals_activate' );

/**
 * Deactivation: stop the polling event. Options and jobs are kept
 * (uninstall.php is responsible for full cleanup).
 */
function mals_deactivate() {
	$timestamp = wp_next_scheduled( MALS_CRON_HOOK );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, MALS_CRON_HOOK );
	}
	flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'mals_deactivate' );

/**
 * Wire up the plugin's components.
 */
function mals_init() {
	Mals_Jobs::init();
	Mals_Widget::init();
	if ( is_admin() ) {
		Mals_Admin::init();
	}
}
add_action( 'plugins_loaded', 'mals_init' );
