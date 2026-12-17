<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TCN_Admin_Clicks {

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'three-county-news-ads' ) );
		}

		$days = isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 30; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$days = in_array( $days, array( 7, 30, 90 ), true ) ? $days : 30;

		global $wpdb;
		$clicks_table    = TCN_DB::table( 'clicks' );
		$since           = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days} days" ) );
		$total           = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$clicks_table} WHERE clicked_at >= %s", $since ) ); // phpcs:ignore

		$by_placement = $wpdb->get_results(
			$wpdb->prepare( "SELECT placement_id, COUNT(*) AS total FROM {$clicks_table} WHERE clicked_at >= %s GROUP BY placement_id ORDER BY total DESC", $since )
		); // phpcs:ignore

		$by_ad = $wpdb->get_results(
			$wpdb->prepare( "SELECT ad_id, COUNT(*) AS total FROM {$clicks_table} WHERE clicked_at >= %s GROUP BY ad_id ORDER BY total DESC LIMIT 15", $since )
		); // phpcs:ignore

		$pricing = TCN_Plugin::instance()->get( 'pricing' );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Click Reports', 'three-county-news-ads' ); ?></h1>

			<ul class="subsubsub">
				<?php foreach ( array( 7, 30, 90 ) as $d ) : ?>
					<li><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'tcn-ads-clicks', 'days' => $d ), admin_url( 'admin.php' ) ) ); ?>" class="<?php echo $d === $days ? 'current' : ''; ?>"><?php echo esc_html( $d ); ?> <?php esc_html_e( 'days', 'three-county-news-ads' ); ?></a> <?php echo 90 === $d ? '' : '|'; ?></li>
				<?php endforeach; ?>
			</ul>

			<p class="description"><?php printf( esc_html__( '%1$d total clicks across all advertisers in the last %2$d days.', 'three-county-news-ads' ), (int) $total, (int) $days ); ?></p>

			<div style="display:flex;gap:32px;flex-wrap:wrap;">
				<div style="flex:1;min-width:320px;">
					<h2><?php esc_html_e( 'By placement', 'three-county-news-ads' ); ?></h2>
					<table class="wp-list-table widefat fixed striped">
						<thead><tr><th><?php esc_html_e( 'Placement', 'three-county-news-ads' ); ?></th><th><?php esc_html_e( 'Clicks', 'three-county-news-ads' ); ?></th></tr></thead>
						<tbody>
						<?php if ( empty( $by_placement ) ) : ?>
							<tr><td colspan="2"><?php esc_html_e( 'No clicks yet.', 'three-county-news-ads' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $by_placement as $row ) : ?>
							<?php $p = $pricing->get_placement( $row->placement_id ); ?>
							<tr><td><?php echo $p ? esc_html( $p->name ) : esc_html( '#' . $row->placement_id ); ?></td><td><?php echo esc_html( $row->total ); ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<div style="flex:1;min-width:320px;">
					<h2><?php esc_html_e( 'Top ads', 'three-county-news-ads' ); ?></h2>
					<table class="wp-list-table widefat fixed striped">
						<thead><tr><th><?php esc_html_e( 'Ad', 'three-county-news-ads' ); ?></th><th><?php esc_html_e( 'Advertiser', 'three-county-news-ads' ); ?></th><th><?php esc_html_e( 'Clicks', 'three-county-news-ads' ); ?></th></tr></thead>
						<tbody>
						<?php if ( empty( $by_ad ) ) : ?>
							<tr><td colspan="3"><?php esc_html_e( 'No clicks yet.', 'three-county-news-ads' ); ?></td></tr>
						<?php endif; ?>
						<?php foreach ( $by_ad as $row ) : ?>
							<?php $post = get_post( $row->ad_id ); $author = $post ? get_userdata( $post->post_author ) : null; ?>
							<tr>
								<td><?php echo $post ? esc_html( $post->post_title ) : esc_html__( '(deleted)', 'three-county-news-ads' ); ?></td>
								<td><?php echo $author ? esc_html( $author->display_name ) : '—'; ?></td>
								<td><?php echo esc_html( $row->total ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}
}
