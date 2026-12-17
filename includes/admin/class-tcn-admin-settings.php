<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TCN_Admin_Settings {

	public function __construct() {
		add_action( 'admin_post_tcn_save_settings', array( $this, 'handle_save' ) );
	}

	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'three-county-news-ads' ) );
		}

		$settings = wp_parse_args(
			get_option( 'tcn_settings', array() ),
			array(
				'notify_activation'      => 1,
				'notify_expiry_reminder' => 1,
				'notify_admin_low_stock' => 1,
				'admin_email'            => get_option( 'admin_email' ),
				'click_retention_days'   => 365,
			)
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Ad Platform Settings', 'three-county-news-ads' ); ?></h1>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<?php wp_nonce_field( 'tcn_save_settings' ); ?>
				<input type="hidden" name="action" value="tcn_save_settings">
				<table class="form-table" role="presentation">
					<tr>
						<th><?php esc_html_e( 'Email notifications', 'three-county-news-ads' ); ?></th>
						<td>
							<label><input type="checkbox" name="notify_activation" value="1" <?php checked( ! empty( $settings['notify_activation'] ) ); ?>> <?php esc_html_e( 'Advertiser: package activated after payment', 'three-county-news-ads' ); ?></label><br>
							<label><input type="checkbox" name="notify_expiry_reminder" value="1" <?php checked( ! empty( $settings['notify_expiry_reminder'] ) ); ?>> <?php esc_html_e( 'Advertiser: expiry reminders (7 and 2 days before)', 'three-county-news-ads' ); ?></label><br>
							<label><input type="checkbox" name="notify_admin_low_stock" value="1" <?php checked( ! empty( $settings['notify_admin_low_stock'] ) ); ?>> <?php esc_html_e( 'Admin: low inventory alert', 'three-county-news-ads' ); ?></label>
						</td>
					</tr>
					<tr>
						<th><label for="tcn_admin_email"><?php esc_html_e( 'Admin notification email', 'three-county-news-ads' ); ?></label></th>
						<td><input type="email" id="tcn_admin_email" name="admin_email" class="regular-text" value="<?php echo esc_attr( $settings['admin_email'] ); ?>"></td>
					</tr>
					<tr>
						<th><label for="tcn_retention"><?php esc_html_e( 'Click data retention (days)', 'three-county-news-ads' ); ?></label></th>
						<td><input type="number" id="tcn_retention" name="click_retention_days" min="30" value="<?php echo esc_attr( $settings['click_retention_days'] ); ?>" style="width:120px;"> <p class="description"><?php esc_html_e( 'Raw click rows older than this are pruned weekly.', 'three-county-news-ads' ); ?></p></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save Settings', 'three-county-news-ads' ) ); ?>
			</form>

			<?php $this->render_shortcode_guide(); ?>

			<h2><?php esc_html_e( 'Recent activity', 'three-county-news-ads' ); ?></h2>
			<table class="wp-list-table widefat fixed striped">
				<thead><tr><th><?php esc_html_e( 'When', 'three-county-news-ads' ); ?></th><th><?php esc_html_e( 'Who', 'three-county-news-ads' ); ?></th><th><?php esc_html_e( 'Action', 'three-county-news-ads' ); ?></th><th><?php esc_html_e( 'Object', 'three-county-news-ads' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( TCN_Audit_Log::get_recent( 25 ) as $entry ) : ?>
					<?php $user = get_userdata( $entry->user_id ); ?>
					<tr>
						<td><?php echo esc_html( gmdate( 'M j, Y g:ia', strtotime( $entry->created_at ) ) ); ?></td>
						<td><?php echo $user ? esc_html( $user->display_name ) : esc_html__( 'system', 'three-county-news-ads' ); ?></td>
						<td><?php echo esc_html( str_replace( '_', ' ', $entry->action ) ); ?></td>
						<td><?php echo esc_html( $entry->object_type . ' #' . $entry->object_id ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * A self-contained tutorial for a non-developer site owner: what each
	 * shortcode does, where to paste it, and — for the ad-slot shortcode —
	 * the exact ready-to-copy code for every placement that already exists,
	 * so nobody has to guess a slug.
	 */
	private function render_shortcode_guide() {
		$pricing    = TCN_Plugin::instance()->get( 'pricing' );
		$placements = $pricing ? $pricing->get_placements( false ) : array();
		?>
		<h2><?php esc_html_e( 'Shortcodes — how to put this on your site', 'three-county-news-ads' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Every screen advertisers use lives on whatever pages you choose, via these four shortcodes. Paste one into the block/classic editor, or a text/HTML widget in most page builders.', 'three-county-news-ads' ); ?></p>

		<ol style="max-width:760px;line-height:1.9;">
			<li>
				<?php
				printf(
					/* translators: %s: link to the Placements screen */
					wp_kses_post( __( 'Create at least one placement on the %s screen, and set its price on Durations &amp; Pricing — nothing is purchasable until that exists.', 'three-county-news-ads' ) ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=tcn-ads' ) ) . '">' . esc_html__( 'Placements', 'three-county-news-ads' ) . '</a>'
				);
				?>
			</li>
			<li><?php esc_html_e( 'Make a page (e.g. "Advertise With Us") and paste the Package Builder shortcode into it — this is where advertisers pick a placement and pay.', 'three-county-news-ads' ); ?></li>
			<li><?php esc_html_e( 'Make a second page (e.g. "Advertiser Dashboard") and paste the Advertiser Dashboard shortcode into it — it includes its own login and account-creation form, so advertisers never need a wp-admin account.', 'three-county-news-ads' ); ?></li>
			<li><?php esc_html_e( 'Show the ads themselves using the Ad Slot shortcode below (or the "TCN Ad Placement" widget under Appearance → Widgets, or the automatic "Where it appears" option on a placement — no shortcode needed either way).', 'three-county-news-ads' ); ?></li>
		</ol>

		<table class="wp-list-table widefat fixed striped" style="max-width:900px;">
			<thead>
				<tr>
					<th style="width:26%;"><?php esc_html_e( 'Shortcode', 'three-county-news-ads' ); ?></th>
					<th><?php esc_html_e( 'What it does', 'three-county-news-ads' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<tr>
					<td><?php $this->shortcode_copy_field( '[tcn_package_builder]' ); ?></td>
					<td><?php esc_html_e( 'The purchase flow: placement cards, live price as quantity/duration change, then off to WooCommerce checkout.', 'three-county-news-ads' ); ?></td>
				</tr>
				<tr>
					<td><?php $this->shortcode_copy_field( '[tcn_advertiser_dashboard]' ); ?></td>
					<td><?php esc_html_e( 'Everything an advertiser needs after buying: overview, packages, ad creation/editing, click analytics, orders, account — plus login/registration built in.', 'three-county-news-ads' ); ?></td>
				</tr>
				<tr>
					<td><?php $this->shortcode_copy_field( '[tcn_login]' ); ?></td>
					<td><?php esc_html_e( 'A standalone login/create-account page. Optional — the dashboard shortcode already shows this automatically to logged-out visitors, so only add this if you want a separate login link (e.g. in your menu).', 'three-county-news-ads' ); ?></td>
				</tr>
				<tr>
					<td><?php $this->shortcode_copy_field( '[tcn_ad_slot placement="slug"]' ); ?></td>
					<td><?php esc_html_e( 'Displays whichever ad currently owns that placement. Use the ready-made versions below for placements you\'ve already created.', 'three-county-news-ads' ); ?></td>
				</tr>
			</tbody>
		</table>

		<?php if ( ! empty( $placements ) ) : ?>
			<h3><?php esc_html_e( 'Your placements — ready to paste', 'three-county-news-ads' ); ?></h3>
			<table class="wp-list-table widefat fixed striped" style="max-width:900px;">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Placement', 'three-county-news-ads' ); ?></th>
						<th style="width:40%;"><?php esc_html_e( 'Shortcode', 'three-county-news-ads' ); ?></th>
						<th><?php esc_html_e( 'Status', 'three-county-news-ads' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $placements as $p ) : ?>
						<tr>
							<td><?php echo esc_html( $p->name ); ?></td>
							<td><?php $this->shortcode_copy_field( '[tcn_ad_slot placement="' . $p->slug . '"]' ); ?></td>
							<td>
								<?php if ( 'active' !== $p->status ) : ?>
									<span style="color:#a00;"><?php esc_html_e( 'Inactive', 'three-county-news-ads' ); ?></span>
								<?php elseif ( 'none' !== $p->auto_hook ) : ?>
									<span><?php esc_html_e( 'Already automatic — this shortcode is optional', 'three-county-news-ads' ); ?></span>
								<?php else : ?>
									<span style="color:#1e8a5f;"><?php esc_html_e( 'Manual placement — paste the shortcode', 'three-county-news-ads' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php else : ?>
			<p class="description"><?php esc_html_e( 'Once you create a placement, its ready-to-paste ad-slot shortcode will show up here automatically.', 'three-county-news-ads' ); ?></p>
		<?php endif; ?>

		<script>
		document.addEventListener('click', function (e) {
			var btn = e.target.closest('.tcn-copy-btn');
			if (!btn) return;
			var field = btn.previousElementSibling;
			field.select();
			field.setSelectionRange(0, 99999);
			var done = function () {
				var original = btn.textContent;
				btn.textContent = '<?php echo esc_js( __( 'Copied!', 'three-county-news-ads' ) ); ?>';
				setTimeout(function () { btn.textContent = original; }, 1500);
			};
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(field.value).then(done).catch(function () { document.execCommand('copy'); done(); });
			} else {
				document.execCommand('copy');
				done();
			}
		});
		</script>
		<?php
	}

	private function shortcode_copy_field( $shortcode ) {
		?>
		<span style="display:flex;gap:6px;align-items:center;">
			<input type="text" readonly value="<?php echo esc_attr( $shortcode ); ?>" onclick="this.select();" style="font-family:monospace;flex:1;" class="regular-text">
			<button type="button" class="button button-small tcn-copy-btn"><?php esc_html_e( 'Copy', 'three-county-news-ads' ); ?></button>
		</span>
		<?php
	}

	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden.', 'three-county-news-ads' ) );
		}
		check_admin_referer( 'tcn_save_settings' );

		update_option(
			'tcn_settings',
			array(
				'notify_activation'      => ! empty( $_POST['notify_activation'] ) ? 1 : 0,
				'notify_expiry_reminder' => ! empty( $_POST['notify_expiry_reminder'] ) ? 1 : 0,
				'notify_admin_low_stock' => ! empty( $_POST['notify_admin_low_stock'] ) ? 1 : 0,
				'admin_email'            => isset( $_POST['admin_email'] ) ? sanitize_email( wp_unslash( $_POST['admin_email'] ) ) : get_option( 'admin_email' ),
				'click_retention_days'   => isset( $_POST['click_retention_days'] ) ? max( 30, absint( $_POST['click_retention_days'] ) ) : 365,
			)
		);

		TCN_Admin::redirect_with_notice( 'tcn-ads-settings', __( 'Settings saved.', 'three-county-news-ads' ) );
	}
}
