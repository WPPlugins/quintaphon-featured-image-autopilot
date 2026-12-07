<?php
/**
 * Uninstall: remove everything this plugin (and its version 1) stored. Featured images on posts stay.
 *
 * The options of the original third-party plugin (quick-featured-images-settings and
 * quick-featured-images-defaults) are left alone on purpose.
 *
 * @package Thumbrule
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Delete options and transients of one site.
 *
 * @param int[] $user_ids All user IDs (bulk jobs are stored per user).
 */
function qpifi_uninstall_site( $user_ids ) {
	$options = array(
		// Version 2.
		'qpifi_settings',
		'qpifi_presets',
		'qpifi_migrated',
		'qpifi_saved_tasks',
		// Version 1 and the fork it was based on.
		'instant-featured-images-settings',
		'instant-featured-images-defaults',
		'ifi_settings_migrated',
		'quick-featured-images-plus-settings',
		'quick-featured-images-plus-defaults',
		'qfip_imported',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	$transients = array( 'qpifi_stats', 'qpifi_welcome', 'instant-featured-images', 'ifi_dashboard_stats', 'ifi_dashboard_stats_v2', 'ifi_dashboard_stats_v3' );
	foreach ( $transients as $transient ) {
		delete_transient( $transient );
	}
	foreach ( $user_ids as $user_id ) {
		delete_transient( 'qpifi_job_' . (int) $user_id );
		delete_transient( 'ifi_bulk_job_' . (int) $user_id );
	}
}

$qpifi_user_ids = get_users(
	array(
		'blog_id' => is_multisite() ? 0 : get_current_blog_id(),
		'fields'  => 'ID',
	)
);
$qpifi_user_ids = array_map( 'intval', (array) $qpifi_user_ids );

if ( is_multisite() ) {
	$qpifi_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $qpifi_sites as $qpifi_site_id ) {
		switch_to_blog( (int) $qpifi_site_id );
		qpifi_uninstall_site( $qpifi_user_ids );
		restore_current_blog();
	}
} else {
	qpifi_uninstall_site( $qpifi_user_ids );
}

// User meta is shared by the whole network.
delete_metadata( 'user', 0, 'qpifi_rules_per_page', '', true );
delete_metadata( 'user', 0, 'qfip_defaults_per_page', '', true );
delete_metadata( 'user', 0, 'qpifi_hide_donate', '', true );
delete_metadata( 'user', 0, 'qpifi_undo', '', true );
