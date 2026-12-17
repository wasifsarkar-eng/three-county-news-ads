<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TCN_Admin_Durations {

	public function __construct() {
		add_action( 'admin_post_tcn_save_duration', array( $this, 'handle_save_duration' ) );
		add_action( 'admin_post_tcn_delete_duration', array( $this, 'handle_delete_duration' ) );
		add_action( 'admin_post_tcn_save_pricing_grid', array( $this, 'handle_save_pricing_grid' ) );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'three-county-news-ads' ) );
		}

		global $wpdb;
		$durations  = $wpdb->get_results( 'SELECT * FROM ' . TCN_DB::table( 'durations' ) . ' ORDER BY sort_order ASC' ); // phpcs:ignore
		$placements = $wpdb->get_results( 'SELECT * FROM ' . TCN_DB::table( 'placements' ) . ' ORDER BY sort_order ASC' ); // phpcs:ignore
		$pricing_rows = $wpdb->get_results( 'SELECT * FROM ' . TCN_DB::table( 'placement_pricing' ) ); // phpcs:ignore

		$grid = array();
		foreach ( $pricing_rows as $r ) {
			$grid[ $r->placement_id ][ $r->duration_id ] = $r->price;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Durations & Pricing', 'three-county-news-ads' ); ?></h1>

			<h2><?php esc_html_e( 'Durations', 'three-county-news-ads' ); ?></h2>
			<table class="wp-list-table widefat fixed striped" style="max-width:640px;">
				<thead><tr><th><?php esc_html_e( 'Label', 'three-county-news-ads' ); ?></th><th><?php esc_html_e( 'Days', 'three-county-news-ads' ); ?></th><th><?php esc_html_e( 'Status', 'three-county-news-ads' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php foreach ( $durations as $d ) : ?>
					<tr>
						<td><?php echo esc_html( $d->label ); ?></td>
						<td><?php echo esc_html( $d->days ); ?></td>
						<td><?php echo 'active' === $d->status ? esc_html__( 'Active', 'three-county-news-ads' ) : esc_html__( 'Inactive', 'three-county-news-ads' ); ?></td>
						<td><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tcn_delete_duration&id=' . $d->id ), 'tcn_delete_duration_' . $d->id ) ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this duration?', 'three-county-news-ads' ) ); ?>');"><?php esc_html_e( 'Delete', 'three-county-news-ads' ); ?></a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<h3><?php esc_html_e( 'Add a duration', 'three-county-news-ads' ); ?></h3>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'tcn_save_duration' ); ?>
				<input type="hidden" name="action" value="tcn_save_duration">
				<table class="form-table" role="presentation">
					<tr>
						<th><label for="tcn_label"><?php esc_html_e( 'Label', 'three-county-news-ads' ); ?></label></th>
						<td><input type="text" id="tcn_label" name="label" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. 14 days', 'three-county-news-ads' ); ?>" required></td>
					</tr>
					<tr>
						<th><label for="tcn_days"><?php esc_html_e( 'Days', 'three-county-news-ads' ); ?></label></th>
						<td><input type="number" id="tcn_days" name="days" min="1" required style="width:120px;"></td>
					</tr>
					<tr>
						<th><label for="tcn_sort"><?php esc_html_e( 'Sort order', 'three-county-news-ads' ); ?></label></th>
						<td><input type="number" id="tcn_sort" name="sort_order" value="0" style="width:120px;"></td>
					</tr>
				</table>
				<?php submit_button( __( 'Add Duration', 'three-county-news-ads' ) ); ?>
			</form>

			<hr>

			<h2><?php esc_html_e( 'Pricing grid', 'three-county-news-ads' ); ?></h2>
			<?php if ( empty( $placements ) || empty( $durations ) ) : ?>
				<p><?php esc_html_e( 'Add at least one placement and one duration to configure pricing.', 'three-county-news-ads' ); ?></p>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'tcn_save_pricing_grid' ); ?>
					<input type="hidden" name="action" value="tcn_save_pricing_grid">
					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Placement', 'three-county-news-ads' ); ?></th>
								<?php foreach ( $durations as $d ) : ?>
									<th><?php echo esc_html( $d->label ); ?></th>
								<?php endforeach; ?>
							</tr>
						</thead>
						<tbody>
						<?php foreach ( $placements as $p ) : ?>
							<tr>
								<td><strong><?php echo esc_html( $p->name ); ?></strong></td>
								<?php foreach ( $durations as $d ) : ?>
									<?php $current = isset( $grid[ $p->id ][ $d->id ] ) ? $grid[ $p->id ][ $d->id ] : ''; ?>
									<td>
										$ <input type="number" step="0.01" min="0" style="width:100px;"
											name="price[<?php echo esc_attr( $p->id ); ?>][<?php echo esc_attr( $d->id ); ?>]"
											value="<?php echo esc_attr( $current ); ?>">
									</td>
								<?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p class="description"><?php esc_html_e( 'Leave a cell blank to make that placement/duration combination unavailable for purchase.', 'three-county-news-ads' ); ?></p>
					<?php submit_button( __( 'Save Pricing', 'three-county-news-ads' ) ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	public function handle_save_duration() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'three-county-news-ads' ) );
		}
		check_admin_referer( 'tcn_save_duration' );

		$label = isset( $_POST['label'] ) ? sanitize_text_field( wp_unslash( $_POST['label'] ) ) : '';
		$days  = isset( $_POST['days'] ) ? absint( $_POST['days'] ) : 0;
		if ( '' === $label || ! $days ) {
			TCN_Admin::redirect_with_notice( 'tcn-ads-pricing', __( 'Label and a positive number of days are required.', 'three-county-news-ads' ), true );
		}

		global $wpdb;
		$wpdb->insert(
			TCN_DB::table( 'durations' ),
			array(
				'label'      => $label,
				'days'       => $days,
				'sort_order' => isset( $_POST['sort_order'] ) ? intval( $_POST['sort_order'] ) : 0,
				'status'     => 'active',
			),
			array( '%s', '%d', '%d', '%s' )
		);

		do_action( 'tcn_pricing_saved' );
		TCN_Admin::redirect_with_notice( 'tcn-ads-pricing', __( 'Duration added.', 'three-county-news-ads' ) );
	}

	public function handle_delete_duration() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'three-county-news-ads' ) );
		}
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'tcn_delete_duration_' . $id );

		global $wpdb;
		$packages_table = TCN_DB::table( 'packages' );
		$has_history    = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$packages_table} WHERE duration_id = %d", $id ) ); // phpcs:ignore
		if ( $has_history ) {
			$wpdb->update( TCN_DB::table( 'durations' ), array( 'status' => 'inactive' ), array( 'id' => $id ) ); // phpcs:ignore
			TCN_Admin::redirect_with_notice( 'tcn-ads-pricing', __( 'This duration has order history, so it was deactivated instead of deleted.', 'three-county-news-ads' ) );
		}

		$wpdb->delete( TCN_DB::table( 'durations' ), array( 'id' => $id ) ); // phpcs:ignore
		$wpdb->delete( TCN_DB::table( 'placement_pricing' ), array( 'duration_id' => $id ) ); // phpcs:ignore

		do_action( 'tcn_pricing_saved' );
		TCN_Admin::redirect_with_notice( 'tcn-ads-pricing', __( 'Duration deleted.', 'three-county-news-ads' ) );
	}

	public function handle_save_pricing_grid() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'three-county-news-ads' ) );
		}
		check_admin_referer( 'tcn_save_pricing_grid' );

		global $wpdb;
		$table = TCN_DB::table( 'placement_pricing' );
		$input = isset( $_POST['price'] ) && is_array( $_POST['price'] ) ? wp_unslash( $_POST['price'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		foreach ( $input as $placement_id => $by_duration ) {
			$placement_id = absint( $placement_id );
			foreach ( (array) $by_duration as $duration_id => $price ) {
				$duration_id = absint( $duration_id );
				$price       = '' === trim( (string) $price ) ? null : (float) $price;

				$existing = $wpdb->get_var(
					$wpdb->prepare( "SELECT id FROM {$table} WHERE placement_id = %d AND duration_id = %d", $placement_id, $duration_id )
				); // phpcs:ignore

				if ( null === $price ) {
					if ( $existing ) {
						$wpdb->delete( $table, array( 'id' => $existing ) ); // phpcs:ignore
					}
					continue;
				}

				if ( $existing ) {
					$wpdb->update( $table, array( 'price' => $price, 'active' => 1 ), array( 'id' => $existing ) ); // phpcs:ignore
				} else {
					$wpdb->insert(
						$table,
						array( 'placement_id' => $placement_id, 'duration_id' => $duration_id, 'price' => $price, 'active' => 1 ),
						array( '%d', '%d', '%f', '%d' )
					); // phpcs:ignore
				}
			}
		}

		do_action( 'tcn_pricing_saved' );
		TCN_Audit_Log::record( get_current_user_id(), 'pricing_grid_saved', 'pricing', 0 );
		TCN_Admin::redirect_with_notice( 'tcn-ads-pricing', __( 'Pricing saved.', 'three-county-news-ads' ) );
	}
}
