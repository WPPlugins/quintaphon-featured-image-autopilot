<?php
/**
 * Shared UI pieces: icons, brand mark, the app shell and small markup helpers.
 *
 * @package Thumbrule
 */

defined( 'ABSPATH' ) || exit;

/**
 * Markup helpers. Every method returns or prints escaped markup.
 */
final class QP_IFI_UI {

	/** Brand mark: square frame (6 to 26, 3 thick) with a bolt from upper right to lower left. Even-odd fill. */
	const MARK = 'M6 6h20v20H6zM9 9v14h14V9zM19.5 10.5 12 17.6h4.1L13.4 22l7.6-7.4h-4.2z';

	/**
	 * Outline icons on a 24 unit grid, drawn with a 2 unit stroke.
	 *
	 * @var string[]
	 */
	private static $icons = array(
		'grid'          => 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z',
		'wand'          => 'M4 20 15 9M13 7l4 4M17 3v3M15.5 4.5h3M20 9v3M18.5 10.5h3M8 4v2M7 5h2',
		'bolt'          => 'M13 3 5 14h6l-1 7 8-11h-6z',
		'settings'      => 'M4 7h9M17 7h3M4 12h3M11 12h9M4 17h11M19 17h1M13 5v4M7 10v4M15 15v4',
		'check'         => 'M5 12.5l4.5 4.5L19 7.5',
		'plus'          => 'M12 5v14M5 12h14',
		'minus'         => 'M5 12h14',
		'trash'         => 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5',
		'pencil'        => 'M4 20h4L19 9l-4-4L4 16zM13 7l4 4',
		'refresh'       => 'M19 11a7 7 0 0 0-12.6-3.6M5 4v4h4M5 13a7 7 0 0 0 12.6 3.6M19 20v-4h-4',
		'alert'         => 'M12 4 3 20h18zM12 10v4M12 17v1',
		'info'          => 'M12 3a9 9 0 1 0 0 18a9 9 0 1 0 0-18zM12 11v6M12 7v1',
		'shield'        => 'M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6zM9 12l2 2 4-4',
		'image'         => 'M4 5h16v14H4zM4 16l5-5 4 4 2-2 5 5M15 8.5h1',
		'images'        => 'M8 4h12v12H8zM4 8v12h12M8 13l4-4 3 3 1-1 4 4',
		'upload'        => 'M12 15V4M7 9l5-5 5 5M4 15v5h16v-5',
		'filter'        => 'M4 5h16l-6 7v6l-4 2v-8z',
		'clipboard'     => 'M7 5H5v16h14V5h-2M9 3h6v4H9zM9 12h6M9 16h4',
		'gallery'       => 'M3 3h18v18H3zM3 15l5-5 5 5 3-3 5 5',
		'external'      => 'M14 4h6v6M20 4l-9 9M18 14v6H4V6h6',
		'arrow-left'    => 'M20 12H5M11 6l-6 6 6 6',
		'arrow-right'   => 'M4 12h15M13 6l6 6-6 6',
		'chevron-left'  => 'M15 6l-6 6 6 6',
		'chevron-right' => 'M9 6l6 6-6 6',
		'chevrons-left' => 'M12 6l-6 6 6 6M18 6l-6 6 6 6',
		'chevrons-right' => 'M6 6l6 6-6 6M12 6l6 6-6 6',
		'coffee'        => 'M4 9h12v5a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5zM16 11h1.5a2.5 2.5 0 0 1 0 5H16M8 3v3M12 3v3',
		'swap'          => 'M5 8h14M15 4l4 4-4 4M19 16H5M9 12l-4 4 4 4',
		'close'         => 'M6 6l12 12M18 6L6 18',
	);

	/**
	 * One icon as inline SVG.
	 *
	 * @param string $name Icon name.
	 * @param int    $size Pixel size.
	 * @return string
	 */
	public static function icon( $name, $size = 16 ) {
		if ( ! isset( self::$icons[ $name ] ) ) {
			return '';
		}
		return sprintf(
			'<svg class="qpifi-icon qpifi-icon-%1$s" viewBox="0 0 24 24" width="%2$d" height="%2$d" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="square" stroke-linejoin="miter" aria-hidden="true" focusable="false"><path d="%3$s"/></svg>',
			esc_attr( $name ),
			(int) $size,
			esc_attr( self::$icons[ $name ] )
		);
	}

	/**
	 * The brand mark on its slate tile.
	 *
	 * @param int $size Pixel size.
	 * @return string
	 */
	public static function logo( $size = 34 ) {
		return sprintf(
			'<svg class="qpifi-logo" viewBox="0 0 32 32" width="%1$d" height="%1$d" aria-hidden="true" focusable="false"><rect width="32" height="32" rx="7" fill="#364058"/><path fill="#21B68E" fill-rule="evenodd" d="%2$s"/></svg>',
			(int) $size,
			esc_attr( self::MARK )
		);
	}

	/**
	 * Monochrome mark for the admin menu, as a data URI so WordPress can tint it.
	 *
	 * @return string
	 */
	public static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="4 4 24 24"><path fill="black" fill-rule="evenodd" d="' . self::MARK . '"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- data URI for the menu icon.
	}

	/**
	 * Tags and attributes allowed in plugin markup passed through wp_kses().
	 *
	 * @return array
	 */
	public static function kses() {
		static $allowed = null;
		if ( null !== $allowed ) {
			return $allowed;
		}
		$allowed = wp_kses_allowed_html( 'post' );

		$svg = array(
			'class'           => true,
			'viewbox'         => true,
			'width'           => true,
			'height'          => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'aria-hidden'     => true,
			'focusable'       => true,
			'xmlns'           => true,
		);

		$allowed['svg']  = $svg;
		$allowed['path'] = array(
			'd'         => true,
			'fill'      => true,
			'fill-rule' => true,
		);
		$allowed['rect'] = array(
			'width'  => true,
			'height' => true,
			'rx'     => true,
			'fill'   => true,
		);

		$common = array(
			'class'            => true,
			'id'               => true,
			'type'             => true,
			'name'             => true,
			'value'            => true,
			'title'            => true,
			'disabled'         => true,
			'hidden'           => true,
			'aria-label'       => true,
			'aria-hidden'      => true,
			'aria-current'     => true,
			'aria-controls'    => true,
			'aria-expanded'    => true,
			'aria-describedby' => true,
			'aria-live'        => true,
			'role'             => true,
			'tabindex'         => true,
			'data-*'           => true,
			'style'            => true,
			'form'             => true,
		);

		$allowed['button']   = $common;
		$allowed['form']     = array_merge(
			$common,
			array(
				'method'  => true,
				'action'  => true,
				'enctype' => true,
			)
		);
		$allowed['input']    = array_merge(
			$common,
			array(
				'checked'     => true,
				'placeholder' => true,
				'form'        => true,
				'min'         => true,
				'max'         => true,
				'accept'      => true,
				'maxlength'   => true,
			)
		);
		$allowed['select']   = array_merge( $common, array( 'form' => true ) );
		$allowed['option']   = array(
			'value'    => true,
			'selected' => true,
			'disabled' => true,
			'data-*'   => true,
		);
		$allowed['template'] = array( 'id' => true );
		$allowed['li']       = array_merge( isset( $allowed['li'] ) ? $allowed['li'] : array(), $common );
		$allowed['ol']       = array_merge( isset( $allowed['ol'] ) ? $allowed['ol'] : array(), $common );
		$allowed['nav']      = array_merge( isset( $allowed['nav'] ) ? $allowed['nav'] : array(), $common );
		$allowed['label']    = array_merge( $common, array( 'for' => true ) );
		$allowed['img']      = array_merge(
			isset( $allowed['img'] ) ? $allowed['img'] : array(),
			array(
				'srcset'   => true,
				'sizes'    => true,
				'loading'  => true,
				'decoding' => true,
				'class'    => true,
				'alt'      => true,
				'src'      => true,
				'width'    => true,
				'height'   => true,
			)
		);
		$allowed['span']     = array_merge( isset( $allowed['span'] ) ? $allowed['span'] : array(), $common );
		$allowed['div']      = array_merge(
			isset( $allowed['div'] ) ? $allowed['div'] : array(),
			$common,
			array(
				'aria-valuemin' => true,
				'aria-valuemax' => true,
				'aria-valuenow' => true,
			)
		);
		$allowed['a']        = array_merge(
			isset( $allowed['a'] ) ? $allowed['a'] : array(),
			$common,
			array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			)
		);
		$allowed['progress'] = array_merge(
			$common,
			array( 'max' => true )
		);
		return $allowed;
	}

	/**
	 * Print markup built by these helpers.
	 *
	 * @param string $html Markup.
	 */
	public static function out( $html ) {
		echo wp_kses( $html, self::kses() );
	}

	/**
	 * Button or link markup.
	 *
	 * @param string $label   Visible label.
	 * @param array  $args    href, icon, icon_after, class (primary, ghost, danger, danger-solid, sm), type, attrs.
	 * @return string
	 */
	public static function button( $label, $args = array() ) {
		$args    = wp_parse_args(
			$args,
			array(
				'href'       => '',
				'icon'       => '',
				'icon_after' => '',
				'class'      => '',
				'type'       => 'button',
				'attrs'      => array(),
			)
		);
		$classes = array( 'qpifi-btn' );
		foreach ( array_filter( explode( ' ', $args['class'] ) ) as $mod ) {
			$classes[] = 'qpifi-btn-' . sanitize_html_class( $mod );
		}
		$attrs = '';
		foreach ( $args['attrs'] as $key => $value ) {
			$attrs .= ' ' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
		}
		$inner = ( $args['icon'] ? self::icon( $args['icon'] ) : '' ) . '<span>' . esc_html( $label ) . '</span>' . ( $args['icon_after'] ? self::icon( $args['icon_after'] ) : '' );
		if ( $args['href'] ) {
			return '<a class="' . esc_attr( implode( ' ', $classes ) ) . '" href="' . esc_url( $args['href'] ) . '"' . $attrs . '>' . $inner . '</a>';
		}
		return '<button type="' . esc_attr( $args['type'] ) . '" class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $attrs . '>' . $inner . '</button>';
	}

	/**
	 * Callout box.
	 *
	 * @param string $variant info, tip, ok, warn or error.
	 * @param string $title   Bold title (plain text).
	 * @param string $text    Body, already escaped markup.
	 * @return string
	 */
	public static function callout( $variant, $title, $text = '' ) {
		$icons = array(
			'info'  => 'info',
			'tip'   => 'bolt',
			'ok'    => 'check',
			'warn'  => 'alert',
			'error' => 'alert',
		);
		$icon  = isset( $icons[ $variant ] ) ? $icons[ $variant ] : 'info';
		$html  = '<div class="qpifi-callout qpifi-callout-' . esc_attr( $variant ) . '" role="' . ( 'error' === $variant || 'warn' === $variant ? 'alert' : 'status' ) . '">' . self::icon( $icon, 18 ) . '<div>';
		if ( '' !== $title ) {
			$html .= '<strong>' . esc_html( $title ) . '</strong>';
		}
		if ( '' !== $text ) {
			$html .= '<p>' . $text . '</p>';
		}
		return $html . '</div></div>';
	}

	/**
	 * Opening markup of a card.
	 *
	 * @param string $title Title.
	 * @param string $desc  Description.
	 * @param string $class Extra class (for example qpifi-card-danger).
	 * @return string
	 */
	public static function card_open( $title, $desc = '', $class = '' ) {
		$html = '<section class="qpifi-card ' . esc_attr( $class ) . '"><header class="qpifi-card-head"><h2>' . esc_html( $title ) . '</h2>';
		if ( '' !== $desc ) {
			$html .= '<p>' . esc_html( $desc ) . '</p>';
		}
		return $html . '</header>';
	}

	/**
	 * A switch control.
	 *
	 * @param string $name    Field name.
	 * @param bool   $checked State.
	 * @param string $label   Screen reader label.
	 * @param array  $attrs   Extra attributes.
	 * @return string
	 */
	public static function toggle( $name, $checked, $label, $attrs = array() ) {
		$value = isset( $attrs['value'] ) ? (string) $attrs['value'] : '1';
		unset( $attrs['value'] );
		$extra = '';
		foreach ( $attrs as $key => $attr ) {
			$extra .= ' ' . esc_attr( $key ) . '="' . esc_attr( $attr ) . '"';
		}
		return '<label class="qpifi-switch"><input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false ) . ' aria-label="' . esc_attr( $label ) . '"' . $extra . '><span class="qpifi-slider" aria-hidden="true"></span></label>';
	}

	/**
	 * A chip checkbox.
	 *
	 * @param string $name    Field name.
	 * @param string $value   Value.
	 * @param bool   $checked State.
	 * @param string $label   Label.
	 * @return string
	 */
	public static function chip( $name, $value, $checked, $label ) {
		return '<label class="qpifi-chip"><input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false ) . '><span>' . esc_html( $label ) . '</span></label>';
	}

	/**
	 * A 64 px square thumbnail, or a grey badge when there is no usable image.
	 *
	 * @param int    $id      Attachment ID.
	 * @param string $missing Badge text.
	 * @return string
	 */
	public static function thumb( $id, $missing = '' ) {
		$id  = (int) $id;
		$img = $id ? wp_get_attachment_image(
			$id,
			'thumbnail',
			false,
			array(
				'class'    => 'qpifi-thumb-img',
				'loading'  => 'lazy',
				'decoding' => 'async',
				'alt'      => '',
			)
		) : '';
		if ( ! $img ) {
			return '<span class="qpifi-badge qpifi-badge-muted">' . esc_html( '' !== $missing ? $missing : __( 'No image set', 'quintaphon-featured-image-autopilot' ) ) . '</span>';
		}
		return '<span class="qpifi-thumb" title="' . esc_attr( get_the_title( $id ) ) . '">' . $img . '</span>';
	}
}
