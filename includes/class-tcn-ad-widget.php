<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Drop-in widget so a site owner can place an ad in any theme's widget area
 * (sidebar, footer columns, etc.) without editing a template file.
 */
class TCN_Ad_Widget extends WP_Widget {

	public function __construct() {
		parent::__construct(
			'tcn_ad_widget',
			__( 'TCN Ad Placement', 'three-county-news-ads' ),
			array( 'description' => __( 'Displays the current ad for a chosen placement.', 'three-county-news-ads' ) )
		);
	}

	public function widget( $args, $instance ) {
		$slug = ! empty( $instance['placement'] ) ? $instance['placement'] : '';
		if ( '' === $slug ) {
			return;
		}

		$display = TCN_Plugin::instance()->get( 'display' );
		$html    = $display ? $display->render_slug( $slug ) : '';
		if ( '' === $html ) {
			return;
		}

		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput -- core widget wrapper, not user input
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- already escaped field-by-field in TCN_Display::render_slug()
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	public function form( $instance ) {
		$pricing    = TCN_Plugin::instance()->get( 'pricing' );
		$placements = $pricing ? $pricing->get_placements( true ) : array();
		$current    = ! empty( $instance['placement'] ) ? $instance['placement'] : '';
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'placement' ) ); ?>"><?php esc_html_e( 'Placement', 'three-county-news-ads' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'placement' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'placement' ) ); ?>">
				<option value=""><?php esc_html_e( '— Select a placement —', 'three-county-news-ads' ); ?></option>
				<?php foreach ( $placements as $p ) : ?>
					<option value="<?php echo esc_attr( $p->slug ); ?>" <?php selected( $current, $p->slug ); ?>><?php echo esc_html( $p->name ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
	}

	public function update( $new_instance, $old_instance ) {
		return array( 'placement' => isset( $new_instance['placement'] ) ? sanitize_title( $new_instance['placement'] ) : '' );
	}
}
