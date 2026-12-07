<?php
/**
 * Stored settings and presets: names, shapes, defaults and helpers.
 *
 * @package Thumbrule
 */

defined( 'ABSPATH' ) || exit;

/**
 * Central access to everything the plugin stores.
 */
final class QP_IFI_Options {

	/** Option: settings page values. */
	const SETTINGS = 'qpifi_settings';

	/** Option: automated presets (switches plus the rule list). */
	const PRESETS = 'qpifi_presets';

	/** Option: version string written after the one-time import of old data. */
	const MIGRATED = 'qpifi_migrated';

	/** User meta: rules per page on Automated Presets. */
	const PER_PAGE_META = 'qpifi_rules_per_page';

	/** Transient: cached dashboard numbers. */
	const STATS = 'qpifi_stats';

	/** Transient: show the welcome notice once. */
	const WELCOME = 'qpifi_welcome';

	/** Transient prefix: bulk job, one per user. */
	const JOB = 'qpifi_job_';

	/** Option: saved Bulk Manager tasks. */
	const SAVED_TASKS = 'qpifi_saved_tasks';

	/** User meta: what the last bulk run changed, for Undo. */
	const UNDO_META = 'qpifi_undo';

	/** Post meta on images made by the fallback image feature. */
	const GENERATED_META = '_qpifi_generated';

	/** Object cache group. */
	const CACHE_GROUP = 'qpifi';

	/** Roles the access setting accepts. */
	const ROLES = array( 'administrator', 'editor', 'author' );

	/** Rules per page choices. */
	const PER_PAGE_CHOICES = array( 25, 50, 100 );

	/** Default rules per page. */
	const PER_PAGE_DEFAULT = 50;

	/**
	 * Settings cache for this request.
	 *
	 * @var array|null
	 */
	private static $settings = null;

	/**
	 * Presets cache for this request.
	 *
	 * @var array|null
	 */
	private static $presets = null;

	/**
	 * Drop the per-request caches (after an option changes).
	 */
	public static function reset_cache() {
		self::$settings = null;
		self::$presets  = null;
	}

	/* ------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	/**
	 * Values used before the settings page is saved for the first time.
	 *
	 * @return array
	 */
	public static function settings_defaults() {
		return array(
			'columns'      => array( 'post', 'page' ),
			'media_column' => true,
			'role'         => 'editor',
		);
	}

	/**
	 * Current settings, always in the full shape.
	 *
	 * @return array
	 */
	public static function settings() {
		if ( null === self::$settings ) {
			$saved          = get_option( self::SETTINGS, null );
			self::$settings = is_array( $saved ) ? self::normalize_settings( $saved ) : self::settings_defaults();
		}
		return self::$settings;
	}

	/**
	 * Bring any settings array into the stored shape.
	 *
	 * @param array $in Raw values.
	 * @return array
	 */
	public static function normalize_settings( $in ) {
		$out = array(
			'columns'      => array(),
			'media_column' => ! empty( $in['media_column'] ),
			'role'         => 'editor',
		);
		if ( isset( $in['columns'] ) && is_array( $in['columns'] ) ) {
			foreach ( $in['columns'] as $slug ) {
				$slug = sanitize_key( (string) $slug );
				if ( '' !== $slug && ! in_array( $slug, $out['columns'], true ) ) {
					$out['columns'][] = $slug;
				}
			}
		}
		$role = isset( $in['role'] ) ? sanitize_key( (string) $in['role'] ) : 'editor';
		if ( in_array( $role, self::ROLES, true ) ) {
			$out['role'] = $role;
		}
		return $out;
	}

	/**
	 * Settings API sanitiser: only known keys and values pass.
	 *
	 * @param mixed $in Submitted value.
	 * @return array
	 */
	public static function sanitize_settings( $in ) {
		if ( ! is_array( $in ) ) {
			return self::settings();
		}
		$out            = self::normalize_settings( $in );
		$out['columns'] = array_values( array_intersect( $out['columns'], array_keys( self::column_types() ) ) );
		return $out;
	}

	/**
	 * Post types that can get the featured image column: Posts, Pages, then custom types with thumbnails.
	 *
	 * @return array Slug => label.
	 */
	public static function column_types() {
		$out = array(
			'post' => __( 'Posts', 'quintaphon-featured-image-autopilot' ),
			'page' => __( 'Pages', 'quintaphon-featured-image-autopilot' ),
		);
		foreach ( get_post_types( array( '_builtin' => false, 'show_ui' => true ), 'objects' ) as $slug => $obj ) {
			if ( post_type_supports( $slug, 'thumbnail' ) ) {
				$out[ $slug ] = $obj->labels->name;
			}
		}
		return $out;
	}

	/**
	 * Public post types (no attachments) that support featured images, Posts and Pages first.
	 * Used by the dashboard numbers and the Bulk Manager.
	 *
	 * @return WP_Post_Type[] Slug => object.
	 */
	public static function thumbnail_types() {
		$out = array();
		foreach ( array( 'post', 'page' ) as $slug ) {
			$obj = get_post_type_object( $slug );
			if ( $obj && post_type_supports( $slug, 'thumbnail' ) ) {
				$out[ $slug ] = $obj;
			}
		}
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $slug => $obj ) {
			if ( 'attachment' === $slug || isset( $out[ $slug ] ) || ! post_type_supports( $slug, 'thumbnail' ) ) {
				continue;
			}
			$out[ $slug ] = $obj;
		}
		return $out;
	}

	/**
	 * Capability that opens the Dashboard, Bulk Manager and Automated Presets.
	 *
	 * @return string
	 */
	public static function access_cap() {
		$role = self::settings()['role'];
		if ( 'administrator' === $role ) {
			return 'manage_options';
		}
		if ( 'author' === $role ) {
			return 'publish_posts';
		}
		return 'edit_others_posts';
	}

	/**
	 * Whether the current user may use the plugin pages and column buttons.
	 *
	 * @return bool
	 */
	public static function user_can_access() {
		return current_user_can( self::access_cap() );
	}

	/* ------------------------------------------------------------------
	 * Presets
	 * ------------------------------------------------------------------ */

	/**
	 * Empty presets.
	 *
	 * @return array
	 */
	public static function presets_defaults() {
		return array(
			'first_image'       => false,
			'first_image_types' => array(),
			'overwrite'         => false,
			'fallback'          => false,
			'fallback_bg'       => '#364058',
			'fallback_fg'       => '#ffffff',
			'rules'             => array(),
		);
	}

	/**
	 * Current presets, always in the full shape.
	 *
	 * @return array
	 */
	public static function presets() {
		if ( null === self::$presets ) {
			$saved         = get_option( self::PRESETS, null );
			self::$presets = is_array( $saved ) ? self::normalize_presets( $saved ) : self::presets_defaults();
		}
		return self::$presets;
	}

	/**
	 * Whether the presets have ever been saved (or imported).
	 *
	 * @return bool
	 */
	public static function presets_exist() {
		return is_array( get_option( self::PRESETS, null ) );
	}

	/**
	 * Bring a presets array into the stored shape.
	 *
	 * @param array $in Raw values.
	 * @return array
	 */
	public static function normalize_presets( $in ) {
		$out = self::presets_defaults();

		$out['first_image'] = ! empty( $in['first_image'] );
		$out['overwrite']   = ! empty( $in['overwrite'] );
		$out['fallback']    = ! empty( $in['fallback'] );
		foreach ( array( 'fallback_bg', 'fallback_fg' ) as $key ) {
			$color = isset( $in[ $key ] ) ? sanitize_hex_color( (string) $in[ $key ] ) : '';
			if ( $color ) {
				$out[ $key ] = strtolower( $color );
			}
		}
		if ( isset( $in['first_image_types'] ) && is_array( $in['first_image_types'] ) ) {
			foreach ( $in['first_image_types'] as $slug ) {
				$slug = sanitize_key( (string) $slug );
				if ( '' !== $slug && ! in_array( $slug, $out['first_image_types'], true ) ) {
					$out['first_image_types'][] = $slug;
				}
			}
		}
		if ( isset( $in['rules'] ) && is_array( $in['rules'] ) ) {
			foreach ( $in['rules'] as $rule ) {
				$rule = self::normalize_rule( $rule );
				if ( $rule ) {
					$out['rules'][] = $rule;
				}
			}
		}
		return $out;
	}

	/**
	 * One rule in the stored shape, or null when it is incomplete.
	 *
	 * Shape: image (attachment ID), type (post_type, author or tax:{taxonomy}), value
	 * (post type slug for post_type, otherwise a user or term ID).
	 *
	 * @param mixed $rule Raw rule.
	 * @return array|null
	 */
	public static function normalize_rule( $rule ) {
		if ( ! is_array( $rule ) || ! isset( $rule['image'], $rule['type'], $rule['value'] ) ) {
			return null;
		}
		$image = absint( $rule['image'] );
		$type  = (string) $rule['type'];
		if ( ! $image || ! self::valid_type( $type ) ) {
			return null;
		}
		if ( 'post_type' === $type ) {
			$value = sanitize_key( (string) $rule['value'] );
			if ( '' === $value ) {
				return null;
			}
		} else {
			$value = absint( $rule['value'] );
			if ( ! $value ) {
				return null;
			}
		}
		return array(
			'image' => $image,
			'type'  => $type,
			'value' => $value,
		);
	}

	/**
	 * Whether a rule type string is well formed.
	 *
	 * @param string $type Rule type.
	 * @return bool
	 */
	public static function valid_type( $type ) {
		if ( 'post_type' === $type || 'author' === $type ) {
			return true;
		}
		return 1 === preg_match( '/^tax:[a-z0-9_\-]{1,32}$/', $type );
	}

	/**
	 * Identity of a rule: its condition, regardless of image.
	 *
	 * @param array $rule Stored rule.
	 * @return string
	 */
	public static function rule_key( $rule ) {
		return $rule['type'] . '|' . $rule['value'];
	}

	/**
	 * Store presets. Saving identical data counts as success.
	 *
	 * @param array $presets Presets in any shape.
	 * @return bool
	 */
	public static function save_presets( $presets ) {
		$new = self::normalize_presets( $presets );
		$old = get_option( self::PRESETS, null );
		if ( is_array( $old ) && $old === $new ) {
			return true;
		}
		$ok = update_option( self::PRESETS, $new, false );
		self::reset_cache();
		return (bool) $ok;
	}

	/* ------------------------------------------------------------------
	 * Helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Whether an ID is an attachment with an image MIME type.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public static function is_image( $id ) {
		$id = (int) $id;
		if ( $id <= 0 ) {
			return false;
		}
		$post = get_post( $id );
		return $post && 'attachment' === $post->post_type && 0 === strpos( (string) $post->post_mime_type, 'image/' );
	}

	/**
	 * Whether an attachment record exists for this ID.
	 *
	 * @param int $id Attachment ID.
	 * @return bool
	 */
	public static function attachment_exists( $id ) {
		$id = (int) $id;
		return $id > 0 && 'attachment' === get_post_type( $id );
	}

	/**
	 * Whether a post has a valid featured image under the one plugin-wide definition:
	 * the meta is set and points to an attachment that exists.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function has_valid_thumbnail( $post_id ) {
		return self::attachment_exists( (int) get_post_meta( $post_id, '_thumbnail_id', true ) );
	}

	/**
	 * Saved Bulk Manager tasks.
	 *
	 * @return array ID => array( name, state, created ).
	 */
	public static function saved_tasks() {
		$saved = get_option( self::SAVED_TASKS, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Store the saved Bulk Manager tasks.
	 *
	 * @param array $tasks Tasks.
	 */
	public static function save_tasks( $tasks ) {
		if ( $tasks ) {
			update_option( self::SAVED_TASKS, $tasks, false );
		} else {
			delete_option( self::SAVED_TASKS );
		}
	}

	/**
	 * Rules per page for a user.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	public static function per_page( $user_id ) {
		$value = (int) get_user_meta( $user_id, self::PER_PAGE_META, true );
		if ( ! $value ) {
			$value = QP_IFI_Migration::legacy_per_page( $user_id );
		}
		return in_array( $value, self::PER_PAGE_CHOICES, true ) ? $value : self::PER_PAGE_DEFAULT;
	}
}
