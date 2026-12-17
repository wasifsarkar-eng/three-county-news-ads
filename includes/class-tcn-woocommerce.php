<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bridges the plugin's own pricing/inventory engine to WooCommerce. One
 * virtual, catalog-hidden WC product exists per placement so WooCommerce's
 * own order emails/invoices/reports stay coherent; price is always
 * recomputed from TCN_Pricing, never trusted from the cart or the request.
 */
class TCN_WooCommerce {

	/** @var TCN_Pricing */
	private $pricing;

	/** @var TCN_Packages */
	private $packages;

	/**
	 * Set immediately before — and cleared immediately after — the one
	 * WC()->cart->add_to_cart() call this class itself makes. The hidden
	 * per-placement product is stored at a $0 base price (real price lives
	 * in cart-item meta), so anything reaching it any other way — WooCommerce's
	 * own classic add-to-cart URL, the Store API, another plugin — must be
	 * rejected outright rather than silently accepted at $0.
	 *
	 * @var array|null
	 */
	private $pending_add = null;

	public function __construct( TCN_Pricing $pricing, TCN_Packages $packages ) {
		$this->pricing  = $pricing;
		$this->packages = $packages;

		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate_add_to_cart' ), 10, 3 );
		add_action( 'woocommerce_before_calculate_totals', array( $this, 'recalculate_cart_prices' ), 20 );
		add_action( 'woocommerce_check_cart_items', array( $this, 'revalidate_cart_on_checkout' ) );
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_cart_item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'persist_line_item_meta' ), 10, 4 );

		add_action( 'woocommerce_payment_complete', array( $this, 'maybe_activate_order' ) );
		add_action( 'woocommerce_order_status_processing', array( $this, 'maybe_activate_order' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'maybe_activate_order' ) );
	}

	/**
	 * Finds (or lazily creates) the hidden virtual WC product that represents
	 * a placement in the cart/checkout. One product per placement, reused.
	 */
	public function get_or_create_product_id( $placement ) {
		$existing = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'meta_key'       => '_tcn_placement_id',
				'meta_value'     => $placement->id,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( ! empty( $existing ) ) {
			return (int) $existing[0];
		}

		$product = new WC_Product_Simple();
		$product->set_name( sprintf( '%s (ad placement)', $placement->name ) );
		// 'publish' + catalog_visibility 'hidden' — NOT 'private'. WooCommerce's
		// is_purchasable() only allows a 'private' product to be bought by users
		// who can edit_post on it (i.e. shop managers), which would silently
		// block every customer from ever adding this to their cart.
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_virtual( true );
		$product->set_sold_individually( false );
		$product->set_manage_stock( false ); // inventory is governed by TCN_Pricing, not WC stock
		$product->set_regular_price( '0' );
		$product->set_sku( 'tcn-placement-' . $placement->id );
		$id = $product->save();

		update_post_meta( $id, '_tcn_placement_id', $placement->id );

		return $id;
	}

	/**
	 * WooCommerce deliberately skips initializing WC()->session/customer/cart
	 * for REST API requests (to keep most of the REST API stateless/cacheable
	 * by default) — so on a plain /wp-json/ call WC()->cart is null unless we
	 * force it. wc_load_cart() is WC's own public function for exactly this;
	 * it's a cheap no-op if the cart is already loaded.
	 */
	private function ensure_wc_session_loaded() {
		if ( WC()->cart instanceof WC_Cart ) {
			return;
		}
		if ( function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( ! WC()->cart instanceof WC_Cart ) {
			if ( ! WC()->session ) {
				$session_class = apply_filters( 'woocommerce_session_handler', 'WC_Session_Handler' );
				WC()->session  = new $session_class();
				WC()->session->init();
			}
			if ( ! WC()->customer ) {
				WC()->customer = new WC_Customer( get_current_user_id(), true );
			}
			WC()->cart = new WC_Cart();
		}
	}

	/**
	 * Server-side add-to-cart used by the REST controller. Re-quotes before
	 * touching the cart — the browser's number is never used here.
	 *
	 * @return string|WP_Error cart item key on success.
	 */
	public function add_to_cart( $placement_id, $duration_id, $quantity, $renewed_from_package_id = 0 ) {
		$this->ensure_wc_session_loaded();

		$quote = $this->pricing->quote( $placement_id, $duration_id, $quantity );
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}

		$product_id = $this->get_or_create_product_id( $quote['placement'] );

		$cart_item_data = array(
			'tcn_placement_id' => (int) $placement_id,
			'tcn_duration_id'  => (int) $duration_id,
		);
		if ( $renewed_from_package_id ) {
			$cart_item_data['tcn_renewed_from_package_id'] = (int) $renewed_from_package_id;
		}

		$this->pending_add = array(
			'product_id'  => $product_id,
			'placement_id' => (int) $placement_id,
			'duration_id'  => (int) $duration_id,
		);
		$key = WC()->cart->add_to_cart( $product_id, $quote['quantity'], 0, array(), $cart_item_data );
		$this->pending_add = null;

		if ( ! $key ) {
			return new WP_Error( 'tcn_cart_error', __( 'Could not add that placement to your cart.', 'three-county-news-ads' ) );
		}

		return $key;
	}

	/**
	 * Rejects any add-to-cart on a placement product that didn't originate
	 * from this class's own add_to_cart() above — see $pending_add docblock.
	 */
	public function validate_add_to_cart( $passed, $product_id, $quantity ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return $passed;
		}
		$placement_id = $product->get_meta( '_tcn_placement_id' );
		if ( ! $placement_id ) {
			return $passed; // not one of ours
		}

		if ( empty( $this->pending_add ) || (int) $this->pending_add['product_id'] !== (int) $product_id ) {
			wc_add_notice( __( 'Ad placements can only be added to your cart from the package builder.', 'three-county-news-ads' ), 'error' );
			return false;
		}

		$quote = $this->pricing->quote( $this->pending_add['placement_id'], $this->pending_add['duration_id'], $quantity );
		if ( is_wp_error( $quote ) ) {
			wc_add_notice( $quote->get_error_message(), 'error' );
			return false;
		}

		return $passed;
	}

	/**
	 * Re-derives every tcn cart item's price from the database on every cart
	 * calculation. This — not the number shown while configuring a package —
	 * is what the customer is actually charged.
	 */
	public function recalculate_cart_prices( $cart ) {
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item ) {
			if ( empty( $cart_item['tcn_placement_id'] ) || empty( $cart_item['tcn_duration_id'] ) ) {
				continue;
			}
			$quote = $this->pricing->quote( $cart_item['tcn_placement_id'], $cart_item['tcn_duration_id'], $cart_item['quantity'] );
			if ( is_wp_error( $quote ) ) {
				continue; // surfaced to the shopper at woocommerce_check_cart_items instead
			}
			$cart_item['data']->set_price( $quote['unit_price'] );
		}
	}

	/**
	 * Final gate before payment: if a placement sold out or its price/duration
	 * changed between add-to-cart and checkout, block here rather than letting
	 * an order form silently at a stale price.
	 */
	public function revalidate_cart_on_checkout() {
		if ( null === WC()->cart ) {
			return;
		}
		foreach ( WC()->cart->get_cart() as $key => $cart_item ) {
			if ( empty( $cart_item['tcn_placement_id'] ) || empty( $cart_item['tcn_duration_id'] ) ) {
				continue;
			}
			$quote = $this->pricing->quote( $cart_item['tcn_placement_id'], $cart_item['tcn_duration_id'], $cart_item['quantity'] );
			if ( is_wp_error( $quote ) ) {
				wc_add_notice( $quote->get_error_message(), 'error' );
				WC()->cart->remove_cart_item( $key );
			}
		}
	}

	public function display_cart_item_data( $item_data, $cart_item ) {
		if ( empty( $cart_item['tcn_placement_id'] ) || empty( $cart_item['tcn_duration_id'] ) ) {
			return $item_data;
		}
		$placement = $this->pricing->get_placement( $cart_item['tcn_placement_id'] );
		$duration  = $this->pricing->get_duration( $cart_item['tcn_duration_id'] );
		if ( $placement ) {
			$item_data[] = array( 'key' => __( 'Placement', 'three-county-news-ads' ), 'value' => esc_html( $placement->name ) );
		}
		if ( $duration ) {
			$item_data[] = array( 'key' => __( 'Duration', 'three-county-news-ads' ), 'value' => esc_html( $duration->label ) );
		}
		return $item_data;
	}

	public function persist_line_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( empty( $values['tcn_placement_id'] ) || empty( $values['tcn_duration_id'] ) ) {
			return;
		}
		$item->add_meta_data( '_tcn_placement_id', absint( $values['tcn_placement_id'] ), true );
		$item->add_meta_data( '_tcn_duration_id', absint( $values['tcn_duration_id'] ), true );
		$item->add_meta_data( '_tcn_unit_price', wc_format_decimal( $values['data']->get_price() ), true );
		if ( ! empty( $values['tcn_renewed_from_package_id'] ) ) {
			$item->add_meta_data( '_tcn_renewal_of_package_id', absint( $values['tcn_renewed_from_package_id'] ), true );
		}
	}

	/**
	 * The idempotent activation gate. Both woocommerce_payment_complete and
	 * the processing/completed status transitions call this — an
	 * add_option() advisory lock (atomic via the options table's unique key)
	 * makes concurrent calls for the same order serialize instead of race,
	 * and the order meta flag makes the common case (already activated) a
	 * single cheap read.
	 */
	public function maybe_activate_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( 'yes' === $order->get_meta( '_tcn_packages_activated' ) ) {
			return;
		}

		$lock_key = 'tcn_lock_order_' . $order_id;
		if ( ! add_option( $lock_key, time(), '', 'no' ) ) {
			return; // another request already holds the lock for this order
		}

		try {
			$order = wc_get_order( $order_id ); // refresh in case the racing request just finished
			if ( 'yes' === $order->get_meta( '_tcn_packages_activated' ) ) {
				return;
			}

			$created_package_ids = array();

			foreach ( $order->get_items() as $item_id => $item ) {
				$placement_id = $item->get_meta( '_tcn_placement_id' );
				if ( ! $placement_id ) {
					continue;
				}
				$duration_id  = $item->get_meta( '_tcn_duration_id' );
				$unit_price   = $item->get_meta( '_tcn_unit_price' );
				$renewed_from = $item->get_meta( '_tcn_renewal_of_package_id' );

				$ids = $this->packages->create_for_order_item(
					$order_id,
					$item_id,
					$order->get_customer_id(),
					(int) $placement_id,
					(int) $duration_id,
					$item->get_quantity(),
					(float) $unit_price,
					null,
					$renewed_from ? (int) $renewed_from : null
				);
				$created_package_ids = array_merge( $created_package_ids, $ids );
			}

			$order->update_meta_data( '_tcn_packages_activated', 'yes' );
			$order->save();

			if ( ! empty( $created_package_ids ) ) {
				TCN_Audit_Log::record( $order->get_customer_id(), 'packages_activated', 'order', $order_id, array( 'package_ids' => $created_package_ids ) );
				do_action( 'tcn_order_activated', $order_id, $created_package_ids );
			}
		} finally {
			delete_option( $lock_key );
		}
	}
}
