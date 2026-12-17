<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read-only view over tcn_packages — the admin-side complement to the
 * advertiser's "My Packages" dashboard tab. Links out to the underlying
 * WooCommerce order for payment detail rather than duplicating it.
 */
class TCN_Admin_Orders {

	const PER_PAGE = 20;

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'three-county-news-ads' ) );
		}

		global $wpdb;
		$table    = TCN_DB::table( 'packages' );
		$status   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged    = max( 1, isset( $_GET['paged'] ) ? absint( $_GET['paged'] ) : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$offset   = ( $paged - 1 ) * self::PER_PAGE;

		$where  = $status ? $wpdb->prepare( 'WHERE status = %s', $status ) : '';
		$total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" ); // phpcs:ignore
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d", self::PER_PAGE, $offset ) ); // phpcs:ignore

		$pricing = TCN_Plugin::instance()->get( 'pricing' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Orders & Packages', 'three-county-news-ads' ); ?></h1>

			<ul class="subsubsub">
				<?php
				$statuses = array( '' => __( 'All', 'three-county-news-ads' ), 'active' => __( 'Active', 'three-county-news-ads' ), 'expired' => __( 'Expired', 'three-county-news-ads' ), 'cancelled' => __( 'Cancelled', 'three-county-news-ads' ) );
				$links    = array();
				foreach ( $statuses as $key => $label ) {
					$url      = add_query_arg( array( 'page' => 'tcn-ads-orders', 'status' => $key ), admin_url( 'admin.php' ) );
					$class    = $key === $status ? 'current' : '';
					$links[] = sprintf( '<a href="%s" class="%s">%s</a>', esc_url( $url ), esc_attr( $class ), esc_html( $label ) );
				}
				echo wp_kses_post( implode( ' | ', $links ) );
				?>
			</ul>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Package', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Order', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Advertiser', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Placement', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Dates', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Status', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Ad', 'three-county-news-ads' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="7"><?php esc_html_e( 'No packages found.', 'three-county-news-ads' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$placement = $pricing->get_placement( $row->placement_id );
					$user      = get_userdata( $row->user_id );
					$order_url = class_exists( 'WC_Order' ) && function_exists( 'wc_get_order' ) && wc_get_order( $row->order_id ) ? admin_url( 'admin.php?page=wc-orders&action=edit&id=' . $row->order_id ) : '';
					$ad        = $row->ad_id ? get_post( $row->ad_id ) : null;
					?>
					<tr>
						<td>#<?php echo esc_html( $row->id ); ?> <?php if ( $row->renewed_from_package_id ) : ?><br><small><?php esc_html_e( 'renewal of', 'three-county-news-ads' ); ?> #<?php echo esc_html( $row->renewed_from_package_id ); ?></small><?php endif; ?></td>
						<td><?php echo $order_url ? '<a href="' . esc_url( $order_url ) . '">#' . esc_html( $row->order_id ) . '</a>' : '#' . esc_html( $row->order_id ); ?></td>
						<td><?php echo $user ? esc_html( $user->display_name ) : esc_html__( '(deleted user)', 'three-county-news-ads' ); ?></td>
						<td><?php echo $placement ? esc_html( $placement->name ) : esc_html( '#' . $row->placement_id ); ?></td>
						<td><?php echo esc_html( gmdate( 'M j, Y', strtotime( $row->start_date ) ) . ' – ' . gmdate( 'M j, Y', strtotime( $row->end_date ) ) ); ?></td>
						<td><?php echo esc_html( ucfirst( $row->status ) ); ?></td>
						<td><?php echo $ad ? esc_html( $ad->post_title ) : '<em>' . esc_html__( 'none yet', 'three-county-news-ads' ) . '</em>'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php
			$total_pages = (int) ceil( $total / self::PER_PAGE );
			if ( $total_pages > 1 ) {
				echo '<div class="tablenav"><div class="tablenav-pages">';
				echo wp_kses_post(
					paginate_links(
						array(
							'base'      => add_query_arg( 'paged', '%#%' ),
							'format'    => '',
							'current'   => $paged,
							'total'     => $total_pages,
						)
					)
				);
				echo '</div></div>';
			}
			?>
		</div>
		<?php
	}
}
