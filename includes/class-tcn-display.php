<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders ads on the actual site — the piece that turns a purchased,
 * approved package into something a visitor sees. Three ways in:
 *
 *   1. [tcn_ad_slot placement="slug"] shortcode, for page builders/content.
 *   2. The "TCN Ad Placement" widget, for any theme's widget areas (sidebar,
 *      footer widget rows, etc.) with zero code.
 *   3. Automatic injection at wp_body_open / wp_footer for placements an
 *      admin has flagged with an auto-display location — covers "before
 *      header" / "before footer" without touching any theme file.
 *
 * Deliberately NOT glassmorphism here — that system is for the advertiser
 * management UI. A banner ad in the middle of an article should look like
 * a plain ad, not a frosted-glass panel.
 */
class TCN_Display {

	const CACHE_GROUP = 'tcn_display';
	const CACHE_TTL   = 2 * MINUTE_IN_SECONDS;

	private $pricing;
	private $assets_registered = false;
	private $assets_enqueued   = false;

	public function __construct( TCN_Pricing $pricing ) {
		$this->pricing = $pricing;

		add_shortcode( 'tcn_ad_slot', array( $this, 'shortcode' ) );
		add_action( 'wp_body_open', array( $this, 'auto_render_body_open' ) );
		add_action( 'wp_footer', array( $this, 'auto_render_footer' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'widgets_init', array( $this, 'register_widget' ) );

		// Anything that changes which ad is eligible for a placement should
		// invalidate that placement's short-lived selection cache immediately
		// rather than waiting out the TTL.
		add_action( 'tcn_placement_saved', array( $this, 'flush_placement_cache' ) );
		add_action( 'tcn_placements_changed', array( $this, 'flush_placement_cache' ) );
	}

	public function register_widget() {
		register_widget( 'TCN_Ad_Widget' );
	}

	public function register_assets() {
		if ( $this->assets_registered ) {
			return;
		}
		wp_register_style( 'tcn-ad-slot', TCN_PLUGIN_URL . 'public/css/tcn-ad-slot.css', array(), TCN_VERSION );
		$this->assets_registered = true;
	}

	private function enqueue_assets() {
		$this->register_assets();
		if ( $this->assets_enqueued ) {
			return;
		}
		wp_enqueue_style( 'tcn-ad-slot' );
		$this->assets_enqueued = true;
	}

	public function flush_placement_cache( $placement_id ) {
		wp_cache_delete( 'eligible_' . (int) $placement_id, self::CACHE_GROUP );
	}

	public function shortcode( $atts ) {
		$atts = shortcode_atts( array( 'placement' => '' ), $atts, 'tcn_ad_slot' );
		return $this->render_slug( $atts['placement'] );
	}

	public function auto_render_body_open() {
		echo $this->render_auto( 'wp_body_open' ); // phpcs:ignore WordPress.Security.EscapeOutput -- render_slug() escapes every dynamic value itself
	}

	public function auto_render_footer() {
		echo $this->render_auto( 'wp_footer' ); // phpcs:ignore WordPress.Security.EscapeOutput
	}

	private function render_auto( $hook ) {
		global $wpdb;
		$table      = TCN_DB::table( 'placements' );
		$placements = $wpdb->get_results(
			$wpdb->prepare( "SELECT slug FROM {$table} WHERE auto_hook = %s AND status = 'active'", $hook ) // phpcs:ignore
		);

		$out = '';
		foreach ( $placements as $p ) {
			$out .= $this->render_slug( $p->slug, 'wp_body_open' === $hook );
		}
		return $out;
	}

	/**
	 * Renders one ad slot for a placement slug, or an empty string if the
	 * placement doesn't exist, is inactive, or has no eligible ad right now.
	 * Safe to call from a shortcode, a widget, or a theme template directly.
	 */
	public function render_slug( $slug, $eager = false ) {
		$slug = sanitize_title( $slug );
		if ( '' === $slug ) {
			return '';
		}

		$placement = $this->pricing->get_placement_by_slug( $slug );
		if ( ! $placement || 'active' !== $placement->status ) {
			return '';
		}

		$ad_id = $this->pick_ad_id( $placement->id );
		if ( ! $ad_id ) {
			return '';
		}

		$image_id  = (int) get_post_meta( $ad_id, '_tcn_image_id', true );
		$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'full' ) : '';
		if ( ! $image_url ) {
			return '';
		}

		$alt   = get_post_meta( $ad_id, '_tcn_alt_text', true );
		$token = TCN_Clicks::ensure_click_token( $ad_id );

		$this->enqueue_assets();

		ob_start();
		?>
		<div class="tcn-ad-slot" data-tcn-placement="<?php echo esc_attr( $placement->slug ); ?>">
			<span class="tcn-ad-slot-label"><?php esc_html_e( 'Advertisement', 'three-county-news-ads' ); ?></span>
			<a class="tcn-ad-slot-link" href="<?php echo esc_url( TCN_Clicks::click_url( $token ) ); ?>" target="_blank" rel="sponsored noopener noreferrer">
				<img
					class="tcn-ad-slot-image"
					src="<?php echo esc_url( $image_url ); ?>"
					width="<?php echo esc_attr( $placement->width_px ); ?>"
					height="<?php echo esc_attr( $placement->height_px ); ?>"
					alt="<?php echo esc_attr( $alt ); ?>"
					loading="<?php echo $eager ? 'eager' : 'lazy'; ?>"
					decoding="async"
				>
			</a>
		</div>
		<?php
		return ob_get_clean();
	}

	private function pick_ad_id( $placement_id ) {
		$ids = $this->eligible_ad_ids( $placement_id );
		if ( empty( $ids ) ) {
			return 0;
		}
		return (int) $ids[ array_rand( $ids ) ];
	}

	/**
	 * Ad IDs currently eligible to show for a placement: an active, unexpired
	 * package pointing at a published ad. Cached briefly — on a site without
	 * a persistent object cache this is a no-op (recomputed every request
	 * anyway); on one with Redis/Memcached it keeps this off the hot path.
	 */
	private function eligible_ad_ids( $placement_id ) {
		$key = 'eligible_' . (int) $placement_id;
		$ids = wp_cache_get( $key, self::CACHE_GROUP );
		if ( false !== $ids ) {
			return $ids;
		}

		global $wpdb;
		$packages = TCN_DB::table( 'packages' );
		$now      = current_time( 'mysql' );

		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ad_id FROM {$packages} p INNER JOIN {$wpdb->posts} wp ON wp.ID = p.ad_id
				 WHERE p.placement_id = %d AND p.status = 'active' AND p.start_date <= %s AND p.end_date >= %s
				 AND wp.post_status = 'publish'",
				$placement_id,
				$now,
				$now
			)
		); // phpcs:ignore

		$ids = array_map( 'intval', $ids );
		wp_cache_set( $key, $ids, self::CACHE_GROUP, self::CACHE_TTL );
		return $ids;
	}
}
