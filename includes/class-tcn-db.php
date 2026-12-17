<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Table names and schema. All queries elsewhere go through TCN_DB::table()
 * so the prefix lives in exactly one place.
 */
class TCN_DB {

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'tcn_' . $name;
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$placements      = self::table( 'placements' );
		$durations       = self::table( 'durations' );
		$pricing         = self::table( 'placement_pricing' );
		$packages        = self::table( 'packages' );
		$clicks          = self::table( 'clicks' );
		$blocked         = self::table( 'blocked_domains' );
		$audit           = self::table( 'audit_log' );

		$sql = "
CREATE TABLE {$placements} (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	slug VARCHAR(64) NOT NULL,
	name VARCHAR(191) NOT NULL,
	description TEXT NULL,
	width_px SMALLINT UNSIGNED NOT NULL,
	height_px SMALLINT UNSIGNED NOT NULL,
	allowed_formats VARCHAR(191) NOT NULL DEFAULT 'jpg,jpeg,png,gif',
	max_file_size_kb INT UNSIGNED NOT NULL DEFAULT 300,
	quantity_limit SMALLINT UNSIGNED NOT NULL DEFAULT 0,
	inventory_cap SMALLINT UNSIGNED NOT NULL DEFAULT 0,
	sort_order INT NOT NULL DEFAULT 0,
	status VARCHAR(20) NOT NULL DEFAULT 'active',
	auto_hook VARCHAR(20) NOT NULL DEFAULT 'none',
	created_at DATETIME NOT NULL,
	updated_at DATETIME NOT NULL,
	PRIMARY KEY  (id),
	UNIQUE KEY slug (slug),
	KEY status (status),
	KEY auto_hook (auto_hook)
) {$charset_collate};

CREATE TABLE {$durations} (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	label VARCHAR(64) NOT NULL,
	days SMALLINT UNSIGNED NOT NULL,
	sort_order INT NOT NULL DEFAULT 0,
	status VARCHAR(20) NOT NULL DEFAULT 'active',
	PRIMARY KEY  (id),
	KEY status (status)
) {$charset_collate};

CREATE TABLE {$pricing} (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	placement_id BIGINT UNSIGNED NOT NULL,
	duration_id BIGINT UNSIGNED NOT NULL,
	price DECIMAL(10,2) NOT NULL,
	active TINYINT(1) NOT NULL DEFAULT 1,
	PRIMARY KEY  (id),
	UNIQUE KEY placement_duration (placement_id, duration_id),
	KEY placement_id (placement_id)
) {$charset_collate};

CREATE TABLE {$packages} (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	order_id BIGINT UNSIGNED NOT NULL,
	order_item_id BIGINT UNSIGNED NOT NULL,
	slot_index SMALLINT UNSIGNED NOT NULL DEFAULT 1,
	user_id BIGINT UNSIGNED NOT NULL,
	ad_id BIGINT UNSIGNED NULL,
	placement_id BIGINT UNSIGNED NOT NULL,
	duration_id BIGINT UNSIGNED NOT NULL,
	unit_price DECIMAL(10,2) NOT NULL,
	start_date DATETIME NOT NULL,
	end_date DATETIME NOT NULL,
	status VARCHAR(20) NOT NULL DEFAULT 'active',
	renewed_from_package_id BIGINT UNSIGNED NULL,
	created_at DATETIME NOT NULL,
	updated_at DATETIME NOT NULL,
	PRIMARY KEY  (id),
	UNIQUE KEY order_item_slot (order_id, order_item_id, slot_index),
	KEY user_status (user_id, status),
	KEY placement_status_end (placement_id, status, end_date),
	KEY ad_id (ad_id)
) {$charset_collate};

CREATE TABLE {$clicks} (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	package_id BIGINT UNSIGNED NOT NULL,
	ad_id BIGINT UNSIGNED NOT NULL,
	placement_id BIGINT UNSIGNED NOT NULL,
	clicked_at DATETIME NOT NULL,
	ip_hash CHAR(64) NULL,
	ua_hash CHAR(64) NULL,
	referrer_host VARCHAR(191) NULL,
	PRIMARY KEY  (id),
	KEY ad_clicked (ad_id, clicked_at),
	KEY placement_clicked (placement_id, clicked_at)
) {$charset_collate};

CREATE TABLE {$blocked} (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	domain VARCHAR(191) NOT NULL,
	reason VARCHAR(191) NULL,
	created_at DATETIME NOT NULL,
	PRIMARY KEY  (id),
	UNIQUE KEY domain (domain)
) {$charset_collate};

CREATE TABLE {$audit} (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
	user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
	action VARCHAR(64) NOT NULL,
	object_type VARCHAR(32) NOT NULL,
	object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
	meta LONGTEXT NULL,
	ip VARCHAR(64) NULL,
	created_at DATETIME NOT NULL,
	PRIMARY KEY  (id),
	KEY object (object_type, object_id),
	KEY user_created (user_id, created_at)
) {$charset_collate};
";

		dbDelta( $sql );

		update_option( 'tcn_db_version', TCN_DB_VERSION );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'tcn_db_version' ) !== TCN_DB_VERSION ) {
			self::install();
		}
	}
}
