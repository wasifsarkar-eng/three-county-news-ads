<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central orchestrator. Every component hooks itself in its own constructor;
 * this class just decides which components exist and wires them once.
 */
final class TCN_Plugin {

	private static $instance = null;

	/** @var array<string,object> */
	private $components = array();

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function run() {
		load_plugin_textdomain( 'three-county-news-ads', false, dirname( TCN_PLUGIN_BASENAME ) . '/languages' );

		TCN_DB::maybe_upgrade();

		$this->components['auth']        = new TCN_Auth();
		$this->components['cpt']         = new TCN_CPT();
		$this->components['pricing']      = new TCN_Pricing();
		$this->components['packages']     = new TCN_Packages();
		$this->components['woocommerce']  = new TCN_WooCommerce( $this->components['pricing'], $this->components['packages'] );
		$this->components['uploads']      = new TCN_Uploads();
		$this->components['clicks']       = new TCN_Clicks();
		$this->components['emails']       = new TCN_Emails();
		$this->components['scheduler']    = new TCN_Scheduler( $this->components['packages'], $this->components['clicks'], $this->components['emails'] );
		$this->components['rest']         = new TCN_REST_Controller( $this->components['pricing'], $this->components['packages'], $this->components['clicks'], $this->components['uploads'] );
		$this->components['shortcodes']   = new TCN_Shortcodes();
		$this->components['display']      = new TCN_Display( $this->components['pricing'] );

		if ( is_admin() ) {
			$this->components['admin'] = new TCN_Admin();
		}

		do_action( 'tcn_plugin_loaded' );
	}

	public function get( $key ) {
		return isset( $this->components[ $key ] ) ? $this->components[ $key ] : null;
	}
}
