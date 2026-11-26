<?php
/**
 * Automated Presets page: the automatic switches and the paged rule list.
 *
 * @package FeaturedImageAutopilot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Presets admin page, its save handler and the per-page preference.
 */
final class QP_IFI_Presets {

	/**
	 * Register hooks (page hooks are attached by QP_IFI_Admin once the menu exists).
	 */
	public static function init() {}

	/**
	 * Runs before the page prints: save the form or the per-page choice, then redirect.
	 */
	public static function on_load() {
		if ( ! QP_IFI_Admin::can( 'presets' ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'POST' === $method && isset( $_POST['qpifi_presets_nonce'] ) ) {
			check_admin_referer( 'qpifi_presets_save', 'qpifi_presets_nonce' );
			self::save();
		}

		if ( isset( $_GET['qpifi_per_page'] ) ) {
			check_admin_referer( 'qpifi_per_page' );
			$value = absint( wp_unslash( $_GET['qpifi_per_page'] ) );
			if ( in_array( $value, QP_IFI_Options::PER_PAGE_CHOICES, true ) ) {
				update_user_meta( get_current_user_id(), QP_IFI_Options::PER_PAGE_META, $value );
			}
			wp_safe_redirect( QP_IFI_Admin::url( 'presets' ) );
			exit;
		}
	}

	/**
	 * Merge the submitted page of rules into the stored list and save. Nonce checked by the caller.
	 */
	private static function save() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified in on_load().
		$presets = QP_IFI_Options::presets();
		$stored  = $presets['rules'];
		$offset  = isset( $_POST['qpifi_offset'] ) ? absint( wp_unslash( $_POST['qpifi_offset'] ) ) : 0;
		$count   = isset( $_POST['qpifi_count'] ) ? absint( wp_unslash( $_POST['qpifi_count'] ) ) : 0;
		$paged   = isset( $_POST['qpifi_paged'] ) ? max( 1, absint( wp_unslash( $_POST['qpifi_paged'] ) ) ) : 1;
		$rows    = isset( $_POST['qpifi_rules'] ) && is_array( $_POST['qpifi_rules'] ) ? map_deep( wp_unslash( $_POST['qpifi_rules'] ), 'sanitize_text_field' ) : array();

		// Rows on this page, in page order; incomplete rows are dropped.
		$page_rules = array();
		foreach ( $rows as $row ) {
			$rule = QP_IFI_Options::normalize_rule( $row );
			if ( $rule ) {
				$page_rules[] = $rule;
			}
		}

		// Rules on other pages with a condition used on this page are replaced by the newer one.
		$on_page = array();
		foreach ( $page_rules as $rule ) {
			$on_page[ QP_IFI_Options::rule_key( $rule ) ] = true;
		}
		$replaced = 0;
		$keep     = function ( $list ) use ( $on_page, &$replaced ) {
			$out = array();
			foreach ( $list as $rule ) {
				if ( isset( $on_page[ QP_IFI_Options::rule_key( $rule ) ] ) ) {
					++$replaced;
					continue;
				}
				$out[] = $rule;
			}
			return $out;
		};
		$merged   = array_merge( $keep( array_slice( $stored, 0, $offset ) ), $page_rules, $keep( array_slice( $stored, $offset + $count ) ) );

		// Only the last occurrence of each condition stays, in list order.
		$seen  = array();
		$final = array();
		for ( $i = count( $merged ) - 1; $i >= 0; $i-- ) {
			$key = QP_IFI_Options::rule_key( $merged[ $i ] );
			if ( isset( $seen[ $key ] ) ) {
				++$replaced;
				continue;
			}
			$seen[ $key ] = true;
			$final[]      = $merged[ $i ];
		}
		$presets['rules'] = array_reverse( $final );

		// The switches are only on page 1.
		if ( ! empty( $_POST['qpifi_general'] ) ) {
			$presets['first_image']       = ! empty( $_POST['qpifi_first_image'] );
			$presets['overwrite']         = ! empty( $_POST['qpifi_overwrite'] );
			$presets['first_image_types'] = isset( $_POST['qpifi_first_image_types'] ) && is_array( $_POST['qpifi_first_image_types'] )
				? array_values( array_filter( array_map( 'sanitize_key', wp_unslash( $_POST['qpifi_first_image_types'] ) ) ) )
				: array();
		}
		// phpcs:enable

		$ok = QP_IFI_Options::save_presets( $presets );
		wp_safe_redirect(
			QP_IFI_Admin::url(
				'presets',
				array(
					'paged'          => $paged,
					'qpifi_saved'    => $ok ? '1' : '0',
					'qpifi_replaced' => $replaced,
				)
			)
		);
		exit;
	}

	/* ------------------------------------------------------------------
	 * Choices
	 * ------------------------------------------------------------------ */

	/**
	 * Post types a rule or the first image switch can target.
	 *
	 * @return array Slug => label.
	 */
	public static function post_type_choices() {
		$out = array();
		foreach ( array( 'post', 'page' ) as $slug ) {
			$obj = get_post_type_object( $slug );
			if ( $obj ) {
				$out[ $slug ] = $obj->labels->singular_name;
			}
		}
		foreach ( get_post_types( array( '_builtin' => false ), 'objects' ) as $slug => $obj ) {
			if ( post_type_supports( $slug, 'thumbnail' ) && ( $obj->public || $obj->show_ui ) ) {
				$out[ $slug ] = $obj->labels->singular_name;
			}
		}
		return $out;
	}

	/**
	 * Custom taxonomies offered as a condition (only those that have terms).
	 *
	 * @return array Slug => label.
	 */
	private static function custom_taxonomies() {
		$out = array();
		foreach ( get_taxonomies( array( '_builtin' => false, 'show_ui' => true ), 'objects' ) as $slug => $obj ) {
			if ( (int) wp_count_terms( array( 'taxonomy' => $slug, 'hide_empty' => false ) ) > 0 ) {
				$out[ $slug ] = $obj->labels->singular_name;
			}
		}
		return $out;
	}

	/**
	 * Condition types for the type dropdown.
	 *
	 * @return array Type => label.
	 */
	public static function type_choices() {
		$out = array(
			'post_type'     => __( 'Post Type', 'quintaphon-featured-image-autopilot' ),
			'tax:category'  => __( 'Category', 'quintaphon-featured-image-autopilot' ),
			'tax:post_tag'  => __( 'Tag', 'quintaphon-featured-image-autopilot' ),
			'author'        => __( 'Author', 'quintaphon-featured-image-autopilot' ),
		);
		foreach ( self::custom_taxonomies() as $slug => $label ) {
			$out[ 'tax:' . $slug ] = $label;
		}
		return $out;
	}

	/**
	 * Every value list, sent once per page and filled into a row's dropdown on demand.
	 *
	 * @return array Type => list of [value, label].
	 */
	private static function value_lists() {
		$lists = array( 'post_type' => array() );
		foreach ( self::post_type_choices() as $slug => $label ) {
			$lists['post_type'][] = array( $slug, $label );
		}
		foreach ( array_keys( self::type_choices() ) as $type ) {
			if ( 0 !== strpos( $type, 'tax:' ) ) {
				continue;
			}
			$terms          = get_terms(
				array(
					'taxonomy'   => substr( $type, 4 ),
					'hide_empty' => false,
					'orderby'    => 'name',
					'order'      => 'ASC',
				)
			);
			$lists[ $type ] = array();
			if ( is_array( $terms ) ) {
				foreach ( $terms as $term ) {
					$lists[ $type ][] = array( (string) $term->term_id, html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) );
				}
			}
		}
		$lists['author'] = array();
		$users           = get_users(
			array(
				'capability' => 'edit_posts',
				'orderby'    => 'display_name',
				'order'      => 'ASC',
				'fields'     => array( 'ID', 'display_name', 'user_nicename' ),
				'number'     => 5000,
			)
		);
		foreach ( $users as $user ) {
			$lists['author'][] = array( (string) $user->ID, self::user_label( $user ) );
		}
		return $lists;
	}

	/**
	 * "Display Name (nicename)".
	 *
	 * @param object $user User row with display_name and user_nicename.
	 * @return string
	 */
	private static function user_label( $user ) {
		return $user->display_name . ' (' . $user->user_nicename . ')';
	}

	/**
	 * Data for presets.js.
	 *
	 * @return array
	 */
	public static function script_data() {
		return array(
			'values' => self::value_lists(),
			'i18n'   => array(
				'select'       => __( 'Select', 'quintaphon-featured-image-autopilot' ),
				'search'       => __( 'Search', 'quintaphon-featured-image-autopilot' ),
				'image'        => __( 'Image', 'quintaphon-featured-image-autopilot' ),
				'modalTitle'   => __( 'Choose the image for this rule', 'quintaphon-featured-image-autopilot' ),
				'modalButton'  => __( 'Use this image', 'quintaphon-featured-image-autopilot' ),
				'deleteTitle'  => __( 'Delete this rule?', 'quintaphon-featured-image-autopilot' ),
				'deleteText'   => __( 'The rule goes away for good when you save the page.', 'quintaphon-featured-image-autopilot' ),
				'deleteOk'     => __( 'Delete rule', 'quintaphon-featured-image-autopilot' ),
				/* translators: %s: rule number. */
				'imageLabel'   => __( 'Choose the image for rule %s', 'quintaphon-featured-image-autopilot' ),
				/* translators: %s: rule number. */
				'deleteLabel'  => __( 'Delete rule %s', 'quintaphon-featured-image-autopilot' ),
				'when'         => __( 'When', 'quintaphon-featured-image-autopilot' ),
				'is'           => __( 'is', 'quintaphon-featured-image-autopilot' ),
				'typeLabel'    => __( 'Condition type', 'quintaphon-featured-image-autopilot' ),
				'valueLabel'   => __( 'Condition value', 'quintaphon-featured-image-autopilot' ),
				'plusIcon'     => QP_IFI_UI::icon( 'plus', 18 ),
				'swapIcon'     => QP_IFI_UI::icon( 'swap', 20 ),
				'trashIcon'    => QP_IFI_UI::icon( 'trash' ),
			),
		);
	}

	/* ------------------------------------------------------------------
	 * Page
	 * ------------------------------------------------------------------ */

	/**
	 * Print the page.
	 */
	public static function render() {
		if ( ! QP_IFI_Admin::can( 'presets' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'quintaphon-featured-image-autopilot' ), 403 );
		}
		$presets  = QP_IFI_Options::presets();
		$rules    = $presets['rules'];
		$total    = count( $rules );
		$per_page = QP_IFI_Options::per_page( get_current_user_id() );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display parameters.
		$paged    = isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1;
		$saved    = isset( $_GET['qpifi_saved'] ) ? sanitize_key( wp_unslash( $_GET['qpifi_saved'] ) ) : '';
		$replaced = isset( $_GET['qpifi_replaced'] ) ? absint( wp_unslash( $_GET['qpifi_replaced'] ) ) : 0;
		// phpcs:enable
		$paged  = min( max( 1, $paged ), $pages );
		$offset = ( $paged - 1 ) * $per_page;
		$slice  = array_slice( $rules, $offset, $per_page );

		QP_IFI_Admin::open(
			'presets',
			QP_IFI_UI::button(
				__( 'Save changes', 'quintaphon-featured-image-autopilot' ),
				array(
					'type'  => 'submit',
					'icon'  => 'check',
					'class' => 'primary',
					'attrs' => array( 'form' => 'qpifi-presets-form' ),
				)
			)
		);

		$html = '';
		if ( '1' === $saved ) {
			$text = $replaced > 0 ? esc_html(
				sprintf(
					/* translators: %s: number of rules. */
					_n( '%s older rule for the same condition was replaced.', '%s older rules for the same condition were replaced.', $replaced, 'quintaphon-featured-image-autopilot' ),
					number_format_i18n( $replaced )
				)
			) : '';
			$html .= QP_IFI_UI::callout( 'ok', __( 'Rules saved.', 'quintaphon-featured-image-autopilot' ), $text );
		} elseif ( '0' === $saved ) {
			$html .= QP_IFI_UI::callout( 'error', __( 'The rules could not be saved.', 'quintaphon-featured-image-autopilot' ), esc_html__( 'Please try again.', 'quintaphon-featured-image-autopilot' ) );
		}
		if ( ! current_theme_supports( 'post-thumbnails' ) ) {
			$html .= QP_IFI_UI::callout( 'warn', __( 'Your theme does not show featured images', 'quintaphon-featured-image-autopilot' ), esc_html__( 'Rules still save and apply. The images show as soon as you use a theme that supports featured images.', 'quintaphon-featured-image-autopilot' ) );
		}

		$html .= '<form method="post" action="' . esc_url( QP_IFI_Admin::url( 'presets', array( 'paged' => $paged ) ) ) . '" id="qpifi-presets-form" class="qpifi-form" data-qpifi-dirty="1">';
		$html .= wp_nonce_field( 'qpifi_presets_save', 'qpifi_presets_nonce', true, false );
		$html .= '<input type="hidden" name="qpifi_offset" value="' . esc_attr( (string) $offset ) . '">';
		$html .= '<input type="hidden" name="qpifi_count" value="' . esc_attr( (string) count( $slice ) ) . '">';
		$html .= '<input type="hidden" name="qpifi_paged" value="' . esc_attr( (string) $paged ) . '">';

		if ( 1 === $paged ) {
			$html .= self::general_card( $presets );
		}
		$html .= self::rules_card( $slice, $offset, $total, $paged, $pages, $per_page );
		$html .= '</form>';

		// The per-page dropdown belongs to this form, which sits outside the main form.
		$html .= '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" id="qpifi-perpage-form" hidden>';
		$html .= '<input type="hidden" name="page" value="' . esc_attr( QPIFI_SLUG . '-defaults' ) . '">';
		$html .= wp_nonce_field( 'qpifi_per_page', '_wpnonce', false, false );
		$html .= '</form>';

		$html .= self::cascade_card();

		QP_IFI_UI::out( $html );
		QP_IFI_Admin::close();
	}

	/**
	 * "Automatic behaviour" card.
	 *
	 * @param array $presets Presets.
	 * @return string
	 */
	private static function general_card( $presets ) {
		$fresh    = ! QP_IFI_Options::presets_exist();
		$html     = '<input type="hidden" name="qpifi_general" value="1">';
		$html    .= QP_IFI_UI::card_open( __( 'Automatic behaviour', 'quintaphon-featured-image-autopilot' ) );
		$html    .= '<div class="qpifi-card-body">';
		$html    .= '<div class="qpifi-row qpifi-row-toggle"><div><span class="qpifi-row-title">' . esc_html__( 'Use the first image in the content', 'quintaphon-featured-image-autopilot' ) . '</span><p class="qpifi-help">' . esc_html__( 'The first media library image found in the post becomes the featured image. Posts without one fall through to the rules below.', 'quintaphon-featured-image-autopilot' ) . '</p></div>';
		$html    .= '<div>' . QP_IFI_UI::toggle( 'qpifi_first_image', $presets['first_image'], __( 'Use the first image in the content', 'quintaphon-featured-image-autopilot' ), array( 'data-qpifi-reveal' => 'qpifi-first-types' ) ) . '</div></div>';
		$html    .= '<div class="qpifi-row qpifi-row-stack qpifi-indent" id="qpifi-first-types"' . ( $presets['first_image'] ? '' : ' hidden' ) . '><div><span class="qpifi-row-title">' . esc_html__( 'For these post types', 'quintaphon-featured-image-autopilot' ) . '</span><p class="qpifi-help">' . esc_html__( 'Leave all unticked to use it for every post type.', 'quintaphon-featured-image-autopilot' ) . '</p></div><div class="qpifi-chips">';
		foreach ( self::post_type_choices() as $slug => $label ) {
			$html .= QP_IFI_UI::chip( 'qpifi_first_image_types[]', $slug, $fresh || in_array( $slug, $presets['first_image_types'], true ), $label );
		}
		$html .= '</div></div>';
		$html .= '<div class="qpifi-row qpifi-row-toggle"><div><span class="qpifi-row-title">' . esc_html__( 'Replace featured images that are already set', 'quintaphon-featured-image-autopilot' ) . '</span><p class="qpifi-help">' . esc_html__( 'Off: posts that already have an image keep it. On: the matching rule wins on every save, even over an image picked by hand.', 'quintaphon-featured-image-autopilot' ) . '</p></div>';
		$html .= '<div>' . QP_IFI_UI::toggle( 'qpifi_overwrite', $presets['overwrite'], __( 'Replace featured images that are already set', 'quintaphon-featured-image-autopilot' ) ) . '</div></div>';
		return $html . '</div></section>';
	}

	/**
	 * Pager navigation.
	 *
	 * @param int $paged Current page.
	 * @param int $pages Page count.
	 * @return string
	 */
	private static function pager_nav( $paged, $pages ) {
		if ( $pages <= 1 ) {
			return '';
		}
		$items = array(
			array( 1, 'chevrons-left', __( 'First page', 'quintaphon-featured-image-autopilot' ), $paged > 1 ),
			array( $paged - 1, 'chevron-left', __( 'Previous page', 'quintaphon-featured-image-autopilot' ), $paged > 1 ),
			null,
			array( $paged + 1, 'chevron-right', __( 'Next page', 'quintaphon-featured-image-autopilot' ), $paged < $pages ),
			array( $pages, 'chevrons-right', __( 'Last page', 'quintaphon-featured-image-autopilot' ), $paged < $pages ),
		);
		$html  = '<nav class="qpifi-pager-nav" aria-label="' . esc_attr__( 'Rule pages', 'quintaphon-featured-image-autopilot' ) . '">';
		foreach ( $items as $item ) {
			if ( null === $item ) {
				/* translators: 1: current page, 2: number of pages. */
				$html .= '<span class="qpifi-pager-pos">' . esc_html( sprintf( __( 'Page %1$s of %2$s', 'quintaphon-featured-image-autopilot' ), number_format_i18n( $paged ), number_format_i18n( $pages ) ) ) . '</span>';
				continue;
			}
			if ( $item[3] ) {
				$html .= '<a class="qpifi-icon-btn" href="' . esc_url( QP_IFI_Admin::url( 'presets', array( 'paged' => $item[0] ) ) ) . '" title="' . esc_attr( $item[2] ) . '" aria-label="' . esc_attr( $item[2] ) . '" data-qpifi-guard="1">' . QP_IFI_UI::icon( $item[1] ) . '</a>';
			} else {
				$html .= '<span class="qpifi-icon-btn is-disabled" aria-hidden="true">' . QP_IFI_UI::icon( $item[1] ) . '</span>';
			}
		}
		return $html . '</nav>';
	}

	/**
	 * "Rules" card with its table and pagers.
	 *
	 * @param array $slice    Rules on this page.
	 * @param int   $offset   Index of the first rule on this page.
	 * @param int   $total    All rules.
	 * @param int   $paged    Current page.
	 * @param int   $pages    Page count.
	 * @param int   $per_page Rules per page.
	 * @return string
	 */
	private static function rules_card( $slice, $offset, $total, $paged, $pages, $per_page ) {
		self::prime( $slice );
		$types = self::type_choices();

		$html  = QP_IFI_UI::card_open( __( 'Rules', 'quintaphon-featured-image-autopilot' ), __( 'Each rule gives a matching post its image when the post is saved.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-pager qpifi-pager-top"><span class="qpifi-pager-count">';
		/* translators: %s: number of rules. */
		$html .= esc_html( sprintf( _n( '%s rule', '%s rules', $total, 'quintaphon-featured-image-autopilot' ), number_format_i18n( $total ) ) );
		$html .= '</span><label class="qpifi-perpage"><span>' . esc_html__( 'Per page', 'quintaphon-featured-image-autopilot' ) . '</span><select class="qpifi-input qpifi-input-sm" name="qpifi_per_page" form="qpifi-perpage-form" id="qpifi-perpage" data-qpifi-current="' . esc_attr( (string) $per_page ) . '">';
		foreach ( QP_IFI_Options::PER_PAGE_CHOICES as $choice ) {
			$html .= '<option value="' . esc_attr( (string) $choice ) . '"' . selected( $per_page, $choice, false ) . '>' . esc_html( number_format_i18n( $choice ) ) . '</option>';
		}
		$html .= '</select></label>' . self::pager_nav( $paged, $pages ) . '</div>';

		$html .= '<div class="qpifi-table-wrap"><table class="qpifi-table qpifi-rules"><thead><tr><th class="qpifi-col-num">#</th><th class="qpifi-col-image">' . esc_html__( 'Image', 'quintaphon-featured-image-autopilot' ) . '</th><th>' . esc_html__( 'Condition', 'quintaphon-featured-image-autopilot' ) . '</th><th class="qpifi-col-del"><span class="screen-reader-text">' . esc_html__( 'Delete', 'quintaphon-featured-image-autopilot' ) . '</span></th></tr></thead><tbody id="qpifi-rules-body">';
		if ( $slice ) {
			foreach ( $slice as $i => $rule ) {
				$html .= self::row( $offset + $i + 1, $rule, $types );
			}
		} else {
			$html .= self::row( $offset + 1, null, $types );
		}
		$html .= '</tbody></table></div>';

		$html .= '<footer class="qpifi-card-foot qpifi-pager">' . QP_IFI_UI::button(
			__( 'Add rule', 'quintaphon-featured-image-autopilot' ),
			array(
				'icon'  => 'plus',
				'attrs' => array( 'id' => 'qpifi-add-rule' ),
			)
		) . self::pager_nav( $paged, $pages ) . '</footer>';

		// Template for new rows, filled by presets.js.
		$html .= '<template id="qpifi-type-options">' . self::type_options( $types, '' ) . '</template>';
		return $html . '</section>';
	}

	/**
	 * Load the images, terms and users of the visible rules in a few queries.
	 *
	 * @param array $slice Rules.
	 */
	private static function prime( $slice ) {
		$images = array();
		$users  = array();
		$terms  = array();
		foreach ( $slice as $rule ) {
			$images[] = (int) $rule['image'];
			if ( 'author' === $rule['type'] ) {
				$users[] = (int) $rule['value'];
			} elseif ( 0 === strpos( $rule['type'], 'tax:' ) ) {
				$terms[] = (int) $rule['value'];
			}
		}
		if ( $images ) {
			get_posts(
				array(
					'post__in'               => array_values( array_unique( $images ) ),
					'post_type'              => 'attachment',
					'post_status'            => 'any',
					'posts_per_page'         => count( $images ),
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				)
			);
		}
		if ( $users ) {
			cache_users( array_values( array_unique( $users ) ) );
		}
		if ( $terms ) {
			get_terms(
				array(
					'include'    => array_values( array_unique( $terms ) ),
					'hide_empty' => false,
				)
			);
		}
	}

	/**
	 * Options of the type dropdown.
	 *
	 * @param array  $types    Type => label.
	 * @param string $selected Selected type.
	 * @return string
	 */
	private static function type_options( $types, $selected ) {
		$html = '<option value="">' . esc_html__( 'Select', 'quintaphon-featured-image-autopilot' ) . '</option>';
		if ( '' !== $selected && ! isset( $types[ $selected ] ) ) {
			$tax = 0 === strpos( $selected, 'tax:' ) ? substr( $selected, 4 ) : $selected;
			$obj = taxonomy_exists( $tax ) ? get_taxonomy( $tax ) : null;
			/* translators: %s: taxonomy slug. */
			$label             = $obj ? $obj->labels->singular_name : sprintf( __( 'Missing taxonomy (%s)', 'quintaphon-featured-image-autopilot' ), $tax );
			$types[ $selected ] = $label;
		}
		foreach ( $types as $value => $label ) {
			$html .= '<option value="' . esc_attr( $value ) . '"' . selected( $selected, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		return $html;
	}

	/**
	 * Label of a stored condition value, or null when its term, user or post type is gone.
	 *
	 * @param array $rule Rule.
	 * @return string|null
	 */
	private static function value_label( $rule ) {
		if ( 'post_type' === $rule['type'] ) {
			$obj = get_post_type_object( $rule['value'] );
			return $obj ? $obj->labels->singular_name : null;
		}
		if ( 'author' === $rule['type'] ) {
			$user = get_userdata( (int) $rule['value'] );
			return $user ? self::user_label( $user ) : null;
		}
		$tax = substr( $rule['type'], 4 );
		if ( ! taxonomy_exists( $tax ) ) {
			return null;
		}
		$term = get_term( (int) $rule['value'], $tax );
		return $term instanceof WP_Term ? html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) : null;
	}

	/**
	 * One rule row.
	 *
	 * @param int        $num   Rule number (global).
	 * @param array|null $rule  Rule, or null for an empty row.
	 * @param array      $types Type choices.
	 * @return string
	 */
	private static function row( $num, $rule, $types ) {
		$name    = 'qpifi_rules[' . (int) $num . ']';
		$image   = $rule ? (int) $rule['image'] : 0;
		$type    = $rule ? $rule['type'] : '';
		$value   = $rule ? (string) $rule['value'] : '';
		$label   = $rule ? self::value_label( $rule ) : '';
		$missing = $rule && null === $label;
		$img     = $image ? wp_get_attachment_image(
			$image,
			'thumbnail',
			false,
			array(
				'loading'  => 'lazy',
				'decoding' => 'async',
				'alt'      => '',
				'class'    => 'qpifi-rule-img',
			)
		) : '';

		/* translators: %s: rule number. */
		$tile_label = sprintf( __( 'Choose the image for rule %s', 'quintaphon-featured-image-autopilot' ), number_format_i18n( $num ) );
		$html       = '<tr class="qpifi-rule' . ( $missing ? ' is-missing' : '' ) . '" data-num="' . esc_attr( (string) $num ) . '">';
		$html      .= '<td class="qpifi-col-num">' . esc_html( number_format_i18n( $num ) ) . '</td>';
		$html      .= '<td class="qpifi-col-image"><button type="button" class="qpifi-rule-tile' . ( $img ? ' is-loading' : ' is-empty' ) . '" aria-label="' . esc_attr( $tile_label ) . '" title="' . esc_attr( $image ? get_the_title( $image ) : $tile_label ) . '">';
		$html      .= $img ? $img . '<span class="qpifi-tile-over">' . QP_IFI_UI::icon( 'swap', 20 ) . '</span>' : QP_IFI_UI::icon( 'plus', 18 ) . '<span>' . esc_html__( 'Image', 'quintaphon-featured-image-autopilot' ) . '</span>';
		$html      .= '</button><input type="hidden" class="qpifi-rule-image" name="' . esc_attr( $name . '[image]' ) . '" value="' . esc_attr( $image ? (string) $image : '' ) . '"></td>';

		$html .= '<td class="qpifi-col-cond"><div class="qpifi-cond"><span class="qpifi-cond-word">' . esc_html__( 'When', 'quintaphon-featured-image-autopilot' ) . '</span>';
		$html .= '<select class="qpifi-input qpifi-rule-type" name="' . esc_attr( $name . '[type]' ) . '" aria-label="' . esc_attr__( 'Condition type', 'quintaphon-featured-image-autopilot' ) . '">' . self::type_options( $types, $type ) . '</select>';
		$html .= '<span class="qpifi-cond-word">' . esc_html__( 'is', 'quintaphon-featured-image-autopilot' ) . '</span>';
		$html .= '<span class="qpifi-value-wrap"><input type="search" class="qpifi-input qpifi-value-search" placeholder="' . esc_attr__( 'Search', 'quintaphon-featured-image-autopilot' ) . '" aria-label="' . esc_attr__( 'Search values', 'quintaphon-featured-image-autopilot' ) . '" hidden>';
		$html .= '<select class="qpifi-input qpifi-rule-value" name="' . esc_attr( $name . '[value]' ) . '" aria-label="' . esc_attr__( 'Condition value', 'quintaphon-featured-image-autopilot' ) . '"><option value="">' . esc_html__( 'Select', 'quintaphon-featured-image-autopilot' ) . '</option>';
		if ( $rule ) {
			/* translators: %s: stored ID or slug. */
			$shown = $missing ? sprintf( __( 'Missing (%s)', 'quintaphon-featured-image-autopilot' ), $value ) : $label;
			$html .= '<option value="' . esc_attr( $value ) . '" selected' . ( $missing ? ' data-missing="1"' : '' ) . '>' . esc_html( $shown ) . '</option>';
		}
		$html .= '</select></span>';
		if ( $missing ) {
			$html .= '<span class="qpifi-badge qpifi-badge-err" title="' . esc_attr__( 'The term, author or post type of this rule no longer exists. The rule is kept until you delete it.', 'quintaphon-featured-image-autopilot' ) . '">' . esc_html__( 'missing', 'quintaphon-featured-image-autopilot' ) . '</span>';
		}
		$html .= '</div></td>';

		/* translators: %s: rule number. */
		$del   = sprintf( __( 'Delete rule %s', 'quintaphon-featured-image-autopilot' ), number_format_i18n( $num ) );
		$html .= '<td class="qpifi-col-del"><button type="button" class="qpifi-icon-btn qpifi-rule-delete" title="' . esc_attr( $del ) . '" aria-label="' . esc_attr( $del ) . '">' . QP_IFI_UI::icon( 'trash' ) . '</button></td>';
		return $html . '</tr>';
	}

	/**
	 * "Which rule wins" card.
	 *
	 * @return string
	 */
	private static function cascade_card() {
		$steps = array(
			__( 'The first image in the content, when that switch is on and the post type is included', 'quintaphon-featured-image-autopilot' ),
			__( 'Rules for a custom taxonomy term the post has', 'quintaphon-featured-image-autopilot' ),
			__( 'Rules for a tag the post has', 'quintaphon-featured-image-autopilot' ),
			__( 'Rules for a category the post is filed in directly (a parent category rule does not match a post that is only in a child category)', 'quintaphon-featured-image-autopilot' ),
			__( 'Rules for the post author', 'quintaphon-featured-image-autopilot' ),
			__( 'Rules for the post type', 'quintaphon-featured-image-autopilot' ),
		);
		$html  = QP_IFI_UI::card_open( __( 'Which rule wins', 'quintaphon-featured-image-autopilot' ), __( 'The order of the list does not matter. The plugin checks these sources in this order and stops at the first one that gives an image:', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-card-body"><ol class="qpifi-steps-list">';
		foreach ( $steps as $step ) {
			$html .= '<li>' . esc_html( $step ) . '</li>';
		}
		$html .= '</ol><p class="qpifi-help">' . esc_html__( 'When two rules of the same kind both match, for example two categories of one post, either image may be used.', 'quintaphon-featured-image-autopilot' ) . '</p></div>';
		return $html . '</section>';
	}
}
