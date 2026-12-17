<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TCN_Admin_Blocked_Domains {

	public function __construct() {
		add_action( 'admin_post_tcn_add_blocked_domain', array( $this, 'handle_add' ) );
		add_action( 'admin_post_tcn_delete_blocked_domain', array( $this, 'handle_delete' ) );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'three-county-news-ads' ) );
		}

		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . TCN_DB::table( 'blocked_domains' ) . ' ORDER BY created_at DESC' ); // phpcs:ignore
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Blocked Domains', 'three-county-news-ads' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Ad destination URLs are checked against this list at submission time and again at click time.', 'three-county-news-ads' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'tcn_add_blocked_domain' ); ?>
				<input type="hidden" name="action" value="tcn_add_blocked_domain">
				<table class="form-table" role="presentation">
					<tr>
						<th><label for="tcn_domain"><?php esc_html_e( 'Domain', 'three-county-news-ads' ); ?></label></th>
						<td><input type="text" id="tcn_domain" name="domain" class="regular-text" placeholder="example.com" required></td>
					</tr>
					<tr>
						<th><label for="tcn_reason"><?php esc_html_e( 'Reason', 'three-county-news-ads' ); ?></label></th>
						<td><input type="text" id="tcn_reason" name="reason" class="regular-text"></td>
					</tr>
				</table>
				<?php submit_button( __( 'Block Domain', 'three-county-news-ads' ) ); ?>
			</form>

			<table class="wp-list-table widefat fixed striped" style="max-width:720px;">
				<thead><tr><th><?php esc_html_e( 'Domain', 'three-county-news-ads' ); ?></th><th><?php esc_html_e( 'Reason', 'three-county-news-ads' ); ?></th><th><?php esc_html_e( 'Blocked on', 'three-county-news-ads' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'No domains blocked.', 'three-county-news-ads' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><code><?php echo esc_html( $row->domain ); ?></code></td>
						<td><?php echo esc_html( $row->reason ); ?></td>
						<td><?php echo esc_html( gmdate( 'M j, Y', strtotime( $row->created_at ) ) ); ?></td>
						<td><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tcn_delete_blocked_domain&id=' . $row->id ), 'tcn_delete_blocked_domain_' . $row->id ) ); ?>"><?php esc_html_e( 'Remove', 'three-county-news-ads' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	public function handle_add() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'three-county-news-ads' ) );
		}
		check_admin_referer( 'tcn_add_blocked_domain' );

		$domain = isset( $_POST['domain'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['domain'] ) ) ) : '';
		$domain = preg_replace( '#^https?://#i', '', $domain );
		$domain = trim( $domain, "/ \t\n\r\0\x0B" );
		if ( '' === $domain ) {
			TCN_Admin::redirect_with_notice( 'tcn-ads-blocked', __( 'Enter a domain.', 'three-county-news-ads' ), true );
		}

		global $wpdb;
		$wpdb->insert(
			TCN_DB::table( 'blocked_domains' ),
			array(
				'domain'     => $domain,
				'reason'     => isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '',
				'created_at' => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s' )
		);

		TCN_Security::flush_blocked_domains_cache();
		TCN_Audit_Log::record( get_current_user_id(), 'domain_blocked', 'blocked_domain', (int) $wpdb->insert_id, array( 'domain' => $domain ) );
		TCN_Admin::redirect_with_notice( 'tcn-ads-blocked', __( 'Domain blocked.', 'three-county-news-ads' ) );
	}

	public function handle_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'three-county-news-ads' ) );
		}
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'tcn_delete_blocked_domain_' . $id );

		global $wpdb;
		$wpdb->delete( TCN_DB::table( 'blocked_domains' ), array( 'id' => $id ) ); // phpcs:ignore

		TCN_Security::flush_blocked_domains_cache();
		TCN_Audit_Log::record( get_current_user_id(), 'domain_unblocked', 'blocked_domain', $id );
		TCN_Admin::redirect_with_notice( 'tcn-ads-blocked', __( 'Domain removed.', 'three-county-news-ads' ) );
	}
}
