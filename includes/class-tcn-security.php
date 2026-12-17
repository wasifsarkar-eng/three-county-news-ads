<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cross-cutting security helpers shared by the REST controller, the
 * WooCommerce integration, and the click redirect: nonce/ownership checks,
 * destination URL validation against the blocked-domains table, and
 * privacy-conscious hashing for click analytics.
 */
class TCN_Security {

	public static function current_user_owns_ad( $ad_id ) {
		$ad = get_post( $ad_id );
		if ( ! $ad || 'tcn_ad' !== $ad->post_type ) {
			return false;
		}
		return (int) $ad->post_author === get_current_user_id();
	}

	/**
	 * Validates a destination URL: must be well-formed http(s), and its host
	 * (or any parent of it) must not appear in tcn_blocked_domains. Called at
	 * ad-submission time AND re-checked at click-redirect time, since a
	 * domain can be blocked after an ad was already approved.
	 *
	 * @return string|WP_Error sanitized URL on success.
	 */
	public static function validate_destination_url( $url ) {
		$url = esc_url_raw( trim( (string) $url ) );
		if ( empty( $url ) ) {
			return new WP_Error( 'tcn_empty_url', __( 'Enter a destination URL.', 'three-county-news-ads' ) );
		}

		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( $parts['scheme'], array( 'http', 'https' ), true ) ) {
			return new WP_Error( 'tcn_invalid_url', __( 'Enter a valid http:// or https:// URL.', 'three-county-news-ads' ) );
		}

		if ( self::is_domain_blocked( $parts['host'] ) ) {
			return new WP_Error( 'tcn_blocked_domain', __( 'That destination domain is not permitted.', 'three-county-news-ads' ) );
		}

		return $url;
	}

	public static function is_domain_blocked( $host ) {
		global $wpdb;
		$host  = strtolower( ltrim( (string) $host, '.' ) );
		$table = TCN_DB::table( 'blocked_domains' );

		$blocked = wp_cache_get( 'tcn_blocked_domains', 'tcn_pricing' );
		if ( false === $blocked ) {
			$blocked = $wpdb->get_col( "SELECT domain FROM {$table}" ); // phpcs:ignore
			wp_cache_set( 'tcn_blocked_domains', $blocked, 'tcn_pricing', HOUR_IN_SECONDS );
		}

		foreach ( $blocked as $domain ) {
			$domain = strtolower( ltrim( $domain, '.' ) );
			if ( $host === $domain || str_ends_with( $host, '.' . $domain ) ) {
				return true;
			}
		}
		return false;
	}

	public static function flush_blocked_domains_cache() {
		wp_cache_delete( 'tcn_blocked_domains', 'tcn_pricing' );
	}

	/**
	 * Best-effort client IP without trusting spoofable proxy headers.
	 */
	public static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * One-way hash for analytics fields (IP, user agent) so raw values never
	 * sit in the clicks table — salted with the site's own auth key so
	 * hashes aren't portable off-site.
	 */
	public static function analytics_hash( $value ) {
		if ( '' === $value ) {
			return null;
		}
		return hash( 'sha256', $value . wp_salt( 'auth' ) );
	}
}
