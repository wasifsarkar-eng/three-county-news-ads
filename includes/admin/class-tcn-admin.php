<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the native wp-admin menu tree. Every screen here uses plain
 * WordPress admin UI (list tables, form-table, notices) — the glassmorphism
 * system is front-end only and never loaded here.
 */
class TCN_Admin {

	public $placements;
	public $durations;
	public $orders;
	public $clicks;
	public $blocked_domains;
	public $settings;

	public function __construct() {
		$this->placements      = new TCN_Admin_Placements();
		$this->durations       = new TCN_Admin_Durations();
		$this->orders          = new TCN_Admin_Orders();
		$this->clicks          = new TCN_Admin_Clicks();
		$this->blocked_domains = new TCN_Admin_Blocked_Domains();
		$this->settings        = new TCN_Admin_Settings();

		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_notices', array( $this, 'render_notices' ) );
	}

	public function register_menu() {
		add_menu_page(
			__( 'Ad Platform', 'three-county-news-ads' ),
			__( 'Ad Platform', 'three-county-news-ads' ),
			'manage_options',
			'tcn-ads',
			array( $this->placements, 'render' ),
			'dashicons-megaphone',
			56
		);

		add_submenu_page( 'tcn-ads', __( 'Placements', 'three-county-news-ads' ), __( 'Placements', 'three-county-news-ads' ), 'manage_options', 'tcn-ads', array( $this->placements, 'render' ) );
		add_submenu_page( 'tcn-ads', __( 'Durations & Pricing', 'three-county-news-ads' ), __( 'Durations & Pricing', 'three-county-news-ads' ), 'manage_options', 'tcn-ads-pricing', array( $this->durations, 'render' ) );
		add_submenu_page( 'tcn-ads', __( 'Orders & Packages', 'three-county-news-ads' ), __( 'Orders & Packages', 'three-county-news-ads' ), 'manage_options', 'tcn-ads-orders', array( $this->orders, 'render' ) );
		add_submenu_page( 'tcn-ads', __( 'Click Reports', 'three-county-news-ads' ), __( 'Click Reports', 'three-county-news-ads' ), 'manage_options', 'tcn-ads-clicks', array( $this->clicks, 'render' ) );
		add_submenu_page( 'tcn-ads', __( 'Blocked Domains', 'three-county-news-ads' ), __( 'Blocked Domains', 'three-county-news-ads' ), 'manage_options', 'tcn-ads-blocked', array( $this->blocked_domains, 'render' ) );
		add_submenu_page( 'tcn-ads', __( 'Settings', 'three-county-news-ads' ), __( 'Settings', 'three-county-news-ads' ), 'manage_options', 'tcn-ads-settings', array( $this->settings, 'render' ) );
	}

	public function render_notices() {
		if ( empty( $_GET['tcn_notice'] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$type = isset( $_GET['tcn_notice_type'] ) && 'error' === $_GET['tcn_notice_type'] ? 'error' : 'success'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$message = sanitize_text_field( wp_unslash( $_GET['tcn_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( $message ) );
	}

	public static function redirect_with_notice( $page, $message, $is_error = false ) {
		$url = add_query_arg(
			array(
				'page'            => $page,
				'tcn_notice'      => rawurlencode( $message ),
				'tcn_notice_type' => $is_error ? 'error' : 'success',
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}
}
