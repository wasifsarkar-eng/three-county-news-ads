<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TCN_Emails {

	public function __construct() {
		add_action( 'tcn_order_activated', array( $this, 'send_activation_email' ), 10, 2 );
	}

	private function settings() {
		return wp_parse_args(
			get_option( 'tcn_settings', array() ),
			array(
				'notify_activation'      => 1,
				'notify_expiry_reminder' => 1,
				'notify_admin_low_stock' => 1,
				'admin_email'            => get_option( 'admin_email' ),
			)
		);
	}

	public function send_activation_email( $order_id, $package_ids ) {
		$settings = $this->settings();
		if ( empty( $settings['notify_activation'] ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$dashboard_url = apply_filters( 'tcn_dashboard_url', home_url( '/advertise/dashboard/' ) );

		$subject = __( 'Your ad placement is ready — add your creative', 'three-county-news-ads' );
		$body    = sprintf(
			/* translators: 1: customer first name, 2: number of slots, 3: dashboard URL */
			__( "Hi %1\$s,\n\nYour order is confirmed and %2\$d ad slot(s) are now active on your account. Add your creative to get it live:\n\n%3\$s\n\nThanks,\nThree County News", 'three-county-news-ads' ),
			$order->get_billing_first_name(),
			count( $package_ids ),
			$dashboard_url
		);

		wp_mail( $order->get_billing_email(), $subject, $body );
	}

	public function send_expiry_reminder( $package, $days_left ) {
		$settings = $this->settings();
		if ( empty( $settings['notify_expiry_reminder'] ) ) {
			return;
		}
		$user = get_userdata( $package->user_id );
		if ( ! $user ) {
			return;
		}

		$renew_url = apply_filters( 'tcn_renew_url', home_url( '/advertise/dashboard/?renew=' . $package->id ) );

		$subject = sprintf(
			/* translators: %d: days remaining */
			__( 'Your ad placement expires in %d day(s)', 'three-county-news-ads' ),
			$days_left
		);
		$body = sprintf(
			/* translators: 1: display name, 2: renewal URL */
			__( "Hi %1\$s,\n\nOne of your ad placements is expiring soon. Renew now to keep it running without a gap:\n\n%2\$s\n\nThanks,\nThree County News", 'three-county-news-ads' ),
			$user->display_name,
			$renew_url
		);

		wp_mail( $user->user_email, $subject, $body );
	}

	public function send_low_inventory_alert( $placement ) {
		$settings = $this->settings();
		if ( empty( $settings['notify_admin_low_stock'] ) || empty( $settings['admin_email'] ) ) {
			return;
		}

		$subject = sprintf(
			/* translators: %s: placement name */
			__( 'Low inventory: %s', 'three-county-news-ads' ),
			$placement->name
		);
		$body = sprintf(
			/* translators: %s: placement name */
			__( "The \"%s\" placement is nearly sold out. Consider raising the inventory cap or price.", 'three-county-news-ads' ),
			$placement->name
		);

		wp_mail( $settings['admin_email'], $subject, $body );
	}
}
