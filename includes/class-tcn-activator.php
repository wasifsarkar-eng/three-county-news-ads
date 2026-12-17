<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TCN_Activator {

	public static function activate() {
		TCN_DB::install();
		self::seed_durations();

		TCN_CPT::register_post_type();
		TCN_CPT::register_post_statuses();
		TCN_CPT::grant_capabilities();
		TCN_Clicks::add_rewrite_rules();

		self::schedule_jobs();

		flush_rewrite_rules();

		update_option( 'tcn_activated_at', current_time( 'mysql' ) );
	}

	private static function seed_durations() {
		global $wpdb;
		$table = TCN_DB::table( 'durations' );

		$existing = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		if ( $existing > 0 ) {
			return;
		}

		$defaults = array(
			array( '7 days', 7, 1 ),
			array( '30 days', 30, 2 ),
			array( '90 days', 90, 3 ),
		);

		foreach ( $defaults as $d ) {
			$wpdb->insert(
				$table,
				array(
					'label'      => $d[0],
					'days'       => $d[1],
					'sort_order' => $d[2],
					'status'     => 'active',
				),
				array( '%s', '%d', '%d', '%s' )
			);
		}
	}

	private static function schedule_jobs() {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		if ( ! as_next_scheduled_action( 'tcn_expire_packages' ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, HOUR_IN_SECONDS, 'tcn_expire_packages', array(), 'tcn' );
		}
		if ( ! as_next_scheduled_action( 'tcn_send_expiry_reminders' ) ) {
			as_schedule_recurring_action( strtotime( 'tomorrow 08:00' ), DAY_IN_SECONDS, 'tcn_send_expiry_reminders', array(), 'tcn' );
		}
		if ( ! as_next_scheduled_action( 'tcn_prune_click_data' ) ) {
			as_schedule_recurring_action( time() + DAY_IN_SECONDS, WEEK_IN_SECONDS, 'tcn_prune_click_data', array(), 'tcn' );
		}
	}
}
