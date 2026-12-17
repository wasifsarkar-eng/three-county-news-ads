<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TCN_Admin_Placements {

	public function __construct() {
		add_action( 'admin_post_tcn_save_placement', array( $this, 'handle_save' ) );
		add_action( 'admin_post_tcn_delete_placement', array( $this, 'handle_delete' ) );
		add_action( 'admin_post_tcn_toggle_placement', array( $this, 'handle_toggle' ) );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'three-county-news-ads' ) );
		}

		$editing_id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$adding     = isset( $_GET['action'] ) && 'add' === $_GET['action']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $editing_id || $adding ) {
			$this->render_form( $editing_id );
		} else {
			$this->render_list();
		}
	}

	private function render_list() {
		global $wpdb;
		$table  = TCN_DB::table( 'placements' );
		$rows   = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY sort_order ASC, name ASC" ); // phpcs:ignore
		$pricing = TCN_Plugin::instance()->get( 'pricing' );
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Ad Placements', 'three-county-news-ads' ); ?></h1>
			<a href="<?php echo esc_url( add_query_arg( array( 'page' => 'tcn-ads', 'action' => 'add' ), admin_url( 'admin.php' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add New', 'three-county-news-ads' ); ?></a>
			<hr class="wp-header-end">

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Name', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Dimensions', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Inventory used', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Display', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Status', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'three-county-news-ads' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'No placements yet.', 'three-county-news-ads' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$used = $pricing->get_active_count( $row->id );
					$cap  = $row->inventory_cap ? $row->inventory_cap : __( 'Uncapped', 'three-county-news-ads' );
					$edit_url   = add_query_arg( array( 'page' => 'tcn-ads', 'edit' => $row->id ), admin_url( 'admin.php' ) );
					$toggle_url = wp_nonce_url( admin_url( 'admin-post.php?action=tcn_toggle_placement&id=' . $row->id ), 'tcn_toggle_placement_' . $row->id );
					$delete_url = wp_nonce_url( admin_url( 'admin-post.php?action=tcn_delete_placement&id=' . $row->id ), 'tcn_delete_placement_' . $row->id );
					?>
					<tr>
						<td><strong><a href="<?php echo esc_url( $edit_url ); ?>"><?php echo esc_html( $row->name ); ?></a></strong><br><code><?php echo esc_html( $row->slug ); ?></code></td>
						<td><?php echo esc_html( $row->width_px . '×' . $row->height_px ); ?></td>
						<td><?php echo esc_html( $used . ' / ' . $cap ); ?></td>
						<td>
							<?php if ( 'none' === $row->auto_hook ) : ?>
								<code style="font-size:11px;">[tcn_ad_slot placement="<?php echo esc_html( $row->slug ); ?>"]</code>
							<?php elseif ( 'wp_body_open' === $row->auto_hook ) : ?>
								<em><?php esc_html_e( 'Auto: top of page', 'three-county-news-ads' ); ?></em>
							<?php else : ?>
								<em><?php esc_html_e( 'Auto: bottom of page', 'three-county-news-ads' ); ?></em>
							<?php endif; ?>
						</td>
						<td><?php echo 'active' === $row->status ? '<span style="color:#1e8a5f;">' . esc_html__( 'Active', 'three-county-news-ads' ) . '</span>' : '<span style="color:#a00;">' . esc_html__( 'Inactive', 'three-county-news-ads' ) . '</span>'; ?></td>
						<td>
							<a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'three-county-news-ads' ); ?></a>
							| <a href="<?php echo esc_url( $toggle_url ); ?>"><?php echo 'active' === $row->status ? esc_html__( 'Deactivate', 'three-county-news-ads' ) : esc_html__( 'Activate', 'three-county-news-ads' ); ?></a>
							| <a href="<?php echo esc_url( $delete_url ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this placement? This only works if it has no order history.', 'three-county-news-ads' ) ); ?>');"><?php esc_html_e( 'Delete', 'three-county-news-ads' ); ?></a>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private function render_form( $id ) {
		global $wpdb;
		$placement = $id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . TCN_DB::table( 'placements' ) . ' WHERE id = %d', $id ) ) : null; // phpcs:ignore
		if ( $id && ! $placement ) {
			wp_die( esc_html__( 'Placement not found.', 'three-county-news-ads' ) );
		}
		$v = function ( $field, $default = '' ) use ( $placement ) {
			return $placement ? esc_attr( $placement->$field ) : $default;
		};
		$formats = $placement ? array_map( 'trim', explode( ',', $placement->allowed_formats ) ) : array( 'jpg', 'jpeg', 'png', 'gif' );
		?>
		<div class="wrap">
			<h1><?php echo $id ? esc_html__( 'Edit Placement', 'three-county-news-ads' ) : esc_html__( 'Add Placement', 'three-county-news-ads' ); ?></h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'tcn_save_placement' ); ?>
				<input type="hidden" name="action" value="tcn_save_placement">
				<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
				<table class="form-table" role="presentation">
					<tr>
						<th><label for="tcn_name"><?php esc_html_e( 'Name', 'three-county-news-ads' ); ?></label></th>
						<td><input name="name" id="tcn_name" type="text" class="regular-text" required value="<?php echo $v( 'name' ); ?>"></td>
					</tr>
					<tr>
						<th><label for="tcn_desc"><?php esc_html_e( 'Description', 'three-county-news-ads' ); ?></label></th>
						<td><textarea name="description" id="tcn_desc" class="large-text" rows="3"><?php echo $placement ? esc_textarea( $placement->description ) : ''; ?></textarea></td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Image dimensions (px)', 'three-county-news-ads' ); ?></th>
						<td>
							<input name="width_px" type="number" min="1" required value="<?php echo $v( 'width_px', 300 ); ?>" style="width:90px;"> ×
							<input name="height_px" type="number" min="1" required value="<?php echo $v( 'height_px', 250 ); ?>" style="width:90px;">
						</td>
					</tr>
					<tr>
						<th><?php esc_html_e( 'Allowed formats', 'three-county-news-ads' ); ?></th>
						<td>
							<?php foreach ( array( 'jpg', 'png', 'gif' ) as $fmt ) : ?>
								<label style="margin-right:14px;"><input type="checkbox" name="allowed_formats[]" value="<?php echo esc_attr( $fmt ); ?>" <?php checked( in_array( $fmt, $formats, true ) ); ?>> <?php echo esc_html( strtoupper( $fmt ) ); ?></label>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'SVG, HTML, and script-bearing uploads are never accepted, regardless of this setting.', 'three-county-news-ads' ); ?></p>
						</td>
					</tr>
					<tr>
						<th><label for="tcn_maxsize"><?php esc_html_e( 'Max file size (KB)', 'three-county-news-ads' ); ?></label></th>
						<td><input name="max_file_size_kb" id="tcn_maxsize" type="number" min="1" value="<?php echo $v( 'max_file_size_kb', 300 ); ?>" style="width:120px;"></td>
					</tr>
					<tr>
						<th><label for="tcn_qty"><?php esc_html_e( 'Quantity limit per order', 'three-county-news-ads' ); ?></label></th>
						<td><input name="quantity_limit" id="tcn_qty" type="number" min="0" value="<?php echo $v( 'quantity_limit', 0 ); ?>" style="width:120px;"> <p class="description"><?php esc_html_e( '0 = no limit.', 'three-county-news-ads' ); ?></p></td>
					</tr>
					<tr>
						<th><label for="tcn_cap"><?php esc_html_e( 'Inventory cap', 'three-county-news-ads' ); ?></label></th>
						<td><input name="inventory_cap" id="tcn_cap" type="number" min="0" value="<?php echo $v( 'inventory_cap', 0 ); ?>" style="width:120px;"> <p class="description"><?php esc_html_e( 'Maximum concurrently active slots. 0 = uncapped.', 'three-county-news-ads' ); ?></p></td>
					</tr>
					<tr>
						<th><label for="tcn_sort"><?php esc_html_e( 'Sort order', 'three-county-news-ads' ); ?></label></th>
						<td><input name="sort_order" id="tcn_sort" type="number" value="<?php echo $v( 'sort_order', 0 ); ?>" style="width:120px;"></td>
					</tr>
					<tr>
						<th><label for="tcn_status"><?php esc_html_e( 'Status', 'three-county-news-ads' ); ?></label></th>
						<td>
							<select name="status" id="tcn_status">
								<option value="active" <?php selected( ! $placement || 'active' === $placement->status ); ?>><?php esc_html_e( 'Active', 'three-county-news-ads' ); ?></option>
								<option value="inactive" <?php selected( $placement && 'inactive' === $placement->status ); ?>><?php esc_html_e( 'Inactive', 'three-county-news-ads' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th><label for="tcn_auto_hook"><?php esc_html_e( 'Where it appears', 'three-county-news-ads' ); ?></label></th>
						<td>
							<?php $auto_hook = $placement ? $placement->auto_hook : 'none'; ?>
							<select name="auto_hook" id="tcn_auto_hook">
								<option value="none" <?php selected( $auto_hook, 'none' ); ?>><?php esc_html_e( 'Manual — place with a shortcode or widget', 'three-county-news-ads' ); ?></option>
								<option value="wp_body_open" <?php selected( $auto_hook, 'wp_body_open' ); ?>><?php esc_html_e( 'Automatic — top of every page (before header)', 'three-county-news-ads' ); ?></option>
								<option value="wp_footer" <?php selected( $auto_hook, 'wp_footer' ); ?>><?php esc_html_e( 'Automatic — bottom of every page (before footer)', 'three-county-news-ads' ); ?></option>
							</select>
							<p class="description">
								<?php esc_html_e( 'For homepage banner, inner-page banner, in-content, or sidebar placements, leave this on Manual and use the shortcode below, or add the "TCN Ad Placement" widget to any widget area.', 'three-county-news-ads' ); ?>
							</p>
						</td>
					</tr>
				</table>
				<?php submit_button( $id ? __( 'Save Placement', 'three-county-news-ads' ) : __( 'Create Placement', 'three-county-news-ads' ) ); ?>
			</form>

			<?php if ( $id ) : ?>
				<h2><?php esc_html_e( 'Display it', 'three-county-news-ads' ); ?></h2>
				<p>
					<?php esc_html_e( 'Shortcode:', 'three-county-news-ads' ); ?>
					<code>[tcn_ad_slot placement="<?php echo esc_html( $placement->slug ); ?>"]</code>
				</p>
				<p class="description"><?php esc_html_e( 'Paste it into any page, post, or page-builder text block. It only renders when there is an active, published ad for this placement.', 'three-county-news-ads' ); ?></p>

				<h2><?php esc_html_e( 'Pricing', 'three-county-news-ads' ); ?></h2>
				<p><?php esc_html_e( 'Set a price per duration for this placement on the Durations & Pricing screen.', 'three-county-news-ads' ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=tcn-ads-pricing' ) ); ?>"><?php esc_html_e( 'Go there →', 'three-county-news-ads' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'three-county-news-ads' ) );
		}
		check_admin_referer( 'tcn_save_placement' );

		global $wpdb;
		$table = TCN_DB::table( 'placements' );
		$id    = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;

		$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
		if ( '' === $name ) {
			TCN_Admin::redirect_with_notice( 'tcn-ads', __( 'Name is required.', 'three-county-news-ads' ), true );
		}

		$width  = isset( $_POST['width_px'] ) ? absint( $_POST['width_px'] ) : 0;
		$height = isset( $_POST['height_px'] ) ? absint( $_POST['height_px'] ) : 0;
		if ( ! $width || ! $height ) {
			TCN_Admin::redirect_with_notice( 'tcn-ads', __( 'Width and height must be greater than zero.', 'three-county-news-ads' ), true );
		}

		$formats = isset( $_POST['allowed_formats'] ) && is_array( $_POST['allowed_formats'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['allowed_formats'] ) )
			: array( 'jpg', 'png', 'gif' );
		$formats = array_values( array_intersect( $formats, array( 'jpg', 'jpeg', 'png', 'gif' ) ) );
		if ( empty( $formats ) ) {
			$formats = array( 'jpg', 'png', 'gif' );
		}

		$data = array(
			'name'              => $name,
			'description'       => isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : '',
			'width_px'          => $width,
			'height_px'         => $height,
			'allowed_formats'   => implode( ',', $formats ),
			'max_file_size_kb'  => isset( $_POST['max_file_size_kb'] ) ? absint( $_POST['max_file_size_kb'] ) : 300,
			'quantity_limit'    => isset( $_POST['quantity_limit'] ) ? absint( $_POST['quantity_limit'] ) : 0,
			'inventory_cap'     => isset( $_POST['inventory_cap'] ) ? absint( $_POST['inventory_cap'] ) : 0,
			'sort_order'        => isset( $_POST['sort_order'] ) ? intval( $_POST['sort_order'] ) : 0,
			'status'            => isset( $_POST['status'] ) && 'inactive' === $_POST['status'] ? 'inactive' : 'active',
			'auto_hook'         => isset( $_POST['auto_hook'] ) && in_array( $_POST['auto_hook'], array( 'wp_body_open', 'wp_footer' ), true ) ? sanitize_key( $_POST['auto_hook'] ) : 'none',
			'updated_at'        => current_time( 'mysql' ),
		);

		if ( $id ) {
			$wpdb->update( $table, $data, array( 'id' => $id ) ); // phpcs:ignore
		} else {
			$data['slug']       = $this->unique_slug( $name );
			$data['created_at'] = current_time( 'mysql' );
			$wpdb->insert( $table, $data ); // phpcs:ignore
			$id = (int) $wpdb->insert_id;
		}

		do_action( 'tcn_placement_saved', $id );
		TCN_Audit_Log::record( get_current_user_id(), $id ? 'placement_saved' : 'placement_created', 'placement', $id );

		TCN_Admin::redirect_with_notice( 'tcn-ads', __( 'Placement saved.', 'three-county-news-ads' ) );
	}

	private function unique_slug( $name ) {
		global $wpdb;
		$table = TCN_DB::table( 'placements' );
		$base  = sanitize_title( $name );
		$slug  = $base;
		$i     = 2;
		while ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE slug = %s", $slug ) ) ) { // phpcs:ignore
			$slug = $base . '-' . $i;
			$i++;
		}
		return $slug;
	}

	public function handle_toggle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'three-county-news-ads' ) );
		}
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'tcn_toggle_placement_' . $id );

		global $wpdb;
		$table  = TCN_DB::table( 'placements' );
		$status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore
		$wpdb->update( $table, array( 'status' => 'active' === $status ? 'inactive' : 'active' ), array( 'id' => $id ) ); // phpcs:ignore

		do_action( 'tcn_placement_saved', $id );
		TCN_Admin::redirect_with_notice( 'tcn-ads', __( 'Placement status updated.', 'three-county-news-ads' ) );
	}

	public function handle_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'three-county-news-ads' ) );
		}
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'tcn_delete_placement_' . $id );

		global $wpdb;
		$packages_table = TCN_DB::table( 'packages' );
		$has_history     = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$packages_table} WHERE placement_id = %d", $id ) ); // phpcs:ignore
		if ( $has_history ) {
			TCN_Admin::redirect_with_notice( 'tcn-ads', __( 'This placement has order history and cannot be deleted — deactivate it instead.', 'three-county-news-ads' ), true );
		}

		$wpdb->delete( TCN_DB::table( 'placements' ), array( 'id' => $id ) ); // phpcs:ignore
		$wpdb->delete( TCN_DB::table( 'placement_pricing' ), array( 'placement_id' => $id ) ); // phpcs:ignore

		do_action( 'tcn_placement_saved', $id );
		TCN_Audit_Log::record( get_current_user_id(), 'placement_deleted', 'placement', $id );
		TCN_Admin::redirect_with_notice( 'tcn-ads', __( 'Placement deleted.', 'three-county-news-ads' ) );
	}
}
