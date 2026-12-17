<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TCN_Audit_Log {

	public static function record( $user_id, $action, $object_type, $object_id, $meta = array() ) {
		global $wpdb;
		$table = TCN_DB::table( 'audit_log' );

		$wpdb->insert(
			$table,
			array(
				'user_id'     => (int) $user_id,
				'action'      => sanitize_key( $action ),
				'object_type' => sanitize_key( $object_type ),
				'object_id'   => (int) $object_id,
				'meta'        => ! empty( $meta ) ? wp_json_encode( $meta ) : null,
				'ip'          => TCN_Security::client_ip(),
				'created_at'  => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	public static function get_recent( $limit = 50, $object_type = null ) {
		global $wpdb;
		$table = TCN_DB::table( 'audit_log' );
		if ( $object_type ) {
			return $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE object_type = %s ORDER BY created_at DESC LIMIT %d", $object_type, $limit )
			); // phpcs:ignore
		}
		return $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d", $limit )
		); // phpcs:ignore
	}
}
