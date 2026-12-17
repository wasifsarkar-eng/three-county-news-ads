<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Ad packages are tied to paid WooCommerce orders — never dropped on a bare
// "delete plugin" click. Site owners who explicitly want data removed can set
// this constant in wp-config.php before deleting.
if ( ! defined( 'TCN_REMOVE_DATA_ON_UNINSTALL' ) || ! TCN_REMOVE_DATA_ON_UNINSTALL ) {
	return;
}

global $wpdb;

foreach ( array( 'placements', 'durations', 'placement_pricing', 'packages', 'clicks', 'blocked_domains', 'audit_log' ) as $table ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}tcn_{$table}" ); // phpcs:ignore
}

$ads = get_posts(
	array(
		'post_type'      => 'tcn_ad',
		'post_status'    => 'any',
		'numberposts'    => -1,
		'fields'         => 'ids',
	)
);
foreach ( $ads as $ad_id ) {
	wp_delete_post( $ad_id, true );
}

delete_option( 'tcn_db_version' );
delete_option( 'tcn_activated_at' );
delete_option( 'tcn_settings' );
