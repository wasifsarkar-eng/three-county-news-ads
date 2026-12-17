<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRUD for the tcn_packages table — a package is one purchased, dated slot.
 * A quantity-N purchase becomes N rows (slot_index 1..N) sharing one order
 * item, so each slot expires and reports independently.
 */
class TCN_Packages {

	/**
	 * Inserts one row per unit purchased for a single order line item.
	 * Safe to call more than once for the same order_item_id: the unique
	 * key (order_id, order_item_id, slot_index) makes re-insertion a no-op,
	 * so this is the row-level half of the idempotency guarantee — the
	 * order-level half (the transient lock) lives in TCN_WooCommerce.
	 *
	 * @return int[] package IDs (existing or newly created) for this line item.
	 */
	public function create_for_order_item( $order_id, $order_item_id, $user_id, $placement_id, $duration_id, $quantity, $unit_price, $start_date = null, $renewed_from = null ) {
		global $wpdb;
		$table = TCN_DB::table( 'packages' );

		$duration = TCN_Plugin::instance()->get( 'pricing' )->get_duration( $duration_id );
		$days     = $duration ? (int) $duration->days : 30;

		$start_date = $start_date ? $start_date : current_time( 'mysql' );
		$end_date   = gmdate( 'Y-m-d H:i:s', strtotime( $start_date ) + ( $days * DAY_IN_SECONDS ) );
		$now        = current_time( 'mysql' );

		$ids = array();

		for ( $slot = 1; $slot <= max( 1, absint( $quantity ) ); $slot++ ) {
			$existing = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE order_id = %d AND order_item_id = %d AND slot_index = %d",
					$order_id,
					$order_item_id,
					$slot
				)
			); // phpcs:ignore

			if ( $existing ) {
				$ids[] = (int) $existing;
				continue;
			}

			$wpdb->insert(
				$table,
				array(
					'order_id'                => $order_id,
					'order_item_id'           => $order_item_id,
					'slot_index'              => $slot,
					'user_id'                 => $user_id,
					'ad_id'                   => null,
					'placement_id'            => $placement_id,
					'duration_id'             => $duration_id,
					'unit_price'              => $unit_price,
					'start_date'              => $start_date,
					'end_date'                => $end_date,
					'status'                  => 'active',
					'renewed_from_package_id' => $renewed_from,
					'created_at'              => $now,
					'updated_at'              => $now,
				),
				array( '%d', '%d', '%d', '%d', '%s', '%d', '%d', '%f', '%s', '%s', '%s', '%d', '%s', '%s' )
			);

			$ids[] = (int) $wpdb->insert_id;
		}

		return $ids;
	}

	public function get( $package_id ) {
		global $wpdb;
		$table = TCN_DB::table( 'packages' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $package_id ) ); // phpcs:ignore
	}

	public function user_owns( $package_id, $user_id ) {
		$package = $this->get( $package_id );
		return $package && (int) $package->user_id === (int) $user_id;
	}

	public function get_for_user( $user_id, $status = null ) {
		global $wpdb;
		$table = TCN_DB::table( 'packages' );
		if ( $status ) {
			return $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d AND status = %s ORDER BY end_date DESC", $user_id, $status )
			); // phpcs:ignore
		}
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE user_id = %d ORDER BY end_date DESC", $user_id )
		); // phpcs:ignore
	}

	public function assign_ad( $package_id, $ad_id ) {
		global $wpdb;
		$table = TCN_DB::table( 'packages' );
		return $wpdb->update(
			$table,
			array( 'ad_id' => $ad_id, 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => $package_id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
	}

	public function set_status( $package_id, $status ) {
		global $wpdb;
		$table = TCN_DB::table( 'packages' );
		return $wpdb->update(
			$table,
			array( 'status' => $status, 'updated_at' => current_time( 'mysql' ) ),
			array( 'id' => $package_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Called hourly by Action Scheduler. Flips anything past its end_date to
	 * expired so inventory frees up without waiting on a page view, and
	 * expires any ad whose last active package just lapsed.
	 *
	 * @return int number of packages expired.
	 */
	public function expire_due_packages() {
		global $wpdb;
		$table = TCN_DB::table( 'packages' );
		$now   = current_time( 'mysql' );

		$due = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, ad_id, placement_id FROM {$table} WHERE status = 'active' AND end_date < %s", $now )
		); // phpcs:ignore

		if ( empty( $due ) ) {
			return 0;
		}

		$ids = wp_list_pluck( $due, 'id' );
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$wpdb->query(
			$wpdb->prepare( "UPDATE {$table} SET status = 'expired', updated_at = %s WHERE id IN ({$placeholders})", array_merge( array( $now ), $ids ) )
		); // phpcs:ignore

		foreach ( array_unique( wp_list_pluck( $due, 'placement_id' ) ) as $placement_id ) {
			do_action( 'tcn_placements_changed', $placement_id );
		}

		foreach ( wp_list_pluck( $due, 'ad_id' ) as $ad_id ) {
			if ( ! $ad_id ) {
				continue;
			}
			$still_active = $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE ad_id = %d AND status = 'active'", $ad_id )
			); // phpcs:ignore
			if ( ! $still_active && get_post( $ad_id ) ) {
				wp_update_post( array( 'ID' => $ad_id, 'post_status' => 'tcn-expired' ) );
			}
		}

		return count( $ids );
	}

	/**
	 * Packages whose end_date falls on exactly today + $days_from_now. Used
	 * by the daily reminder job so a package expiring in 7 days gets exactly
	 * one "7 days left" email and one "2 days left" email, not a growing
	 * stream of reminders.
	 */
	public function get_packages_expiring_on_day( $days_from_now ) {
		global $wpdb;
		$table = TCN_DB::table( 'packages' );
		$target_date = gmdate( 'Y-m-d', strtotime( current_time( 'mysql' ) ) + ( $days_from_now * DAY_IN_SECONDS ) );
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE status = 'active' AND DATE(end_date) = %s", $target_date )
		); // phpcs:ignore
	}

	public function get_packages_expiring_within( $days, $user_id = null ) {
		global $wpdb;
		$table = TCN_DB::table( 'packages' );
		$from  = current_time( 'mysql' );
		$to    = gmdate( 'Y-m-d H:i:s', strtotime( $from ) + ( $days * DAY_IN_SECONDS ) );

		if ( $user_id ) {
			return $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE status = 'active' AND end_date BETWEEN %s AND %s AND user_id = %d", $from, $to, $user_id )
			); // phpcs:ignore
		}
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE status = 'active' AND end_date BETWEEN %s AND %s", $from, $to )
		); // phpcs:ignore
	}
}
