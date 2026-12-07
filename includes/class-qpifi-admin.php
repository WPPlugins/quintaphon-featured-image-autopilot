<?php
/**
 * Admin menu, plugin page assets, the shared app shell, and the plugin row link.
 *
 * @package Thumbrule
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin wiring shared by the four plugin pages.
 */
final class QP_IFI_Admin {

	/**
	 * Hook suffix of each plugin page, by key.
	 *
	 * @var string[]
	 */
	private static $hooks = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_head', array( __CLASS__, 'preload_fonts' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( QPIFI_FILE ), array( __CLASS__, 'row_links' ) );
	}

	/**
	 * The four pages: key => slug, menu label, icon, description, capability, nav group.
	 *
	 * @return array
	 */
	public static function pages() {
		$access = QP_IFI_Options::access_cap();
		return array(
			'dashboard' => array(
				'slug'  => QPIFI_SLUG,
				'label' => __( 'Dashboard', 'quintaphon-featured-image-autopilot' ),
				'icon'  => 'grid',
				'desc'  => __( 'Featured image coverage across your site, and quick ways to fix what is missing.', 'quintaphon-featured-image-autopilot' ),
				'cap'   => $access,
				'group' => 'manage',
			),
			'bulk'      => array(
				'slug'  => QPIFI_SLUG . '-tools',
				'label' => __( 'Bulk Manager', 'quintaphon-featured-image-autopilot' ),
				'icon'  => 'wand',
				'desc'  => __( 'Set, replace or remove featured images on many posts in one run.', 'quintaphon-featured-image-autopilot' ),
				'cap'   => $access,
				'group' => 'manage',
			),
			'presets'   => array(
				'slug'  => QPIFI_SLUG . '-defaults',
				'label' => __( 'Automated Presets', 'quintaphon-featured-image-autopilot' ),
				'icon'  => 'bolt',
				'desc'  => __( 'Rules that give posts a featured image automatically when they are saved.', 'quintaphon-featured-image-autopilot' ),
				'cap'   => $access,
				'group' => 'manage',
			),
			'helper'    => array(
				'slug'  => QPIFI_SLUG . '-helper',
				'label' => __( 'Rule Helper', 'quintaphon-featured-image-autopilot' ),
				'icon'  => 'clipboard',
				'desc'  => __( 'Find terms without a rule, match logos to terms, test a post and move rules in and out as CSV.', 'quintaphon-featured-image-autopilot' ),
				'cap'   => $access,
				'group' => 'manage',
			),
			'settings'  => array(
				'slug'  => QPIFI_SLUG . '-settings',
				'label' => __( 'Columns & Preferences', 'quintaphon-featured-image-autopilot' ),
				'icon'  => 'settings',
				'desc'  => __( 'Image columns in your lists, the media library column and who can use the plugin.', 'quintaphon-featured-image-autopilot' ),
				'cap'   => 'manage_options',
				'group' => 'configure',
			),
		);
	}

	/**
	 * Admin URL of a plugin page.
	 *
	 * @param string $key  Page key.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $key, $args = array() ) {
		$pages = self::pages();
		return add_query_arg( array_merge( array( 'page' => $pages[ $key ]['slug'] ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Whether the current user may open a plugin page.
	 *
	 * @param string $key Page key.
	 * @return bool
	 */
	public static function can( $key ) {
		$pages = self::pages();
		return isset( $pages[ $key ] ) && current_user_can( $pages[ $key ]['cap'] );
	}

	/**
	 * Top-level menu after Media plus four sub pages.
	 */
	public static function menu() {
		$pages     = self::pages();
		$callbacks = array(
			'dashboard' => array( 'QP_IFI_Dashboard', 'render' ),
			'bulk'      => array( 'QP_IFI_Bulk', 'render' ),
			'presets'   => array( 'QP_IFI_Presets', 'render' ),
			'helper'    => array( 'QP_IFI_Helper', 'render' ),
			'settings'  => array( 'QP_IFI_Settings', 'render' ),
		);

		add_menu_page(
			__( 'Thumbrule: Dashboard', 'quintaphon-featured-image-autopilot' ),
			__( 'Featured Images', 'quintaphon-featured-image-autopilot' ),
			$pages['dashboard']['cap'],
			QPIFI_SLUG,
			$callbacks['dashboard'],
			QP_IFI_UI::menu_icon()
		);

		foreach ( $pages as $key => $page ) {
			/* translators: %s: page name, for example Bulk Manager. */
			$title               = sprintf( __( 'Thumbrule: %s', 'quintaphon-featured-image-autopilot' ), $page['label'] );
			self::$hooks[ $key ] = (string) add_submenu_page( QPIFI_SLUG, $title, $page['label'], $page['cap'], $page['slug'], $callbacks[ $key ] );
		}

		if ( ! empty( self::$hooks['presets'] ) ) {
			add_action( 'load-' . self::$hooks['presets'], array( 'QP_IFI_Presets', 'on_load' ) );
		}
		if ( ! empty( self::$hooks['bulk'] ) ) {
			add_action( 'load-' . self::$hooks['bulk'], array( 'QP_IFI_Bulk', 'on_load' ) );
		}
	}

	/**
	 * Key of the plugin page being shown, or an empty string.
	 *
	 * @param string $hook Hook suffix.
	 * @return string
	 */
	public static function page_key( $hook = '' ) {
		if ( '' === $hook ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			$hook   = $screen ? $screen->id : '';
		}
		$key = array_search( $hook, self::$hooks, true );
		return false === $key ? '' : (string) $key;
	}

	/**
	 * Plugin page assets. Post list and media library assets are handled by QP_IFI_Columns.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		$key = self::page_key( $hook );
		if ( '' === $key ) {
			return;
		}
		wp_enqueue_style( 'qpifi-admin', QPIFI_URL . 'assets/css/admin.css', array(), QPIFI_VERSION . '.' . filemtime( QPIFI_DIR . 'assets/css/admin.css' ) );
		wp_enqueue_script( 'qpifi-admin', QPIFI_URL . 'assets/js/admin.js', array( 'utils' ), QPIFI_VERSION . '.' . filemtime( QPIFI_DIR . 'assets/js/admin.js' ), true );

		$data = array(
			'i18n' => array(
				'confirmTitle'  => __( 'Are you sure?', 'quintaphon-featured-image-autopilot' ),
				'ok'            => __( 'OK', 'quintaphon-featured-image-autopilot' ),
				'cancel'        => __( 'Cancel', 'quintaphon-featured-image-autopilot' ),
				'unsaved'       => __( 'You have unsaved changes.', 'quintaphon-featured-image-autopilot' ),
				'discard'       => __( 'Discard', 'quintaphon-featured-image-autopilot' ),
				'save'          => __( 'Save changes', 'quintaphon-featured-image-autopilot' ),
				'leaveTitle'    => __( 'Leave without saving?', 'quintaphon-featured-image-autopilot' ),
				'leaveText'     => __( 'Your changes on this page have not been saved yet and will be lost.', 'quintaphon-featured-image-autopilot' ),
				'leaveOk'       => __( 'Leave page', 'quintaphon-featured-image-autopilot' ),
				'pencilIcon'    => QP_IFI_UI::icon( 'pencil' ),
				'infoIcon'      => QP_IFI_UI::icon( 'info', 22 ),
				'trashIcon'     => QP_IFI_UI::icon( 'trash', 22 ),
				'okIcon'        => QP_IFI_UI::icon( 'check', 18 ),
				'alertIcon'     => QP_IFI_UI::icon( 'alert', 18 ),
				'closeIcon'     => QP_IFI_UI::icon( 'close', 16 ),
				'dismiss'       => __( 'Dismiss', 'quintaphon-featured-image-autopilot' ),
				'collapse'      => __( 'Collapse sidebar', 'quintaphon-featured-image-autopilot' ),
				'expand'        => __( 'Expand sidebar', 'quintaphon-featured-image-autopilot' ),
			),
			'page' => $key,
		);

		if ( 'bulk' === $key ) {
			wp_enqueue_media();
			wp_enqueue_script( 'qpifi-bulk', QPIFI_URL . 'assets/js/bulk.js', array( 'qpifi-admin', 'jquery' ), QPIFI_VERSION, true );
			$data['bulk'] = QP_IFI_Bulk::script_data();
		} elseif ( 'presets' === $key ) {
			wp_enqueue_media();
			wp_enqueue_script( 'qpifi-presets', QPIFI_URL . 'assets/js/presets.js', array( 'qpifi-admin', 'jquery' ), QPIFI_VERSION, true );
			$data['presets'] = QP_IFI_Presets::script_data();
		}

		wp_localize_script( 'qpifi-admin', 'QPIFI', $data );
	}

	/**
	 * Preload the Inter font file on plugin pages.
	 */
	public static function preload_fonts() {
		if ( '' === self::page_key() ) {
			return;
		}
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
			esc_url( QPIFI_URL . 'assets/fonts/inter-latin-wght-normal.woff2' )
		);
	}

	/**
	 * Body class that scopes the app styles.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		if ( '' !== self::page_key() ) {
			$classes .= ' qpifi-screen' . ( self::collapsed() ? ' qpifi-collapsed' : '' );
		}
		return $classes;
	}

	/**
	 * Whether the current user keeps the plugin sidebar collapsed.
	 *
	 * @return bool
	 */
	public static function collapsed() {
		return 'on' === get_user_setting( 'qpifi_side' );
	}

	/**
	 * Columns & Preferences link before Deactivate on the Plugins screen.
	 *
	 * @param array $links Row links.
	 * @return array
	 */
	public static function row_links( $links ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return $links;
		}
		$link = '<a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Columns & Preferences', 'quintaphon-featured-image-autopilot' ) . '</a>';
		return array_merge( array( 'qpifi-settings' => $link ), $links );
	}

	/* ------------------------------------------------------------------
	 * App shell
	 * ------------------------------------------------------------------ */

	/**
	 * Print the sidebar, the topbar and open the content area.
	 *
	 * @param string $key     Page key.
	 * @param string $actions Topbar action markup (built from escaped parts).
	 */
	public static function open( $key, $actions = '' ) {
		$pages = self::pages();
		$page  = $pages[ $key ];
		$folded = self::collapsed();
		$html   = '<div class="qpifi-app' . ( $folded ? ' is-collapsed' : '' ) . '" id="qpifi-app" data-qpifi-page="' . esc_attr( $key ) . '">';

		$html .= '<aside class="qpifi-side" id="qpifi-side">';
		$html .= '<div class="qpifi-brand">' . QP_IFI_UI::logo() . '<div class="qpifi-brand-text"><strong>' . esc_html__( 'Thumbrule', 'quintaphon-featured-image-autopilot' ) . '</strong><span>' . esc_html__( 'Featured images, sorted', 'quintaphon-featured-image-autopilot' ) . '</span></div></div>';
		$html .= '<nav class="qpifi-nav" aria-label="' . esc_attr__( 'Thumbrule', 'quintaphon-featured-image-autopilot' ) . '">';
		$group = '';
		foreach ( $pages as $k => $item ) {
			if ( ! current_user_can( $item['cap'] ) ) {
				continue;
			}
			if ( $item['group'] !== $group ) {
				$group = $item['group'];
				$html .= '<div class="qpifi-nav-group">' . ( 'manage' === $group ? esc_html__( 'Manage', 'quintaphon-featured-image-autopilot' ) : esc_html__( 'Configure', 'quintaphon-featured-image-autopilot' ) ) . '</div>';
			}
			$active = $k === $key;
			$html  .= '<a href="' . esc_url( self::url( $k ) ) . '" class="qpifi-nav-link' . ( $active ? ' is-active' : '' ) . '"' . ( $active ? ' aria-current="page"' : '' ) . ' data-qpifi-guard="1" data-tip="' . esc_attr( $item['label'] ) . '"' . ( $folded ? ' title="' . esc_attr( $item['label'] ) . '"' : '' ) . '>' . QP_IFI_UI::icon( $item['icon'], 18 ) . '<span>' . esc_html( $item['label'] ) . '</span></a>';
		}
		$html .= '</nav><div class="qpifi-side-spacer"></div>';
		$html .= '<div class="qpifi-side-foot"><span class="qpifi-ver">v' . esc_html( QPIFI_VERSION ) . '</span>';
		$html .= '<a class="qpifi-site-link" href="' . esc_url( QPIFI_SITE_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Plugin site', 'quintaphon-featured-image-autopilot' ) . QP_IFI_UI::icon( 'external', 12 ) . '</a></div>';
		$html .= '<aside class="qpifi-donate" aria-label="' . esc_attr__( 'Support', 'quintaphon-featured-image-autopilot' ) . '" data-qp-donate>';
		$html .= '<a class="qpifi-donate-link" data-tip="' . esc_attr__( 'Buy me a coffee', 'quintaphon-featured-image-autopilot' ) . '"' . ( $folded ? ' title="' . esc_attr__( 'Buy me a coffee', 'quintaphon-featured-image-autopilot' ) . '"' : '' ) . ' href="' . esc_url( QPIFI_DONATE_URL ) . '" target="_blank" rel="noopener noreferrer">';
		$html .= '<span class="qpifi-donate-icon">' . QP_IFI_UI::icon( 'coffee', 18 ) . '</span>';
		$html .= '<span class="qpifi-donate-text"><strong>' . esc_html__( 'Buy me a coffee', 'quintaphon-featured-image-autopilot' ) . '</strong><small>' . esc_html__( 'Keeps the plugin free', 'quintaphon-featured-image-autopilot' ) . '</small></span>';
		$html .= '<span class="qpifi-donate-go">' . QP_IFI_UI::icon( 'chevron-right', 16 ) . '</span></a></aside>';
		$html .= '<button type="button" class="qpifi-collapse" id="qpifi-collapse" aria-controls="qpifi-side" aria-expanded="' . ( $folded ? 'false' : 'true' ) . '" aria-label="' . ( $folded ? esc_attr__( 'Expand sidebar', 'quintaphon-featured-image-autopilot' ) : esc_attr__( 'Collapse sidebar', 'quintaphon-featured-image-autopilot' ) ) . '">' . QP_IFI_UI::icon( 'chevron-left', 16 ) . '<span class="qpifi-collapse-text">' . esc_html__( 'Collapse', 'quintaphon-featured-image-autopilot' ) . '</span></button>';
		$html .= '</aside>';

		$html .= '<main class="qpifi-main"><header class="qpifi-topbar"><div class="qpifi-topbar-title"><h1>' . esc_html( 'dashboard' === $key ? __( 'Dashboard', 'quintaphon-featured-image-autopilot' ) : $page['label'] ) . '</h1><p>' . esc_html( $page['desc'] ) . '</p></div>';
		if ( '' !== $actions ) {
			$html .= '<div class="qpifi-topbar-actions">' . $actions . '</div>';
		}
		$html .= '</header><div class="qpifi-content"><hr class="wp-header-end">';

		QP_IFI_UI::out( $html );
	}

	/**
	 * Close the content area and the app.
	 */
	public static function close() {
		echo '</div></main></div>';
	}
}
