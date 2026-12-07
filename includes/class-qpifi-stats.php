<?php
/**
 * Dashboard numbers: coverage of featured images on published content, cached for ten minutes.
 *
 * @package Thumbrule
 */

defined( 'ABSPATH' ) || exit;

/**
 * Computes and caches the numbers, and drops the cache when anything relevant changes.
 */
final class QP_IFI_Stats {

	/**
	 * While true, flushes are remembered and done once on resume (bulk batches).
	 *
	 * @var bool
	 */
	private static $paused = false;

	/**
	 * A flush was requested while paused.
	 *
	 * @var bool
	 */
	private static $pending = false;

	/**
	 * Register the cache-busting hooks. Runs on every request type.
	 */
	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'flush' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 10, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_meta' ), 10, 3 );
		add_action( 'add_option_' . QP_IFI_Options::PRESETS, array( __CLASS__, 'flush' ) );
		add_action( 'update_option_' . QP_IFI_Options::PRESETS, array( __CLASS__, 'flush' ) );
		add_action( 'delete_option_' . QP_IFI_Options::PRESETS, array( __CLASS__, 'flush' ) );
	}

	/**
	 * Status change of any post.
	 *
	 * @param string $new_status New status.
	 * @param string $old_status Old status.
	 */
	public static function on_transition( $new_status, $old_status ) {
		if ( $new_status !== $old_status ) {
			self::flush();
		}
	}

	/**
	 * Post meta change: only the featured image key matters.
	 *
	 * @param mixed  $meta_id   Meta ID(s).
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 */
	public static function on_meta( $meta_id, $object_id, $meta_key ) {
		if ( '_thumbnail_id' === $meta_key ) {
			self::flush();
		}
	}

	/**
	 * Drop the cached numbers (or remember to while paused).
	 */
	public static function flush() {
		if ( self::$paused ) {
			self::$pending = true;
			return;
		}
		delete_transient( QP_IFI_Options::STATS );
	}

	/**
	 * Hold flushes until resume().
	 */
	public static function pause() {
		self::$paused  = true;
		self::$pending = false;
	}

	/**
	 * Release held flushes with a single flush.
	 */
	public static function resume() {
		self::$paused = false;
		if ( self::$pending ) {
			self::$pending = false;
			self::flush();
		}
	}

	/**
	 * Cached numbers.
	 *
	 * @return array
	 */
	public static function get() {
		$stats = get_transient( QP_IFI_Options::STATS );
		if ( ! is_array( $stats ) || ! isset( $stats['types'], $stats['coverage'], $stats['cats'] ) ) {
			$stats = self::compute();
			set_transient( QP_IFI_Options::STATS, $stats, 10 * MINUTE_IN_SECONDS );
		}
		return $stats;
	}

	/**
	 * Count published items with and without a featured image, per post type.
	 *
	 * @return array total, with, without, coverage, types (slug => label, total, missing; most missing first), rules, auto.
	 */
	public static function compute() {
		global $wpdb;

		$types = QP_IFI_Options::thumbnail_types();
		$with  = array();
		if ( $types ) {
			$slugs = array_keys( $types );
			$ph    = implode( ', ', array_fill( 0, count( $slugs ), '%s' ) );
			// Featured image meta that points to an existing attachment, grouped by post type. Cached by the caller.
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					"SELECT p.post_type AS type, COUNT(DISTINCT p.ID) AS n FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_thumbnail_id' INNER JOIN {$wpdb->posts} a ON a.ID = CAST(m.meta_value AS UNSIGNED) AND a.post_type = 'attachment' WHERE p.post_status = 'publish' AND p.post_type IN ($ph) GROUP BY p.post_type",
					$slugs
				)
			);
			foreach ( (array) $rows as $row ) {
				$with[ $row->type ] = (int) $row->n;
			}
		}

		$out = array(
			'total'    => 0,
			'with'     => 0,
			'without'  => 0,
			'coverage' => 0.0,
			'types'    => array(),
			'rules'    => 0,
			'auto'     => false,
			'cats'     => array(),
		);
		foreach ( $types as $slug => $obj ) {
			$counts = wp_count_posts( $slug );
			$total  = isset( $counts->publish ) ? (int) $counts->publish : 0;
			$has    = isset( $with[ $slug ] ) ? min( $with[ $slug ], $total ) : 0;
			$miss   = max( 0, $total - $has );

			$out['total']        += $total;
			$out['with']         += $has;
			$out['without']      += $miss;
			$out['types'][ $slug ] = array(
				'label'    => $obj->labels->name,
				'singular' => $obj->labels->singular_name,
				'total'    => $total,
				'missing'  => $miss,
			);
		}
		uasort(
			$out['types'],
			function ( $a, $b ) {
				return $b['missing'] - $a['missing'];
			}
		);

		$out['coverage'] = self::coverage( $out['with'], $out['total'] );

		if ( isset( $types['post'] ) ) {
			// Published posts without a usable featured image, per category, the ten largest. Cached by the caller.
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				"SELECT tt.term_id AS id, COUNT(DISTINCT p.ID) AS n FROM {$wpdb->posts} p INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'category' WHERE p.post_status = 'publish' AND p.post_type = 'post' AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} a ON a.ID = CAST(m.meta_value AS UNSIGNED) AND a.post_type = 'attachment' WHERE m.post_id = p.ID AND m.meta_key = '_thumbnail_id') GROUP BY tt.term_id ORDER BY n DESC LIMIT 10"
			);
			foreach ( (array) $rows as $row ) {
				$out['cats'][ (int) $row->id ] = (int) $row->n;
			}
		}

		$presets      = QP_IFI_Options::presets();
		$out['rules'] = count( $presets['rules'] );
		$out['auto']  = $out['rules'] > 0 || $presets['first_image'];
		return $out;
	}

	/**
	 * Coverage percent: 100 only when nothing is missing, otherwise rounded down to one decimal and at most 99.9.
	 *
	 * @param int $with  Items with an image.
	 * @param int $total All items.
	 * @return float
	 */
	public static function coverage( $with, $total ) {
		if ( $total <= 0 ) {
			return 0.0;
		}
		if ( $with >= $total ) {
			return 100.0;
		}
		return min( 99.9, floor( $with / $total * 1000 ) / 10 );
	}

	/**
	 * Locale formatted percent: no decimals for whole numbers, one otherwise.
	 *
	 * @param float $value Percent.
	 * @return string
	 */
	public static function format_percent( $value ) {
		$decimals = abs( $value - round( $value ) ) < 0.001 ? 0 : 1;
		/* translators: %s: a number. */
		return sprintf( __( '%s%%', 'quintaphon-featured-image-autopilot' ), number_format_i18n( $value, $decimals ) );
	}
}
