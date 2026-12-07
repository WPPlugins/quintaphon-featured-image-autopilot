<?php
/**
 * Plugin Name:       Thumbrule - Automatic Featured Images
 * Plugin URI:        https://quintaphon.com/wordpress/thumbrule/
 * Description:       Set, replace and remove featured images in bulk, give new posts an image automatically by category, tag, author, post type or the first image in the content, and manage images straight from the post lists.
 * Version:           2.3.1
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Quintaphon
 * Author URI:        https://quintaphon.com/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       quintaphon-featured-image-autopilot
 *
 * @package Thumbrule
 */

defined( 'ABSPATH' ) || exit;

define( 'QPIFI_VERSION', '2.3.1' );
define( 'QPIFI_FILE', __FILE__ );
define( 'QPIFI_DIR', plugin_dir_path( __FILE__ ) );
define( 'QPIFI_URL', plugin_dir_url( __FILE__ ) );
define( 'QPIFI_SLUG', 'quintaphon-featured-image-autopilot' );
define( 'QPIFI_SITE_URL', 'https://quintaphon.com/wordpress/thumbrule/' );
define( 'QPIFI_DONATE_URL', 'https://buymeacoffee.com/quintaphon' );

require_once QPIFI_DIR . 'includes/class-qpifi-options.php';
require_once QPIFI_DIR . 'includes/class-qpifi-migration.php';
require_once QPIFI_DIR . 'includes/class-qpifi-stats.php';
require_once QPIFI_DIR . 'includes/class-qpifi-auto.php';
require_once QPIFI_DIR . 'includes/class-qpifi-fallback.php';
require_once QPIFI_DIR . 'includes/class-qpifi-plugin.php';

if ( is_admin() ) {
	require_once QPIFI_DIR . 'includes/class-qpifi-ui.php';
	require_once QPIFI_DIR . 'includes/class-qpifi-admin.php';
	require_once QPIFI_DIR . 'includes/class-qpifi-columns.php';
	require_once QPIFI_DIR . 'includes/class-qpifi-dashboard.php';
	require_once QPIFI_DIR . 'includes/class-qpifi-bulk.php';
	require_once QPIFI_DIR . 'includes/class-qpifi-presets.php';
	require_once QPIFI_DIR . 'includes/class-qpifi-helper.php';
	require_once QPIFI_DIR . 'includes/class-qpifi-settings.php';
}

register_activation_hook( __FILE__, array( 'QP_IFI_Plugin', 'activate' ) );

QP_IFI_Plugin::init();
