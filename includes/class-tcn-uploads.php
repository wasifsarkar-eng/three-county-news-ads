<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates and stores ad creative uploads. Deliberately conservative: only
 * raster image formats are ever accepted, regardless of placement config —
 * SVG, HTML, and anything script-bearing is rejected before it touches the
 * filesystem, not filtered afterward.
 */
class TCN_Uploads {

	/** @var string[] the only formats this plugin will ever accept, full stop */
	const HARD_ALLOWED_EXT = array( 'jpg', 'jpeg', 'png', 'gif' );

	const HARD_ALLOWED_MIME = array(
		'jpg|jpeg' => 'image/jpeg',
		'png'      => 'image/png',
		'gif'      => 'image/gif',
	);

	/**
	 * A pixel-exact match is unrealistic for real designer exports (a
	 * placement asking for 728×90 shouldn't bounce a 728×91 file). This
	 * tolerance is applied independently to width and height, so it still
	 * catches genuinely wrong-sized submissions.
	 */
	const DIMENSION_TOLERANCE_PERCENT = 10;

	/**
	 * @param array   $file      a single $_FILES-style entry.
	 * @param object  $placement row from tcn_placements.
	 * @return int|WP_Error attachment ID on success.
	 */
	public function handle_ad_upload( $file, $placement ) {
		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'tcn_no_file', __( 'No file was uploaded.', 'three-county-news-ads' ) );
		}

		$allowed_ext = array_intersect(
			self::HARD_ALLOWED_EXT,
			array_map( 'trim', explode( ',', strtolower( (string) $placement->allowed_formats ) ) )
		);
		if ( empty( $allowed_ext ) ) {
			$allowed_ext = self::HARD_ALLOWED_EXT;
		}

		$max_bytes = max( 1, (int) $placement->max_file_size_kb ) * 1024;
		if ( ! empty( $file['size'] ) && $file['size'] > $max_bytes ) {
			return new WP_Error(
				'tcn_file_too_large',
				sprintf(
					/* translators: %d: max size in KB */
					__( 'That image exceeds the %dKB limit for this placement.', 'three-county-news-ads' ),
					$placement->max_file_size_kb
				)
			);
		}

		// Real MIME sniff — never trust the browser-supplied Content-Type or extension alone.
		$filetype = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], self::HARD_ALLOWED_MIME );
		if ( empty( $filetype['ext'] ) || empty( $filetype['type'] ) || ! in_array( $filetype['ext'], $allowed_ext, true ) ) {
			return new WP_Error( 'tcn_bad_filetype', __( 'Only JPG, PNG, or static GIF images are accepted.', 'three-county-news-ads' ) );
		}

		$image_info = @getimagesize( $file['tmp_name'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $image_info || ! in_array( $image_info['mime'], self::HARD_ALLOWED_MIME, true ) ) {
			return new WP_Error( 'tcn_not_an_image', __( 'That file is not a valid image.', 'three-county-news-ads' ) );
		}

		list( $width, $height ) = $image_info;
		if ( ! $this->dimensions_within_tolerance( $width, (int) $placement->width_px ) || ! $this->dimensions_within_tolerance( $height, (int) $placement->height_px ) ) {
			return new WP_Error(
				'tcn_wrong_dimensions',
				sprintf(
					/* translators: 1: required width, 2: required height, 3: tolerance percent, 4: actual width, 5: actual height */
					__( 'This placement needs roughly %1$d×%2$d (±%3$d%%) — the file you uploaded is %4$d×%5$d.', 'three-county-news-ads' ),
					$placement->width_px,
					$placement->height_px,
					self::DIMENSION_TOLERANCE_PERCENT,
					$width,
					$height
				)
			);
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';

		// Belt-and-suspenders: restrict the upload handler itself to the same
		// hard allowlist for the duration of this single upload call.
		$restrict_mimes = function ( $mimes ) {
			return self::HARD_ALLOWED_MIME;
		};
		add_filter( 'upload_mimes', $restrict_mimes );

		$overrides = array(
			'test_form' => false,
			'mimes'     => self::HARD_ALLOWED_MIME,
		);
		$moved = wp_handle_upload( $file, $overrides );

		remove_filter( 'upload_mimes', $restrict_mimes );

		if ( empty( $moved['file'] ) || ! empty( $moved['error'] ) ) {
			return new WP_Error( 'tcn_upload_failed', ! empty( $moved['error'] ) ? $moved['error'] : __( 'Upload failed.', 'three-county-news-ads' ) );
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $moved['type'],
				'post_title'     => sanitize_file_name( pathinfo( $moved['file'], PATHINFO_FILENAME ) ),
				'post_status'    => 'inherit',
			),
			$moved['file']
		);
		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $moved['file'] ) );

		return $attachment_id;
	}

	private function dimensions_within_tolerance( $actual, $required ) {
		if ( $required <= 0 ) {
			return true;
		}
		$slack = max( 1, (int) round( $required * self::DIMENSION_TOLERANCE_PERCENT / 100 ) );
		return $actual >= ( $required - $slack ) && $actual <= ( $required + $slack );
	}
}
