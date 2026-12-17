<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires the Action Scheduler jobs registered on activation to their actual
 * work. Action Scheduler (bundled with WooCommerce) just calls do_action()
 * on these hook names at the scheduled time — no cron dependency on site traffic.
 */
class TCN_Scheduler {

	private $packages;
	private $clicks;
	private $emails;

	public function __construct( TCN_Packages $packages, TCN_Clicks $clicks, TCN_Emails $emails ) {
		$this->packages = $packages;
		$this->clicks   = $clicks;
		$this->emails   = $emails;

		add_action( 'tcn_expire_packages', array( $this, 'expire_packages' ) );
		add_action( 'tcn_send_expiry_reminders', array( $this, 'send_expiry_reminders' ) );
		add_action( 'tcn_prune_click_data', array( $this, 'prune_click_data' ) );
	}

	public function expire_packages() {
		$this->packages->expire_due_packages();
	}

	public function send_expiry_reminders() {
		foreach ( array( 7, 2 ) as $days_left ) {
			$due = $this->packages->get_packages_expiring_on_day( $days_left );
			foreach ( $due as $package ) {
				$this->emails->send_expiry_reminder( $package, $days_left );
			}
		}
	}

	public function prune_click_data() {
		$settings = wp_parse_args( get_option( 'tcn_settings', array() ), array( 'click_retention_days' => 365 ) );
		$this->clicks->prune_old_clicks( (int) $settings['click_retention_days'] );
	}
}
