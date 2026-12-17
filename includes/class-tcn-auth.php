<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end login and registration so an advertiser never has to see
 * /wp-login.php. Deliberately thin: this hands off to wp_signon() and
 * WooCommerce's own wc_create_new_customer() rather than reimplementing
 * auth — we just catch the result and redirect back into our own UI
 * instead of WordPress's default (admin-post.php handlers, not a REST
 * route, so a plain <form> POST works with zero JavaScript required).
 */
class TCN_Auth {

	public function __construct() {
		add_action( 'admin_post_tcn_login', array( $this, 'handle_login' ) );
		add_action( 'admin_post_nopriv_tcn_login', array( $this, 'handle_login' ) );
		add_action( 'admin_post_tcn_register', array( $this, 'handle_register' ) );
		add_action( 'admin_post_nopriv_tcn_register', array( $this, 'handle_register' ) );
	}

	private function safe_redirect_target() {
		$raw = isset( $_POST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_POST['redirect_to'] ) ) : home_url( '/' );
		return wp_validate_redirect( $raw, home_url( '/' ) );
	}

	public function handle_login() {
		$redirect_to = $this->safe_redirect_target();

		if ( ! isset( $_POST['tcn_login_nonce'] ) || ! wp_verify_nonce( $_POST['tcn_login_nonce'], 'tcn_login' ) ) {
			wp_safe_redirect( add_query_arg( 'tcn_auth_error', 'nonce', $redirect_to ) );
			exit;
		}

		$creds = array(
			'user_login'    => isset( $_POST['tcn_username'] ) ? sanitize_user( wp_unslash( $_POST['tcn_username'] ) ) : '',
			'user_password' => isset( $_POST['tcn_password'] ) ? (string) $_POST['tcn_password'] : '', // raw on purpose — a password must never be sanitized/altered before verification
			'remember'      => ! empty( $_POST['tcn_remember'] ),
		);

		$user = wp_signon( $creds, is_ssl() );
		if ( is_wp_error( $user ) ) {
			wp_safe_redirect( add_query_arg( 'tcn_auth_error', 'invalid', $redirect_to ) );
			exit;
		}

		wp_safe_redirect( $redirect_to );
		exit;
	}

	public function handle_register() {
		$redirect_to = $this->safe_redirect_target();
		$back_to_register = add_query_arg( 'tcn_view', 'register', $redirect_to );

		if ( ! isset( $_POST['tcn_register_nonce'] ) || ! wp_verify_nonce( $_POST['tcn_register_nonce'], 'tcn_register' ) ) {
			wp_safe_redirect( add_query_arg( 'tcn_auth_error', 'nonce', $back_to_register ) );
			exit;
		}

		$email    = isset( $_POST['tcn_email'] ) ? sanitize_email( wp_unslash( $_POST['tcn_email'] ) ) : '';
		$password = isset( $_POST['tcn_password'] ) ? (string) $_POST['tcn_password'] : '';
		$name     = isset( $_POST['tcn_name'] ) ? sanitize_text_field( wp_unslash( $_POST['tcn_name'] ) ) : '';

		if ( ! is_email( $email ) ) {
			wp_safe_redirect( add_query_arg( 'tcn_auth_error', 'bad_email', $back_to_register ) );
			exit;
		}
		if ( strlen( $password ) < 8 ) {
			wp_safe_redirect( add_query_arg( 'tcn_auth_error', 'weak_password', $back_to_register ) );
			exit;
		}
		if ( email_exists( $email ) ) {
			wp_safe_redirect( add_query_arg( 'tcn_auth_error', 'exists', $back_to_register ) );
			exit;
		}

		// wc_create_new_customer() does the real work: username generation,
		// the 'customer' role assignment (which already carries our
		// tcn_edit_ads/tcn_publish_ads capabilities), and WooCommerce's own
		// new-account email if that's enabled in WooCommerce settings.
		$customer_id = function_exists( 'wc_create_new_customer' )
			? wc_create_new_customer( $email, '', $password )
			: wp_create_user( $email, $password, $email );

		if ( is_wp_error( $customer_id ) ) {
			wp_safe_redirect( add_query_arg( 'tcn_auth_error', 'registration_failed', $back_to_register ) );
			exit;
		}

		if ( $name ) {
			$parts = explode( ' ', $name, 2 );
			wp_update_user(
				array(
					'ID'           => $customer_id,
					'display_name' => $name,
					'first_name'   => $parts[0],
					'last_name'    => isset( $parts[1] ) ? $parts[1] : '',
				)
			);
		}

		if ( function_exists( 'wc_set_customer_auth_cookie' ) ) {
			wc_set_customer_auth_cookie( $customer_id );
		} else {
			wp_set_current_user( $customer_id );
			wp_set_auth_cookie( $customer_id );
		}

		TCN_Audit_Log::record( $customer_id, 'advertiser_registered', 'user', $customer_id );

		wp_safe_redirect( $redirect_to );
		exit;
	}
}
