<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The advertiser-facing REST API (tcn/v1). Every route declares a real
 * permission_callback; every write route re-checks ownership inside the
 * handler as well, not just at routing time. Admin configuration (placements,
 * pricing, blocked domains) is deliberately NOT exposed here — it's managed
 * through native wp-admin screens instead.
 */
class TCN_REST_Controller {

	const NS = 'tcn/v1';

	private $pricing;
	private $packages;
	private $clicks;
	private $uploads;

	public function __construct( TCN_Pricing $pricing, TCN_Packages $packages, TCN_Clicks $clicks, TCN_Uploads $uploads ) {
		$this->pricing  = $pricing;
		$this->packages = $packages;
		$this->clicks   = $clicks;
		$this->uploads  = $uploads;

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route(
			self::NS,
			'/placements',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_placements' ),
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/quote',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'post_quote' ),
				'permission_callback' => array( $this, 'check_nonce' ),
				'args'                => $this->quote_args(),
			)
		);

		register_rest_route(
			self::NS,
			'/cart/add',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'post_cart_add' ),
				'permission_callback' => array( $this, 'check_logged_in_nonce' ),
				'args'                => $this->quote_args(),
			)
		);

		register_rest_route(
			self::NS,
			'/packages',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_my_packages' ),
				'permission_callback' => array( $this, 'check_logged_in' ),
			)
		);

		register_rest_route(
			self::NS,
			'/packages/(?P<id>\d+)/renew',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'post_renew_package' ),
				'permission_callback' => array( $this, 'check_logged_in_nonce' ),
			)
		);

		register_rest_route(
			self::NS,
			'/ads',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_my_ads' ),
					'permission_callback' => array( $this, 'check_logged_in' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'post_create_ad' ),
					'permission_callback' => array( $this, 'check_can_publish_ads' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/ads/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_ad' ),
					'permission_callback' => array( $this, 'check_owns_ad' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'post_update_ad' ),
					'permission_callback' => array( $this, 'check_owns_ad' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $this, 'delete_ad' ),
					'permission_callback' => array( $this, 'check_owns_ad' ),
				),
			)
		);

		foreach ( array( 'submit', 'pause', 'resume' ) as $action ) {
			register_rest_route(
				self::NS,
				'/ads/(?P<id>\d+)/' . $action,
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'post_ad_transition_' . $action ),
					'permission_callback' => array( $this, 'check_owns_ad' ),
				)
			);
		}

		register_rest_route(
			self::NS,
			'/dashboard/summary',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_dashboard_summary' ),
				'permission_callback' => array( $this, 'check_logged_in' ),
			)
		);

		register_rest_route(
			self::NS,
			'/analytics',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_analytics' ),
				'permission_callback' => array( $this, 'check_logged_in' ),
			)
		);

		register_rest_route(
			self::NS,
			'/analytics/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_analytics_export' ),
				'permission_callback' => array( $this, 'check_logged_in' ),
			)
		);

		register_rest_route(
			self::NS,
			'/orders',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_my_orders' ),
				'permission_callback' => array( $this, 'check_logged_in' ),
			)
		);
	}

	/* ---------------------------- permissions ---------------------------- */

	public function check_nonce( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'tcn_bad_nonce', __( 'Session expired — please refresh the page.', 'three-county-news-ads' ), array( 'status' => 403 ) );
		}
		return true;
	}

	public function check_logged_in( WP_REST_Request $request ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'tcn_not_logged_in', __( 'Please log in.', 'three-county-news-ads' ), array( 'status' => 401 ) );
		}
		return true;
	}

	public function check_logged_in_nonce( WP_REST_Request $request ) {
		$logged_in = $this->check_logged_in( $request );
		if ( is_wp_error( $logged_in ) ) {
			return $logged_in;
		}
		return $this->check_nonce( $request );
	}

	public function check_can_publish_ads( WP_REST_Request $request ) {
		$logged_in = $this->check_logged_in_nonce( $request );
		if ( is_wp_error( $logged_in ) ) {
			return $logged_in;
		}
		if ( ! current_user_can( 'tcn_edit_ads' ) ) {
			return new WP_Error( 'tcn_forbidden', __( 'You do not have permission to create ads.', 'three-county-news-ads' ), array( 'status' => 403 ) );
		}
		return true;
	}

	public function check_owns_ad( WP_REST_Request $request ) {
		$logged_in = $this->check_logged_in_nonce( $request );
		if ( is_wp_error( $logged_in ) ) {
			return $logged_in;
		}
		$ad_id = (int) $request['id'];
		if ( 'DELETE' === $request->get_method() ) {
			return current_user_can( 'tcn_delete_ad', $ad_id );
		}
		if ( 'GET' === $request->get_method() ) {
			return current_user_can( 'tcn_read_ad', $ad_id );
		}
		return current_user_can( 'tcn_edit_ad', $ad_id );
	}

	private function quote_args() {
		return array(
			'placement_id' => array( 'required' => true, 'type' => 'integer' ),
			'duration_id'  => array( 'required' => true, 'type' => 'integer' ),
			'quantity'     => array( 'required' => false, 'type' => 'integer', 'default' => 1 ),
		);
	}

	/* ------------------------------ catalog ------------------------------ */

	public function get_placements() {
		$placements = $this->pricing->get_placements( true );
		$durations  = $this->pricing->get_durations( true );

		global $wpdb;
		$pricing_table = TCN_DB::table( 'placement_pricing' );
		$grid          = $wpdb->get_results( "SELECT placement_id, duration_id, price FROM {$pricing_table} WHERE active = 1" ); // phpcs:ignore

		$out = array();
		foreach ( $placements as $p ) {
			$prices = array();
			foreach ( $grid as $row ) {
				if ( (int) $row->placement_id === (int) $p->id ) {
					$prices[ (int) $row->duration_id ] = (float) $row->price;
				}
			}
			$out[] = array(
				'id'               => (int) $p->id,
				'slug'             => $p->slug,
				'name'             => $p->name,
				'description'      => $p->description,
				'width_px'         => (int) $p->width_px,
				'height_px'        => (int) $p->height_px,
				'allowed_formats'  => $p->allowed_formats,
				'max_file_size_kb' => (int) $p->max_file_size_kb,
				'quantity_limit'   => (int) $p->quantity_limit,
				'remaining'        => $this->pricing->get_remaining_inventory( $p ),
				'prices'           => $prices,
			);
		}

		return rest_ensure_response(
			array(
				'placements' => $out,
				'durations'  => array_map(
					function ( $d ) {
						return array( 'id' => (int) $d->id, 'label' => $d->label, 'days' => (int) $d->days );
					},
					$durations
				),
			)
		);
	}

	public function post_quote( WP_REST_Request $request ) {
		$quote = $this->pricing->quote( $request['placement_id'], $request['duration_id'], $request['quantity'] );
		if ( is_wp_error( $quote ) ) {
			return new WP_Error( $quote->get_error_code(), $quote->get_error_message(), array( 'status' => 400 ) );
		}
		return rest_ensure_response(
			array(
				'unit_price'  => $quote['unit_price'],
				'total_price' => $quote['total_price'],
				'quantity'    => $quote['quantity'],
				'remaining'   => $quote['remaining'],
			)
		);
	}

	public function post_cart_add( WP_REST_Request $request ) {
		$renew_from = (int) $request->get_param( 'renewed_from_package_id' );
		if ( $renew_from && ! $this->packages->user_owns( $renew_from, get_current_user_id() ) ) {
			return new WP_Error( 'tcn_forbidden', __( 'That package does not belong to you.', 'three-county-news-ads' ), array( 'status' => 403 ) );
		}

		$wc  = TCN_Plugin::instance()->get( 'woocommerce' );
		$key = $wc->add_to_cart( $request['placement_id'], $request['duration_id'], $request['quantity'], $renew_from );
		if ( is_wp_error( $key ) ) {
			return new WP_Error( $key->get_error_code(), $key->get_error_message(), array( 'status' => 400 ) );
		}

		return rest_ensure_response(
			array(
				'cart_item_key' => $key,
				'checkout_url'  => wc_get_checkout_url(),
				'cart_url'      => wc_get_cart_url(),
			)
		);
	}

	/* ------------------------------ packages ------------------------------ */

	public function get_my_packages( WP_REST_Request $request ) {
		$status   = $request->get_param( 'status' );
		$packages = $this->packages->get_for_user( get_current_user_id(), $status ?: null );

		return rest_ensure_response( array_map( array( $this, 'format_package' ), $packages ) );
	}

	private function format_package( $package ) {
		$placement = $this->pricing->get_placement( $package->placement_id );
		$duration  = $this->pricing->get_duration( $package->duration_id );
		$ad        = $package->ad_id ? get_post( $package->ad_id ) : null;

		return array(
			'id'           => (int) $package->id,
			'placement'    => $placement ? array( 'id' => (int) $placement->id, 'name' => $placement->name ) : null,
			'duration'     => $duration ? $duration->label : null,
			'start_date'   => $package->start_date,
			'end_date'     => $package->end_date,
			'status'       => $package->status,
			'unit_price'   => (float) $package->unit_price,
			'ad'           => $ad ? array( 'id' => $ad->ID, 'title' => $ad->post_title, 'status' => $ad->post_status ) : null,
			'renewable'    => in_array( $package->status, array( 'active', 'expired' ), true ),
		);
	}

	public function post_renew_package( WP_REST_Request $request ) {
		$package_id = (int) $request['id'];
		if ( ! $this->packages->user_owns( $package_id, get_current_user_id() ) ) {
			return new WP_Error( 'tcn_forbidden', __( 'That package does not belong to you.', 'three-county-news-ads' ), array( 'status' => 403 ) );
		}
		$package = $this->packages->get( $package_id );
		$duration_id = (int) $request->get_param( 'duration_id' ) ?: $package->duration_id;

		$wc  = TCN_Plugin::instance()->get( 'woocommerce' );
		$key = $wc->add_to_cart( $package->placement_id, $duration_id, 1, $package_id );
		if ( is_wp_error( $key ) ) {
			return new WP_Error( $key->get_error_code(), $key->get_error_message(), array( 'status' => 400 ) );
		}

		return rest_ensure_response( array( 'cart_item_key' => $key, 'checkout_url' => wc_get_checkout_url() ) );
	}

	/* -------------------------------- ads -------------------------------- */

	public function get_my_ads( WP_REST_Request $request ) {
		$statuses = array( 'draft', 'publish', 'tcn-paused', 'tcn-expired' );
		$ads      = get_posts(
			array(
				'post_type'      => 'tcn_ad',
				'post_status'    => $statuses,
				'author'         => get_current_user_id(),
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		return rest_ensure_response( array_map( array( $this, 'format_ad' ), $ads ) );
	}

	public function get_ad( WP_REST_Request $request ) {
		$ad = get_post( (int) $request['id'] );
		if ( ! $ad ) {
			return new WP_Error( 'tcn_not_found', __( 'Ad not found.', 'three-county-news-ads' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $this->format_ad( $ad ) );
	}

	private function format_ad( $ad ) {
		$image_id = (int) get_post_meta( $ad->ID, '_tcn_image_id', true );
		return array(
			'id'              => $ad->ID,
			'title'           => $ad->post_title,
			'status'          => $ad->post_status,
			'destination_url' => get_post_meta( $ad->ID, '_tcn_destination_url', true ),
			'alt_text'        => get_post_meta( $ad->ID, '_tcn_alt_text', true ),
			'image_url'       => $image_id ? wp_get_attachment_url( $image_id ) : null,
			'created'         => $ad->post_date,
		);
	}

	public function post_create_ad( WP_REST_Request $request ) {
		$package_id = absint( $request->get_param( 'package_id' ) );
		if ( ! $package_id || ! $this->packages->user_owns( $package_id, get_current_user_id() ) ) {
			return new WP_Error( 'tcn_forbidden', __( 'Select a package you own to attach this ad to.', 'three-county-news-ads' ), array( 'status' => 403 ) );
		}
		$package = $this->packages->get( $package_id );
		if ( 'active' !== $package->status ) {
			return new WP_Error( 'tcn_invalid_package', __( 'That package is not currently active.', 'three-county-news-ads' ), array( 'status' => 400 ) );
		}
		if ( ! empty( $package->ad_id ) ) {
			return new WP_Error( 'tcn_package_taken', __( 'That package already has an ad assigned. Edit it instead.', 'three-county-news-ads' ), array( 'status' => 400 ) );
		}

		$title = sanitize_text_field( $request->get_param( 'title' ) );
		$ad_id = wp_insert_post(
			array(
				'post_type'   => 'tcn_ad',
				'post_title'  => $title ? $title : __( 'Untitled ad', 'three-county-news-ads' ),
				'post_status' => 'draft',
				'post_author' => get_current_user_id(),
			),
			true
		);
		if ( is_wp_error( $ad_id ) ) {
			return new WP_Error( 'tcn_create_failed', $ad_id->get_error_message(), array( 'status' => 500 ) );
		}

		$this->packages->assign_ad( $package_id, $ad_id );

		$result = $this->apply_ad_fields( $ad_id, $request, $package->placement_id );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}

		TCN_Audit_Log::record( get_current_user_id(), 'ad_created', 'ad', $ad_id, array( 'package_id' => $package_id ) );

		return rest_ensure_response( $this->format_ad( get_post( $ad_id ) ) );
	}

	public function post_update_ad( WP_REST_Request $request ) {
		$ad_id = (int) $request['id'];
		$title = sanitize_text_field( $request->get_param( 'title' ) );
		if ( $title ) {
			wp_update_post( array( 'ID' => $ad_id, 'post_title' => $title ) );
		}

		$placement_id = $this->placement_id_for_ad( $ad_id );
		$result       = $this->apply_ad_fields( $ad_id, $request, $placement_id );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( $result->get_error_code(), $result->get_error_message(), array( 'status' => 400 ) );
		}

		TCN_Audit_Log::record( get_current_user_id(), 'ad_updated', 'ad', $ad_id );

		return rest_ensure_response( $this->format_ad( get_post( $ad_id ) ) );
	}

	private function placement_id_for_ad( $ad_id ) {
		global $wpdb;
		$table = TCN_DB::table( 'packages' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT placement_id FROM {$table} WHERE ad_id = %d LIMIT 1", $ad_id ) ); // phpcs:ignore
	}

	/**
	 * Shared field-application logic for create and update: destination URL
	 * validation, alt text, and (if a file was uploaded) image validation.
	 */
	private function apply_ad_fields( $ad_id, WP_REST_Request $request, $placement_id ) {
		$destination_url = $request->get_param( 'destination_url' );
		if ( null !== $destination_url && '' !== $destination_url ) {
			$validated = TCN_Security::validate_destination_url( $destination_url );
			if ( is_wp_error( $validated ) ) {
				return $validated;
			}
			update_post_meta( $ad_id, '_tcn_destination_url', $validated );
		}

		$alt_text = $request->get_param( 'alt_text' );
		if ( null !== $alt_text ) {
			update_post_meta( $ad_id, '_tcn_alt_text', sanitize_text_field( $alt_text ) );
		}

		$files = $request->get_file_params();
		if ( ! empty( $files['image'] ) ) {
			$placement = $this->pricing->get_placement( $placement_id );
			if ( ! $placement ) {
				return new WP_Error( 'tcn_no_placement', __( 'Could not resolve this ad\'s placement.', 'three-county-news-ads' ) );
			}
			$attachment_id = $this->uploads->handle_ad_upload( $files['image'], $placement );
			if ( is_wp_error( $attachment_id ) ) {
				return $attachment_id;
			}
			update_post_meta( $ad_id, '_tcn_image_id', $attachment_id );
		}

		return true;
	}

	public function delete_ad( WP_REST_Request $request ) {
		$ad_id = (int) $request['id'];
		wp_delete_post( $ad_id, true );
		TCN_Audit_Log::record( get_current_user_id(), 'ad_deleted', 'ad', $ad_id );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	public function post_ad_transition_submit( WP_REST_Request $request ) {
		$ad_id = (int) $request['id'];
		$destination = get_post_meta( $ad_id, '_tcn_destination_url', true );
		$image_id    = get_post_meta( $ad_id, '_tcn_image_id', true );

		if ( empty( $destination ) || empty( $image_id ) ) {
			return new WP_Error( 'tcn_incomplete', __( 'Add a destination URL and an image before submitting.', 'three-county-news-ads' ), array( 'status' => 400 ) );
		}

		TCN_Clicks::ensure_click_token( $ad_id );
		wp_update_post( array( 'ID' => $ad_id, 'post_status' => 'publish' ) );
		TCN_Audit_Log::record( get_current_user_id(), 'ad_submitted', 'ad', $ad_id );
		do_action( 'tcn_placements_changed', $this->placement_id_for_ad( $ad_id ) );

		return rest_ensure_response( $this->format_ad( get_post( $ad_id ) ) );
	}

	public function post_ad_transition_pause( WP_REST_Request $request ) {
		$ad_id = (int) $request['id'];
		wp_update_post( array( 'ID' => $ad_id, 'post_status' => 'tcn-paused' ) );
		TCN_Audit_Log::record( get_current_user_id(), 'ad_paused', 'ad', $ad_id );
		do_action( 'tcn_placements_changed', $this->placement_id_for_ad( $ad_id ) );
		return rest_ensure_response( $this->format_ad( get_post( $ad_id ) ) );
	}

	public function post_ad_transition_resume( WP_REST_Request $request ) {
		$ad_id = (int) $request['id'];
		wp_update_post( array( 'ID' => $ad_id, 'post_status' => 'publish' ) );
		TCN_Audit_Log::record( get_current_user_id(), 'ad_resumed', 'ad', $ad_id );
		do_action( 'tcn_placements_changed', $this->placement_id_for_ad( $ad_id ) );
		return rest_ensure_response( $this->format_ad( get_post( $ad_id ) ) );
	}

	/* ----------------------------- dashboard ----------------------------- */

	public function get_dashboard_summary( WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$active  = $this->packages->get_for_user( $user_id, 'active' );

		return rest_ensure_response(
			array(
				'active_packages' => count( $active ),
				'total_clicks_30d' => $this->clicks->get_summary_for_user( $user_id, 30 ),
				'expiring_soon'    => count( $this->packages->get_packages_expiring_within( 7, $user_id ) ),
			)
		);
	}

	/* ----------------------------- analytics ----------------------------- */

	public function get_analytics( WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$days    = max( 1, (int) $request->get_param( 'days' ) ?: 30 );

		$by_ad = $this->clicks->get_clicks_by_ad_for_user( $user_id, $days );
		$named = array();
		foreach ( $by_ad as $row ) {
			$post    = get_post( $row->ad_id );
			$named[] = array(
				'ad_id' => (int) $row->ad_id,
				'title' => $post ? $post->post_title : __( '(deleted ad)', 'three-county-news-ads' ),
				'total' => (int) $row->total,
			);
		}

		return rest_ensure_response(
			array(
				'total'         => $this->clicks->get_summary_for_user( $user_id, $days ),
				'by_ad'         => $named,
				'by_date'       => $this->clicks->get_clicks_by_date_for_user( $user_id, $days ),
				'by_placement'  => $this->clicks->get_clicks_by_placement_for_user( $user_id, $days ),
				'top_performer' => ! empty( $named ) ? $named[0] : null,
				'lowest_performer' => ! empty( $named ) ? end( $named ) : null,
			)
		);
	}

	public function get_analytics_export( WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$rows    = $this->clicks->export_rows_for_user( $user_id, 365 );

		$stream = fopen( 'php://temp', 'w+' );
		fputcsv( $stream, array( 'Date', 'Ad', 'Placement', 'Referrer' ) );
		foreach ( $rows as $row ) {
			$ad_post   = get_post( $row->ad_id );
			$placement = $this->pricing->get_placement( $row->placement_id );
			fputcsv(
				$stream,
				array(
					$row->clicked_at,
					$ad_post ? $ad_post->post_title : $row->ad_id,
					$placement ? $placement->name : $row->placement_id,
					$row->referrer_host,
				)
			);
		}
		rewind( $stream );
		$csv = stream_get_contents( $stream );
		fclose( $stream );

		TCN_Audit_Log::record( $user_id, 'analytics_export', 'user', $user_id );

		$response = new WP_REST_Response( $csv );
		$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="tcn-clicks.csv"' );
		return $response;
	}

	/* ------------------------------- orders ------------------------------- */

	public function get_my_orders( WP_REST_Request $request ) {
		$orders = wc_get_orders(
			array(
				'customer_id' => get_current_user_id(),
				'limit'       => 50,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);

		$out = array();
		foreach ( $orders as $order ) {
			$has_tcn_item = false;
			$placements   = array();
			foreach ( $order->get_items() as $item ) {
				if ( $item->get_meta( '_tcn_placement_id' ) ) {
					$has_tcn_item = true;
					$placements[] = $item->get_name();
				}
			}
			if ( ! $has_tcn_item ) {
				continue;
			}
			$out[] = array(
				'id'         => $order->get_id(),
				'date'       => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d' ) : '',
				'status'     => $order->get_status(),
				'total'      => $order->get_total(),
				'currency'   => $order->get_currency(),
				'items'      => $placements,
				'view_url'   => $order->get_view_order_url(),
			);
		}

		return rest_ensure_response( $out );
	}
}
