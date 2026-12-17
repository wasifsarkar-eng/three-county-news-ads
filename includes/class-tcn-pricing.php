<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The single source of truth for price and inventory. Every caller —
 * the quote REST route, add-to-cart validation, and the checkout total
 * recalculation — goes through here. Nothing upstream of this class is
 * ever trusted for a price.
 */
class TCN_Pricing {

	const CACHE_GROUP = 'tcn_pricing';

	public function __construct() {
		add_action( 'tcn_placement_saved', array( $this, 'flush_cache' ) );
		add_action( 'tcn_pricing_saved', array( $this, 'flush_cache' ) );
	}

	public function flush_cache() {
		wp_cache_delete( 'placements_active', self::CACHE_GROUP );
		wp_cache_delete( 'placements_all', self::CACHE_GROUP );
		wp_cache_delete( 'durations_active', self::CACHE_GROUP );
		wp_cache_delete( 'pricing_grid', self::CACHE_GROUP );
	}

	public function get_placements( $active_only = true ) {
		$cache_key = $active_only ? 'placements_active' : 'placements_all';
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$table = TCN_DB::table( 'placements' );
		$sql   = "SELECT * FROM {$table}";
		if ( $active_only ) {
			$sql .= $wpdb->prepare( ' WHERE status = %s', 'active' );
		}
		$sql .= ' ORDER BY sort_order ASC, name ASC';

		$rows = $wpdb->get_results( $sql ); // phpcs:ignore -- static SQL, no user input
		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, HOUR_IN_SECONDS );
		return $rows;
	}

	public function get_placement( $id ) {
		global $wpdb;
		$table = TCN_DB::table( 'placements' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore
	}

	public function get_placement_by_slug( $slug ) {
		global $wpdb;
		$table = TCN_DB::table( 'placements' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE slug = %s", $slug ) ); // phpcs:ignore
	}

	public function get_durations( $active_only = true ) {
		$cache_key = $active_only ? 'durations_active' : 'durations_all';
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$table = TCN_DB::table( 'durations' );
		$sql   = "SELECT * FROM {$table}";
		if ( $active_only ) {
			$sql .= $wpdb->prepare( ' WHERE status = %s', 'active' );
		}
		$sql .= ' ORDER BY sort_order ASC';

		$rows = $wpdb->get_results( $sql ); // phpcs:ignore
		wp_cache_set( $cache_key, $rows, self::CACHE_GROUP, HOUR_IN_SECONDS );
		return $rows;
	}

	public function get_duration( $id ) {
		global $wpdb;
		$table = TCN_DB::table( 'durations' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore
	}

	public function get_price_row( $placement_id, $duration_id ) {
		global $wpdb;
		$table = TCN_DB::table( 'placement_pricing' );
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE placement_id = %d AND duration_id = %d AND active = 1",
				$placement_id,
				$duration_id
			)
		); // phpcs:ignore
	}

	/**
	 * Count of currently-active (not expired, not cancelled) packages for a
	 * placement — the basis for both inventory checks and admin dashboards.
	 */
	public function get_active_count( $placement_id ) {
		global $wpdb;
		$table = TCN_DB::table( 'packages' );
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE placement_id = %d AND status = 'active' AND end_date >= %s",
				$placement_id,
				current_time( 'mysql' )
			)
		); // phpcs:ignore
	}

	public function get_remaining_inventory( $placement ) {
		if ( empty( $placement->inventory_cap ) ) {
			return null; // uncapped
		}
		$used = $this->get_active_count( $placement->id );
		return max( 0, (int) $placement->inventory_cap - $used );
	}

	/**
	 * Validates a requested placement/duration/quantity combination and
	 * returns authoritative pricing. This is the function the REST "quote"
	 * route, add-to-cart validation, and checkout recalculation all call —
	 * client-submitted prices never reach any of those paths.
	 *
	 * @return array|WP_Error
	 */
	public function quote( $placement_id, $duration_id, $quantity ) {
		$placement = $this->get_placement( $placement_id );
		if ( ! $placement || 'active' !== $placement->status ) {
			return new WP_Error( 'tcn_invalid_placement', __( 'That placement is not available.', 'three-county-news-ads' ) );
		}

		$duration = $this->get_duration( $duration_id );
		if ( ! $duration || 'active' !== $duration->status ) {
			return new WP_Error( 'tcn_invalid_duration', __( 'That duration is not available.', 'three-county-news-ads' ) );
		}

		$quantity = max( 1, absint( $quantity ) );
		if ( ! empty( $placement->quantity_limit ) && $quantity > $placement->quantity_limit ) {
			return new WP_Error(
				'tcn_quantity_limit',
				sprintf(
					/* translators: %d: maximum quantity allowed */
					__( 'You can purchase at most %d slot(s) of this placement per order.', 'three-county-news-ads' ),
					$placement->quantity_limit
				)
			);
		}

		$price_row = $this->get_price_row( $placement_id, $duration_id );
		if ( ! $price_row ) {
			return new WP_Error( 'tcn_no_price', __( 'No price is configured for that combination.', 'three-county-news-ads' ) );
		}

		$remaining = $this->get_remaining_inventory( $placement );
		if ( null !== $remaining && $quantity > $remaining ) {
			return new WP_Error(
				'tcn_insufficient_inventory',
				sprintf(
					/* translators: %d: number of slots left */
					__( 'Only %d slot(s) remain for this placement.', 'three-county-news-ads' ),
					$remaining
				)
			);
		}

		$unit_price = (float) $price_row->price;

		return array(
			'placement_id' => (int) $placement_id,
			'duration_id'  => (int) $duration_id,
			'quantity'     => $quantity,
			'unit_price'   => round( $unit_price, 2 ),
			'total_price'  => round( $unit_price * $quantity, 2 ),
			'remaining'    => $remaining,
			'placement'    => $placement,
			'duration'     => $duration,
		);
	}
}
