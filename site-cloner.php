<?php
/**
 * Plugin Name:       Site Cloner
 * Plugin URI:        https://github.com/site-cloner/site-cloner
 * Description:       Clone pages, media, menus, layout styles, and a mirrored menu plugin from a public website URL.
 * Version:           1.3.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Site Cloner
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       site-cloner
 *
 * @package SiteCloner
 */

defined( 'ABSPATH' ) || exit;

define( 'SITE_CLONER_VERSION', '1.3.0' );
define( 'SITE_CLONER_FILE', __FILE__ );
define( 'SITE_CLONER_PATH', plugin_dir_path( __FILE__ ) );
define( 'SITE_CLONER_URL', plugin_dir_url( __FILE__ ) );

require_once SITE_CLONER_PATH . 'includes/class-site-cloner-crawler.php';
require_once SITE_CLONER_PATH . 'includes/class-site-cloner-layout.php';
require_once SITE_CLONER_PATH . 'includes/class-site-cloner-theme-builder.php';
require_once SITE_CLONER_PATH . 'includes/class-site-cloner-menu-plugin-builder.php';
require_once SITE_CLONER_PATH . 'includes/class-site-cloner-importer.php';
require_once SITE_CLONER_PATH . 'includes/class-site-cloner-admin.php';
require_once SITE_CLONER_PATH . 'includes/class-site-cloner.php';

/**
 * Bootstrap the plugin.
 *
 * @return Site_Cloner
 */
function site_cloner() {
	return Site_Cloner::instance();
}

site_cloner();
