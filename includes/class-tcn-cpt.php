<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The tcn_ad post type is the advertiser's creative. Ownership and edit
 * rights are enforced through WordPress's own meta-capability mapping
 * (tcn_edit_ad -> post_author check) rather than a bespoke check, so
 * current_user_can( 'tcn_edit_ad', $id ) is a real, core-backed guard.
 *
 * Ad lifecycle: draft (building) -> publish (active) -> tcn-paused / tcn-expired.
 * This is distinct from a tcn_packages row, which is the purchased, dated slot
 * the ad is assigned into.
 */
class TCN_CPT {

	public function __construct() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'register_post_statuses' ) );
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
	}

	public static function register_post_type() {
		register_post_type(
			'tcn_ad',
			array(
				'label'               => __( 'Advertiser Ads', 'three-county-news-ads' ),
				'public'               => false,
				'show_ui'              => true,
				'show_in_menu'         => false, // surfaced under our own admin menu instead
				'show_in_rest'         => false, // served through our own REST controller with ownership-aware permissions
				'capability_type'      => array( 'tcn_ad', 'tcn_ads' ),
				'map_meta_cap'         => true,
				'capabilities'         => array(
					'edit_post'          => 'tcn_edit_ad',
					'read_post'          => 'tcn_read_ad',
					'delete_post'        => 'tcn_delete_ad',
					'edit_posts'         => 'tcn_edit_ads',
					'edit_others_posts'  => 'tcn_edit_others_ads',
					'publish_posts'      => 'tcn_publish_ads',
					'read_private_posts' => 'tcn_read_private_ads',
					'delete_posts'       => 'tcn_delete_ads',
				),
				'hierarchical'         => false,
				'supports'             => array( 'title' ),
				'has_archive'          => false,
				'rewrite'              => false,
				'query_var'            => false,
			)
		);
	}

	public static function register_post_statuses() {
		register_post_status(
			'tcn-paused',
			array(
				'label'                     => _x( 'Paused', 'ad status', 'three-county-news-ads' ),
				'public'                    => false,
				'internal'                  => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => _n_noop( 'Paused <span class="count">(%s)</span>', 'Paused <span class="count">(%s)</span>', 'three-county-news-ads' ),
			)
		);

		register_post_status(
			'tcn-expired',
			array(
				'label'                     => _x( 'Expired', 'ad status', 'three-county-news-ads' ),
				'public'                    => false,
				'internal'                  => true,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => _n_noop( 'Expired <span class="count">(%s)</span>', 'Expired <span class="count">(%s)</span>', 'three-county-news-ads' ),
			)
		);
	}

	public static function register_meta() {
		register_post_meta(
			'tcn_ad',
			'_tcn_destination_url',
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => 'esc_url_raw',
				'show_in_rest'      => false,
			)
		);
		register_post_meta(
			'tcn_ad',
			'_tcn_image_id',
			array(
				'type'              => 'integer',
				'single'            => true,
				'sanitize_callback' => 'absint',
				'show_in_rest'      => false,
			)
		);
		register_post_meta(
			'tcn_ad',
			'_tcn_click_token',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => false,
			)
		);
		register_post_meta(
			'tcn_ad',
			'_tcn_alt_text',
			array(
				'type'              => 'string',
				'single'            => true,
				'sanitize_callback' => 'sanitize_text_field',
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Grants the plugin's custom capabilities to administrators (full) and the
	 * WooCommerce "customer" role (own-ad only). Called on activation and safe
	 * to call repeatedly.
	 */
	public static function grant_capabilities() {
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			foreach ( array( 'tcn_edit_ad', 'tcn_read_ad', 'tcn_delete_ad', 'tcn_edit_ads', 'tcn_edit_others_ads', 'tcn_publish_ads', 'tcn_read_private_ads', 'tcn_delete_ads' ) as $cap ) {
				$admin->add_cap( $cap );
			}
		}

		$customer = get_role( 'customer' );
		if ( $customer ) {
			foreach ( array( 'tcn_edit_ad', 'tcn_read_ad', 'tcn_delete_ad', 'tcn_edit_ads', 'tcn_publish_ads' ) as $cap ) {
				$customer->add_cap( $cap );
			}
		}
	}
}
