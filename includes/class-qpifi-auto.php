<?php
/**
 * Automated Presets at work: give a post its featured image when it is saved.
 *
 * Runs on every request type (admin, REST, front end, cron), because posts are saved everywhere.
 *
 * @package Thumbrule
 */

defined( 'ABSPATH' ) || exit;

/**
 * Picks and sets the image after a save, and keeps the rules clean when an image is deleted.
 */
final class QP_IFI_Auto {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_after_insert_post', array( __CLASS__, 'on_save' ), 20, 2 );
		add_action( 'delete_attachment', array( __CLASS__, 'on_delete_attachment' ) );
	}

	/**
	 * After a post, its terms and its meta are stored.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function on_save( $post_id, $post = null ) {
		if ( ! $post instanceof WP_Post ) {
			$post = get_post( $post_id );
		}
		if ( ! $post || wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( in_array( $post->post_status, array( 'auto-draft', 'trash', 'inherit' ), true ) || ! post_type_supports( $post->post_type, 'thumbnail' ) ) {
			return;
		}
		$presets = QP_IFI_Options::presets();
		if ( ! $presets['rules'] && ! $presets['first_image'] && ! $presets['fallback'] ) {
			return;
		}
		$current = get_post_meta( $post->ID, '_thumbnail_id', true );
		if ( ! empty( $current ) && ! $presets['overwrite'] ) {
			return;
		}
		$image = self::pick( $post, $presets );
		if ( ! $image && $presets['fallback'] && ! QP_IFI_Options::has_valid_thumbnail( $post->ID ) && 'publish' === $post->post_status ) {
			$image = QP_IFI_Fallback::create( $post, $presets );
		}
		if ( $image && (int) $current !== $image ) {
			set_post_thumbnail( $post, $image );
		}
	}

	/**
	 * Step by step account of what a save would do for a post, for "Test a post".
	 *
	 * @param WP_Post $post    Post.
	 * @param array   $presets Presets.
	 * @return array steps (each: label, state ok|skip|off|none, text, image, rule), image, current, changes.
	 */
	public static function explain( $post, $presets ) {
		$steps   = array();
		$current = (int) get_post_meta( $post->ID, '_thumbnail_id', true );
		$winner  = 0;

		// First content image.
		if ( ! $presets['first_image'] ) {
			$steps[] = array( 'first', 'off', 0, null );
		} elseif ( $presets['first_image_types'] && ! in_array( $post->post_type, $presets['first_image_types'], true ) ) {
			$steps[] = array( 'first', 'skip', 0, null );
		} else {
			$found   = self::first_content_image( $post->post_content );
			$steps[] = array( 'first', $found ? 'ok' : 'none', $found, null );
			$winner  = $found;
		}

		$kinds = array(
			'custom'    => array(),
			'post_tag'  => array(),
			'category'  => array(),
			'author'    => array(),
			'post_type' => array(),
		);
		foreach ( $presets['rules'] as $rule ) {
			if ( 'author' === $rule['type'] || 'post_type' === $rule['type'] ) {
				$kinds[ $rule['type'] ][] = $rule;
				continue;
			}
			$tax = substr( $rule['type'], 4 );
			$kinds[ 'post_tag' === $tax || 'category' === $tax ? $tax : 'custom' ][] = $rule;
		}
		$terms = array();
		foreach ( $kinds as $kind => $rules ) {
			$hit = null;
			foreach ( $rules as $rule ) {
				if ( self::matches( $post, $rule, $terms ) && QP_IFI_Options::is_image( $rule['image'] ) ) {
					$hit = $rule;
					break;
				}
			}
			if ( $winner ) {
				$steps[] = array( $kind, $hit ? 'skip' : 'none', $hit ? (int) $hit['image'] : 0, $hit );
			} else {
				$steps[] = array( $kind, $hit ? 'ok' : 'none', $hit ? (int) $hit['image'] : 0, $hit );
				if ( $hit ) {
					$winner = (int) $hit['image'];
				}
			}
		}

		$has = QP_IFI_Options::has_valid_thumbnail( $post->ID );
		if ( ! $winner ) {
			$steps[] = array( 'fallback', $presets['fallback'] ? ( $has ? 'skip' : 'ok' ) : 'off', 0, null );
		}
		$changes = $winner ? ( ( ! $has || $presets['overwrite'] ) && $winner !== $current ) : ( $presets['fallback'] && ! $has );
		return array(
			'steps'   => $steps,
			'image'   => $winner,
			'current' => $has ? $current : 0,
			'changes' => $changes,
		);
	}

	/**
	 * The fixed cascade: first content image, custom taxonomies, tags, categories, authors, post types.
	 *
	 * @param WP_Post $post    Post.
	 * @param array   $presets Presets.
	 * @return int Attachment ID or 0.
	 */
	public static function pick( $post, $presets ) {
		if ( $presets['first_image'] && ( ! $presets['first_image_types'] || in_array( $post->post_type, $presets['first_image_types'], true ) ) ) {
			$image = self::first_content_image( $post->post_content );
			if ( $image ) {
				return $image;
			}
		}

		$kinds = array(
			'custom'    => array(),
			'post_tag'  => array(),
			'category'  => array(),
			'author'    => array(),
			'post_type' => array(),
		);
		foreach ( $presets['rules'] as $rule ) {
			if ( 'author' === $rule['type'] || 'post_type' === $rule['type'] ) {
				$kinds[ $rule['type'] ][] = $rule;
				continue;
			}
			$tax = substr( $rule['type'], 4 );
			if ( 'post_tag' === $tax || 'category' === $tax ) {
				$kinds[ $tax ][] = $rule;
			} else {
				$kinds['custom'][] = $rule;
			}
		}

		$terms = array();
		foreach ( $kinds as $kind => $rules ) {
			foreach ( $rules as $rule ) {
				if ( ! self::matches( $post, $rule, $terms ) ) {
					continue;
				}
				if ( QP_IFI_Options::is_image( $rule['image'] ) ) {
					return (int) $rule['image'];
				}
			}
		}
		return 0;
	}

	/**
	 * Whether a rule's condition is true for a post. Terms are looked up once per taxonomy.
	 *
	 * @param WP_Post $post  Post.
	 * @param array   $rule  Rule.
	 * @param array   $terms Term ID cache by taxonomy, filled as needed.
	 * @return bool
	 */
	private static function matches( $post, $rule, &$terms ) {
		if ( 'post_type' === $rule['type'] ) {
			return $post->post_type === $rule['value'];
		}
		if ( 'author' === $rule['type'] ) {
			return (int) $post->post_author === (int) $rule['value'];
		}
		$tax = substr( $rule['type'], 4 );
		if ( ! isset( $terms[ $tax ] ) ) {
			$terms[ $tax ] = array();
			if ( taxonomy_exists( $tax ) ) {
				$found = get_the_terms( $post, $tax );
				if ( is_array( $found ) ) {
					$terms[ $tax ] = array_map( 'intval', wp_list_pluck( $found, 'term_id' ) );
				}
			}
		}
		return in_array( (int) $rule['value'], $terms[ $tax ], true );
	}

	/**
	 * First image in the raw content that is in the media library.
	 *
	 * @param string $content Post content.
	 * @return int Attachment ID or 0.
	 */
	public static function first_content_image( $content ) {
		if ( ! is_string( $content ) || false === stripos( $content, '<img' ) ) {
			return 0;
		}
		if ( ! preg_match_all( '/<img\s[^>]*>/i', $content, $tags ) ) {
			return 0;
		}
		foreach ( $tags[0] as $tag ) {
			if ( preg_match( '/\sclass\s*=\s*["\'][^"\']*\bwp-image-(\d+)\b/i', $tag, $m ) && QP_IFI_Options::is_image( (int) $m[1] ) ) {
				return (int) $m[1];
			}
			if ( ! preg_match( '/\ssrc\s*=\s*["\']([^"\']+)["\']/i', $tag, $m ) ) {
				continue;
			}
			$id = self::attachment_from_url( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
			if ( $id ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Media library attachment for an image URL, also for a resized copy or a root-relative path.
	 *
	 * @param string $url Image URL.
	 * @return int Attachment ID or 0.
	 */
	private static function attachment_from_url( $url ) {
		$url = trim( $url );
		if ( '' === $url || 0 === strpos( $url, 'data:' ) ) {
			return 0;
		}
		$url = preg_replace( '/[?#].*$/', '', $url );
		$url = preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $url );
		if ( 0 === strpos( $url, '//' ) ) {
			$url = set_url_scheme( 'http:' . $url );
		} elseif ( 0 === strpos( $url, '/' ) ) {
			$url = home_url( $url );
		}
		$id = attachment_url_to_postid( $url );
		return QP_IFI_Options::is_image( $id ) ? (int) $id : 0;
	}

	/**
	 * An attachment is being deleted for good: drop every rule that uses it.
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	public static function on_delete_attachment( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( ! QP_IFI_Options::presets_exist() ) {
			return;
		}
		$presets = QP_IFI_Options::presets();
		$kept    = array();
		foreach ( $presets['rules'] as $rule ) {
			if ( (int) $rule['image'] !== $attachment_id ) {
				$kept[] = $rule;
			}
		}
		if ( count( $kept ) !== count( $presets['rules'] ) ) {
			$presets['rules'] = $kept;
			QP_IFI_Options::save_presets( $presets );
		}
	}
}
