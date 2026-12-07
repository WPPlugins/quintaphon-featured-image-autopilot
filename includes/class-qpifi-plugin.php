<?php
/**
 * Bootstrap: wires the parts together and handles activation.
 *
 * @package Thumbrule
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plugin entry point.
 */
final class QP_IFI_Plugin {

	/**
	 * Register everything. Presets and stats hooks run everywhere; the rest only in the admin.
	 */
	public static function init() {
		add_action( 'init', array( 'QP_IFI_Migration', 'maybe_run' ), 99 );

		foreach ( array( QP_IFI_Options::SETTINGS, QP_IFI_Options::PRESETS ) as $option ) {
			add_action( 'add_option_' . $option, array( 'QP_IFI_Options', 'reset_cache' ) );
			add_action( 'update_option_' . $option, array( 'QP_IFI_Options', 'reset_cache' ) );
			add_action( 'delete_option_' . $option, array( 'QP_IFI_Options', 'reset_cache' ) );
		}

		QP_IFI_Auto::init();
		QP_IFI_Stats::init();

		if ( is_admin() ) {
			QP_IFI_Admin::init();
			QP_IFI_Columns::init();
			QP_IFI_Bulk::init();
			QP_IFI_Presets::init();
			QP_IFI_Helper::init();
			QP_IFI_Settings::init();
		}
	}

	/**
	 * Activation: import data from older versions. On a network activation each site imports on its first load.
	 *
	 * @param bool $network_wide Network activation.
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			return;
		}
		QP_IFI_Migration::maybe_run();
	}
}
