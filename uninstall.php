<?php
/**
 * Malvyn AI Lip Sync — uninstall cleanup.
 *
 * Removes the plugin's options, cached account transient, scheduled
 * polling event, and all local job records. Imported media files are
 * the site owner's property and are deliberately NOT deleted.
 *
 * @package Malvyn_AI_Lip_Sync
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Options and transients.
delete_option( 'mals_options' );
delete_transient( 'mals_account_cache' );

// Scheduled polling event.
$mals_timestamp = wp_next_scheduled( 'mals_poll_jobs' );
if ( $mals_timestamp ) {
	wp_unschedule_event( $mals_timestamp, 'mals_poll_jobs' );
}
wp_clear_scheduled_hook( 'mals_poll_jobs' );

// Local job records (posts + their meta). Media Library attachments
// created from finished jobs are left untouched on purpose.
$mals_jobs = get_posts(
	array(
		'post_type'      => 'mals_job',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $mals_jobs as $mals_job_id ) {
	wp_delete_post( (int) $mals_job_id, true );
}
