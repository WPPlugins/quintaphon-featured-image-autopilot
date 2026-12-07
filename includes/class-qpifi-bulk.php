<?php
/**
 * Bulk Manager: a five step wizard that changes the featured image of many posts, applied in
 * batches of 100 through admin-ajax.
 *
 * @package Thumbrule
 */

defined( 'ABSPATH' ) || exit;

/**
 * Bulk Manager page, its job storage and the batch endpoint.
 */
final class QP_IFI_Bulk {

	/** Posts applied per background request. */
	const BATCH = 100;

	/** Rows shown in the preview and the results. */
	const PREVIEW = 100;

	/** Statuses a normal admin list shows under "All". */
	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/** Wizard steps that carry a nonce. */
	const STEPS = array( 'task', 'scope', 'filters', 'review', 'done', 'orphans_apply', 'undo', 'save_task', 'delete_task' );

	/**
	 * Step being shown.
	 *
	 * @var string
	 */
	private static $step = 'task';

	/**
	 * Wizard state read from the verified request.
	 *
	 * @var array
	 */
	private static $state = array();

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_qpifi_bulk_batch', array( __CLASS__, 'ajax_batch' ) );
	}

	/**
	 * Task labels.
	 *
	 * @return array
	 */
	public static function tasks() {
		return array(
			'set'        => array( __( 'Set', 'quintaphon-featured-image-autopilot' ), __( 'Give every matching post the chosen image.', 'quintaphon-featured-image-autopilot' ) ),
			'replace'    => array( __( 'Replace', 'quintaphon-featured-image-autopilot' ), __( 'Posts that show one of several old images get the chosen image instead.', 'quintaphon-featured-image-autopilot' ) ),
			'remove'     => array( __( 'Remove one image', 'quintaphon-featured-image-autopilot' ), __( 'Posts that use the chosen image lose their featured image.', 'quintaphon-featured-image-autopilot' ) ),
			'random'     => array( __( 'Random spread', 'quintaphon-featured-image-autopilot' ), __( 'Each matching post gets one of the chosen images, picked at random.', 'quintaphon-featured-image-autopilot' ) ),
			'remove_all' => array( __( 'Remove all', 'quintaphon-featured-image-autopilot' ), __( 'Every matching post loses its featured image.', 'quintaphon-featured-image-autopilot' ) ),
			'orphans'    => array( __( 'Orphan cleanup', 'quintaphon-featured-image-autopilot' ), __( 'Remove featured image references to images that no longer exist in the media library.', 'quintaphon-featured-image-autopilot' ) ),
			'rules'      => array( __( 'Apply your rules', 'quintaphon-featured-image-autopilot' ), __( 'Posts get the image your Automated Presets pick for them, as if they were saved again.', 'quintaphon-featured-image-autopilot' ) ),
		);
	}

	/**
	 * Query arguments that open the Review step for a state.
	 *
	 * @param array $state State.
	 * @return array
	 */
	private static function state_args( $state ) {
		$args = array(
			'qpifi_step'   => 'review',
			'qpifi_task'   => $state['task'],
			'qpifi_image'  => (int) $state['image'],
			'qpifi_images' => implode( ',', $state['images'] ),
			'qpifi_old'    => implode( ',', $state['old'] ),
			'qpifi_cat'    => (int) $state['cat'],
			'qpifi_tag'    => (int) $state['tag'],
		);
		if ( $state['opts'] ) {
			$args['qpifi_opts'] = array_values( $state['opts'] );
		}
		if ( $state['filters'] ) {
			$args['qpifi_filters'] = array_values( $state['filters'] );
		}
		if ( $state['types_set'] ) {
			$args['qpifi_types_set'] = 1;
			$args['qpifi_types']     = array_values( $state['types'] );
		}
		return $args;
	}

	/**
	 * Link that opens the Review step for a state.
	 *
	 * @param array $state State.
	 * @return string
	 */
	public static function review_url( $state ) {
		return wp_nonce_url( QP_IFI_Admin::url( 'bulk', self::state_args( $state ) ), 'qpifi_bulk_review' );
	}

	/**
	 * Review link that applies the rules to the posts in a rule's category, tag or post type.
	 * Other rule types return an empty string.
	 *
	 * @param array $rule Rule.
	 * @return string
	 */
	public static function rule_run_url( $rule ) {
		$state = array(
			'task'      => 'rules',
			'image'     => 0,
			'images'    => array(),
			'old'       => array(),
			'opts'      => array(),
			'filters'   => array(),
			'types_set' => false,
			'types'     => array(),
			'cat'       => 0,
			'tag'       => 0,
		);
		if ( 'tax:category' === $rule['type'] ) {
			$state['filters'] = array( 'category' );
			$state['cat']     = (int) $rule['value'];
		} elseif ( 'tax:post_tag' === $rule['type'] ) {
			$state['filters'] = array( 'tag' );
			$state['tag']     = (int) $rule['value'];
		} elseif ( 'post_type' === $rule['type'] ) {
			$state['filters']   = array( 'types' );
			$state['types_set'] = true;
			$state['types']     = array( (string) $rule['value'] );
		} else {
			return '';
		}
		return self::review_url( $state );
	}

	/**
	 * Media library shortcut: Scope step with task Set and this image chosen.
	 *
	 * @param int $image_id Attachment ID.
	 * @return string
	 */
	public static function shortcut_url( $image_id ) {
		return wp_nonce_url(
			QP_IFI_Admin::url(
				'bulk',
				array(
					'qpifi_step'  => 'scope',
					'qpifi_task'  => 'set',
					'qpifi_image' => (int) $image_id,
					'qpifi_via'   => 'shortcut',
				)
			),
			'qpifi_shortcut'
		);
	}

	/**
	 * Data for bulk.js.
	 *
	 * @return array
	 */
	public static function script_data() {
		return array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'qpifi_bulk_batch' ),
			'i18n'  => array(
				'singleTitle'  => __( 'Choose the featured image', 'quintaphon-featured-image-autopilot' ),
				'singleButton' => __( 'Use this image', 'quintaphon-featured-image-autopilot' ),
				'multiTitle'   => __( 'Choose images (hold Ctrl or Cmd to pick several)', 'quintaphon-featured-image-autopilot' ),
				'multiButton'  => __( 'Use these images', 'quintaphon-featured-image-autopilot' ),
				'oldTitle'     => __( 'Choose the images to replace (hold Ctrl or Cmd to pick several)', 'quintaphon-featured-image-autopilot' ),
				'oldButton'    => __( 'Replace these images', 'quintaphon-featured-image-autopilot' ),
				/* translators: 1: posts done so far, 2: all posts. */
				'progress'     => __( '%1$s of %2$s posts', 'quintaphon-featured-image-autopilot' ),
				'network'      => __( 'The connection was interrupted. Your progress is kept.', 'quintaphon-featured-image-autopilot' ),
				'retry'        => __( 'Try again', 'quintaphon-featured-image-autopilot' ),
				'failed'       => __( 'The run stopped because of an error.', 'quintaphon-featured-image-autopilot' ),
				'leave'        => __( 'The bulk run is still going. Leave anyway?', 'quintaphon-featured-image-autopilot' ),
				'checkIcon'    => QP_IFI_UI::icon( 'check', 14 ),
			),
		);
	}

	/* ------------------------------------------------------------------
	 * Request handling
	 * ------------------------------------------------------------------ */

	/**
	 * Before output: check the nonce of the step and read the state.
	 */
	public static function on_load() {
		if ( ! QP_IFI_Admin::can( 'bulk' ) ) {
			return;
		}
		wp_raise_memory_limit( 'admin' );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the step decides which nonce is checked right below.
		$step = isset( $_REQUEST['qpifi_step'] ) ? sanitize_key( wp_unslash( $_REQUEST['qpifi_step'] ) ) : 'task';
		$via  = isset( $_GET['qpifi_via'] ) ? sanitize_key( wp_unslash( $_GET['qpifi_via'] ) ) : '';
		// phpcs:enable
		if ( ! in_array( $step, self::STEPS, true ) ) {
			$step = 'task';
		}
		if ( 'task' !== $step ) {
			if ( 'scope' === $step && 'shortcut' === $via ) {
				check_admin_referer( 'qpifi_shortcut' );
			} else {
				check_admin_referer( 'qpifi_bulk_' . $step );
			}
		}
		self::$step  = $step;
		self::$state = self::read_state();

		if ( 'save_task' === $step ) {
			$name  = self::req( 'qpifi_task_name' );
			$name  = is_string( $name ) ? sanitize_text_field( $name ) : '';
			$tasks = QP_IFI_Options::saved_tasks();
			if ( null === self::problem( self::$state ) && 'orphans' !== self::$state['task'] ) {
				$tasks[ strtolower( wp_generate_password( 10, false ) ) ] = array(
					'name'    => '' !== $name ? $name : self::tasks()[ self::$state['task'] ][0],
					'state'   => self::$state,
					'created' => time(),
				);
				QP_IFI_Options::save_tasks( $tasks );
			}
			wp_safe_redirect( QP_IFI_Admin::url( 'bulk', array( 'qpifi_notice' => 'task_saved' ) ) );
			exit;
		}
		if ( 'delete_task' === $step ) {
			$id    = self::req( 'qpifi_task_id' );
			$id    = is_string( $id ) ? sanitize_key( $id ) : '';
			$tasks = QP_IFI_Options::saved_tasks();
			unset( $tasks[ $id ] );
			QP_IFI_Options::save_tasks( $tasks );
			wp_safe_redirect( QP_IFI_Admin::url( 'bulk', array( 'qpifi_notice' => 'task_deleted' ) ) );
			exit;
		}
	}

	/**
	 * Request value from POST, then GET.
	 *
	 * @param string $key Field name.
	 * @return mixed
	 */
	private static function req( $key ) {
		// phpcs:disable WordPress.Security.NonceVerification -- nonce checked in on_load(); values are sanitised by the callers.
		if ( isset( $_POST[ $key ] ) ) {
			return wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		if ( isset( $_GET[ $key ] ) ) {
			return wp_unslash( $_GET[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		// phpcs:enable
		return null;
	}

	/**
	 * Comma separated IDs.
	 *
	 * @param mixed $value Raw value.
	 * @return int[]
	 */
	private static function ids( $value ) {
		if ( ! is_string( $value ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $value ) ) ) ) );
	}

	/**
	 * List of allowed keys from a request array.
	 *
	 * @param mixed $value   Raw value.
	 * @param array $allowed Allowed values.
	 * @return string[]
	 */
	private static function keys( $value, $allowed ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $item ) {
			$item = is_string( $item ) ? sanitize_key( $item ) : '';
			if ( in_array( $item, $allowed, true ) && ! in_array( $item, $out, true ) ) {
				$out[] = $item;
			}
		}
		return $out;
	}

	/**
	 * Wizard state from the request, cleaned and limited to what the task allows.
	 *
	 * @return array
	 */
	private static function read_state() {
		$task = self::req( 'qpifi_task' );
		$task = is_string( $task ) ? sanitize_key( $task ) : '';
		$all  = array_keys( QP_IFI_Options::thumbnail_types() );

		$state = array(
			'task'      => $task,
			'image'     => absint( is_scalar( self::req( 'qpifi_image' ) ) ? self::req( 'qpifi_image' ) : 0 ),
			'images'    => self::ids( self::req( 'qpifi_images' ) ),
			'old'       => self::ids( self::req( 'qpifi_old' ) ),
			'opts'      => self::keys( self::req( 'qpifi_opts' ), array( 'overwrite', 'only_empty' ) ),
			'filters'   => self::keys( self::req( 'qpifi_filters' ), array( 'types', 'category', 'tag' ) ),
			'types_set' => (bool) self::req( 'qpifi_types_set' ),
			'types'     => self::keys( self::req( 'qpifi_types' ), $all ),
			'cat'       => absint( is_scalar( self::req( 'qpifi_cat' ) ) ? self::req( 'qpifi_cat' ) : 0 ),
			'tag'       => absint( is_scalar( self::req( 'qpifi_tag' ) ) ? self::req( 'qpifi_tag' ) : 0 ),
		);
		if ( ! in_array( $task, array( 'set', 'random' ), true ) ) {
			$state['opts'] = array();
		}
		if ( in_array( $task, array( 'replace', 'orphans' ), true ) ) {
			$state['filters'] = array();
		}
		if ( 'random' !== $task ) {
			$state['images'] = array();
		}
		if ( 'replace' !== $task ) {
			$state['old'] = array();
		}
		if ( ! in_array( $task, array( 'set', 'replace', 'remove' ), true ) ) {
			$state['image'] = 0;
		}
		if ( ! $state['types_set'] ) {
			$state['types'] = $all;
		}
		return $state;
	}

	/**
	 * Hidden fields that carry the state to the next step.
	 *
	 * @param array $state State.
	 * @param array $skip  Field groups to leave out.
	 * @return string
	 */
	private static function hidden( $state, $skip = array() ) {
		$html  = '<input type="hidden" name="qpifi_task" value="' . esc_attr( $state['task'] ) . '">';
		$html .= '<input type="hidden" name="qpifi_image" value="' . esc_attr( (string) $state['image'] ) . '">';
		$html .= '<input type="hidden" name="qpifi_images" value="' . esc_attr( implode( ',', $state['images'] ) ) . '">';
		if ( ! in_array( 'old', $skip, true ) ) {
			$html .= '<input type="hidden" name="qpifi_old" value="' . esc_attr( implode( ',', $state['old'] ) ) . '">';
		}
		if ( ! in_array( 'scope', $skip, true ) ) {
			foreach ( $state['opts'] as $opt ) {
				$html .= '<input type="hidden" name="qpifi_opts[]" value="' . esc_attr( $opt ) . '">';
			}
			foreach ( $state['filters'] as $filter ) {
				$html .= '<input type="hidden" name="qpifi_filters[]" value="' . esc_attr( $filter ) . '">';
			}
		}
		if ( ! in_array( 'values', $skip, true ) ) {
			if ( $state['types_set'] ) {
				$html .= '<input type="hidden" name="qpifi_types_set" value="1">';
				foreach ( $state['types'] as $type ) {
					$html .= '<input type="hidden" name="qpifi_types[]" value="' . esc_attr( $type ) . '">';
				}
			}
			$html .= '<input type="hidden" name="qpifi_cat" value="' . esc_attr( (string) $state['cat'] ) . '">';
			$html .= '<input type="hidden" name="qpifi_tag" value="' . esc_attr( (string) $state['tag'] ) . '">';
		}
		return $html;
	}

	/**
	 * Opening tag of a step form.
	 *
	 * @param string $step Target step.
	 * @param string $id   Form ID.
	 * @return string
	 */
	private static function form_open( $step, $id = '' ) {
		return '<form method="post" action="' . esc_url( QP_IFI_Admin::url( 'bulk' ) ) . '"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . ' class="qpifi-form">'
			. '<input type="hidden" name="qpifi_step" value="' . esc_attr( $step ) . '">'
			. wp_nonce_field( 'qpifi_bulk_' . $step, '_wpnonce', true, false );
	}

	/**
	 * Problem with the state, or null when it is fine.
	 *
	 * @param array $state State.
	 * @return array|null [title, reason, solution]
	 */
	private static function problem( $state ) {
		$tasks = self::tasks();
		if ( ! isset( $tasks[ $state['task'] ] ) ) {
			return array( __( 'No task chosen', 'quintaphon-featured-image-autopilot' ), __( 'The Bulk Manager does not know what to do.', 'quintaphon-featured-image-autopilot' ), __( 'Start again and pick one of the tasks.', 'quintaphon-featured-image-autopilot' ) );
		}
		if ( in_array( $state['task'], array( 'set', 'replace', 'remove' ), true ) ) {
			if ( ! $state['image'] ) {
				return array( __( 'No image selected', 'quintaphon-featured-image-autopilot' ), __( 'This task needs one image, and none was chosen.', 'quintaphon-featured-image-autopilot' ), __( 'Start again and choose an image from the media library.', 'quintaphon-featured-image-autopilot' ) );
			}
			if ( ! QP_IFI_Options::is_image( $state['image'] ) ) {
				return array(
					__( 'Not an image', 'quintaphon-featured-image-autopilot' ),
					/* translators: %d: attachment ID. */
					sprintf( __( 'The chosen item with ID %d is not an image in the media library.', 'quintaphon-featured-image-autopilot' ), $state['image'] ),
					__( 'Start again and choose an image from the media library.', 'quintaphon-featured-image-autopilot' ),
				);
			}
		}
		if ( 'rules' === $state['task'] ) {
			$presets = QP_IFI_Options::presets();
			if ( ! $presets['rules'] && ! $presets['first_image'] ) {
				return array( __( 'No rules yet', 'quintaphon-featured-image-autopilot' ), __( 'Apply your rules needs at least one rule or the first image switch on Automated Presets.', 'quintaphon-featured-image-autopilot' ), __( 'Add rules on Automated Presets, then come back.', 'quintaphon-featured-image-autopilot' ) );
			}
		}
		if ( 'random' === $state['task'] && ! array_filter( $state['images'], array( 'QP_IFI_Options', 'is_image' ) ) ) {
			return array( __( 'No image selected', 'quintaphon-featured-image-autopilot' ), __( 'Random spread needs at least one image, and none was chosen.', 'quintaphon-featured-image-autopilot' ), __( 'Start again and choose images from the media library.', 'quintaphon-featured-image-autopilot' ) );
		}
		return null;
	}

	/* ------------------------------------------------------------------
	 * Page
	 * ------------------------------------------------------------------ */

	/**
	 * Print the page for the current step.
	 */
	public static function render() {
		if ( ! QP_IFI_Admin::can( 'bulk' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'quintaphon-featured-image-autopilot' ), 403 );
		}
		$step  = self::$step;
		$state = self::$state ? self::$state : self::read_state();

		$actions = 'task' === $step ? '' : QP_IFI_UI::button(
			__( 'Start over', 'quintaphon-featured-image-autopilot' ),
			array(
				'href'  => QP_IFI_Admin::url( 'bulk' ),
				'icon'  => 'refresh',
				'class' => 'ghost',
			)
		);
		QP_IFI_Admin::open( 'bulk', $actions );

		if ( 'task' === $step ) {
			self::out( self::tracker( 1 ) . self::screen_task( $state ) );
			QP_IFI_Admin::close();
			return;
		}

		$index   = array(
			'scope'         => 2,
			'filters'       => 3,
			'review'        => 4,
			'done'          => 5,
			'orphans_apply' => 5,
			'undo'          => 5,
		);
		$problem = in_array( $step, array( 'done', 'undo' ), true ) ? null : self::problem( $state );
		if ( $problem ) {
			self::out( self::tracker( $index[ $step ] ) . self::screen_error( $problem ) );
			QP_IFI_Admin::close();
			return;
		}

		switch ( $step ) {
			case 'scope':
				if ( 'orphans' === $state['task'] ) {
					$html = self::screen_orphans();
				} elseif ( 'replace' === $state['task'] ) {
					$html = self::tracker( 2 ) . self::summary( $state, 2 ) . self::screen_replace( $state, false );
				} else {
					$html = self::tracker( 2 ) . self::summary( $state, 2 ) . self::screen_scope( $state );
				}
				break;
			case 'filters':
				$html = $state['filters'] ? self::tracker( 3 ) . self::summary( $state, 3 ) . self::screen_filters( $state ) : self::screen_review( $state );
				break;
			case 'review':
				if ( 'replace' === $state['task'] && ! $state['old'] ) {
					$html = self::tracker( 2 ) . self::summary( $state, 2 ) . self::screen_replace( $state, true );
				} elseif ( 'orphans' === $state['task'] ) {
					$html = self::screen_orphans();
				} else {
					$html = self::screen_review( $state );
				}
				break;
			case 'orphans_apply':
				$html = self::screen_orphans_apply();
				break;
			case 'undo':
				$html = self::screen_undo();
				break;
			default:
				$html = self::screen_done();
		}
		self::out( $html );
		QP_IFI_Admin::close();
	}

	/**
	 * Print plugin markup.
	 *
	 * @param string $html Markup.
	 */
	private static function out( $html ) {
		QP_IFI_UI::out( $html );
	}

	/**
	 * Step tracker.
	 *
	 * @param int  $current Current step, 1 to 5.
	 * @param bool $all     Every step finished.
	 * @return string
	 */
	private static function tracker( $current, $all = false ) {
		$names = array(
			1 => __( 'Task', 'quintaphon-featured-image-autopilot' ),
			2 => __( 'Scope', 'quintaphon-featured-image-autopilot' ),
			3 => __( 'Filters', 'quintaphon-featured-image-autopilot' ),
			4 => __( 'Review', 'quintaphon-featured-image-autopilot' ),
			5 => __( 'Done', 'quintaphon-featured-image-autopilot' ),
		);
		$html  = '<ol class="qpifi-tracker' . ( $all ? ' is-complete' : '' ) . '" aria-label="' . esc_attr__( 'Progress', 'quintaphon-featured-image-autopilot' ) . '">';
		foreach ( $names as $n => $name ) {
			$done  = $all || $n < $current;
			$class = $done ? 'is-done' : ( $n === $current ? 'is-current' : '' );
			$html .= '<li class="qpifi-track ' . esc_attr( $class ) . '"' . ( $n === $current && ! $all ? ' aria-current="step"' : '' ) . '><span class="qpifi-track-dot">' . ( $done ? QP_IFI_UI::icon( 'check', 14 ) : esc_html( number_format_i18n( $n ) ) ) . '</span><span class="qpifi-track-name">' . esc_html( $name ) . '</span></li>';
		}
		return $html . '</ol>';
	}

	/**
	 * Footer bar with the next button.
	 *
	 * @param string $label Button label.
	 * @param string $extra Markup before the button.
	 * @return string
	 */
	private static function footer( $label, $extra = '' ) {
		return '<div class="qpifi-wizard-foot">' . $extra . QP_IFI_UI::button(
			$label,
			array(
				'type'       => 'submit',
				'class'      => 'primary',
				'icon_after' => 'arrow-right',
			)
		) . '</div>';
	}

	/**
	 * Start again button back to step 1.
	 *
	 * @param string $label Label.
	 * @return string
	 */
	private static function restart( $label = '' ) {
		return QP_IFI_UI::button(
			'' !== $label ? $label : __( 'Start again', 'quintaphon-featured-image-autopilot' ),
			array(
				'href'  => QP_IFI_Admin::url( 'bulk' ),
				'icon'  => 'refresh',
				'class' => 'primary',
			)
		);
	}

	/**
	 * Error screen.
	 *
	 * @param array $problem [title, reason, solution].
	 * @return string
	 */
	private static function screen_error( $problem ) {
		$text  = '<span class="qpifi-reason"><b>' . esc_html__( 'Reason:', 'quintaphon-featured-image-autopilot' ) . '</b> ' . esc_html( $problem[1] ) . '</span>';
		$text .= '<span class="qpifi-reason"><b>' . esc_html__( 'Solution:', 'quintaphon-featured-image-autopilot' ) . '</b> ' . esc_html( $problem[2] ) . '</span>';
		return QP_IFI_UI::callout( 'warn', $problem[0], $text ) . '<p>' . self::restart() . '</p>';
	}

	/* ------------------------------------------------------------------
	 * Step 1: Task
	 * ------------------------------------------------------------------ */

	/**
	 * Radio card.
	 *
	 * @param string $task    Task key.
	 * @param string $current Selected task.
	 * @param string $icon    Icon.
	 * @return string
	 */
	private static function task_card( $task, $current, $icon ) {
		$tasks = self::tasks();
		return '<label class="qpifi-option"><input type="radio" name="qpifi_task" value="' . esc_attr( $task ) . '"' . checked( $current, $task, false ) . '><span class="qpifi-option-body"><span class="qpifi-option-icon">' . QP_IFI_UI::icon( $icon, 18 ) . '</span><strong>' . esc_html( $tasks[ $task ][0] ) . '</strong><small>' . esc_html( $tasks[ $task ][1] ) . '</small></span></label>';
	}

	/**
	 * Group heading.
	 *
	 * @param string $icon  Icon.
	 * @param string $title Title.
	 * @param string $desc  Description.
	 * @return string
	 */
	private static function group_head( $icon, $title, $desc ) {
		return '<div class="qpifi-group-head"><h3>' . QP_IFI_UI::icon( $icon, 18 ) . '<span>' . esc_html( $title ) . '</span></h3><p>' . esc_html( $desc ) . '</p></div>';
	}

	/**
	 * Thumbnails of several images.
	 *
	 * @param int[] $ids Attachment IDs.
	 * @return string
	 */
	private static function mini_grid( $ids ) {
		$html = '';
		foreach ( $ids as $id ) {
			$img = wp_get_attachment_image(
				$id,
				'thumbnail',
				false,
				array(
					'loading'  => 'lazy',
					'decoding' => 'async',
					'alt'      => '',
				)
			);
			if ( $img ) {
				$html .= '<span class="qpifi-mini-thumb" title="' . esc_attr( get_the_title( $id ) ) . '">' . $img . '</span>';
			}
		}
		return $html;
	}

	/**
	 * Step 1 screen.
	 *
	 * @param array $state Prefill from a "change" link.
	 * @return string
	 */
	private static function screen_task( $state ) {
		$tasks   = self::tasks();
		$current = isset( $tasks[ $state['task'] ] ) ? $state['task'] : 'set';
		$image   = QP_IFI_Options::is_image( $state['image'] ) ? $state['image'] : 0;
		$images  = array_values( array_filter( $state['images'], array( 'QP_IFI_Options', 'is_image' ) ) );

		$html = '';
		if ( ! current_theme_supports( 'post-thumbnails' ) ) {
			$html .= QP_IFI_UI::callout( 'warn', __( 'Your theme does not show featured images', 'quintaphon-featured-image-autopilot' ), esc_html__( 'You can still set images here. They show as soon as you use a theme that supports featured images.', 'quintaphon-featured-image-autopilot' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$notice = isset( $_GET['qpifi_notice'] ) ? sanitize_key( wp_unslash( $_GET['qpifi_notice'] ) ) : '';
		if ( 'task_saved' === $notice ) {
			$html .= QP_IFI_UI::callout( 'ok', __( 'Task saved', 'quintaphon-featured-image-autopilot' ), esc_html__( 'Run it again any time from Saved tasks below.', 'quintaphon-featured-image-autopilot' ) );
		} elseif ( 'task_deleted' === $notice ) {
			$html .= QP_IFI_UI::callout( 'ok', __( 'Saved task deleted', 'quintaphon-featured-image-autopilot' ) );
		}
		$html .= self::undo_card();
		$html .= QP_IFI_UI::callout( 'info', __( 'Make a backup first', 'quintaphon-featured-image-autopilot' ), esc_html__( 'Bulk changes write straight to the database. The last run can be undone from this page, but a fresh database backup is still your safety net.', 'quintaphon-featured-image-autopilot' ) );
		$html .= self::saved_tasks_card();

		$html .= self::form_open( 'scope', 'qpifi-task-form' );
		$html .= '<input type="hidden" name="qpifi_image" id="qpifi-image" value="' . esc_attr( $image ? (string) $image : '' ) . '">';
		$html .= '<input type="hidden" name="qpifi_images" id="qpifi-images" value="' . esc_attr( implode( ',', $images ) ) . '">';

		// Group 1.
		$html .= '<section class="qpifi-panel">' . self::group_head( 'image', __( 'One image', 'quintaphon-featured-image-autopilot' ), __( 'Pick the image these tasks work with.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-options">' . self::task_card( 'set', $current, 'plus' ) . self::task_card( 'replace', $current, 'swap' ) . self::task_card( 'remove', $current, 'minus' ) . '</div>';
		$html .= '<div class="qpifi-picker"><span class="qpifi-picker-tile' . ( $image ? '' : ' is-empty' ) . '" id="qpifi-image-preview">' . ( $image ? self::mini_grid( array( $image ) ) : QP_IFI_UI::icon( 'image', 22 ) ) . '</span><div>';
		$html .= QP_IFI_UI::button(
			__( 'Choose image', 'quintaphon-featured-image-autopilot' ),
			array(
				'icon'  => 'upload',
				'attrs' => array( 'id' => 'qpifi-pick-single' ),
			)
		);
		$html .= '<p class="qpifi-help">' . esc_html__( 'Tip: in the media library list view, the "Bulk set as featured image" link under an image brings you straight to the next step.', 'quintaphon-featured-image-autopilot' ) . '</p></div></div></section>';

		// Group 2.
		$html .= '<section class="qpifi-panel">' . self::group_head( 'images', __( 'Several images', 'quintaphon-featured-image-autopilot' ), __( 'Pick a set of images to share out over your posts.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-options">' . self::task_card( 'random', $current, 'gallery' ) . '</div>';
		$html .= '<div class="qpifi-picker"><div>' . QP_IFI_UI::button(
			__( 'Choose images', 'quintaphon-featured-image-autopilot' ),
			array(
				'icon'  => 'upload',
				'attrs' => array( 'id' => 'qpifi-pick-multi' ),
			)
		);
		$html .= '<p class="qpifi-help">' . esc_html__( 'Hold Ctrl (or Cmd on a Mac) to pick several images in the media window.', 'quintaphon-featured-image-autopilot' ) . '</p><div class="qpifi-mini-grid" id="qpifi-images-preview">' . self::mini_grid( $images ) . '</div></div></div></section>';

		// Group 3.
		$html .= '<section class="qpifi-panel">' . self::group_head( 'bolt', __( 'From your rules', 'quintaphon-featured-image-autopilot' ), __( 'Use the rules on Automated Presets for posts that already exist.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-options">' . self::task_card( 'rules', $current, 'bolt' ) . '</div></section>';

		// Group 4.
		$html .= '<section class="qpifi-panel">' . self::group_head( 'trash', __( 'No image needed', 'quintaphon-featured-image-autopilot' ), __( 'Tasks that only remove featured images.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-options">' . self::task_card( 'remove_all', $current, 'trash' ) . self::task_card( 'orphans', $current, 'alert' ) . '</div></section>';

		$html .= self::footer( __( 'Next', 'quintaphon-featured-image-autopilot' ) );
		return $html . '</form>';
	}

	/* ------------------------------------------------------------------
	 * Summary card
	 * ------------------------------------------------------------------ */

	/**
	 * What was chosen so far.
	 *
	 * @param array $state State.
	 * @param int   $step  Current step.
	 * @return string
	 */
	private static function summary( $state, $step ) {
		$tasks  = self::tasks();
		$change = QP_IFI_Admin::url(
			'bulk',
			array(
				'qpifi_task'   => $state['task'],
				'qpifi_image'  => $state['image'],
				'qpifi_images' => implode( ',', $state['images'] ),
			)
		);
		$icons  = array(
			'set'        => 'plus',
			'replace'    => 'swap',
			'remove'     => 'minus',
			'random'     => 'gallery',
			'remove_all' => 'trash',
			'orphans'    => 'alert',
			'rules'      => 'bolt',
		);
		$edit   = function ( $label ) use ( $change ) {
			return '<a class="qpifi-summary-change" href="' . esc_url( $change ) . '">' . QP_IFI_UI::icon( 'pencil', 13 ) . '<span>' . esc_html( $label ) . '</span></a>';
		};
		$html   = '<div class="qpifi-summary">';
		if ( $state['image'] ) {
			$meta  = wp_get_attachment_metadata( $state['image'] );
			$size  = ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) ? sprintf( '%d &times; %d px', (int) $meta['width'], (int) $meta['height'] ) : esc_html__( 'Chosen image', 'quintaphon-featured-image-autopilot' );
			$html .= '<div class="qpifi-summary-part"><div class="qpifi-summary-head"><span class="qpifi-summary-label">' . esc_html__( 'Image', 'quintaphon-featured-image-autopilot' ) . '</span>' . $edit( __( 'Change', 'quintaphon-featured-image-autopilot' ) ) . '</div>';
			$html .= '<div class="qpifi-summary-body">' . QP_IFI_UI::thumb( $state['image'] ) . '<div class="qpifi-summary-text"><strong title="' . esc_attr( get_the_title( $state['image'] ) ) . '">' . esc_html( get_the_title( $state['image'] ) ) . '</strong><small>' . $size . '</small></div></div></div>';
		} elseif ( $state['images'] ) {
			$html .= '<div class="qpifi-summary-part"><div class="qpifi-summary-head"><span class="qpifi-summary-label">' . esc_html(
				sprintf(
					/* translators: %s: number of images. */
					_n( '%s image', '%s images', count( $state['images'] ), 'quintaphon-featured-image-autopilot' ),
					number_format_i18n( count( $state['images'] ) )
				)
			) . '</span>' . $edit( __( 'Change', 'quintaphon-featured-image-autopilot' ) ) . '</div>';
			$html .= '<div class="qpifi-mini-grid">' . self::mini_grid( array_slice( $state['images'], 0, 24 ) ) . '</div></div>';
		}
		$html .= '<div class="qpifi-summary-part"><div class="qpifi-summary-head"><span class="qpifi-summary-label">' . esc_html__( 'Task', 'quintaphon-featured-image-autopilot' ) . '</span>' . $edit( __( 'Change', 'quintaphon-featured-image-autopilot' ) ) . '</div>';
		$html .= '<div class="qpifi-summary-body"><span class="qpifi-summary-icon">' . QP_IFI_UI::icon( isset( $icons[ $state['task'] ] ) ? $icons[ $state['task'] ] : 'bolt', 18 ) . '</span><div class="qpifi-summary-text"><strong>' . esc_html( $tasks[ $state['task'] ][0] ) . '</strong><small>' . esc_html( $tasks[ $state['task'] ][1] ) . '</small></div></div></div>';

		if ( $step >= 3 && 'replace' !== $state['task'] ) {
			if ( in_array( $state['task'], array( 'set', 'random' ), true ) ) {
				$html .= '<div class="qpifi-summary-part"><div class="qpifi-summary-head"><span class="qpifi-summary-label">' . esc_html__( 'Options', 'quintaphon-featured-image-autopilot' ) . '</span></div>';
				if ( $state['opts'] ) {
					$html .= '<ul class="qpifi-checklist">';
					foreach ( $state['opts'] as $opt ) {
						$html .= '<li>' . QP_IFI_UI::icon( 'check', 14 ) . '<span>' . esc_html( 'overwrite' === $opt ? __( 'Overwrite existing images', 'quintaphon-featured-image-autopilot' ) : __( 'Only posts without an image', 'quintaphon-featured-image-autopilot' ) ) . '</span></li>';
					}
					$html .= '</ul>';
				} else {
					$html .= '<span class="qpifi-muted">' . esc_html__( 'Defaults: posts that already have an image keep it.', 'quintaphon-featured-image-autopilot' ) . '</span>';
				}
				$html .= '</div>';
			}
			$html .= '<div class="qpifi-summary-part"><div class="qpifi-summary-head"><span class="qpifi-summary-label">' . esc_html__( 'Filters', 'quintaphon-featured-image-autopilot' ) . '</span></div>';
			$lines = self::filter_lines( $state, $step >= 4 );
			if ( $lines ) {
				$html .= '<ul class="qpifi-checklist">';
				foreach ( $lines as $line ) {
					$html .= '<li>' . QP_IFI_UI::icon( 'filter', 14 ) . '<span>' . esc_html( $line ) . '</span></li>';
				}
				$html .= '</ul>';
			} else {
				$html .= '<span class="qpifi-muted">' . esc_html__( 'No filter restricts the run.', 'quintaphon-featured-image-autopilot' ) . '</span>';
			}
			$html .= '</div>';
		}
		return $html . '</div>';
	}

	/**
	 * Readable filter lines.
	 *
	 * @param array $state  State.
	 * @param bool  $values Include the chosen values.
	 * @return string[]
	 */
	private static function filter_lines( $state, $values ) {
		$lines = array();
		$types = QP_IFI_Options::thumbnail_types();
		foreach ( $state['filters'] as $filter ) {
			if ( 'types' === $filter ) {
				$names = array();
				foreach ( $state['types'] as $slug ) {
					$names[] = $types[ $slug ]->labels->name;
				}
				/* translators: %s: list of post type names. */
				$lines[] = sprintf( __( 'Post types: %s', 'quintaphon-featured-image-autopilot' ), $values ? ( $names ? implode( ', ', $names ) : __( 'none', 'quintaphon-featured-image-autopilot' ) ) : __( 'to choose', 'quintaphon-featured-image-autopilot' ) );
			} elseif ( 'category' === $filter ) {
				$term = $state['cat'] ? get_term( $state['cat'], 'category' ) : null;
				/* translators: %s: category name. */
				$lines[] = sprintf( __( 'Category: %s', 'quintaphon-featured-image-autopilot' ), $term instanceof WP_Term ? $term->name : ( $values ? __( 'any', 'quintaphon-featured-image-autopilot' ) : __( 'to choose', 'quintaphon-featured-image-autopilot' ) ) );
			} elseif ( 'tag' === $filter ) {
				$term = $state['tag'] ? get_term( $state['tag'], 'post_tag' ) : null;
				/* translators: %s: tag name. */
				$lines[] = sprintf( __( 'Tag: %s', 'quintaphon-featured-image-autopilot' ), $term instanceof WP_Term ? $term->name : ( $values ? __( 'any', 'quintaphon-featured-image-autopilot' ) : __( 'to choose', 'quintaphon-featured-image-autopilot' ) ) );
			}
		}
		return $lines;
	}

	/* ------------------------------------------------------------------
	 * Step 2: Scope
	 * ------------------------------------------------------------------ */

	/**
	 * Checkbox card.
	 *
	 * @param string $name    Field name.
	 * @param string $value   Value.
	 * @param bool   $checked State.
	 * @param string $title   Title.
	 * @param string $desc    Description.
	 * @param string $icon    Icon.
	 * @return string
	 */
	private static function check_card( $name, $value, $checked, $title, $desc, $icon ) {
		return '<label class="qpifi-option is-check"><input type="checkbox" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . checked( $checked, true, false ) . '><span class="qpifi-option-body"><span class="qpifi-option-icon">' . QP_IFI_UI::icon( $icon, 18 ) . '</span><strong>' . esc_html( $title ) . '</strong><small>' . esc_html( $desc ) . '</small></span></label>';
	}

	/**
	 * Step 2 for every task except Replace and Orphan cleanup.
	 *
	 * @param array $state State.
	 * @return string
	 */
	private static function screen_scope( $state ) {
		$html = self::form_open( 'filters' ) . self::hidden( $state, array( 'scope' ) );
		if ( in_array( $state['task'], array( 'set', 'random' ), true ) ) {
			$html .= '<section class="qpifi-panel">' . self::group_head( 'settings', __( 'Process options', 'quintaphon-featured-image-autopilot' ), __( 'Without options, only posts that have no image yet are changed.', 'quintaphon-featured-image-autopilot' ) ) . '<div class="qpifi-options">';
			$html .= self::check_card( 'qpifi_opts[]', 'overwrite', in_array( 'overwrite', $state['opts'], true ), __( 'Overwrite', 'quintaphon-featured-image-autopilot' ), __( 'Replace images that are already set.', 'quintaphon-featured-image-autopilot' ), 'swap' );
			$html .= self::check_card( 'qpifi_opts[]', 'only_empty', in_array( 'only_empty', $state['opts'], true ), __( 'Only empty', 'quintaphon-featured-image-autopilot' ), __( 'List and change only posts without a featured image.', 'quintaphon-featured-image-autopilot' ), 'image' );
			$html .= '</div></section>';
		}
		$html .= '<section class="qpifi-panel">' . self::group_head( 'filter', __( 'Filters', 'quintaphon-featured-image-autopilot' ), __( 'Tick the filters you want to use. You set their values on the next step.', 'quintaphon-featured-image-autopilot' ) ) . '<div class="qpifi-options">';
		$html .= self::check_card( 'qpifi_filters[]', 'types', in_array( 'types', $state['filters'], true ), __( 'Post types', 'quintaphon-featured-image-autopilot' ), __( 'Limit the run to some post types.', 'quintaphon-featured-image-autopilot' ), 'clipboard' );
		$html .= self::check_card( 'qpifi_filters[]', 'category', in_array( 'category', $state['filters'], true ), __( 'Category', 'quintaphon-featured-image-autopilot' ), __( 'Posts in one category, subcategories included.', 'quintaphon-featured-image-autopilot' ), 'grid' );
		$html .= self::check_card( 'qpifi_filters[]', 'tag', in_array( 'tag', $state['filters'], true ), __( 'Tag', 'quintaphon-featured-image-autopilot' ), __( 'Posts with one tag.', 'quintaphon-featured-image-autopilot' ), 'bolt' );
		$html .= '</div></section>';
		$html .= self::footer( __( 'Next', 'quintaphon-featured-image-autopilot' ) );
		return $html . '</form>';
	}

	/**
	 * Step 2 for Replace: pick the old images.
	 *
	 * @param array $state State.
	 * @param bool  $warn  Show the "pick at least one" warning.
	 * @return string
	 */
	private static function screen_replace( $state, $warn ) {
		$old  = array_values( array_filter( $state['old'], array( 'QP_IFI_Options', 'is_image' ) ) );
		$html = $warn ? QP_IFI_UI::callout( 'warn', __( 'Choose at least one image to replace', 'quintaphon-featured-image-autopilot' ), esc_html__( 'Pick the old images that should be swapped for the chosen image.', 'quintaphon-featured-image-autopilot' ) ) : '';
		$html .= self::form_open( 'review' ) . self::hidden( $state, array( 'old', 'scope', 'values' ) );
		$html .= '<input type="hidden" name="qpifi_old" id="qpifi-old" value="' . esc_attr( implode( ',', $old ) ) . '">';
		$html .= '<section class="qpifi-panel">' . self::group_head( 'swap', __( 'Images to replace', 'quintaphon-featured-image-autopilot' ), __( 'Posts whose featured image is one of these get the chosen image instead.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-picker"><div>' . QP_IFI_UI::button(
			__( 'Choose images to replace', 'quintaphon-featured-image-autopilot' ),
			array(
				'icon'  => 'upload',
				'attrs' => array( 'id' => 'qpifi-pick-old' ),
			)
		) . '<p class="qpifi-help">' . esc_html__( 'Hold Ctrl (or Cmd on a Mac) to pick several images in the media window.', 'quintaphon-featured-image-autopilot' ) . '</p><div class="qpifi-mini-grid" id="qpifi-old-preview">' . self::mini_grid( $old ) . '</div></div></div></section>';
		$html .= self::footer( __( 'Preview matching posts', 'quintaphon-featured-image-autopilot' ) );
		return $html . '</form>';
	}

	/* ------------------------------------------------------------------
	 * Step 3: Filters
	 * ------------------------------------------------------------------ */

	/**
	 * Filter form (also shown again under the review).
	 *
	 * @param array $state State.
	 * @return string
	 */
	private static function filters_form( $state ) {
		$html = self::form_open( 'review' ) . self::hidden( $state, array( 'values' ) ) . '<input type="hidden" name="qpifi_types_set" value="1">';
		foreach ( $state['filters'] as $filter ) {
			if ( 'types' === $filter ) {
				$html .= '<section class="qpifi-panel">' . self::group_head( 'clipboard', __( 'Post types', 'quintaphon-featured-image-autopilot' ), __( 'Only these post types are included.', 'quintaphon-featured-image-autopilot' ) ) . '<div class="qpifi-chips">';
				foreach ( QP_IFI_Options::thumbnail_types() as $slug => $obj ) {
					$html .= QP_IFI_UI::chip( 'qpifi_types[]', $slug, in_array( $slug, $state['types'], true ), $obj->labels->name );
				}
				$html .= '</div></section>';
			} elseif ( 'category' === $filter ) {
				$dropdown = wp_dropdown_categories(
					array(
						'echo'              => 0,
						'hierarchical'      => 1,
						'hide_empty'        => 0,
						'orderby'           => 'name',
						'name'              => 'qpifi_cat',
						'id'                => 'qpifi-cat',
						'class'             => 'qpifi-input',
						'selected'          => $state['cat'],
						'show_option_none'  => __( 'Select', 'quintaphon-featured-image-autopilot' ),
						'option_none_value' => '0',
					)
				);
				$html    .= '<section class="qpifi-panel">' . self::group_head( 'grid', __( 'Category', 'quintaphon-featured-image-autopilot' ), __( 'Posts in this category or one of its subcategories.', 'quintaphon-featured-image-autopilot' ) ) . '<div class="qpifi-field">' . $dropdown . '</div></section>';
			} elseif ( 'tag' === $filter ) {
				$tags  = get_terms(
					array(
						'taxonomy'   => 'post_tag',
						'hide_empty' => false,
						'orderby'    => 'name',
					)
				);
				$html .= '<section class="qpifi-panel">' . self::group_head( 'bolt', __( 'Tag', 'quintaphon-featured-image-autopilot' ), __( 'Posts with this tag.', 'quintaphon-featured-image-autopilot' ) ) . '<div class="qpifi-field">';
				if ( is_array( $tags ) && $tags ) {
					$html .= '<select name="qpifi_tag" id="qpifi-tag" class="qpifi-input"><option value="0">' . esc_html__( 'Select', 'quintaphon-featured-image-autopilot' ) . '</option>';
					foreach ( $tags as $tag ) {
						$html .= '<option value="' . esc_attr( (string) $tag->term_id ) . '"' . selected( $state['tag'], $tag->term_id, false ) . '>' . esc_html( $tag->name ) . '</option>';
					}
					$html .= '</select>';
				} else {
					$html .= '<p class="qpifi-muted">' . esc_html__( 'There are no tags yet.', 'quintaphon-featured-image-autopilot' ) . '</p>';
				}
				$html .= '</div></section>';
			}
		}
		$html .= self::footer( __( 'Preview matching posts', 'quintaphon-featured-image-autopilot' ) );
		return $html . '</form>';
	}

	/**
	 * Button that goes back to step 2 with everything kept.
	 *
	 * @param array $state State.
	 * @return string
	 */
	private static function back_to_scope( $state ) {
		return self::form_open( 'scope' ) . self::hidden( $state ) . '<p class="qpifi-back">' . QP_IFI_UI::button(
			__( 'Back to Scope', 'quintaphon-featured-image-autopilot' ),
			array(
				'type' => 'submit',
				'icon' => 'arrow-left',
			)
		) . '</p></form>';
	}

	/**
	 * Step 3 screen.
	 *
	 * @param array $state State.
	 * @return string
	 */
	private static function screen_filters( $state ) {
		return self::filters_form( $state ) . self::back_to_scope( $state );
	}

	/* ------------------------------------------------------------------
	 * Matching and the job
	 * ------------------------------------------------------------------ */

	/**
	 * IDs of matching posts, ordered by title. Loads IDs only.
	 *
	 * @param array $state        State.
	 * @param bool  $only_missing Only posts without a valid featured image.
	 * @return int[]
	 */
	private static function match_ids( $state, $only_missing = false ) {
		$types = in_array( 'types', $state['filters'], true ) ? $state['types'] : array_keys( QP_IFI_Options::thumbnail_types() );
		if ( ! $types ) {
			return array();
		}
		$args = array(
			'post_type'              => $types,
			'post_status'            => self::STATUSES,
			'fields'                 => 'ids',
			'posts_per_page'         => -1,
			'orderby'                => 'title',
			'order'                  => 'ASC',
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
			'cache_results'          => false,
			'suppress_filters'       => false,
		);
		if ( in_array( 'category', $state['filters'], true ) && $state['cat'] ) {
			$args['cat'] = $state['cat'];
		}
		if ( in_array( 'tag', $state['filters'], true ) && $state['tag'] ) {
			$args['tag_id'] = $state['tag'];
		}
		if ( 'replace' === $state['task'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the featured image key is the condition.
			$args['meta_query'] = array(
				array(
					'key'     => '_thumbnail_id',
					'value'   => array_map( 'strval', $state['old'] ),
					'compare' => 'IN',
				),
			);
		} elseif ( 'remove' === $state['task'] ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- the featured image key is the condition.
			$args['meta_query'] = array(
				array(
					'key'   => '_thumbnail_id',
					'value' => (string) $state['image'],
				),
			);
		}

		$where = function ( $sql ) {
			return $sql . ' AND ' . QP_IFI_Columns::missing_sql();
		};
		if ( $only_missing ) {
			add_filter( 'posts_where', $where );
		}
		$query = new WP_Query( $args );
		if ( $only_missing ) {
			remove_filter( 'posts_where', $where );
		}
		return array_map( 'intval', $query->posts );
	}

	/**
	 * Build and store the job for this user. Random picks are made here.
	 *
	 * @param array $state State.
	 * @return array Job.
	 */
	private static function build_job( $state ) {
		$task       = $state['task'];
		$only_empty = in_array( 'only_empty', $state['opts'], true );
		$overwrite  = in_array( 'overwrite', $state['opts'], true );
		$fills      = in_array( $task, array( 'set', 'random' ), true );

		if ( 'rules' === $task ) {
			return self::build_rules_job( $state );
		}
		$listed = self::match_ids( $state, $fills && $only_empty );
		if ( $fills && ! $only_empty && ! $overwrite && $listed ) {
			$empty  = array_flip( self::match_ids( $state, true ) );
			$change = array();
			foreach ( $listed as $id ) {
				if ( isset( $empty[ $id ] ) ) {
					$change[] = $id;
				}
			}
		} else {
			$change = $listed;
		}

		$pool  = array_values( array_filter( $state['images'], array( 'QP_IFI_Options', 'is_image' ) ) );
		$last  = count( $pool ) - 1;
		$items = array();
		foreach ( $change as $id ) {
			if ( 'random' === $task ) {
				$items[ $id ] = $pool[ wp_rand( 0, max( 0, $last ) ) ];
			} elseif ( 'set' === $task || 'replace' === $task ) {
				$items[ $id ] = (int) $state['image'];
			} else {
				$items[ $id ] = 0;
			}
		}

		$job = array(
			'task'      => $task,
			'items'     => $items,
			'listed'    => array_slice( $listed, 0, self::PREVIEW ),
			'matched'   => count( $listed ),
			'total'     => count( $items ),
			'done'      => 0,
			'updated'   => 0,
			'unchanged' => 0,
			'skipped'   => 0,
			'sample'    => array(),
			'undoable'  => true,
			'before'    => array(),
		);
		set_transient( QP_IFI_Options::JOB . get_current_user_id(), $job, DAY_IN_SECONDS );
		return $job;
	}

	/**
	 * Job for "Apply your rules": each post gets what its rules pick now.
	 *
	 * @param array $state State.
	 * @return array Job.
	 */
	private static function build_rules_job( $state ) {
		$presets = QP_IFI_Options::presets();
		$listed  = self::match_ids( $state, ! $presets['overwrite'] );
		$items   = array();
		foreach ( array_chunk( $listed, 200 ) as $chunk ) {
			$posts = get_posts(
				array(
					'post__in'         => $chunk,
					'post_type'        => 'any',
					'post_status'      => 'any',
					'posts_per_page'   => count( $chunk ),
					'no_found_rows'    => true,
					'suppress_filters' => false,
				)
			);
			foreach ( $posts as $post ) {
				$image = QP_IFI_Auto::pick( $post, $presets );
				if ( $image && (int) get_post_meta( $post->ID, '_thumbnail_id', true ) !== $image ) {
					$items[ $post->ID ] = $image;
				}
			}
		}
		$ordered = array();
		foreach ( $listed as $id ) {
			if ( isset( $items[ $id ] ) ) {
				$ordered[ $id ] = $items[ $id ];
			}
		}
		$job = array(
			'task'      => 'rules',
			'items'     => $ordered,
			'listed'    => array_slice( $listed, 0, self::PREVIEW ),
			'matched'   => count( $listed ),
			'total'     => count( $ordered ),
			'done'      => 0,
			'updated'   => 0,
			'unchanged' => 0,
			'skipped'   => 0,
			'sample'    => array(),
			'undoable'  => true,
			'before'    => array(),
		);
		set_transient( QP_IFI_Options::JOB . get_current_user_id(), $job, DAY_IN_SECONDS );
		return $job;
	}

	/**
	 * Load posts and their images for a table in a few queries.
	 *
	 * @param int[] $ids Post IDs.
	 */
	private static function prime( $ids ) {
		if ( ! $ids ) {
			return;
		}
		$posts = get_posts(
			array(
				'post__in'               => $ids,
				'post_type'              => 'any',
				'post_status'            => 'any',
				'posts_per_page'         => count( $ids ),
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'suppress_filters'       => false,
			)
		);
		$thumbs = array();
		$users  = array();
		foreach ( $posts as $post ) {
			$thumbs[] = (int) get_post_meta( $post->ID, '_thumbnail_id', true );
			$users[]  = (int) $post->post_author;
		}
		$thumbs = array_values( array_unique( array_filter( $thumbs ) ) );
		if ( $thumbs ) {
			get_posts(
				array(
					'post__in'               => $thumbs,
					'post_type'              => 'attachment',
					'post_status'            => 'any',
					'posts_per_page'         => count( $thumbs ),
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				)
			);
		}
		cache_users( array_values( array_unique( $users ) ) );
	}

	/**
	 * Post title linked to its edit screen in a new tab.
	 *
	 * @param WP_Post $post Post.
	 * @return string
	 */
	private static function title_link( $post ) {
		$title = get_the_title( $post );
		$title = '' !== $title ? $title : __( '(no title)', 'quintaphon-featured-image-autopilot' );
		$edit  = get_edit_post_link( $post->ID );
		if ( ! $edit ) {
			return '<strong>' . esc_html( $title ) . '</strong>';
		}
		return '<a class="qpifi-post-link" href="' . esc_url( $edit ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $title ) . QP_IFI_UI::icon( 'external', 12 ) . '</a>';
	}

	/* ------------------------------------------------------------------
	 * Step 4: Review
	 * ------------------------------------------------------------------ */

	/**
	 * Review screen: build the job and show the preview.
	 *
	 * @param array $state State.
	 * @return string
	 */
	private static function screen_review( $state ) {
		$job  = self::build_job( $state );
		$html = self::tracker( 4 ) . self::summary( $state, 4 );

		if ( ! $job['matched'] ) {
			$html .= QP_IFI_UI::callout( 'info', __( 'No matching posts', 'quintaphon-featured-image-autopilot' ), esc_html__( 'Nothing fits this task and these filters. Change the filters or start over.', 'quintaphon-featured-image-autopilot' ) );
			$html .= '<p>' . self::restart( __( 'Start Over', 'quintaphon-featured-image-autopilot' ) ) . '</p>';
			if ( $state['filters'] ) {
				$html .= self::filters_form( $state ) . self::back_to_scope( $state );
			}
			return $html;
		}

		if ( $job['matched'] === $job['total'] ) {
			$sentence = sprintf(
				/* translators: %s: number of posts. */
				_n( '%s post or page matches and will be changed.', '%s posts or pages match and will be changed.', $job['matched'], 'quintaphon-featured-image-autopilot' ),
				number_format_i18n( $job['matched'] )
			);
		} else {
			$sentence = sprintf(
				/* translators: 1: matching posts, 2: posts that will be changed. */
				_n( '%1$s post or page matches, %2$s of them will be changed. The others keep their current image.', '%1$s posts or pages match, %2$s of them will be changed. The others keep their current image.', $job['matched'], 'quintaphon-featured-image-autopilot' ),
				number_format_i18n( $job['matched'] ),
				number_format_i18n( $job['total'] )
			);
		}
		$html .= '<div class="qpifi-banner">' . QP_IFI_UI::icon( 'clipboard', 22 ) . '<div><h2>' . esc_html__( 'Review the changes', 'quintaphon-featured-image-autopilot' ) . '</h2><p>' . esc_html( $sentence ) . '</p></div></div>';

		if ( $job['matched'] > self::PREVIEW ) {
			/* translators: 1: rows shown, 2: all matching posts. */
			$html .= '<p class="qpifi-muted qpifi-note">' . esc_html( sprintf( __( 'Showing the first %1$s of %2$s. The change applies to all of them.', 'quintaphon-featured-image-autopilot' ), number_format_i18n( self::PREVIEW ), number_format_i18n( $job['matched'] ) ) ) . '</p>';
		}

		self::prime( $job['listed'] );
		$html .= '<div class="qpifi-card"><div class="qpifi-table-wrap"><table class="qpifi-table qpifi-preview"><thead><tr><th class="qpifi-col-num">#</th><th>' . esc_html__( 'Post', 'quintaphon-featured-image-autopilot' ) . '</th><th>' . esc_html__( 'Current image', 'quintaphon-featured-image-autopilot' ) . '</th><th>' . esc_html__( 'Target image', 'quintaphon-featured-image-autopilot' ) . '</th></tr></thead><tbody>';
		foreach ( $job['listed'] as $i => $id ) {
			$post = get_post( $id );
			if ( ! $post ) {
				continue;
			}
			$current = (int) get_post_meta( $id, '_thumbnail_id', true );
			$target  = array_key_exists( $id, $job['items'] ) ? (int) $job['items'][ $id ] : $current;
			$type    = get_post_type_object( $post->post_type );
			$status  = get_post_status_object( $post->post_status );
			$author  = get_userdata( (int) $post->post_author );

			$html .= '<tr><td class="qpifi-col-num">' . esc_html( number_format_i18n( $i + 1 ) ) . '</td><td>' . self::title_link( $post ) . '<div class="qpifi-post-meta">';
			$html .= '<span class="qpifi-badge qpifi-badge-muted">' . esc_html( $type ? $type->labels->singular_name : $post->post_type ) . '</span>';
			$html .= '<span class="qpifi-badge qpifi-badge-ok">' . esc_html( $status ? $status->label : $post->post_status ) . '</span>';
			$html .= '<span>' . esc_html( get_the_date( '', $post ) ) . '</span>';
			$html .= $author ? '<span>' . esc_html( $author->display_name ) . '</span>' : '';
			$html .= '</div></td><td>' . QP_IFI_UI::thumb( $current ) . '</td><td>' . QP_IFI_UI::thumb( $target ) . '</td></tr>';
		}
		$html .= '</tbody></table></div></div>';

		if ( $job['total'] > 0 ) {
			$questions = array(
				'set'        => __( 'Apply the selected image to the listed items?', 'quintaphon-featured-image-autopilot' ),
				'replace'    => __( 'Replace the old images with the selected image on all listed items?', 'quintaphon-featured-image-autopilot' ),
				'remove'     => __( 'Remove the selected image from all listed items?', 'quintaphon-featured-image-autopilot' ),
				'random'     => __( 'Spread the selected images over the listed items?', 'quintaphon-featured-image-autopilot' ),
				'remove_all' => __( 'Remove the featured image from all listed items?', 'quintaphon-featured-image-autopilot' ),
				'rules'      => __( 'Give the listed items the image your rules pick?', 'quintaphon-featured-image-autopilot' ),
			);
			$html     .= '<div class="qpifi-confirm-card">' . QP_IFI_UI::icon( 'shield', 24 ) . '<div class="qpifi-confirm-text"><h2>' . esc_html( $questions[ $state['task'] ] ) . '</h2><p>' . esc_html__( 'This writes to the database. You can undo this run afterwards from the Bulk Manager.', 'quintaphon-featured-image-autopilot' ) . '</p></div>';
			$html     .= self::form_open( 'done' ) . self::hidden( $state ) . '<div class="qpifi-confirm-actions">' . QP_IFI_UI::button(
				__( 'Apply now', 'quintaphon-featured-image-autopilot' ),
				array(
					'type'  => 'submit',
					'icon'  => 'check',
					'class' => 'primary',
				)
			) . '<a class="qpifi-cancel" href="' . esc_url( QP_IFI_Admin::url( 'bulk' ) ) . '">' . esc_html__( 'Cancel', 'quintaphon-featured-image-autopilot' ) . '</a></div></form></div>';
		} elseif ( 'rules' === $state['task'] ) {
			$html .= QP_IFI_UI::callout( 'info', __( 'Nothing to change', 'quintaphon-featured-image-autopilot' ), esc_html__( 'Your rules pick no new image for any of the listed posts. Add rules for their categories or tags, or check one post with Test a post on the Rule Helper.', 'quintaphon-featured-image-autopilot' ) );
		} else {
			$html .= QP_IFI_UI::callout( 'info', __( 'Nothing to change', 'quintaphon-featured-image-autopilot' ), esc_html__( 'Every listed post already has a featured image, so nothing would change. Tick "Overwrite" on the Scope step to replace them.', 'quintaphon-featured-image-autopilot' ) );
		}
		$html .= self::save_task_form( $state );

		if ( $state['filters'] ) {
			$html .= '<h2 class="qpifi-section-title">' . esc_html__( 'Adjust filters', 'quintaphon-featured-image-autopilot' ) . '</h2>' . self::filters_form( $state );
		}
		if ( 'replace' !== $state['task'] ) {
			$html .= self::back_to_scope( $state );
		}
		return $html;
	}

	/* ------------------------------------------------------------------
	 * Step 5: Done
	 * ------------------------------------------------------------------ */

	/**
	 * Progress panel; bulk.js runs the batches.
	 *
	 * @return string
	 */
	private static function screen_done() {
		$job = get_transient( QP_IFI_Options::JOB . get_current_user_id() );
		if ( ! is_array( $job ) || ! isset( $job['items'], $job['total'] ) ) {
			return self::tracker( 5 ) . QP_IFI_UI::callout( 'info', __( 'This bulk task is no longer available', 'quintaphon-featured-image-autopilot' ), esc_html__( 'It was already applied or it expired after 24 hours. Review the changes again to start a new run.', 'quintaphon-featured-image-autopilot' ) ) . '<p>' . self::restart() . '</p>';
		}
		if ( ! $job['total'] ) {
			delete_transient( QP_IFI_Options::JOB . get_current_user_id() );
			return self::tracker( 5, true ) . QP_IFI_UI::callout( 'info', __( 'Nothing to change', 'quintaphon-featured-image-autopilot' ), esc_html__( 'None of the matching posts needed a change.', 'quintaphon-featured-image-autopilot' ) ) . '<p>' . self::restart() . '</p>';
		}
		$html  = '<div id="qpifi-tracker-wrap">' . self::tracker( 5 ) . '</div>';
		$html .= '<div class="qpifi-run" id="qpifi-run" data-total="' . esc_attr( (string) $job['total'] ) . '" data-done="' . esc_attr( (string) $job['done'] ) . '">';
		$html .= '<div class="qpifi-banner is-running">' . QP_IFI_UI::icon( 'refresh', 22 ) . '<div><h2>' . esc_html__( 'Applying changes', 'quintaphon-featured-image-autopilot' ) . '</h2><p>';
		$html .= esc_html(
			sprintf(
				/* translators: %s: number of posts. */
				_n( '%s post is updated in small batches. Keep this page open until it finishes.', '%s posts are updated in small batches. Keep this page open until it finishes.', $job['total'], 'quintaphon-featured-image-autopilot' ),
				number_format_i18n( $job['total'] )
			)
		);
		$html .= '</p></div></div>';
		$html .= '<div class="qpifi-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><span id="qpifi-progress-bar"></span></div>';
		$html .= '<p class="qpifi-progress-text" id="qpifi-progress-text" aria-live="polite"></p>';
		$html .= '<div class="qpifi-run-error" id="qpifi-run-error" hidden><p></p>' . QP_IFI_UI::button(
			__( 'Try again', 'quintaphon-featured-image-autopilot' ),
			array(
				'icon'  => 'refresh',
				'attrs' => array( 'id' => 'qpifi-retry' ),
			)
		) . '</div>';
		return $html . '</div>';
	}

	/**
	 * Results view after the last batch.
	 *
	 * @param array $job Finished job.
	 * @return string
	 */
	public static function results_html( $job ) {
		$html  = '<div class="qpifi-banner is-success">' . QP_IFI_UI::icon( 'check', 22 ) . '<div><h2>' . esc_html__( 'All done', 'quintaphon-featured-image-autopilot' ) . '</h2><p>' . esc_html__( 'The bulk run is finished.', 'quintaphon-featured-image-autopilot' ) . '</p></div></div>';
		$text  = esc_html(
			sprintf(
				/* translators: 1: posts updated, 2: posts processed. */
				_n( '%1$s of %2$s post updated.', '%1$s of %2$s posts updated.', $job['total'], 'quintaphon-featured-image-autopilot' ),
				number_format_i18n( $job['updated'] ),
				number_format_i18n( $job['total'] )
			)
		);
		if ( $job['unchanged'] ) {
			$text .= ' ' . esc_html(
				sprintf(
					/* translators: %s: number of posts. */
					_n( '%s already had this result and was left as it is.', '%s already had this result and were left as they are.', $job['unchanged'], 'quintaphon-featured-image-autopilot' ),
					number_format_i18n( $job['unchanged'] )
				)
			);
		}
		if ( $job['skipped'] ) {
			$text .= ' ' . esc_html(
				sprintf(
					/* translators: %s: number of posts. */
					_n( '%s was skipped because you are not allowed to edit it.', '%s were skipped because you are not allowed to edit them.', $job['skipped'], 'quintaphon-featured-image-autopilot' ),
					number_format_i18n( $job['skipped'] )
				)
			);
		}
		$html .= QP_IFI_UI::callout( 'ok', __( 'Results', 'quintaphon-featured-image-autopilot' ), $text );

		if ( $job['total'] > self::PREVIEW ) {
			/* translators: %s: number of rows shown. */
			$html .= '<p class="qpifi-muted qpifi-note">' . esc_html( sprintf( __( 'Showing the first %s processed posts.', 'quintaphon-featured-image-autopilot' ), number_format_i18n( self::PREVIEW ) ) ) . '</p>';
		}

		$ids = array();
		foreach ( $job['sample'] as $row ) {
			$ids[] = (int) $row[0];
		}
		self::prime( $ids );
		$html .= '<div class="qpifi-card"><div class="qpifi-table-wrap"><table class="qpifi-table qpifi-results"><thead><tr><th class="qpifi-col-num">#</th><th>' . esc_html__( 'Post and its featured image now', 'quintaphon-featured-image-autopilot' ) . '</th><th class="qpifi-col-state">' . esc_html__( 'Result', 'quintaphon-featured-image-autopilot' ) . '</th></tr></thead><tbody>';
		foreach ( $job['sample'] as $i => $row ) {
			$post = get_post( (int) $row[0] );
			if ( ! $post ) {
				continue;
			}
			$state = (string) $row[1];
			if ( 'updated' === $state ) {
				$line = '<span class="qpifi-result is-updated">' . QP_IFI_UI::icon( 'check', 14 ) . esc_html__( 'updated', 'quintaphon-featured-image-autopilot' ) . '</span>';
			} elseif ( 'skipped' === $state ) {
				$line = '<span class="qpifi-result is-skipped">' . QP_IFI_UI::icon( 'minus', 14 ) . esc_html__( 'skipped, no permission', 'quintaphon-featured-image-autopilot' ) . '</span>';
			} else {
				$line = '<span class="qpifi-result is-unchanged">' . QP_IFI_UI::icon( 'minus', 14 ) . esc_html__( 'unchanged', 'quintaphon-featured-image-autopilot' ) . '</span>';
			}
			$type  = get_post_type_object( $post->post_type );
			$meta  = ( $type ? $type->labels->singular_name . ' · ' : '' ) . get_the_date( '', $post );
			$html .= '<tr class="' . ( 'updated' === $state ? '' : 'is-faded' ) . '"><td class="qpifi-col-num">' . esc_html( number_format_i18n( $i + 1 ) ) . '</td><td><div class="qpifi-result-post">' . QP_IFI_UI::thumb( (int) get_post_meta( $post->ID, '_thumbnail_id', true ), __( 'No image', 'quintaphon-featured-image-autopilot' ) ) . '<div class="qpifi-result-text">' . self::title_link( $post ) . '<small>' . esc_html( $meta ) . '</small></div></div></td><td class="qpifi-col-state">' . $line . '</td></tr>';
		}
		$html .= '</tbody></table></div></div>';
		$undo = '';
		if ( ! empty( $job['undoable'] ) && ! empty( $job['before'] ) ) {
			$undo = self::form_open( 'undo' ) . QP_IFI_UI::button(
				__( 'Undo this run', 'quintaphon-featured-image-autopilot' ),
				array(
					'type' => 'submit',
					'icon' => 'refresh',
				)
			) . '</form>';
		}
		$html .= '<div class="qpifi-actions-row">' . $undo . QP_IFI_UI::button(
			__( 'Start another run', 'quintaphon-featured-image-autopilot' ),
			array(
				'href'  => QP_IFI_Admin::url( 'bulk' ),
				'icon'  => 'wand',
				'class' => 'primary',
			)
		) . QP_IFI_UI::button(
			__( 'Support development', 'quintaphon-featured-image-autopilot' ),
			array(
				'href'  => QPIFI_DONATE_URL,
				'icon'  => 'coffee',
				'attrs' => array(
					'target' => '_blank',
					'rel'    => 'noopener noreferrer',
				),
			)
		) . '</div>';
		return $html;
	}

	/**
	 * Apply the next batch of the current user's job (admin-ajax).
	 */
	public static function ajax_batch() {
		if ( ! check_ajax_referer( 'qpifi_bulk_batch', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Reload the page and try again.', 'quintaphon-featured-image-autopilot' ) ), 403 );
		}
		if ( ! QP_IFI_Admin::can( 'bulk' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to run bulk tasks.', 'quintaphon-featured-image-autopilot' ) ), 403 );
		}
		wp_raise_memory_limit( 'admin' );

		$key = QP_IFI_Options::JOB . get_current_user_id();
		$job = get_transient( $key );
		if ( ! is_array( $job ) || ! isset( $job['items'], $job['done'], $job['total'] ) ) {
			wp_send_json_error( array( 'message' => __( 'This bulk task is no longer available. It was already applied or it expired. Review the changes again.', 'quintaphon-featured-image-autopilot' ) ) );
		}

		QP_IFI_Stats::pause();
		foreach ( array_slice( $job['items'], (int) $job['done'], self::BATCH, true ) as $post_id => $target ) {
			$post_id = (int) $post_id;
			$target  = (int) $target;
			if ( ! get_post( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
				$result = 'skipped';
			} else {
				$before = (int) get_post_meta( $post_id, '_thumbnail_id', true );
				if ( $target > 0 ) {
					$result = $before !== $target && set_post_thumbnail( $post_id, $target ) ? 'updated' : 'unchanged';
				} else {
					$result = '' !== (string) get_post_meta( $post_id, '_thumbnail_id', true ) && delete_post_thumbnail( $post_id ) ? 'updated' : 'unchanged';
				}
				if ( 'updated' === $result && ! empty( $job['undoable'] ) ) {
					$job['before'][ $post_id ] = $before;
				}
			}
			++$job[ $result ];
			++$job['done'];
			if ( count( $job['sample'] ) < self::PREVIEW ) {
				$job['sample'][] = array( $post_id, $result );
			}
		}
		QP_IFI_Stats::resume();

		$finished = $job['done'] >= $job['total'];
		$response = array(
			'done'     => (int) $job['done'],
			'total'    => (int) $job['total'],
			'finished' => $finished,
		);
		if ( $finished ) {
			delete_transient( $key );
			if ( ! empty( $job['undoable'] ) && ! empty( $job['before'] ) ) {
				update_user_meta(
					get_current_user_id(),
					QP_IFI_Options::UNDO_META,
					array(
						'task'  => (string) $job['task'],
						'time'  => time(),
						'items' => $job['before'],
					)
				);
			}
			$response['html'] = self::results_html( $job );
		} else {
			set_transient( $key, $job, DAY_IN_SECONDS );
		}
		wp_send_json_success( $response );
	}

	/* ------------------------------------------------------------------
	 * Undo and saved tasks
	 * ------------------------------------------------------------------ */

	/**
	 * What the last run of the current user changed, or null.
	 *
	 * @return array|null
	 */
	private static function last_run() {
		$undo = get_user_meta( get_current_user_id(), QP_IFI_Options::UNDO_META, true );
		return is_array( $undo ) && ! empty( $undo['items'] ) ? $undo : null;
	}

	/**
	 * Card on the Task step that offers to undo the last run.
	 *
	 * @return string
	 */
	private static function undo_card() {
		$undo = self::last_run();
		if ( ! $undo ) {
			return '';
		}
		$tasks = self::tasks();
		$count = count( $undo['items'] );
		$label = isset( $tasks[ $undo['task'] ] ) ? $tasks[ $undo['task'] ][0] : '';
		$text  = sprintf(
			/* translators: 1: task name, 2: number of posts, 3: date and time. */
			_n( '%1$s changed %2$s post on %3$s.', '%1$s changed %2$s posts on %3$s.', $count, 'quintaphon-featured-image-autopilot' ),
			$label,
			number_format_i18n( $count ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $undo['time'] )
		);
		return '<div class="qpifi-confirm-card qpifi-undo-card">' . QP_IFI_UI::icon( 'refresh', 22 ) . '<div class="qpifi-confirm-text"><h2>' . esc_html__( 'Undo your last run', 'quintaphon-featured-image-autopilot' ) . '</h2><p>' . esc_html( $text . ' ' . __( 'Undo puts back the featured images those posts had before.', 'quintaphon-featured-image-autopilot' ) ) . '</p></div>'
			. self::form_open( 'undo' ) . QP_IFI_UI::button(
				__( 'Undo last run', 'quintaphon-featured-image-autopilot' ),
				array(
					'type' => 'submit',
					'icon' => 'refresh',
				)
			) . '</form></div>';
	}

	/**
	 * Undo step: turn the saved before-values into a job and run it.
	 *
	 * @return string
	 */
	private static function screen_undo() {
		$undo = self::last_run();
		if ( ! $undo ) {
			return self::tracker( 5, true ) . QP_IFI_UI::callout( 'info', __( 'Nothing to undo', 'quintaphon-featured-image-autopilot' ), esc_html__( 'The last run was already undone, or no run has finished yet.', 'quintaphon-featured-image-autopilot' ) ) . '<p>' . self::restart() . '</p>';
		}
		$items = array();
		foreach ( $undo['items'] as $post_id => $image ) {
			$items[ (int) $post_id ] = (int) $image;
		}
		$job = array(
			'task'      => 'undo',
			'items'     => $items,
			'listed'    => array(),
			'matched'   => count( $items ),
			'total'     => count( $items ),
			'done'      => 0,
			'updated'   => 0,
			'unchanged' => 0,
			'skipped'   => 0,
			'sample'    => array(),
			'undoable'  => false,
			'before'    => array(),
		);
		set_transient( QP_IFI_Options::JOB . get_current_user_id(), $job, DAY_IN_SECONDS );
		delete_user_meta( get_current_user_id(), QP_IFI_Options::UNDO_META );
		return self::screen_done();
	}

	/**
	 * Short description of a saved state.
	 *
	 * @param array $state State.
	 * @return string
	 */
	private static function state_line( $state ) {
		$tasks = self::tasks();
		$parts = array( isset( $tasks[ $state['task'] ] ) ? $tasks[ $state['task'] ][0] : $state['task'] );
		if ( in_array( 'only_empty', $state['opts'], true ) ) {
			$parts[] = __( 'only empty', 'quintaphon-featured-image-autopilot' );
		}
		if ( in_array( 'overwrite', $state['opts'], true ) ) {
			$parts[] = __( 'overwrite', 'quintaphon-featured-image-autopilot' );
		}
		foreach ( self::filter_lines( $state, true ) as $line ) {
			$parts[] = $line;
		}
		return implode( ' · ', $parts );
	}

	/**
	 * Saved tasks on the Task step.
	 *
	 * @return string
	 */
	private static function saved_tasks_card() {
		$tasks = QP_IFI_Options::saved_tasks();
		if ( ! $tasks ) {
			return '';
		}
		$html = '<section class="qpifi-panel qpifi-saved-tasks">' . self::group_head( 'clipboard', __( 'Saved tasks', 'quintaphon-featured-image-autopilot' ), __( 'Run a task you saved before. It opens on the Review step, so you see the posts before anything changes.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<ul class="qpifi-task-list">';
		foreach ( $tasks as $id => $task ) {
			if ( empty( $task['state'] ) || ! is_array( $task['state'] ) ) {
				continue;
			}
			$state  = wp_parse_args(
				$task['state'],
				array(
					'task'      => '',
					'image'     => 0,
					'images'    => array(),
					'old'       => array(),
					'opts'      => array(),
					'filters'   => array(),
					'types_set' => false,
					'types'     => array(),
					'cat'       => 0,
					'tag'       => 0,
				)
			);
			$thumb  = $state['image'] ? $state['image'] : ( $state['images'] ? $state['images'][0] : 0 );
			$delete = wp_nonce_url(
				QP_IFI_Admin::url(
					'bulk',
					array(
						'qpifi_step'    => 'delete_task',
						'qpifi_task_id' => $id,
					)
				),
				'qpifi_bulk_delete_task'
			);
			$html  .= '<li class="qpifi-task-item"><span class="qpifi-task-thumb">' . ( $thumb && QP_IFI_Options::is_image( $thumb ) ? self::mini_grid( array( $thumb ) ) : QP_IFI_UI::icon( 'wand', 18 ) ) . '</span>';
			$html  .= '<span class="qpifi-task-text"><strong>' . esc_html( (string) $task['name'] ) . '</strong><small>' . esc_html( self::state_line( $state ) ) . '</small></span>';
			$html  .= '<span class="qpifi-task-actions">' . QP_IFI_UI::button(
				__( 'Run', 'quintaphon-featured-image-autopilot' ),
				array(
					'href'  => self::review_url( $state ),
					'icon'  => 'arrow-right',
					'class' => 'sm',
				)
			) . '<a class="qpifi-icon-btn qpifi-rule-delete" href="' . esc_url( $delete ) . '" title="' . esc_attr__( 'Delete saved task', 'quintaphon-featured-image-autopilot' ) . '" aria-label="' . esc_attr__( 'Delete saved task', 'quintaphon-featured-image-autopilot' ) . '" data-qpifi-confirm="' . esc_attr__( 'Delete this saved task?', 'quintaphon-featured-image-autopilot' ) . '" data-qpifi-text="' . esc_attr__( 'Only the saved task goes away. Featured images are not touched.', 'quintaphon-featured-image-autopilot' ) . '" data-qpifi-ok="' . esc_attr__( 'Delete', 'quintaphon-featured-image-autopilot' ) . '" data-qpifi-danger="1">' . QP_IFI_UI::icon( 'trash' ) . '</a></span></li>';
		}
		return $html . '</ul></section>';
	}

	/**
	 * "Save this task" form under the review.
	 *
	 * @param array $state State.
	 * @return string
	 */
	private static function save_task_form( $state ) {
		$tasks = self::tasks();
		return '<section class="qpifi-panel qpifi-save-task">' . self::group_head( 'clipboard', __( 'Save this task', 'quintaphon-featured-image-autopilot' ), __( 'Keep these choices to run them again later in one click.', 'quintaphon-featured-image-autopilot' ) )
			. self::form_open( 'save_task' ) . self::hidden( $state ) . '<div class="qpifi-inline-form"><input type="text" class="qpifi-input" name="qpifi_task_name" maxlength="80" placeholder="' . esc_attr( $tasks[ $state['task'] ][0] ) . '" aria-label="' . esc_attr__( 'Name of the saved task', 'quintaphon-featured-image-autopilot' ) . '">'
			. QP_IFI_UI::button(
				__( 'Save task', 'quintaphon-featured-image-autopilot' ),
				array(
					'type' => 'submit',
					'icon' => 'check',
				)
			) . '</div></form></section>';
	}

	/* ------------------------------------------------------------------
	 * Orphan cleanup
	 * ------------------------------------------------------------------ */

	/**
	 * Distinct featured image IDs whose attachment no longer exists or is not an image.
	 * Never looks at files on disk, so offloaded media is safe.
	 *
	 * @return int[]
	 */
	private static function orphan_ids() {
		global $wpdb;
		// One pass over the featured image meta; runs only when the user asks for this task.
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			"SELECT DISTINCT CAST(m.meta_value AS UNSIGNED) FROM {$wpdb->postmeta} m LEFT JOIN {$wpdb->posts} a ON a.ID = CAST(m.meta_value AS UNSIGNED) WHERE m.meta_key = '_thumbnail_id' AND CAST(m.meta_value AS UNSIGNED) > 0 AND ( a.ID IS NULL OR a.post_type <> 'attachment' OR a.post_mime_type NOT LIKE 'image/%' )"
		);
		return array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
	}

	/**
	 * Review step of Orphan cleanup (or Done when there is nothing to clean).
	 *
	 * @return string
	 */
	private static function screen_orphans() {
		$ids = self::orphan_ids();
		if ( ! $ids ) {
			return self::tracker( 5, true ) . '<div class="qpifi-banner is-success">' . QP_IFI_UI::icon( 'check', 22 ) . '<div><h2>' . esc_html__( 'Nothing updated', 'quintaphon-featured-image-autopilot' ) . '</h2><p>' . esc_html__( 'Every featured image points to an image that still exists. There is nothing to clean up.', 'quintaphon-featured-image-autopilot' ) . '</p></div></div><p>' . self::restart( __( 'Start another run', 'quintaphon-featured-image-autopilot' ) ) . '</p>';
		}
		$count = count( $ids );
		$html  = self::tracker( 4 );
		/* translators: %s: number of image references. */
		$html .= '<div class="qpifi-banner">' . QP_IFI_UI::icon( 'alert', 22 ) . '<div><h2>' . esc_html( sprintf( _n( '%s orphaned image reference found', '%s orphaned image references found', $count, 'quintaphon-featured-image-autopilot' ), number_format_i18n( $count ) ) ) . '</h2></div></div>';
		$html .= QP_IFI_UI::callout( 'warn', __( 'These references point to missing images', 'quintaphon-featured-image-autopilot' ), esc_html__( 'Some posts name a featured image that was deleted from the media library or is not an image. Removing the reference leaves those posts without a featured image, so they can get a new one.', 'quintaphon-featured-image-autopilot' ) );
		$html .= '<div class="qpifi-confirm-card is-danger">' . QP_IFI_UI::icon( 'trash', 24 ) . '<div class="qpifi-confirm-text"><h2>' . esc_html__( 'Remove all orphaned references?', 'quintaphon-featured-image-autopilot' ) . '</h2><p>' . esc_html__( 'This cannot be undone.', 'quintaphon-featured-image-autopilot' ) . '</p></div>';
		$html .= self::form_open( 'orphans_apply' ) . '<input type="hidden" name="qpifi_task" value="orphans"><div class="qpifi-confirm-actions">' . QP_IFI_UI::button(
			__( 'Delete references', 'quintaphon-featured-image-autopilot' ),
			array(
				'type'  => 'submit',
				'icon'  => 'trash',
				'class' => 'danger-solid',
			)
		) . '<a class="qpifi-cancel" href="' . esc_url( QP_IFI_Admin::url( 'bulk' ) ) . '">' . esc_html__( 'Cancel', 'quintaphon-featured-image-autopilot' ) . '</a></div></form></div>';
		return $html;
	}

	/**
	 * Remove the orphaned references in one request.
	 *
	 * @return string
	 */
	private static function screen_orphans_apply() {
		global $wpdb;
		$ids     = self::orphan_ids();
		$cleaned = 0;
		$skipped = 0;
		if ( $ids ) {
			$values = array_map( 'strval', $ids );
			$ph     = implode( ', ', array_fill( 0, count( $values ), '%s' ) );
			$posts  = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value IN ($ph)",
					$values
				)
			);
			QP_IFI_Stats::pause();
			foreach ( array_map( 'intval', (array) $posts ) as $post_id ) {
				if ( ! current_user_can( 'edit_post', $post_id ) ) {
					++$skipped;
					continue;
				}
				if ( delete_post_meta( $post_id, '_thumbnail_id' ) ) {
					++$cleaned;
				}
			}
			QP_IFI_Stats::resume();
		}
		$text = esc_html(
			sprintf(
				/* translators: %s: number of posts. */
				_n( '%s post was cleaned.', '%s posts were cleaned.', $cleaned, 'quintaphon-featured-image-autopilot' ),
				number_format_i18n( $cleaned )
			)
		);
		if ( $skipped ) {
			$text .= ' ' . esc_html(
				sprintf(
					/* translators: %s: number of posts. */
					_n( '%s was skipped because you are not allowed to edit it.', '%s were skipped because you are not allowed to edit them.', $skipped, 'quintaphon-featured-image-autopilot' ),
					number_format_i18n( $skipped )
				)
			);
		}
		return self::tracker( 5, true ) . '<div class="qpifi-banner is-success">' . QP_IFI_UI::icon( 'check', 22 ) . '<div><h2>' . esc_html__( 'All done', 'quintaphon-featured-image-autopilot' ) . '</h2><p>' . esc_html__( 'The orphan cleanup is finished.', 'quintaphon-featured-image-autopilot' ) . '</p></div></div>'
			. QP_IFI_UI::callout( 'ok', __( 'Results', 'quintaphon-featured-image-autopilot' ), $text )
			. '<p>' . self::restart( __( 'Start another run', 'quintaphon-featured-image-autopilot' ) ) . '</p>';
	}
}
