<?php
/**
 * Rule Helper page: terms without a rule, logo matching, testing a post, and CSV import and export.
 *
 * @package Thumbrule
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tools that help build and check the rule list.
 */
final class QP_IFI_Helper {

	/** Most terms listed on the gaps tab. */
	const GAP_LIMIT = 200;

	/** Most image attachments read for logo matching. */
	const MATCH_SCAN = 20000;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_qpifi_rules_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_qpifi_rules_import', array( __CLASS__, 'import' ) );
		add_action( 'admin_post_qpifi_rules_match', array( __CLASS__, 'add_matches' ) );
	}

	/**
	 * Tabs of the page.
	 *
	 * @return array
	 */
	private static function tabs() {
		return array(
			'gaps'  => array( __( 'Terms without a rule', 'quintaphon-featured-image-autopilot' ), 'filter' ),
			'match' => array( __( 'Logo match', 'quintaphon-featured-image-autopilot' ), 'images' ),
			'test'  => array( __( 'Test a post', 'quintaphon-featured-image-autopilot' ), 'check' ),
			'io'    => array( __( 'Import and export', 'quintaphon-featured-image-autopilot' ), 'upload' ),
		);
	}

	/**
	 * Stop unless the current user may use the plugin.
	 */
	private static function check_access() {
		if ( ! QP_IFI_Options::user_can_access() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'quintaphon-featured-image-autopilot' ), 403 );
		}
	}

	/**
	 * Taxonomies that rules can use: slug => label.
	 *
	 * @return array
	 */
	private static function taxonomies() {
		$out = array();
		foreach ( QP_IFI_Presets::type_choices() as $type => $label ) {
			if ( 0 === strpos( $type, 'tax:' ) ) {
				$out[ substr( $type, 4 ) ] = $label;
			}
		}
		return $out;
	}

	/**
	 * Chosen taxonomy from the query string, category by default.
	 *
	 * @return string
	 */
	private static function current_taxonomy() {
		$taxes = self::taxonomies();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view switch.
		$tax = isset( $_GET['qpifi_tax'] ) ? sanitize_key( wp_unslash( $_GET['qpifi_tax'] ) ) : 'category';
		if ( ! isset( $taxes[ $tax ] ) ) {
			$keys = array_keys( $taxes );
			$tax  = isset( $taxes['category'] ) ? 'category' : (string) reset( $keys );
		}
		return $tax;
	}

	/**
	 * Terms with posts and no rule, most used first.
	 *
	 * @param string $tax Taxonomy.
	 * @return array [ WP_Term[] uncovered, int terms with posts ]
	 */
	private static function gaps( $tax ) {
		$covered = array();
		foreach ( QP_IFI_Options::presets()['rules'] as $rule ) {
			if ( 'tax:' . $tax === $rule['type'] ) {
				$covered[ (int) $rule['value'] ] = true;
			}
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $tax,
				'hide_empty' => true,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array( array(), 0 );
		}
		$out = array();
		foreach ( $terms as $term ) {
			if ( ! isset( $covered[ (int) $term->term_id ] ) ) {
				$out[] = $term;
			}
		}
		return array( $out, count( $terms ) );
	}

	/**
	 * Admin list of the posts in a term.
	 *
	 * @param WP_Term $term Term.
	 * @return string
	 */
	private static function term_posts_url( $term ) {
		if ( 'category' === $term->taxonomy ) {
			return admin_url( 'edit.php?cat=' . (int) $term->term_id );
		}
		if ( 'post_tag' === $term->taxonomy ) {
			return admin_url( 'edit.php?tag=' . rawurlencode( $term->slug ) );
		}
		$tax  = get_taxonomy( $term->taxonomy );
		$type = $tax && ! empty( $tax->object_type ) ? (string) reset( $tax->object_type ) : 'post';
		return add_query_arg(
			array(
				'post_type'     => $type,
				$term->taxonomy => $term->slug,
			),
			admin_url( 'edit.php' )
		);
	}

	/**
	 * Taxonomy picker as a small GET form.
	 *
	 * @param string $tab Current tab.
	 * @param string $tax Current taxonomy.
	 * @return string
	 */
	private static function tax_form( $tab, $tax ) {
		$html  = '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="qpifi-inline-form">';
		$html .= '<input type="hidden" name="page" value="' . esc_attr( QPIFI_SLUG . '-helper' ) . '"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		$html .= '<label class="qpifi-perpage"><span>' . esc_html__( 'Taxonomy', 'quintaphon-featured-image-autopilot' ) . '</span><select class="qpifi-input qpifi-input-sm" name="qpifi_tax" data-qpifi-autosubmit="1">';
		foreach ( self::taxonomies() as $slug => $label ) {
			$html .= '<option value="' . esc_attr( $slug ) . '"' . selected( $tax, $slug, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select></label>';
		$html .= QP_IFI_UI::button(
			__( 'Show', 'quintaphon-featured-image-autopilot' ),
			array(
				'type'  => 'submit',
				'class' => 'sm ghost',
			)
		);
		return $html . '</form>';
	}

	/**
	 * Page.
	 */
	public static function render() {
		self::check_access();
		$tabs = self::tabs();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only display parameters.
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'gaps';
		$imported = isset( $_GET['qpifi_imported'] ) ? absint( wp_unslash( $_GET['qpifi_imported'] ) ) : -1;
		$skipped  = isset( $_GET['qpifi_skipped'] ) ? absint( wp_unslash( $_GET['qpifi_skipped'] ) ) : 0;
		$error    = isset( $_GET['qpifi_error'] ) ? sanitize_key( wp_unslash( $_GET['qpifi_error'] ) ) : '';
		// phpcs:enable
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'gaps';
		}

		QP_IFI_Admin::open( 'helper' );

		$html = '<nav class="qpifi-tabs" aria-label="' . esc_attr__( 'Rule Helper', 'quintaphon-featured-image-autopilot' ) . '">';
		foreach ( $tabs as $key => $item ) {
			$active = $key === $tab;
			$html  .= '<a class="qpifi-tab' . ( $active ? ' is-active' : '' ) . '" href="' . esc_url( QP_IFI_Admin::url( 'helper', array( 'tab' => $key ) ) ) . '"' . ( $active ? ' aria-current="page"' : '' ) . '>' . QP_IFI_UI::icon( $item[1], 16 ) . '<span>' . esc_html( $item[0] ) . '</span></a>';
		}
		$html .= '</nav>';

		if ( $imported >= 0 ) {
			$text = sprintf(
				/* translators: 1: rules imported, 2: rows skipped. */
				__( '%1$s rules imported, %2$s rows skipped.', 'quintaphon-featured-image-autopilot' ),
				number_format_i18n( $imported ),
				number_format_i18n( $skipped )
			);
			$html .= QP_IFI_UI::callout( $imported ? 'ok' : 'warn', __( 'Import finished', 'quintaphon-featured-image-autopilot' ), esc_html( $text ) );
		} elseif ( '' !== $error ) {
			$messages = array(
				'file'  => __( 'No file was uploaded, or the file could not be read.', 'quintaphon-featured-image-autopilot' ),
				'empty' => __( 'The file has no rows that could be read.', 'quintaphon-featured-image-autopilot' ),
				'none'  => __( 'Nothing was selected.', 'quintaphon-featured-image-autopilot' ),
			);
			$html .= QP_IFI_UI::callout( 'error', __( 'Nothing changed', 'quintaphon-featured-image-autopilot' ), esc_html( isset( $messages[ $error ] ) ? $messages[ $error ] : $messages['file'] ) );
		}

		switch ( $tab ) {
			case 'match':
				$html .= self::tab_match();
				break;
			case 'test':
				$html .= self::tab_test();
				break;
			case 'io':
				$html .= self::tab_io();
				break;
			default:
				$html .= self::tab_gaps();
		}

		QP_IFI_UI::out( $html );
		QP_IFI_Admin::close();
	}

	/**
	 * Terms without a rule.
	 *
	 * @return string
	 */
	private static function tab_gaps() {
		$tax = self::current_taxonomy();
		if ( '' === $tax ) {
			return QP_IFI_UI::callout( 'info', __( 'No taxonomies', 'quintaphon-featured-image-autopilot' ), esc_html__( 'There is no taxonomy that rules can use.', 'quintaphon-featured-image-autopilot' ) );
		}
		list( $terms, $all ) = self::gaps( $tax );

		$html  = QP_IFI_UI::card_open( __( 'Terms without a rule', 'quintaphon-featured-image-autopilot' ), __( 'Terms that have posts but no rule, most used first. Posts in them get an image only from another rule or the content.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-rules-bar"><div class="qpifi-rules-bar-left"><span class="qpifi-rules-count">';
		$html .= esc_html(
			sprintf(
				/* translators: 1: terms without a rule, 2: terms with posts. */
				_n( '%1$s of %2$s terms with posts has no rule', '%1$s of %2$s terms with posts have no rule', count( $terms ), 'quintaphon-featured-image-autopilot' ),
				number_format_i18n( count( $terms ) ),
				number_format_i18n( $all )
			)
		);
		$html .= '</span></div><div class="qpifi-rules-bar-right">' . self::tax_form( 'gaps', $tax ) . '</div></div>';

		if ( ! $terms ) {
			$html .= '<div class="qpifi-card-body"><p class="qpifi-empty-note">' . esc_html__( 'Every term with posts has a rule.', 'quintaphon-featured-image-autopilot' ) . '</p></div>';
			return $html . '</section>';
		}

		$html .= '<div class="qpifi-table-wrap"><table class="qpifi-table qpifi-helper-table"><thead><tr><th>' . esc_html__( 'Term', 'quintaphon-featured-image-autopilot' ) . '</th><th class="qpifi-col-count">' . esc_html__( 'Posts', 'quintaphon-featured-image-autopilot' ) . '</th><th class="qpifi-col-actions"><span class="screen-reader-text">' . esc_html__( 'Actions', 'quintaphon-featured-image-autopilot' ) . '</span></th></tr></thead><tbody>';
		foreach ( array_slice( $terms, 0, self::GAP_LIMIT ) as $term ) {
			$add   = QP_IFI_Admin::url( 'presets', array( 'qpifi_new' => 'tax:' . $tax . ':' . (int) $term->term_id ) );
			$html .= '<tr><td><strong>' . esc_html( html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) ) . '</strong><span class="qpifi-term-slug">' . esc_html( $term->slug ) . '</span></td>';
			$html .= '<td class="qpifi-col-count"><a href="' . esc_url( self::term_posts_url( $term ) ) . '">' . esc_html( number_format_i18n( $term->count ) ) . '</a></td>';
			$html .= '<td class="qpifi-col-actions">' . QP_IFI_UI::button(
				__( 'Add rule', 'quintaphon-featured-image-autopilot' ),
				array(
					'href'  => $add,
					'icon'  => 'plus',
					'class' => 'sm ghost',
				)
			) . '</td></tr>';
		}
		$html .= '</tbody></table></div>';
		if ( count( $terms ) > self::GAP_LIMIT ) {
			$html .= '<footer class="qpifi-card-foot"><p class="qpifi-help">' . esc_html(
				sprintf(
					/* translators: %s: number of terms not shown. */
					__( '%s more terms with fewer posts are not listed. Add rules for the ones above first.', 'quintaphon-featured-image-autopilot' ),
					number_format_i18n( count( $terms ) - self::GAP_LIMIT )
				)
			) . '</p></footer>';
		}
		return $html . '</section>';
	}

	/**
	 * Reduce a name to plain letters and digits for matching.
	 *
	 * @param string $text Name or file name.
	 * @param bool   $file Whether it is a file name (drops extension and size suffixes).
	 * @return string
	 */
	public static function match_key( $text, $file = false ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text ) : strtolower( $text );
		if ( $file ) {
			$text = preg_replace( '/\.[a-z0-9]{2,5}$/', '', $text );
			$text = preg_replace( '/(-\d+x\d+|-scaled|-e\d{10,}|-rotated|-\d{1,2})+$/', '', $text );
		}
		$text = preg_replace( '/(^|[^a-z0-9])(logos?|icons?|brand|official|featured|thumb(nail)?|image|img|png|svg)(?=[^a-z0-9]|$)/u', '$1', $text );
		$text = remove_accents( $text );
		return (string) preg_replace( '/[^a-z0-9]+/', '', $text );
	}

	/**
	 * Image attachments by match key: key => attachment ID (newest wins).
	 *
	 * @return array
	 */
	private static function image_index() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one read of the media library for a page that is opened by hand.
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_title, m.meta_value AS file FROM {$wpdb->posts} p LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_attached_file' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE %s ORDER BY p.ID ASC LIMIT %d",
				'image/%',
				self::MATCH_SCAN
			)
		);
		$index = array();
		foreach ( (array) $rows as $row ) {
			if ( metadata_exists( 'post', (int) $row->ID, QP_IFI_Options::GENERATED_META ) ) {
				continue;
			}
			$keys = array( self::match_key( wp_basename( (string) $row->file ), true ), self::match_key( $row->post_title ) );
			foreach ( $keys as $key ) {
				if ( strlen( $key ) >= 2 ) {
					$index[ $key ] = (int) $row->ID;
				}
			}
		}
		return $index;
	}

	/**
	 * Logo match.
	 *
	 * @return string
	 */
	private static function tab_match() {
		$tax = self::current_taxonomy();
		if ( '' === $tax ) {
			return '';
		}
		list( $terms ) = self::gaps( $tax );
		$index         = $terms ? self::image_index() : array();
		$found         = array();
		foreach ( $terms as $term ) {
			foreach ( array( self::match_key( $term->name ), self::match_key( $term->slug ) ) as $key ) {
				if ( isset( $index[ $key ] ) ) {
					$found[] = array( $term, $index[ $key ] );
					break;
				}
			}
		}

		$html  = QP_IFI_UI::card_open( __( 'Logo match', 'quintaphon-featured-image-autopilot' ), __( 'Finds images in the media library whose file name or title matches a term that has no rule, such as samsung-logo.png for the Samsung category. Tick the pairs that are right and add them as rules.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-rules-bar"><div class="qpifi-rules-bar-left"><span class="qpifi-rules-count">';
		$html .= esc_html(
			sprintf(
				/* translators: 1: matches found, 2: terms without a rule. */
				_n( '%1$s match for %2$s terms without a rule', '%1$s matches for %2$s terms without a rule', count( $found ), 'quintaphon-featured-image-autopilot' ),
				number_format_i18n( count( $found ) ),
				number_format_i18n( count( $terms ) )
			)
		);
		$html .= '</span></div><div class="qpifi-rules-bar-right">' . self::tax_form( 'match', $tax ) . '</div></div>';

		if ( ! $found ) {
			$html .= '<div class="qpifi-card-body"><p class="qpifi-empty-note">' . esc_html__( 'No image matched a term without a rule. Name logo files after the term, for example samsung.png or samsung-logo.png, and look again.', 'quintaphon-featured-image-autopilot' ) . '</p></div>';
			return $html . '</section>';
		}

		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="qpifi_rules_match"><input type="hidden" name="qpifi_tax" value="' . esc_attr( $tax ) . '">';
		$html .= wp_nonce_field( 'qpifi_rules_match', 'qpifi_nonce', true, false );
		$html .= '<div class="qpifi-table-wrap"><table class="qpifi-table qpifi-helper-table"><thead><tr><th class="qpifi-col-check"><input type="checkbox" checked data-qpifi-check-all="qpifi-match" aria-label="' . esc_attr__( 'Select all', 'quintaphon-featured-image-autopilot' ) . '"></th><th class="qpifi-col-image">' . esc_html__( 'Image', 'quintaphon-featured-image-autopilot' ) . '</th><th>' . esc_html__( 'Term', 'quintaphon-featured-image-autopilot' ) . '</th><th class="qpifi-col-count">' . esc_html__( 'Posts', 'quintaphon-featured-image-autopilot' ) . '</th></tr></thead><tbody>';
		foreach ( $found as $pair ) {
			list( $term, $image ) = $pair;
			$value                = (int) $term->term_id . ':' . (int) $image;
			$html                .= '<tr><td class="qpifi-col-check"><input type="checkbox" name="qpifi_pairs[]" value="' . esc_attr( $value ) . '" checked data-qpifi-check="qpifi-match" aria-label="' . esc_attr( $term->name ) . '"></td>';
			$html                .= '<td class="qpifi-col-image">' . QP_IFI_UI::thumb( $image ) . '</td>';
			$html                .= '<td><strong>' . esc_html( html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ) ) . '</strong><span class="qpifi-term-slug">' . esc_html( wp_basename( (string) get_attached_file( $image ) ) ) . '</span></td>';
			$html                .= '<td class="qpifi-col-count">' . esc_html( number_format_i18n( $term->count ) ) . '</td></tr>';
		}
		$html .= '</tbody></table></div><footer class="qpifi-card-foot">' . QP_IFI_UI::button(
			__( 'Add the ticked rules', 'quintaphon-featured-image-autopilot' ),
			array(
				'type'  => 'submit',
				'icon'  => 'plus',
				'class' => 'primary',
			)
		) . '</footer></form>';
		return $html . '</section>';
	}

	/**
	 * Add the ticked logo matches as rules.
	 */
	public static function add_matches() {
		self::check_access();
		check_admin_referer( 'qpifi_rules_match', 'qpifi_nonce' );
		$tax   = isset( $_POST['qpifi_tax'] ) ? sanitize_key( wp_unslash( $_POST['qpifi_tax'] ) ) : '';
		$pairs = isset( $_POST['qpifi_pairs'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['qpifi_pairs'] ) ) : array();
		if ( ! taxonomy_exists( $tax ) || ! QP_IFI_Options::valid_type( 'tax:' . $tax ) ) {
			wp_safe_redirect( QP_IFI_Admin::url( 'helper', array( 'tab' => 'match' ) ) );
			exit;
		}
		$rules = array();
		foreach ( $pairs as $pair ) {
			if ( ! preg_match( '/^(\d+):(\d+)$/', $pair, $m ) ) {
				continue;
			}
			$term = get_term( (int) $m[1], $tax );
			if ( ! $term instanceof WP_Term || ! QP_IFI_Options::is_image( (int) $m[2] ) ) {
				continue;
			}
			$rules[] = array(
				'image' => (int) $m[2],
				'type'  => 'tax:' . $tax,
				'value' => (int) $term->term_id,
			);
		}
		if ( ! $rules ) {
			wp_safe_redirect(
				QP_IFI_Admin::url(
					'helper',
					array(
						'tab'         => 'match',
						'qpifi_tax'   => $tax,
						'qpifi_error' => 'none',
					)
				)
			);
			exit;
		}
		$added = self::merge( $rules, false );
		wp_safe_redirect( QP_IFI_Admin::url( 'presets', array( 'qpifi_added' => $added ) ) );
		exit;
	}

	/**
	 * Merge rules into the stored list (same condition: the new image wins) and save.
	 *
	 * @param array $rules   Rules in the stored shape.
	 * @param bool  $replace Replace the whole list instead.
	 * @return int Rules added or changed.
	 */
	private static function merge( $rules, $replace ) {
		$presets = QP_IFI_Options::presets();
		$list    = array();
		if ( ! $replace ) {
			foreach ( $presets['rules'] as $rule ) {
				$list[ QP_IFI_Options::rule_key( $rule ) ] = $rule;
			}
		}
		$count = 0;
		foreach ( $rules as $rule ) {
			$key = QP_IFI_Options::rule_key( $rule );
			if ( ! isset( $list[ $key ] ) || (int) $list[ $key ]['image'] !== (int) $rule['image'] ) {
				++$count;
			}
			$list[ $key ] = $rule;
		}
		$presets['rules'] = array_values( $list );
		QP_IFI_Options::save_presets( $presets );
		return $count;
	}

	/**
	 * Label of a cascade step.
	 *
	 * @param string $kind Step kind.
	 * @return string
	 */
	private static function step_label( $kind ) {
		$labels = array(
			'first'     => __( 'First image in the content', 'quintaphon-featured-image-autopilot' ),
			'custom'    => __( 'Custom taxonomy rules', 'quintaphon-featured-image-autopilot' ),
			'post_tag'  => __( 'Tag rules', 'quintaphon-featured-image-autopilot' ),
			'category'  => __( 'Category rules', 'quintaphon-featured-image-autopilot' ),
			'author'    => __( 'Author rules', 'quintaphon-featured-image-autopilot' ),
			'post_type' => __( 'Post type rules', 'quintaphon-featured-image-autopilot' ),
			'fallback'  => __( 'Title image', 'quintaphon-featured-image-autopilot' ),
		);
		return isset( $labels[ $kind ] ) ? $labels[ $kind ] : $kind;
	}

	/**
	 * Words for the outcome of a step.
	 *
	 * @param string $kind  Step kind.
	 * @param string $state ok, skip, none or off.
	 * @return string
	 */
	private static function state_label( $kind, $state ) {
		if ( 'off' === $state ) {
			return __( 'Switched off', 'quintaphon-featured-image-autopilot' );
		}
		if ( 'none' === $state ) {
			return 'first' === $kind ? __( 'No media library image in the content', 'quintaphon-featured-image-autopilot' ) : __( 'No rule matches', 'quintaphon-featured-image-autopilot' );
		}
		if ( 'skip' === $state ) {
			if ( 'first' === $kind ) {
				return __( 'Not used for this post type', 'quintaphon-featured-image-autopilot' );
			}
			if ( 'fallback' === $kind ) {
				return __( 'The post already has an image', 'quintaphon-featured-image-autopilot' );
			}
			return __( 'Matches, but an earlier step won', 'quintaphon-featured-image-autopilot' );
		}
		return 'fallback' === $kind ? __( 'A title image would be made', 'quintaphon-featured-image-autopilot' ) : __( 'Wins', 'quintaphon-featured-image-autopilot' );
	}

	/**
	 * Test a post.
	 *
	 * @return string
	 */
	private static function tab_test() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only lookup.
		$q  = isset( $_GET['qpifi_q'] ) ? sanitize_text_field( wp_unslash( $_GET['qpifi_q'] ) ) : '';
		$id = isset( $_GET['qpifi_post'] ) ? absint( wp_unslash( $_GET['qpifi_post'] ) ) : 0;
		// phpcs:enable
		if ( ! $id && ctype_digit( $q ) ) {
			$id = (int) $q;
		}

		$html  = QP_IFI_UI::card_open( __( 'Test a post', 'quintaphon-featured-image-autopilot' ), __( 'Shows which step of the cascade gives a post its image when it is saved, and why the others do not. Nothing is changed.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-card-body"><form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="qpifi-inline-form">';
		$html .= '<input type="hidden" name="page" value="' . esc_attr( QPIFI_SLUG . '-helper' ) . '"><input type="hidden" name="tab" value="test">';
		$html .= '<label class="qpifi-search-box">' . QP_IFI_UI::icon( 'filter', 16 ) . '<input type="search" class="qpifi-input" name="qpifi_q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Post title or ID', 'quintaphon-featured-image-autopilot' ) . '" aria-label="' . esc_attr__( 'Post title or ID', 'quintaphon-featured-image-autopilot' ) . '"></label>';
		$html .= QP_IFI_UI::button(
			__( 'Find', 'quintaphon-featured-image-autopilot' ),
			array(
				'type'  => 'submit',
				'class' => 'primary',
			)
		);
		$html .= '</form>';

		$types = array_keys( QP_IFI_Presets::post_type_choices() );
		$post  = $id ? get_post( $id ) : null;
		if ( $post && ( ! in_array( $post->post_type, $types, true ) || ! current_user_can( 'edit_post', $post->ID ) ) ) {
			$post = null;
		}

		if ( ! $post && '' !== $q ) {
			$found = get_posts(
				array(
					's'              => $q,
					'post_type'      => $types,
					'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
					'posts_per_page' => 10,
					'no_found_rows'  => true,
				)
			);
			if ( ! $found ) {
				$html .= '<p class="qpifi-empty-note">' . esc_html__( 'No post found.', 'quintaphon-featured-image-autopilot' ) . '</p>';
			} elseif ( 1 === count( $found ) ) {
				$post = $found[0];
			} else {
				$html .= '<ul class="qpifi-pick-list">';
				foreach ( $found as $item ) {
					$url   = QP_IFI_Admin::url(
						'helper',
						array(
							'tab'        => 'test',
							'qpifi_q'    => $q,
							'qpifi_post' => $item->ID,
						)
					);
					$html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( get_the_title( $item ) ? get_the_title( $item ) : '#' . $item->ID ) . '</a><span class="qpifi-term-slug">' . esc_html( get_post_type_object( $item->post_type )->labels->singular_name . ' #' . $item->ID ) . '</span></li>';
				}
				$html .= '</ul>';
			}
		}
		$html .= '</div>';

		if ( $post ) {
			$html .= self::explain_html( $post );
		}
		return $html . '</section>';
	}

	/**
	 * The cascade for one post.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function explain_html( $post ) {
		$presets = QP_IFI_Options::presets();
		$result  = QP_IFI_Auto::explain( $post, $presets );

		$html  = '<div class="qpifi-explain"><div class="qpifi-explain-head"><div><strong>' . esc_html( get_the_title( $post ) ? get_the_title( $post ) : '#' . $post->ID ) . '</strong><span class="qpifi-term-slug">' . esc_html( get_post_type_object( $post->post_type )->labels->singular_name . ' #' . $post->ID ) . '</span></div>';
		$html .= '<a class="qpifi-summary-change" href="' . esc_url( (string) get_edit_post_link( $post->ID, 'raw' ) ) . '">' . esc_html__( 'Edit post', 'quintaphon-featured-image-autopilot' ) . '</a></div>';
		$html .= '<ol class="qpifi-steps">';
		foreach ( $result['steps'] as $step ) {
			list( $kind, $state, $image, $rule ) = $step;
			$html .= '<li class="qpifi-step is-' . esc_attr( $state ) . '"><span class="qpifi-step-dot" aria-hidden="true">' . QP_IFI_UI::icon( 'ok' === $state ? 'check' : ( 'skip' === $state ? 'arrow-right' : 'minus' ), 14 ) . '</span>';
			$html .= '<div class="qpifi-step-text"><strong>' . esc_html( self::step_label( $kind ) ) . '</strong><span>' . esc_html( self::state_label( $kind, $state ) );
			if ( $rule ) {
				$label = QP_IFI_Presets::value_label( $rule );
				if ( null !== $label ) {
					$html .= ': ' . esc_html( $label );
				}
			}
			$html .= '</span></div>';
			if ( $image ) {
				$html .= QP_IFI_UI::thumb( $image );
			}
			$html .= '</li>';
		}
		$html .= '</ol>';

		if ( $result['changes'] ) {
			$text = $result['image'] ? __( 'Saving this post would set the image that wins above.', 'quintaphon-featured-image-autopilot' ) : __( 'Saving this post would make a title image for it.', 'quintaphon-featured-image-autopilot' );
			if ( 'publish' !== $post->post_status && ! $result['image'] ) {
				$text = __( 'A title image is made when the post is published.', 'quintaphon-featured-image-autopilot' );
			}
			$html .= QP_IFI_UI::callout( 'info', __( 'Result', 'quintaphon-featured-image-autopilot' ), esc_html( $text ) );
		} elseif ( $result['current'] ) {
			$text = $result['image'] === $result['current'] ? __( 'The post already has the image that wins.', 'quintaphon-featured-image-autopilot' ) : __( 'The post keeps its current image, because replacing images that are already set is switched off.', 'quintaphon-featured-image-autopilot' );
			$html .= QP_IFI_UI::callout( 'ok', __( 'Result', 'quintaphon-featured-image-autopilot' ), esc_html( $text ) );
		} else {
			$html .= QP_IFI_UI::callout( 'warn', __( 'Result', 'quintaphon-featured-image-autopilot' ), esc_html__( 'Nothing gives this post an image. Add a rule for one of its terms, or switch on the title image.', 'quintaphon-featured-image-autopilot' ) );
		}
		return $html . '</div>';
	}

	/**
	 * Import and export.
	 *
	 * @return string
	 */
	private static function tab_io() {
		$count = count( QP_IFI_Options::presets()['rules'] );
		$html  = QP_IFI_UI::card_open( __( 'Export rules', 'quintaphon-featured-image-autopilot' ), __( 'Download every rule as a CSV file with the condition and image names, to keep a copy or move the rules to another site.', 'quintaphon-featured-image-autopilot' ) );
		$url   = wp_nonce_url( admin_url( 'admin-post.php?action=qpifi_rules_export' ), 'qpifi_rules_export', 'qpifi_nonce' );
		$html .= '<div class="qpifi-card-body"><div class="qpifi-row"><div><span class="qpifi-row-title">' . esc_html(
			sprintf(
				/* translators: %s: number of rules. */
				_n( '%s rule', '%s rules', $count, 'quintaphon-featured-image-autopilot' ),
				number_format_i18n( $count )
			)
		) . '</span><p class="qpifi-help">' . esc_html__( 'Columns: type, value, name, image_id, image_file.', 'quintaphon-featured-image-autopilot' ) . '</p></div><div>';
		$html .= $count ? QP_IFI_UI::button(
			__( 'Download CSV', 'quintaphon-featured-image-autopilot' ),
			array(
				'href'  => $url,
				'icon'  => 'arrow-right',
				'class' => 'primary',
			)
		) : '';
		$html .= '</div></div></div></section>';

		$html .= QP_IFI_UI::card_open( __( 'Import rules', 'quintaphon-featured-image-autopilot' ), __( 'Upload a CSV with the same columns. The value can be an ID, slug or name; the image can be an ID, file name or URL of an image already in this media library. Rows that cannot be matched are skipped.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data"><input type="hidden" name="action" value="qpifi_rules_import">';
		$html .= wp_nonce_field( 'qpifi_rules_import', 'qpifi_nonce', true, false );
		$html .= '<div class="qpifi-card-body"><div class="qpifi-row qpifi-row-stack"><div><span class="qpifi-row-title">' . esc_html__( 'CSV file', 'quintaphon-featured-image-autopilot' ) . '</span></div><div><input type="file" name="qpifi_csv" accept=".csv,text/csv" class="qpifi-file" aria-label="' . esc_attr__( 'CSV file', 'quintaphon-featured-image-autopilot' ) . '"></div></div>';
		$html .= '<div class="qpifi-row qpifi-row-stack"><div><span class="qpifi-row-title">' . esc_html__( 'Existing rules', 'quintaphon-featured-image-autopilot' ) . '</span></div><div class="qpifi-chips">';
		$html .= '<label class="qpifi-chip"><input type="radio" name="qpifi_mode" value="merge" checked><span>' . esc_html__( 'Keep them, the file wins on the same condition', 'quintaphon-featured-image-autopilot' ) . '</span></label>';
		$html .= '<label class="qpifi-chip"><input type="radio" name="qpifi_mode" value="replace"><span>' . esc_html__( 'Replace all rules with the file', 'quintaphon-featured-image-autopilot' ) . '</span></label>';
		$html .= '</div></div></div><footer class="qpifi-card-foot">' . QP_IFI_UI::button(
			__( 'Import', 'quintaphon-featured-image-autopilot' ),
			array(
				'type'  => 'submit',
				'icon'  => 'upload',
				'class' => 'primary',
			)
		) . '</footer></form></section>';
		return $html;
	}

	/**
	 * One CSV field.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function csv_field( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@' ), true ) && ! is_numeric( $value ) ) {
			$value = "'" . $value;
		}
		return '"' . str_replace( '"', '""', $value ) . '"';
	}

	/**
	 * Send the rules as a CSV download.
	 */
	public static function export() {
		self::check_access();
		check_admin_referer( 'qpifi_rules_export', 'qpifi_nonce' );
		$lines = array( 'type,value,name,image_id,image_file' );
		foreach ( QP_IFI_Options::presets()['rules'] as $rule ) {
			$label   = QP_IFI_Presets::value_label( $rule );
			$value   = $rule['value'];
			$term    = 0 === strpos( $rule['type'], 'tax:' ) && taxonomy_exists( substr( $rule['type'], 4 ) ) ? get_term( (int) $rule['value'], substr( $rule['type'], 4 ) ) : null;
			$file    = get_attached_file( (int) $rule['image'] );
			$lines[] = implode(
				',',
				array_map(
					array( __CLASS__, 'csv_field' ),
					array(
						$rule['type'],
						$term instanceof WP_Term ? $term->slug : $value,
						null === $label ? '' : $label,
						(int) $rule['image'],
						$file ? wp_basename( $file ) : '',
					)
				)
			);
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="thumbrule-rules-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo "\xEF\xBB\xBF" . implode( "\r\n", $lines ) . "\r\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file, each field quoted by csv_field().
		exit;
	}

	/**
	 * Rule type from a CSV cell.
	 *
	 * @param string $type Cell.
	 * @return string Valid type or ''.
	 */
	private static function parse_type( $type ) {
		$type = strtolower( trim( $type ) );
		$map  = array(
			'tag'       => 'tax:post_tag',
			'tags'      => 'tax:post_tag',
			'post tag'  => 'tax:post_tag',
			'category'  => 'tax:category',
			'post type' => 'post_type',
			'user'      => 'author',
		);
		if ( isset( $map[ $type ] ) ) {
			$type = $map[ $type ];
		}
		if ( QP_IFI_Options::valid_type( $type ) ) {
			return $type;
		}
		if ( QP_IFI_Options::valid_type( 'tax:' . $type ) ) {
			return 'tax:' . $type;
		}
		return '';
	}

	/**
	 * Stored value of a condition from CSV cells.
	 *
	 * @param string $type  Rule type.
	 * @param string $value Value cell.
	 * @param string $name  Name cell.
	 * @return int|string ID, slug or 0.
	 */
	private static function parse_value( $type, $value, $name ) {
		$value = trim( $value );
		$name  = trim( $name );
		if ( 'post_type' === $type ) {
			foreach ( array( $value, $name ) as $try ) {
				if ( '' !== $try && post_type_exists( sanitize_key( $try ) ) ) {
					return sanitize_key( $try );
				}
			}
			return 0;
		}
		if ( 'author' === $type ) {
			$user = ctype_digit( $value ) ? get_userdata( (int) $value ) : false;
			foreach ( array( 'login', 'slug', 'email' ) as $field ) {
				if ( ! $user && '' !== $value ) {
					$user = get_user_by( $field, $value );
				}
			}
			return $user ? (int) $user->ID : 0;
		}
		$tax = substr( $type, 4 );
		if ( ctype_digit( $value ) ) {
			$term = get_term( (int) $value, $tax );
			if ( $term instanceof WP_Term ) {
				return (int) $term->term_id;
			}
		}
		foreach ( array( array( 'slug', $value ), array( 'name', $value ), array( 'name', $name ), array( 'slug', sanitize_title( $name ) ) ) as $try ) {
			if ( '' === $try[1] ) {
				continue;
			}
			$term = get_term_by( $try[0], $try[1], $tax );
			if ( $term instanceof WP_Term ) {
				return (int) $term->term_id;
			}
		}
		return 0;
	}

	/**
	 * Image ID from CSV cells.
	 *
	 * @param string $id   Image ID cell.
	 * @param string $file File name or URL cell.
	 * @return int
	 */
	private static function parse_image( $id, $file ) {
		$id   = trim( $id );
		$file = trim( $file );
		if ( ctype_digit( $id ) && QP_IFI_Options::is_image( (int) $id ) ) {
			return (int) $id;
		}
		if ( '' === $file ) {
			return 0;
		}
		if ( preg_match( '#^https?://#i', $file ) ) {
			$found = attachment_url_to_postid( $file );
			if ( $found && QP_IFI_Options::is_image( $found ) ) {
				return (int) $found;
			}
			$file = wp_basename( (string) wp_parse_url( $file, PHP_URL_PATH ) );
		}
		$file  = wp_basename( $file );
		$found = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'DESC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one lookup per imported row, run by hand.
				'meta_query'     => array(
					array(
						'key'     => '_wp_attached_file',
						'value'   => '/' . $file,
						'compare' => 'LIKE',
					),
				),
			)
		);
		if ( ! $found ) {
			$found = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_status'    => 'inherit',
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one lookup per imported row, run by hand.
					'meta_key'       => '_wp_attached_file',
					'meta_value'     => $file, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- see above.
				)
			);
		}
		return $found && QP_IFI_Options::is_image( (int) $found[0] ) ? (int) $found[0] : 0;
	}

	/**
	 * Read an uploaded CSV and save its rules.
	 */
	public static function import() {
		self::check_access();
		check_admin_referer( 'qpifi_rules_import', 'qpifi_nonce' );
		$back = array( 'tab' => 'io' );

		// WordPress does not slash $_FILES, and unslashing would break Windows paths. Only the temporary path is used, checked with is_uploaded_file().
		$tmp = isset( $_FILES['qpifi_csv']['tmp_name'] ) ? (string) $_FILES['qpifi_csv']['tmp_name'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		if ( '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			wp_safe_redirect( QP_IFI_Admin::url( 'helper', array_merge( $back, array( 'qpifi_error' => 'file' ) ) ) );
			exit;
		}
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		WP_Filesystem();
		global $wp_filesystem;
		$text = $wp_filesystem ? (string) $wp_filesystem->get_contents( $tmp ) : '';
		$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );
		$rows = array();
		foreach ( preg_split( '/\r\n|\n|\r/', $text ) as $line ) {
			if ( '' !== trim( $line ) ) {
				$rows[] = str_getcsv( $line );
			}
		}
		if ( $rows && isset( $rows[0][0] ) && 'type' === strtolower( trim( $rows[0][0] ) ) ) {
			array_shift( $rows );
		}
		if ( ! $rows ) {
			wp_safe_redirect( QP_IFI_Admin::url( 'helper', array_merge( $back, array( 'qpifi_error' => 'empty' ) ) ) );
			exit;
		}

		$rules   = array();
		$skipped = 0;
		foreach ( $rows as $row ) {
			$row   = array_pad( array_map( 'strval', $row ), 5, '' );
			$type  = self::parse_type( $row[0] );
			$value = '' !== $type ? self::parse_value( $type, ltrim( $row[1], "'" ), ltrim( $row[2], "'" ) ) : 0;
			$image = self::parse_image( $row[3], $row[4] );
			$rule  = $value && $image ? QP_IFI_Options::normalize_rule(
				array(
					'image' => $image,
					'type'  => $type,
					'value' => $value,
				)
			) : null;
			if ( $rule ) {
				$rules[] = $rule;
			} else {
				++$skipped;
			}
		}
		$replace = isset( $_POST['qpifi_mode'] ) && 'replace' === sanitize_key( wp_unslash( $_POST['qpifi_mode'] ) );
		$count   = $rules || ! $replace ? self::merge( $rules, $replace && (bool) $rules ) : 0;
		wp_safe_redirect(
			QP_IFI_Admin::url(
				'helper',
				array_merge(
					$back,
					array(
						'qpifi_imported' => $count,
						'qpifi_skipped'  => $skipped,
					)
				)
			)
		);
		exit;
	}
}
