<?php
/**
 * Plugin Name: Three County News — Advertiser Platform
 * Plugin URI: https://threecountynews.com
 * Description: Self-service ad placement purchasing, management, and click analytics for advertisers, settled through WooCommerce. Standalone — no theme dependency.
 * Version: 1.3.0
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Three County News
 * Text Domain: three-county-news-ads
 * Domain Path: /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'TCN_VERSION', '1.3.0' );
define( 'TCN_DB_VERSION', '1.1.0' );
define( 'TCN_PLUGIN_FILE', __FILE__ );
define( 'TCN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'TCN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'TCN_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

spl_autoload_register(
	function ( $class ) {
		if ( 0 !== strpos( $class, 'TCN_' ) ) {
			return;
		}
		$file = 'class-' . strtolower( str_replace( '_', '-', $class ) ) . '.php';
		foreach ( array( 'includes/', 'includes/admin/' ) as $dir ) {
			$path = TCN_PLUGIN_DIR . $dir . $file;
			if ( file_exists( $path ) ) {
				require_once $path;
				return;
			}
		}
	}
);

register_activation_hook( __FILE__, array( 'TCN_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TCN_Deactivator', 'deactivate' ) );

/**
 * Bootstraps the plugin once all plugins (including WooCommerce) have loaded.
 */
function tcn_boot_plugin() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			function () {
				echo '<div class="notice notice-error"><p>' .
					esc_html__( 'Three County News — Advertiser Platform requires WooCommerce to be installed and active.', 'three-county-news-ads' ) .
					'</p></div>';
			}
		);
		return;
	}

	TCN_Plugin::instance()->run();
}
add_action( 'plugins_loaded', 'tcn_boot_plugin', 20 );
