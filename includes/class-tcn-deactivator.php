<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TCN_Deactivator {

	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'tcn_expire_packages', array(), 'tcn' );
			as_unschedule_all_actions( 'tcn_send_expiry_reminders', array(), 'tcn' );
			as_unschedule_all_actions( 'tcn_prune_click_data', array(), 'tcn' );
		}

		flush_rewrite_rules();
	}
}
