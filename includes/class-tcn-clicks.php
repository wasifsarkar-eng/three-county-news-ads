<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The click redirect endpoint and the click analytics reads that sit on top
 * of the same table. The redirect target is NEVER read from the request —
 * only an opaque per-ad token is, and the destination is looked up
 * server-side — so there is no open-redirect surface here at all.
 *
 * IMPORTANT for ops: exclude the /tcn-go/ path from any page-caching layer
 * (Varnish/Nginx/cache plugin) — it must always execute PHP.
 */
class TCN_Clicks {

	const REWRITE_BASE = 'tcn-go';

	public function __construct() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( $this, 'register_query_var' ) );
		add_action( 'template_redirect', array( $this, 'maybe_handle_click' ), 0 );
	}

	public static function add_rewrite_rules() {
		add_rewrite_rule( '^' . self::REWRITE_BASE . '/([A-Za-z0-9]+)/?$', 'index.php?tcn_click_token=$matches[1]', 'top' );
	}

	public function register_query_var( $vars ) {
		$vars[] = 'tcn_click_token';
		return $vars;
	}

	public static function click_url( $token ) {
		return home_url( self::REWRITE_BASE . '/' . $token . '/' );
	}

	public static function ensure_click_token( $ad_id ) {
		$token = get_post_meta( $ad_id, '_tcn_click_token', true );
		if ( $token ) {
			return $token;
		}
		do {
			$token = wp_generate_password( 24, false, false );
		} while ( self::token_in_use( $token ) );

		update_post_meta( $ad_id, '_tcn_click_token', $token );
		return $token;
	}

	private static function token_in_use( $token ) {
		$existing = get_posts(
			array(
				'post_type'      => 'tcn_ad',
				'post_status'    => 'any',
				'meta_key'       => '_tcn_click_token',
				'meta_value'     => $token,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return ! empty( $existing );
	}

	public function maybe_handle_click() {
		$token = get_query_var( 'tcn_click_token' );
		if ( empty( $token ) ) {
			return;
		}
		$token = preg_replace( '/[^A-Za-z0-9]/', '', $token );

		nocache_headers(); // this response must never be page-cached

		$ad_id = $this->find_ad_by_token( $token );
		$package = $ad_id ? $this->find_active_package_for_ad( $ad_id ) : null;

		if ( ! $ad_id || ! $package ) {
			wp_safe_redirect( home_url( '/' ), 302 );
			exit;
		}

		$destination = get_post_meta( $ad_id, '_tcn_destination_url', true );
		$validated   = TCN_Security::validate_destination_url( $destination );
		if ( is_wp_error( $validated ) ) {
			wp_safe_redirect( home_url( '/' ), 302 );
			exit;
		}

		$this->record_click( $package->id, $ad_id, $package->placement_id );

		$host = wp_parse_url( $validated, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			function ( $hosts ) use ( $host ) {
				$hosts[] = $host;
				return $hosts;
			}
		);

		wp_safe_redirect( $validated, 302 );
		exit;
	}

	private function find_ad_by_token( $token ) {
		$posts = get_posts(
			array(
				'post_type'      => 'tcn_ad',
				'post_status'    => 'publish',
				'meta_key'       => '_tcn_click_token',
				'meta_value'     => $token,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return empty( $posts ) ? 0 : (int) $posts[0];
	}

	private function find_active_package_for_ad( $ad_id ) {
		global $wpdb;
		$table = TCN_DB::table( 'packages' );
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE ad_id = %d AND status = 'active' AND end_date >= %s ORDER BY end_date DESC LIMIT 1",
				$ad_id,
				current_time( 'mysql' )
			)
		); // phpcs:ignore
	}

	private function record_click( $package_id, $ad_id, $placement_id ) {
		global $wpdb;
		$table = TCN_DB::table( 'clicks' );

		$referrer      = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$referrer_host = $referrer ? wp_parse_url( $referrer, PHP_URL_HOST ) : null;
		$ua            = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		$wpdb->insert(
			$table,
			array(
				'package_id'    => $package_id,
				'ad_id'         => $ad_id,
				'placement_id'  => $placement_id,
				'clicked_at'    => current_time( 'mysql' ),
				'ip_hash'       => TCN_Security::analytics_hash( TCN_Security::client_ip() ),
				'ua_hash'       => TCN_Security::analytics_hash( $ua ),
				'referrer_host' => $referrer_host ? substr( $referrer_host, 0, 191 ) : null,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%s' )
		);
	}

	/* ---------------------------------------------------------------
	 * Reporting — every method here is scoped by $user_id (ownership),
	 * never a raw "give me all clicks" call from the advertiser side.
	 * ------------------------------------------------------------- */

	public function get_summary_for_user( $user_id, $days = 30 ) {
		global $wpdb;
		$clicks   = TCN_DB::table( 'clicks' );
		$packages = TCN_DB::table( 'packages' );
		$since    = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$clicks} c INNER JOIN {$packages} p ON p.id = c.package_id
				 WHERE p.user_id = %d AND c.clicked_at >= %s",
				$user_id,
				$since
			)
		); // phpcs:ignore
	}

	public function get_clicks_by_ad_for_user( $user_id, $days = 30 ) {
		global $wpdb;
		$clicks   = TCN_DB::table( 'clicks' );
		$packages = TCN_DB::table( 'packages' );
		$since    = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.ad_id, COUNT(*) AS total FROM {$clicks} c
				 INNER JOIN {$packages} p ON p.id = c.package_id
				 WHERE p.user_id = %d AND c.clicked_at >= %s
				 GROUP BY c.ad_id ORDER BY total DESC",
				$user_id,
				$since
			)
		); // phpcs:ignore
	}

	public function get_clicks_by_date_for_user( $user_id, $days = 30 ) {
		global $wpdb;
		$clicks   = TCN_DB::table( 'clicks' );
		$packages = TCN_DB::table( 'packages' );
		$since    = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(c.clicked_at) AS day, COUNT(*) AS total FROM {$clicks} c
				 INNER JOIN {$packages} p ON p.id = c.package_id
				 WHERE p.user_id = %d AND c.clicked_at >= %s
				 GROUP BY DATE(c.clicked_at) ORDER BY day ASC",
				$user_id,
				$since
			)
		); // phpcs:ignore
	}

	public function get_clicks_by_placement_for_user( $user_id, $days = 30 ) {
		global $wpdb;
		$clicks   = TCN_DB::table( 'clicks' );
		$packages = TCN_DB::table( 'packages' );
		$since    = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.placement_id, COUNT(*) AS total FROM {$clicks} c
				 INNER JOIN {$packages} p ON p.id = c.package_id
				 WHERE p.user_id = %d AND c.clicked_at >= %s
				 GROUP BY c.placement_id ORDER BY total DESC",
				$user_id,
				$since
			)
		); // phpcs:ignore
	}

	public function export_rows_for_user( $user_id, $days = 90 ) {
		global $wpdb;
		$clicks   = TCN_DB::table( 'clicks' );
		$packages = TCN_DB::table( 'packages' );
		$since    = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.clicked_at, c.ad_id, c.placement_id, c.referrer_host FROM {$clicks} c
				 INNER JOIN {$packages} p ON p.id = c.package_id
				 WHERE p.user_id = %d AND c.clicked_at >= %s
				 ORDER BY c.clicked_at DESC",
				$user_id,
				$since
			)
		); // phpcs:ignore
	}

	public function prune_old_clicks( $retention_days = 365 ) {
		global $wpdb;
		$table = TCN_DB::table( 'clicks' );
		$before = gmdate( 'Y-m-d H:i:s', strtotime( "-{$retention_days} days" ) );
		return $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE clicked_at < %s", $before ) ); // phpcs:ignore
	}
}
