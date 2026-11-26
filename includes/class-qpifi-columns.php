<?php
/**
 * Featured image column and "Without featured image" view on post lists, the "Featured image for"
 * column and the bulk shortcut in the media library.
 *
 * @package FeaturedImageAutopilot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post list and media library integration.
 */
final class QP_IFI_Columns {

	/** Column key on post lists. */
	const COLUMN = 'qpifi_image';

	/** Column key in the media library. */
	const MEDIA_COLUMN = 'qpifi_featured_in';

	/** Query flag of the "Without featured image" view. */
	const MISSING_FLAG = 'qpifi_missing';

	/** Version 1 name of the same flag, still accepted for old bookmarks. */
	const MISSING_FLAG_OLD = 'ifi_missing';

	/**
	 * Thumbnail cache primed for this list already.
	 *
	 * @var bool
	 */
	private static $primed = false;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'current_screen', array( __CLASS__, 'on_screen' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'pre_get_posts' ) );
		add_action( 'wp_ajax_qpifi_column_set', array( __CLASS__, 'ajax_set' ) );
		add_action( 'wp_ajax_qpifi_column_remove', array( __CLASS__, 'ajax_remove' ) );
		add_filter( 'media_row_actions', array( __CLASS__, 'media_row_action' ), 10, 2 );
	}

	/**
	 * Post type of the current list screen when the column is switched on for it.
	 *
	 * @param WP_Screen $screen Screen.
	 * @return bool
	 */
	private static function column_on( $screen ) {
		return 'edit' === $screen->base && in_array( $screen->post_type, QP_IFI_Options::settings()['columns'], true ) && post_type_supports( $screen->post_type, 'thumbnail' );
	}

	/**
	 * Whether the "Without featured image" view is requested.
	 *
	 * @return bool
	 */
	public static function missing_view() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		return ( isset( $_GET[ self::MISSING_FLAG ] ) && '1' === sanitize_key( wp_unslash( $_GET[ self::MISSING_FLAG ] ) ) )
			|| ( isset( $_GET[ self::MISSING_FLAG_OLD ] ) && '1' === sanitize_key( wp_unslash( $_GET[ self::MISSING_FLAG_OLD ] ) ) );
		// phpcs:enable
	}

	/**
	 * Attach list hooks for the screen being loaded.
	 *
	 * @param WP_Screen $screen Screen.
	 */
	public static function on_screen( $screen ) {
		if ( 'upload' === $screen->base ) {
			if ( QP_IFI_Options::settings()['media_column'] ) {
				add_filter( 'manage_media_columns', array( __CLASS__, 'media_columns' ) );
				add_action( 'manage_media_custom_column', array( __CLASS__, 'media_cell' ), 10, 2 );
				add_action( 'admin_enqueue_scripts', array( __CLASS__, 'media_assets' ) );
			}
			return;
		}
		if ( 'edit' !== $screen->base || ! post_type_supports( $screen->post_type, 'thumbnail' ) ) {
			return;
		}

		add_filter( 'views_' . $screen->id, array( __CLASS__, 'views' ) );
		if ( self::missing_view() ) {
			add_action( 'admin_notices', array( __CLASS__, 'missing_notice' ) );
		}

		if ( self::column_on( $screen ) ) {
			add_filter( 'manage_' . $screen->post_type . '_posts_columns', array( __CLASS__, 'columns' ) );
			add_action( 'manage_' . $screen->post_type . '_posts_custom_column', array( __CLASS__, 'cell' ), 10, 2 );
			add_filter( 'manage_' . $screen->id . '_sortable_columns', array( __CLASS__, 'sortable' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'list_assets' ) );
		}
	}

	/**
	 * Column script and styles on post lists, with the core media modal.
	 */
	public static function list_assets() {
		wp_enqueue_media();
		wp_enqueue_style( 'qpifi-columns', QPIFI_URL . 'assets/css/columns.css', array(), QPIFI_VERSION );
		wp_enqueue_script( 'qpifi-columns', QPIFI_URL . 'assets/js/columns.js', array( 'jquery' ), QPIFI_VERSION, true );
		wp_localize_script(
			'qpifi-columns',
			'QPIFI',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'qpifi_column' ),
				'i18n'  => array(
					'use'        => __( 'Use this image', 'quintaphon-featured-image-autopilot' ),
					'notAdded'   => __( 'Image not set. Try again.', 'quintaphon-featured-image-autopilot' ),
					'notUpdated' => __( 'Not updated. Try again.', 'quintaphon-featured-image-autopilot' ),
					'notAllowed' => __( 'Not allowed.', 'quintaphon-featured-image-autopilot' ),
					'removed'    => __( 'Removed', 'quintaphon-featured-image-autopilot' ),
				),
			)
		);
	}

	/**
	 * Small styles for the media library column.
	 */
	public static function media_assets() {
		wp_enqueue_style( 'qpifi-columns', QPIFI_URL . 'assets/css/columns.css', array(), QPIFI_VERSION );
	}

	/**
	 * Add the column after the title.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out[ self::COLUMN ] = __( 'Featured image', 'quintaphon-featured-image-autopilot' );
			}
		}
		if ( ! isset( $out[ self::COLUMN ] ) ) {
			$out[ self::COLUMN ] = __( 'Featured image', 'quintaphon-featured-image-autopilot' );
		}
		return $out;
	}

	/**
	 * Make the column sortable.
	 *
	 * @param array $columns Sortable columns.
	 * @return array
	 */
	public static function sortable( $columns ) {
		$columns[ self::COLUMN ] = self::COLUMN;
		return $columns;
	}

	/**
	 * Print one cell. The first call primes the thumbnail cache for the whole list page.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function cell( $column, $post_id ) {
		if ( self::COLUMN !== $column ) {
			return;
		}
		if ( ! self::$primed ) {
			self::$primed = true;
			update_post_thumbnail_cache();
		}
		QP_IFI_UI::out( self::cell_html( (int) $post_id ) );
	}

	/**
	 * Cell markup for a post, in one of five states.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $note    Optional small note under the tile.
	 * @return string
	 */
	public static function cell_html( $post_id, $note = '' ) {
		$thumb = (int) get_post_meta( $post_id, '_thumbnail_id', true );
		$title = get_the_title( $post_id );
		$title = '' !== $title ? $title : __( '(no title)', 'quintaphon-featured-image-autopilot' );
		$can   = QP_IFI_Options::user_can_access() && current_user_can( 'edit_post', $post_id );
		$html  = '<div class="qpifi-cell" data-post="' . esc_attr( $post_id ) . '">';

		if ( $thumb ) {
			$img = QP_IFI_Options::attachment_exists( $thumb ) ? wp_get_attachment_image(
				$thumb,
				'medium',
				false,
				array(
					'class'    => 'qpifi-tile-img',
					'loading'  => 'lazy',
					'decoding' => 'async',
					'alt'      => '',
					'sizes'    => '72px',
				)
			) : '';

			if ( $img ) {
				$image_title = get_the_title( $thumb );
				if ( $can ) {
					/* translators: %s: post title. */
					$label = sprintf( __( 'Change image of "%s"', 'quintaphon-featured-image-autopilot' ), $title );
					$html .= '<button type="button" class="qpifi-tile is-image qpifi-pick" data-label="' . esc_attr__( 'Change image', 'quintaphon-featured-image-autopilot' ) . '" title="' . esc_attr( $image_title ) . '" aria-label="' . esc_attr( $label ) . '">' . $img . '<span class="qpifi-tile-over">' . QP_IFI_UI::icon( 'swap', 20 ) . '</span></button>';
					$html .= '<div class="qpifi-cell-actions">';
					$edit  = current_user_can( 'edit_post', $thumb ) ? get_edit_post_link( $thumb ) : '';
					if ( $edit ) {
						/* translators: %s: image title. */
						$html .= '<a class="qpifi-mini" href="' . esc_url( $edit ) . '" title="' . esc_attr( sprintf( __( 'Edit image "%s"', 'quintaphon-featured-image-autopilot' ), $image_title ) ) . '" aria-label="' . esc_attr( sprintf( __( 'Edit image "%s"', 'quintaphon-featured-image-autopilot' ), $image_title ) ) . '">' . QP_IFI_UI::icon( 'pencil', 14 ) . '</a>';
					}
					/* translators: %s: post title. */
					$remove = sprintf( __( 'Remove featured image of "%s"', 'quintaphon-featured-image-autopilot' ), $title );
					$html  .= '<button type="button" class="qpifi-mini is-danger qpifi-remove" title="' . esc_attr( $remove ) . '" aria-label="' . esc_attr( $remove ) . '">' . QP_IFI_UI::icon( 'trash', 14 ) . '</button></div>';
				} else {
					$html .= '<span class="qpifi-tile is-image" title="' . esc_attr( $image_title ) . '">' . $img . '</span>';
				}
			} else {
				$html .= '<span class="qpifi-tile is-broken" title="' . esc_attr__( 'The featured image no longer exists.', 'quintaphon-featured-image-autopilot' ) . '">' . QP_IFI_UI::icon( 'alert', 18 ) . '<span>' . esc_html__( 'File missing', 'quintaphon-featured-image-autopilot' ) . '</span></span>';
				if ( $can ) {
					/* translators: %s: post title. */
					$set = sprintf( __( 'Set featured image of "%s"', 'quintaphon-featured-image-autopilot' ), $title );
					/* translators: %s: post title. */
					$del   = sprintf( __( 'Delete the broken image reference of "%s"', 'quintaphon-featured-image-autopilot' ), $title );
					$html .= '<div class="qpifi-cell-actions"><button type="button" class="qpifi-mini qpifi-pick" data-label="' . esc_attr__( 'Set featured image', 'quintaphon-featured-image-autopilot' ) . '" title="' . esc_attr( $set ) . '" aria-label="' . esc_attr( $set ) . '">' . QP_IFI_UI::icon( 'plus', 14 ) . '</button>';
					$html .= '<button type="button" class="qpifi-mini is-danger qpifi-remove" title="' . esc_attr( $del ) . '" aria-label="' . esc_attr( $del ) . '">' . QP_IFI_UI::icon( 'trash', 14 ) . '</button></div>';
				}
			}
		} elseif ( $can ) {
			/* translators: %s: post title. */
			$set   = sprintf( __( 'Set featured image of "%s"', 'quintaphon-featured-image-autopilot' ), $title );
			$html .= '<button type="button" class="qpifi-tile is-empty qpifi-pick" data-label="' . esc_attr__( 'Set featured image', 'quintaphon-featured-image-autopilot' ) . '" title="' . esc_attr( $set ) . '" aria-label="' . esc_attr( $set ) . '">' . QP_IFI_UI::icon( 'plus', 18 ) . '<span>' . esc_html__( 'Set image', 'quintaphon-featured-image-autopilot' ) . '</span></button>';
		} else {
			$html .= '<span class="qpifi-tile is-empty is-static"><span>' . esc_html__( 'No image', 'quintaphon-featured-image-autopilot' ) . '</span></span>';
		}

		if ( '' !== $note ) {
			$html .= '<span class="qpifi-cell-note">' . esc_html( $note ) . '</span>';
		}
		return $html . '</div>';
	}

	/**
	 * Common checks of the column requests. Ends the request on failure.
	 *
	 * @return int Post ID.
	 */
	private static function ajax_post_id() {
		if ( ! check_ajax_referer( 'qpifi_column', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'quintaphon-featured-image-autopilot' ) ), 403 );
		}
		$post_id = isset( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! get_post( $post_id ) || ! QP_IFI_Options::user_can_access() || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'quintaphon-featured-image-autopilot' ) ), 403 );
		}
		return $post_id;
	}

	/**
	 * Set the featured image from the list.
	 */
	public static function ajax_set() {
		$post_id = self::ajax_post_id();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in ajax_post_id().
		$image = isset( $_POST['attachment_id'] ) ? absint( wp_unslash( $_POST['attachment_id'] ) ) : 0;
		if ( ! QP_IFI_Options::is_image( $image ) ) {
			wp_send_json_error( array( 'message' => __( 'Image not set. Try again.', 'quintaphon-featured-image-autopilot' ) ) );
		}
		if ( (int) get_post_meta( $post_id, '_thumbnail_id', true ) !== $image && ! set_post_thumbnail( $post_id, $image ) ) {
			wp_send_json_error( array( 'message' => __( 'Image not set. Try again.', 'quintaphon-featured-image-autopilot' ) ) );
		}
		wp_send_json_success( array( 'html' => self::cell_html( $post_id ) ) );
	}

	/**
	 * Remove the featured image (or a broken reference) from the list.
	 */
	public static function ajax_remove() {
		$post_id = self::ajax_post_id();
		delete_post_thumbnail( $post_id );
		if ( '' !== (string) get_post_meta( $post_id, '_thumbnail_id', true ) ) {
			wp_send_json_error( array( 'message' => __( 'Not updated. Try again.', 'quintaphon-featured-image-autopilot' ) ) );
		}
		wp_send_json_success( array( 'html' => self::cell_html( $post_id, __( 'Removed', 'quintaphon-featured-image-autopilot' ) ) ) );
	}

	/* ------------------------------------------------------------------
	 * Sorting and the "Without featured image" view
	 * ------------------------------------------------------------------ */

	/**
	 * Main list query: image sorting and the missing view.
	 *
	 * @param WP_Query $query Query.
	 */
	public static function pre_get_posts( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || wp_doing_ajax() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit' !== $screen->base ) {
			return;
		}
		if ( self::COLUMN === $query->get( 'orderby' ) ) {
			add_filter( 'posts_orderby', array( __CLASS__, 'orderby' ), 10, 2 );
		}
		if ( self::missing_view() && post_type_supports( $screen->post_type, 'thumbnail' ) ) {
			$query->set( 'post_status', 'publish' );
			add_filter( 'posts_where', array( __CLASS__, 'where_missing' ), 10, 2 );
		}
	}

	/**
	 * Order by attachment ID; posts without an image come last in both directions.
	 *
	 * @param string   $orderby ORDER BY clause.
	 * @param WP_Query $query   Query.
	 * @return string
	 */
	public static function orderby( $orderby, $query ) {
		global $wpdb;
		if ( ! $query->is_main_query() ) {
			return $orderby;
		}
		remove_filter( 'posts_orderby', array( __CLASS__, 'orderby' ), 10 );
		$dir = 'ASC' === strtoupper( (string) $query->get( 'order' ) ) ? 'ASC' : 'DESC';
		$sub = "(SELECT CAST(MAX(qpifi_m.meta_value) AS UNSIGNED) FROM {$wpdb->postmeta} qpifi_m WHERE qpifi_m.post_id = {$wpdb->posts}.ID AND qpifi_m.meta_key = '_thumbnail_id')";
		return "IFNULL({$sub}, 0) = 0 ASC, {$sub} {$dir}, {$wpdb->posts}.ID {$dir}";
	}

	/**
	 * Only posts whose featured image meta is missing or points to an attachment that does not exist.
	 *
	 * @param string   $where WHERE clause.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public static function where_missing( $where, $query ) {
		if ( ! $query->is_main_query() ) {
			return $where;
		}
		remove_filter( 'posts_where', array( __CLASS__, 'where_missing' ), 10 );
		return $where . ' AND ' . self::missing_sql();
	}

	/**
	 * SQL condition for "no valid featured image" on the posts table.
	 *
	 * @return string
	 */
	public static function missing_sql() {
		global $wpdb;
		return "NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} qpifi_t INNER JOIN {$wpdb->posts} qpifi_a ON qpifi_a.ID = CAST(qpifi_t.meta_value AS UNSIGNED) AND qpifi_a.post_type = 'attachment' WHERE qpifi_t.post_id = {$wpdb->posts}.ID AND qpifi_t.meta_key = '_thumbnail_id')";
	}

	/**
	 * Add the "Without featured image (N)" link to the status views.
	 *
	 * @param array $views Views.
	 * @return array
	 */
	public static function views( $views ) {
		$screen = get_current_screen();
		$type   = $screen ? $screen->post_type : 'post';
		$stats  = QP_IFI_Stats::get();
		$count  = isset( $stats['types'][ $type ] ) ? (int) $stats['types'][ $type ]['missing'] : 0;
		$active = self::missing_view();
		if ( ! $count && ! $active ) {
			return $views;
		}
		if ( $active ) {
			foreach ( $views as $key => $link ) {
				$views[ $key ] = str_replace( array( ' class="current"', ' aria-current="page"' ), '', $link );
			}
		}
		$url = add_query_arg(
			array(
				'post_type'        => $type,
				self::MISSING_FLAG => '1',
			),
			admin_url( 'edit.php' )
		);

		$views[ self::MISSING_FLAG ] = sprintf(
			'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
			esc_url( $url ),
			$active ? ' class="current" aria-current="page"' : '',
			esc_html__( 'Without featured image', 'quintaphon-featured-image-autopilot' ),
			esc_html( number_format_i18n( $count ) )
		);
		return $views;
	}

	/**
	 * Notice at the top of the missing view.
	 */
	public static function missing_notice() {
		$screen = get_current_screen();
		$type   = $screen ? $screen->post_type : 'post';
		$obj    = get_post_type_object( $type );
		$label  = $obj ? $obj->labels->name : $type;
		$all    = add_query_arg( 'post_type', $type, admin_url( 'edit.php' ) );
		$hint   = QP_IFI_Options::user_can_access()
			? __( 'Set images here with the Featured image column, or fill them all at once with the Bulk Manager.', 'quintaphon-featured-image-autopilot' )
			: '';
		printf(
			'<div class="notice notice-info"><p>%1$s %2$s <a href="%3$s">%4$s</a></p></div>',
			/* translators: %s: post type name, for example Posts. */
			esc_html( sprintf( __( 'Showing published %s without a featured image.', 'quintaphon-featured-image-autopilot' ), $label ) ),
			esc_html( $hint ),
			esc_url( $all ),
			esc_html__( 'Show all', 'quintaphon-featured-image-autopilot' )
		);
	}

	/* ------------------------------------------------------------------
	 * Media library
	 * ------------------------------------------------------------------ */

	/**
	 * Add the "Featured image for" column.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function media_columns( $columns ) {
		$columns[ self::MEDIA_COLUMN ] = __( 'Featured image for', 'quintaphon-featured-image-autopilot' );
		return $columns;
	}

	/**
	 * Posts that use an attachment as featured image, cached for a minute.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return int[]
	 */
	public static function featured_in( $attachment_id ) {
		global $wpdb;
		$key = 'featured_in_' . (int) $attachment_id;
		$ids = wp_cache_get( $key, QP_IFI_Options::CACHE_GROUP );
		if ( false === $ids ) {
			$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- cached right below.
				$wpdb->prepare(
					"SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = '_thumbnail_id' AND m.meta_value = %s AND p.post_type NOT IN ('revision', 'attachment') AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit') ORDER BY m.post_id DESC LIMIT 50",
					(string) (int) $attachment_id
				)
			);
			$ids = array_map( 'intval', (array) $ids );
			wp_cache_set( $key, $ids, QP_IFI_Options::CACHE_GROUP, MINUTE_IN_SECONDS );
		}
		return $ids;
	}

	/**
	 * Print the media library cell.
	 *
	 * @param string $column        Column key.
	 * @param int    $attachment_id Attachment ID.
	 */
	public static function media_cell( $column, $attachment_id ) {
		if ( self::MEDIA_COLUMN !== $column ) {
			return;
		}
		$links = array();
		foreach ( self::featured_in( (int) $attachment_id ) as $post_id ) {
			if ( ! current_user_can( 'edit_post', $post_id ) ) {
				continue;
			}
			$title   = get_the_title( $post_id );
			$links[] = '<a href="' . esc_url( (string) get_edit_post_link( $post_id ) ) . '">' . esc_html( '' !== $title ? $title : __( '(no title)', 'quintaphon-featured-image-autopilot' ) ) . '</a>';
		}
		if ( ! $links ) {
			return;
		}
		if ( 1 === count( $links ) ) {
			echo wp_kses_post( $links[0] );
			return;
		}
		echo wp_kses_post( '<ul class="qpifi-featured-in"><li>' . implode( '</li><li>', $links ) . '</li></ul>' );
	}

	/**
	 * "Bulk set as featured image" row action on images in the media library list view.
	 *
	 * @param array   $actions Row actions.
	 * @param WP_Post $post    Attachment.
	 * @return array
	 */
	public static function media_row_action( $actions, $post ) {
		if ( ! $post instanceof WP_Post || ! QP_IFI_Options::is_image( $post->ID ) || ! current_theme_supports( 'post-thumbnails' ) || ! QP_IFI_Options::user_can_access() ) {
			return $actions;
		}
		$actions['qpifi_bulk'] = '<a href="' . esc_url( QP_IFI_Bulk::shortcut_url( $post->ID ) ) . '">' . esc_html__( 'Bulk set as featured image', 'quintaphon-featured-image-autopilot' ) . '</a>';
		return $actions;
	}
}
