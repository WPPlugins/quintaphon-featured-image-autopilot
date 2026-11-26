<?php
/**
 * One-time import of data written by version 1 of this plugin (and the even older names it read).
 *
 * This file is the only place that knows the old storage keys. The old options are read, never
 * changed or deleted, so a rollback to version 1 keeps working. Uninstall removes them.
 *
 * @package FeaturedImageAutopilot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads old data once and writes it into the new option names.
 */
final class QP_IFI_Migration {

	/** Old settings options, in priority order. */
	const OLD_SETTINGS = array( 'instant-featured-images-settings', 'quick-featured-images-plus-settings', 'quick-featured-images-settings' );

	/** Old presets options, in priority order. */
	const OLD_PRESETS = array( 'instant-featured-images-defaults', 'quick-featured-images-plus-defaults', 'quick-featured-images-defaults' );

	/** Old per-user rules-per-page meta key. */
	const OLD_PER_PAGE_META = 'qfip_defaults_per_page';

	/**
	 * Run the import when it has not happened on this site yet.
	 */
	public static function maybe_run() {
		if ( get_option( QP_IFI_Options::MIGRATED ) ) {
			return;
		}
		self::run();
	}

	/**
	 * Import old settings and presets into the new options (only where the new option does not exist yet),
	 * then record that the import ran.
	 */
	public static function run() {
		if ( ! is_array( get_option( QP_IFI_Options::SETTINGS, null ) ) ) {
			$old = self::first_filled( self::OLD_SETTINGS );
			if ( $old ) {
				update_option( QP_IFI_Options::SETTINGS, self::convert_settings( $old ), true );
			}
		}
		if ( ! is_array( get_option( QP_IFI_Options::PRESETS, null ) ) ) {
			$old = self::first_filled( self::OLD_PRESETS );
			if ( $old ) {
				update_option( QP_IFI_Options::PRESETS, self::convert_presets( $old ), false );
			}
		}
		QP_IFI_Options::reset_cache();
		update_option( QP_IFI_Options::MIGRATED, QPIFI_VERSION, true );
	}

	/**
	 * First option in the list that holds a non-empty array.
	 *
	 * @param string[] $names Option names.
	 * @return array
	 */
	private static function first_filled( $names ) {
		foreach ( $names as $name ) {
			$value = get_option( $name );
			if ( is_array( $value ) && $value ) {
				return $value;
			}
		}
		return array();
	}

	/**
	 * Old settings: column_thumb_{type} = '1', column_post_list = '1', minimum_role_all_pages.
	 *
	 * @param array $old Old settings array.
	 * @return array New settings.
	 */
	public static function convert_settings( $old ) {
		$new = array(
			'columns'      => array(),
			'media_column' => isset( $old['column_post_list'] ) && '1' === (string) $old['column_post_list'],
			'role'         => isset( $old['minimum_role_all_pages'] ) ? (string) $old['minimum_role_all_pages'] : 'editor',
		);
		foreach ( $old as $key => $value ) {
			if ( '1' === (string) $value && preg_match( '/^column_thumb_([a-z0-9_\-]+)$/', (string) $key, $m ) ) {
				$new['columns'][] = $m[1];
			}
		}
		return QP_IFI_Options::normalize_settings( $new );
	}

	/**
	 * Old presets: switches, post type list, rules (keys ignored, order kept) and two legacy keys.
	 *
	 * Legacy mapping: a valid default_image_id becomes one post type rule per supported post type
	 * that has no post type rule yet, appended last, so it acts as the final fallback like it used to.
	 * The legacy first_image_handling key is not mapped: Replace existing is only ever switched on
	 * when it was stored as on, so hand-picked images are never overwritten by an upgrade.
	 *
	 * @param array $old Old presets array.
	 * @return array New presets.
	 */
	public static function convert_presets( $old ) {
		$new = array(
			'first_image'       => ! empty( $old['use_first_image_as_default'] ),
			'overwrite'         => ! empty( $old['overwrite_automatically'] ),
			'first_image_types' => isset( $old['post_types_1st_image'] ) && is_array( $old['post_types_1st_image'] ) ? array_values( $old['post_types_1st_image'] ) : array(),
			'rules'             => array(),
		);

		$rules = isset( $old['rules'] ) && is_array( $old['rules'] ) ? array_values( $old['rules'] ) : array();
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['id'] ) || empty( $rule['taxonomy'] ) || empty( $rule['matchterm'] ) ) {
				continue;
			}
			$tax = sanitize_key( (string) $rule['taxonomy'] );
			if ( 'post_type' === $tax ) {
				$type = 'post_type';
			} elseif ( 'user' === $tax ) {
				$type = 'author';
			} else {
				$type = 'tax:' . $tax;
			}
			$converted = QP_IFI_Options::normalize_rule(
				array(
					'image' => $rule['id'],
					'type'  => $type,
					'value' => $rule['matchterm'],
				)
			);
			if ( $converted ) {
				$new['rules'][] = $converted;
			}
		}

		if ( ! empty( $old['default_image_id'] ) && QP_IFI_Options::is_image( (int) $old['default_image_id'] ) ) {
			$taken = array();
			foreach ( $new['rules'] as $rule ) {
				if ( 'post_type' === $rule['type'] ) {
					$taken[ $rule['value'] ] = true;
				}
			}
			foreach ( array_keys( QP_IFI_Options::thumbnail_types() ) as $slug ) {
				if ( ! isset( $taken[ $slug ] ) ) {
					$new['rules'][] = array(
						'image' => (int) $old['default_image_id'],
						'type'  => 'post_type',
						'value' => $slug,
					);
				}
			}
		}

		return QP_IFI_Options::normalize_presets( $new );
	}

	/**
	 * Rules per page saved by version 1 for a user. Copied to the new key on first read.
	 *
	 * @param int $user_id User ID.
	 * @return int 0 when nothing usable is stored.
	 */
	public static function legacy_per_page( $user_id ) {
		$value = (int) get_user_meta( $user_id, self::OLD_PER_PAGE_META, true );
		if ( ! in_array( $value, QP_IFI_Options::PER_PAGE_CHOICES, true ) ) {
			return 0;
		}
		update_user_meta( $user_id, QP_IFI_Options::PER_PAGE_META, $value );
		return $value;
	}
}
