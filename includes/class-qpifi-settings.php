<?php
/**
 * Columns & Preferences page: Settings API form plus the reset card for the presets.
 *
 * @package FeaturedImageAutopilot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page.
 */
final class QP_IFI_Settings {

	/** Settings API group. */
	const GROUP = 'qpifi_settings_group';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_qpifi_reset_presets', array( __CLASS__, 'reset_presets' ) );
	}

	/**
	 * Register the option with its sanitiser.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			QP_IFI_Options::SETTINGS,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'QP_IFI_Options', 'sanitize_settings' ),
				'default'           => QP_IFI_Options::settings_defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Delete all presets (admin-post handler).
	 */
	public static function reset_presets() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'quintaphon-featured-image-autopilot' ), 403 );
		}
		check_admin_referer( 'qpifi_reset_presets' );
		delete_option( QP_IFI_Options::PRESETS );
		QP_IFI_Options::reset_cache();
		wp_safe_redirect( QP_IFI_Admin::url( 'settings', array( 'qpifi_reset' => '1' ) ) );
		exit;
	}

	/**
	 * Print the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'quintaphon-featured-image-autopilot' ), 403 );
		}
		$settings = QP_IFI_Options::settings();
		$name     = QP_IFI_Options::SETTINGS;

		QP_IFI_Admin::open(
			'settings',
			QP_IFI_UI::button(
				__( 'Save settings', 'quintaphon-featured-image-autopilot' ),
				array(
					'type'  => 'submit',
					'icon'  => 'check',
					'class' => 'primary',
					'attrs' => array( 'form' => 'qpifi-settings-form' ),
				)
			)
		);

		settings_errors();

		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '" id="qpifi-settings-form" class="qpifi-form" data-qpifi-dirty="1">';
		settings_fields( self::GROUP );

		$html  = QP_IFI_UI::card_open( __( 'Thumbnail column in lists', 'quintaphon-featured-image-autopilot' ), __( 'Adds a Featured image column to the admin lists, so images can be set, changed or removed without opening a post.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-card-body">';
		foreach ( QP_IFI_Options::column_types() as $slug => $label ) {
			$html .= '<div class="qpifi-row qpifi-row-toggle"><div><span class="qpifi-row-title">' . esc_html( $label ) . '</span></div>';
			/* translators: %s: post type name. */
			$html .= '<div>' . QP_IFI_UI::toggle( $name . '[columns][]', in_array( $slug, $settings['columns'], true ), sprintf( __( 'Featured image column for %s', 'quintaphon-featured-image-autopilot' ), $label ), array( 'value' => $slug ) ) . '</div></div>';
		}
		$html .= '</div></section>';

		$html .= QP_IFI_UI::card_open( __( 'Media library', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-card-body"><div class="qpifi-row qpifi-row-toggle"><div><span class="qpifi-row-title">' . esc_html__( '"Featured image for" column', 'quintaphon-featured-image-autopilot' ) . '</span><p class="qpifi-help">' . esc_html__( 'Lists the posts that use each image as featured image, linked to their edit screens. Visible in the list view of the media library.', 'quintaphon-featured-image-autopilot' ) . '</p></div>';
		$html .= '<div>' . QP_IFI_UI::toggle( $name . '[media_column]', $settings['media_column'], __( '"Featured image for" column', 'quintaphon-featured-image-autopilot' ) ) . '</div></div></div></section>';

		$roles = array(
			'administrator' => __( 'Administrator', 'quintaphon-featured-image-autopilot' ),
			'editor'        => __( 'Editor', 'quintaphon-featured-image-autopilot' ),
			'author'        => __( 'Author', 'quintaphon-featured-image-autopilot' ),
		);
		$html .= QP_IFI_UI::card_open( __( 'Access', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-card-body"><div class="qpifi-row"><div><label class="qpifi-row-title" for="qpifi-role">' . esc_html__( 'Minimum role', 'quintaphon-featured-image-autopilot' ) . '</label><p class="qpifi-help">' . esc_html__( 'Who can open the Dashboard, the Bulk Manager and Automated Presets. It also decides who sees the buttons in the image column. Automatic rules run for everyone, whatever their role. This page is always for administrators only.', 'quintaphon-featured-image-autopilot' ) . '</p></div>';
		$html .= '<div><select id="qpifi-role" class="qpifi-input" name="' . esc_attr( $name . '[role]' ) . '">';
		foreach ( $roles as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '"' . selected( $settings['role'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select></div></div></div></section>';

		QP_IFI_UI::out( $html );
		echo '</form>';

		self::reset_card();
		QP_IFI_Admin::close();
	}

	/**
	 * Danger card that removes all presets.
	 */
	private static function reset_card() {
		$presets = QP_IFI_Options::presets();
		$count   = count( $presets['rules'] );
		$any     = $count > 0 || $presets['first_image'] || $presets['overwrite'];

		$html = QP_IFI_UI::card_open( __( 'Reset Automated Presets', 'quintaphon-featured-image-autopilot' ), '', 'qpifi-card-danger' );
		$html .= '<div class="qpifi-card-body">';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag after a verified redirect.
		if ( isset( $_GET['qpifi_reset'] ) ) {
			$html .= QP_IFI_UI::callout( 'ok', __( 'All presets removed.', 'quintaphon-featured-image-autopilot' ), esc_html__( 'New posts no longer get a featured image automatically until you add rules again.', 'quintaphon-featured-image-autopilot' ) );
		}

		$html .= '<p class="qpifi-help">';
		if ( $any ) {
			$html .= sprintf(
				/* translators: %s: number of rules, in bold. */
				esc_html( _n( 'This deletes %s rule and turns both automatic switches off.', 'This deletes %s rules and turns both automatic switches off.', $count, 'quintaphon-featured-image-autopilot' ) ),
				'<strong>' . esc_html( number_format_i18n( $count ) ) . '</strong>'
			);
		} else {
			$html .= esc_html__( 'There are no rules or automatic options to remove.', 'quintaphon-featured-image-autopilot' );
		}
		$html .= ' ' . esc_html__( 'Featured images already on your posts are not touched. This cannot be undone.', 'quintaphon-featured-image-autopilot' ) . '</p>';

		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="qpifi-reset-form">';
		$html .= '<input type="hidden" name="action" value="qpifi_reset_presets">';
		$html .= wp_nonce_field( 'qpifi_reset_presets', '_wpnonce', true, false );
		$attrs = array(
			'data-qpifi-confirm' => __( 'Remove all presets?', 'quintaphon-featured-image-autopilot' ),
			'data-qpifi-text'    => __( 'Every rule is deleted and both automatic switches are turned off. Posts keep their current images.', 'quintaphon-featured-image-autopilot' ),
			'data-qpifi-ok'      => __( 'Remove all', 'quintaphon-featured-image-autopilot' ),
			'data-qpifi-danger'  => '1',
		);
		if ( ! $any ) {
			$attrs['disabled'] = 'disabled';
		}
		$html .= QP_IFI_UI::button(
			__( 'Remove all presets', 'quintaphon-featured-image-autopilot' ),
			array(
				'type'  => 'submit',
				'icon'  => 'trash',
				'class' => 'danger',
				'attrs' => $attrs,
			)
		);
		$html .= '</form></div></section>';
		QP_IFI_UI::out( $html );
	}
}
