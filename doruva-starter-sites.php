<?php
/**
 * Plugin Name:       Doruva Starter Sites
 * Plugin URI:        https://doruva.com/en/products/wordpress-plugins/doruva-starter-sites/
 * Description:       One-click starter sites for the Doruva Thema block theme: pages, posts, menus, images and the matching style variation — with a clean undo.
 * Version:           3.1.1
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Doruva
 * Author URI:        https://doruva.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       doruva-starter-sites
 * Domain Path:       /languages
 *
 * @package Doruva_Starter_Sites
 */

defined( 'ABSPATH' ) || exit;

define( 'DORUVA_SS_VERSION', '3.1.1' );
define( 'DORUVA_SS_FILE', __FILE__ );
define( 'DORUVA_SS_DIR', plugin_dir_path( __FILE__ ) );
define( 'DORUVA_SS_URL', plugin_dir_url( __FILE__ ) );
define( 'DORUVA_SS_THEME', 'doruva-thema' );

require_once DORUVA_SS_DIR . 'includes/class-demos.php';
require_once DORUVA_SS_DIR . 'includes/class-assets.php';
require_once DORUVA_SS_DIR . 'includes/class-state.php';
require_once DORUVA_SS_DIR . 'includes/class-importer.php';
require_once DORUVA_SS_DIR . 'includes/class-rest.php';
require_once DORUVA_SS_DIR . 'includes/class-admin.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once DORUVA_SS_DIR . 'includes/class-cli.php';
	WP_CLI::add_command( 'doruva-starter-sites', '\Doruva\StarterSites\CLI' );
}

add_action(
	'plugins_loaded',
	static function () {
		\Doruva\StarterSites\Rest::init();
		\Doruva\StarterSites\Admin::init();
	}
);
