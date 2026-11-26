<?php
/**
 * Dashboard page: coverage numbers and module cards.
 *
 * @package FeaturedImageAutopilot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the Dashboard.
 */
final class QP_IFI_Dashboard {

	/**
	 * Print the page.
	 */
	public static function render() {
		if ( ! QP_IFI_Admin::can( 'dashboard' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'quintaphon-featured-image-autopilot' ), 403 );
		}
		$stats    = QP_IFI_Stats::get();
		$can_bulk = QP_IFI_Admin::can( 'bulk' );
		$actions  = $can_bulk ? QP_IFI_UI::button(
			__( 'New bulk task', 'quintaphon-featured-image-autopilot' ),
			array(
				'href'  => QP_IFI_Admin::url( 'bulk' ),
				'icon'  => 'wand',
				'class' => 'primary',
			)
		) : '';

		QP_IFI_Admin::open( 'dashboard', $actions );

		$html = '<div class="qpifi-stats">';

		// Coverage.
		$html .= '<div class="qpifi-stat"><span class="qpifi-stat-label">' . esc_html__( 'Coverage', 'quintaphon-featured-image-autopilot' ) . '</span>';
		$html .= '<strong>' . esc_html( QP_IFI_Stats::format_percent( $stats['coverage'] ) ) . '</strong>';
		$html .= '<small>' . esc_html__( 'of published items have a featured image', 'quintaphon-featured-image-autopilot' ) . '</small>';
		$html .= '<span class="qpifi-meter" aria-hidden="true"><span style="width:' . esc_attr( (string) min( 100, max( 0, (float) $stats['coverage'] ) ) ) . '%"></span></span></div>';

		// With an image.
		$html .= '<div class="qpifi-stat"><span class="qpifi-stat-label">' . esc_html__( 'With featured image', 'quintaphon-featured-image-autopilot' ) . '</span>';
		$html .= '<strong>' . esc_html( number_format_i18n( $stats['with'] ) ) . '</strong>';
		/* translators: %s: number of published items. */
		$html .= '<small>' . esc_html( sprintf( __( 'of %s published', 'quintaphon-featured-image-autopilot' ), number_format_i18n( $stats['total'] ) ) ) . '</small></div>';

		// Missing.
		$html .= self::missing_card( $stats );

		// Rules.
		$html .= '<div class="qpifi-stat"><span class="qpifi-stat-label">' . esc_html__( 'Default image rules', 'quintaphon-featured-image-autopilot' ) . '</span>';
		$html .= '<strong>' . esc_html( number_format_i18n( $stats['rules'] ) ) . '</strong>';
		$html .= '<small>' . esc_html( $stats['auto'] ? __( 'applied when posts are saved', 'quintaphon-featured-image-autopilot' ) : __( 'none set up yet', 'quintaphon-featured-image-autopilot' ) ) . '</small></div>';

		$html .= '</div>';

		if ( $stats['without'] > 0 && $can_bulk ) {
			$text = esc_html(
				sprintf(
					/* translators: %s: number of published items. */
					_n( '%s published item has no featured image.', '%s published items have no featured image.', $stats['without'], 'quintaphon-featured-image-autopilot' ),
					number_format_i18n( $stats['without'] )
				)
			) . ' ' . esc_html__( 'Fill them in one run with the Bulk Manager and its "Only empty" option, or add a rule so they get an image on their next save.', 'quintaphon-featured-image-autopilot' );
			$html .= QP_IFI_UI::callout( 'tip', __( 'Quick win', 'quintaphon-featured-image-autopilot' ), $text );
		}

		$html .= '<div class="qpifi-modules">';
		$modules = array(
			'bulk'     => array(
				'icon'     => 'wand',
				'button'   => __( 'Open Bulk Manager', 'quintaphon-featured-image-autopilot' ),
				'features' => array(
					__( 'Set, replace or remove one image on many posts at once', 'quintaphon-featured-image-autopilot' ),
					__( 'Spread a set of images randomly over your posts', 'quintaphon-featured-image-autopilot' ),
					__( 'Narrow the run by post type, category or tag', 'quintaphon-featured-image-autopilot' ),
					__( 'Clean up references to images that were deleted', 'quintaphon-featured-image-autopilot' ),
				),
			),
			'presets'  => array(
				'icon'     => 'bolt',
				'button'   => __( 'Manage rules', 'quintaphon-featured-image-autopilot' ),
				'features' => array(
					__( 'A featured image is picked the moment a post is saved', 'quintaphon-featured-image-autopilot' ),
					__( 'Match by category, tag, author, post type or custom taxonomy', 'quintaphon-featured-image-autopilot' ),
					__( 'Fall back to the first image in the content', 'quintaphon-featured-image-autopilot' ),
					__( 'Paged rule list that stays quick with hundreds of rules', 'quintaphon-featured-image-autopilot' ),
				),
			),
			'settings' => array(
				'icon'     => 'settings',
				'button'   => __( 'Open settings', 'quintaphon-featured-image-autopilot' ),
				'features' => array(
					__( 'Image column in post, page and custom type lists', 'quintaphon-featured-image-autopilot' ),
					__( 'Set or remove images right from the list', 'quintaphon-featured-image-autopilot' ),
					__( 'See where each image is used in the media library', 'quintaphon-featured-image-autopilot' ),
					__( 'Decide which roles can use the plugin', 'quintaphon-featured-image-autopilot' ),
				),
			),
		);
		$pages   = QP_IFI_Admin::pages();
		foreach ( $modules as $key => $module ) {
			if ( ! QP_IFI_Admin::can( $key ) ) {
				continue;
			}
			$html .= '<section class="qpifi-module"><div class="qpifi-module-body"><div class="qpifi-module-head"><span class="qpifi-module-icon">' . QP_IFI_UI::icon( $module['icon'], 20 ) . '</span><div><h2>' . esc_html( $pages[ $key ]['label'] ) . '</h2><p>' . esc_html( $pages[ $key ]['desc'] ) . '</p></div></div><ul class="qpifi-checklist">';
			foreach ( $module['features'] as $feature ) {
				$html .= '<li>' . QP_IFI_UI::icon( 'check', 14 ) . '<span>' . esc_html( $feature ) . '</span></li>';
			}
			$html .= '</ul></div><footer class="qpifi-module-foot">' . QP_IFI_UI::button(
				$module['button'],
				array(
					'href'       => QP_IFI_Admin::url( $key ),
					'icon_after' => 'arrow-right',
					'class'      => 'block',
				)
			) . '</footer></section>';
		}
		$html .= '</div>';

		QP_IFI_UI::out( $html );
		QP_IFI_Admin::close();
	}

	/**
	 * The "Missing an image" card: a link to the list with the most missing items when there are any.
	 *
	 * @param array $stats Numbers.
	 * @return string
	 */
	private static function missing_card( $stats ) {
		$label = esc_html__( 'Missing an image', 'quintaphon-featured-image-autopilot' );
		if ( $stats['without'] <= 0 ) {
			return '<div class="qpifi-stat"><span class="qpifi-stat-label">' . $label . '</span><strong>0</strong><small>' . esc_html__( 'nothing to fix', 'quintaphon-featured-image-autopilot' ) . '</small></div>';
		}
		$types = array();
		foreach ( $stats['types'] as $slug => $type ) {
			if ( $type['missing'] > 0 ) {
				$types[ $slug ] = $type;
			}
		}
		$first = (string) key( $types );
		$link  = function ( $slug ) {
			return add_query_arg(
				array(
					'post_type'                  => $slug,
					QP_IFI_Columns::MISSING_FLAG => '1',
				),
				admin_url( 'edit.php' )
			);
		};

		$html = '<div class="qpifi-stat is-warn is-link"><a class="qpifi-stat-cover" href="' . esc_url( $link( $first ) ) . '" aria-label="' . esc_attr__( 'Show items without a featured image', 'quintaphon-featured-image-autopilot' ) . '"></a>';
		$html .= '<span class="qpifi-stat-label">' . $label . QP_IFI_UI::icon( 'arrow-right', 14 ) . '</span>';
		$html .= '<strong>' . esc_html( number_format_i18n( $stats['without'] ) ) . '</strong><small>';
		if ( count( $types ) > 1 ) {
			$parts = array();
			foreach ( $types as $slug => $type ) {
				$parts[] = '<a href="' . esc_url( $link( $slug ) ) . '">' . esc_html( $type['label'] . ' ' . number_format_i18n( $type['missing'] ) ) . '</a>';
			}
			$html .= implode( ' &middot; ', $parts );
		} else {
			/* translators: %s: post type name in lowercase, for example posts. */
			$html .= esc_html( sprintf( __( 'Show these %s', 'quintaphon-featured-image-autopilot' ), function_exists( 'mb_strtolower' ) ? mb_strtolower( $types[ $first ]['label'] ) : strtolower( $types[ $first ]['label'] ) ) );
		}
		return $html . '</small></div>';
	}
}
