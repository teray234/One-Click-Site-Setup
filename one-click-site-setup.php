<?php
/**
 * Plugin Name: One-Click Site Setup
 * Plugin URI:  https://github.com/teray234/One-Click-Site-Setup
 * Description: Wipe default posts, pages, comments, and plugins, then enable pretty permalinks — in one click.
 * Version:     1.0.0
 * Author:      zunnesco-dev
 * Author URI:  https://github.com/zunnesco-dev
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: one-click-site-setup
 * Requires at least: 6.0
 * Requires PHP: 7.4
 *
 * @package OneClickSiteSetup
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'OCSS_VERSION', '1.0.0' );
define( 'OCSS_PLUGIN_FILE', __FILE__ );
define( 'OCSS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'OCSS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'OCSS_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

require_once OCSS_PLUGIN_DIR . 'includes/class-runner.php';
require_once OCSS_PLUGIN_DIR . 'includes/class-admin.php';
require_once OCSS_PLUGIN_DIR . 'includes/class-plugin.php';

add_action(
	'plugins_loaded',
	static function () {
		( new \OneClickSiteSetup\Plugin() )->register();
	}
);
