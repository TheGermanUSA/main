<?php
/**
 * Uninstall cleanup.
 *
 * @package SiteCloner
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'site_cloner_job' );
delete_option( 'site_cloner_stylesheet_url' );
delete_option( 'site_cloner_site_setup' );
delete_option( 'site_cloner_active_theme' );
delete_option( 'site_cloner_menu_config' );
