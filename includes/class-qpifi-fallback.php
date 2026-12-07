<?php
/**
 * Fallback image: when no rule and no content image fits, draw a simple title card for the post.
 *
 * @package Thumbrule
 */

defined( 'ABSPATH' ) || exit;

/**
 * Makes a 1200 x 630 PNG with the post title and site name and adds it to the media library.
 */
final class QP_IFI_Fallback {

	/** Image width. */
	const WIDTH = 1200;

	/** Image height. */
	const HEIGHT = 630;

	/**
	 * Whether this server can draw the image.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagettftext' ) && function_exists( 'imagepng' ) && file_exists( self::font() );
	}

	/**
	 * Font file (Inter, SIL Open Font License, see assets/fonts/OFL.txt).
	 *
	 * @return string
	 */
	private static function font() {
		return QPIFI_DIR . 'assets/fonts/inter-variable.ttf';
	}

	/**
	 * Colour as an RGB array.
	 *
	 * @param string $hex Hex colour.
	 * @return int[]
	 */
	private static function rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-f]{6}$/i', $hex ) ) {
			$hex = '364058';
		}
		return array( hexdec( substr( $hex, 0, 2 ) ), hexdec( substr( $hex, 2, 2 ) ), hexdec( substr( $hex, 4, 2 ) ) );
	}

	/**
	 * Break a title into lines that fit the width at a font size.
	 *
	 * @param string $text  Title.
	 * @param int    $size  Font size in points.
	 * @param int    $width Width in pixels.
	 * @return string[]
	 */
	private static function wrap( $text, $size, $width ) {
		$words = preg_split( '/\s+/u', trim( $text ) );
		$lines = array();
		$line  = '';
		foreach ( (array) $words as $word ) {
			$try = '' === $line ? $word : $line . ' ' . $word;
			$box = imagettfbbox( $size, 0, self::font(), $try );
			if ( $box && abs( $box[2] - $box[0] ) > $width && '' !== $line ) {
				$lines[] = $line;
				$line    = $word;
			} else {
				$line = $try;
			}
		}
		if ( '' !== $line ) {
			$lines[] = $line;
		}
		return $lines;
	}

	/**
	 * Draw the card as PNG data.
	 *
	 * @param string $title Title.
	 * @param string $site  Site name.
	 * @param string $bg    Background colour.
	 * @param string $fg    Text colour.
	 * @return string PNG bytes, or an empty string.
	 */
	public static function render( $title, $site, $bg, $fg ) {
		if ( ! self::available() ) {
			return '';
		}
		$img = imagecreatetruecolor( self::WIDTH, self::HEIGHT );
		if ( ! $img ) {
			return '';
		}
		list( $br, $bgc, $bb ) = self::rgb( $bg );
		list( $fr, $fgc, $fb ) = self::rgb( $fg );
		$back  = imagecolorallocate( $img, $br, $bgc, $bb );
		$text  = imagecolorallocate( $img, $fr, $fgc, $fb );
		$soft  = imagecolorallocatealpha( $img, $fr, $fgc, $fb, 70 );
		$faint = imagecolorallocatealpha( $img, $fr, $fgc, $fb, 50 );
		imagefilledrectangle( $img, 0, 0, self::WIDTH, self::HEIGHT, $back );

		$pad   = 90;
		$width = self::WIDTH - 2 * $pad;
		$title = html_entity_decode( wp_strip_all_tags( $title ), ENT_QUOTES, 'UTF-8' );
		if ( '' === trim( $title ) ) {
			$title = $site;
		}

		// Largest size that fits in four lines.
		$size  = 58;
		$lines = self::wrap( $title, $size, $width );
		while ( count( $lines ) > 4 && $size > 30 ) {
			$size -= 4;
			$lines = self::wrap( $title, $size, $width );
		}
		if ( count( $lines ) > 4 ) {
			$lines    = array_slice( $lines, 0, 4 );
			$lines[3] = rtrim( $lines[3], " .,;:" ) . '...';
		}

		$line_h = (int) round( $size * 1.45 );
		$block  = $line_h * count( $lines );
		$y      = (int) round( ( self::HEIGHT - $block ) / 2 ) + $size;

		// Small accent bar above the title.
		imagefilledrectangle( $img, $pad, $y - $size - 46, $pad + 64, $y - $size - 40, $soft );

		foreach ( $lines as $line ) {
			// Drawn twice, one pixel apart, for a heavier weight from the variable font.
			imagettftext( $img, $size, 0, $pad, $y, $text, self::font(), $line );
			imagettftext( $img, $size, 0, $pad + 1, $y, $text, self::font(), $line );
			$y += $line_h;
		}

		if ( '' !== $site ) {
			imagettftext( $img, 22, 0, $pad, self::HEIGHT - 70, $faint, self::font(), $site );
		}

		ob_start();
		imagepng( $img, null, 6 );
		$png = (string) ob_get_clean();
		imagedestroy( $img );
		return $png;
	}

	/**
	 * Make the image for a post, add it to the media library and return its ID.
	 *
	 * @param WP_Post $post    Post.
	 * @param array   $presets Presets.
	 * @return int Attachment ID or 0.
	 */
	public static function create( $post, $presets ) {
		$png = self::render( get_the_title( $post ), get_bloginfo( 'name' ), $presets['fallback_bg'], $presets['fallback_fg'] );
		if ( '' === $png ) {
			return 0;
		}
		$name = sanitize_file_name( ( $post->post_name ? $post->post_name : 'post-' . $post->ID ) . '-thumbrule.png' );
		$file = wp_upload_bits( $name, null, $png, mysql2date( 'Y/m', $post->post_date_gmt && '0000-00-00 00:00:00' !== $post->post_date_gmt ? $post->post_date : current_time( 'mysql' ) ) );
		if ( ! empty( $file['error'] ) || empty( $file['file'] ) ) {
			return 0;
		}
		$id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => get_the_title( $post ),
				'post_status'    => 'inherit',
			),
			$file['file'],
			$post->ID,
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file['file'] ) );
		update_post_meta( $id, QP_IFI_Options::GENERATED_META, (int) $post->ID );
		return (int) $id;
	}
}
