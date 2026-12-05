<?php
/**
 * Plugin Name:       Sanctoria Sigla – Local Fonts & Privacy
 * Plugin URI:        https://wordpress.org/plugins/sanctoria-sigla/
 * Description:       Host the Google Fonts your site already uses on your own server, remove the leftover requests to Google, and see every outside service your pages contact. Scans first and changes nothing until you click Host. No ads, no accounts, and no tracking. Settings: Settings > Sanctoria Sigla.
 * Version:           1.0.2
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Sanctoria
 * Author URI:        https://sanctoria.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sanctoria-sigla
 * Domain Path:       /languages
 *
 * @package Sigla
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SIGLA_VERSION', '1.0.2' );
define( 'SIGLA_FILE', __FILE__ );
define( 'SIGLA_DIR', plugin_dir_path( __FILE__ ) );
define( 'SIGLA_URL', plugin_dir_url( __FILE__ ) );

require_once SIGLA_DIR . 'includes/class-settings.php';
require_once SIGLA_DIR . 'includes/class-util.php';
require_once SIGLA_DIR . 'includes/class-css.php';
require_once SIGLA_DIR . 'includes/class-cache.php';
require_once SIGLA_DIR . 'includes/class-scanner.php';
require_once SIGLA_DIR . 'includes/class-host.php';
require_once SIGLA_DIR . 'includes/class-rewriter.php';
require_once SIGLA_DIR . 'includes/class-library.php';
require_once SIGLA_DIR . 'includes/class-privacy.php';
require_once SIGLA_DIR . 'includes/class-conflicts.php';
require_once SIGLA_DIR . 'includes/class-admin-bar.php';
require_once SIGLA_DIR . 'includes/class-admin.php';
require_once SIGLA_DIR . 'includes/class-plugin.php';

/**
 * Boot the plugin.
 *
 * @return Sigla_Plugin
 */
function sigla() {
	return Sigla_Plugin::instance();
}

sigla();

/**
 * Sigla never rewrites a site on activation. It only stores the idle
 * ("off") mode when no settings exist yet.
 */
function sigla_activate() {
	if ( false === get_option( 'sigla_settings', false ) ) {
		add_option( 'sigla_settings', array( 'mode' => 'off' ) );
	}
}
register_activation_hook( __FILE__, 'sigla_activate' );

/**
 * Clear page caches on deactivation so cached pages that point at the local
 * stylesheets are rebuilt with the theme's original font requests.
 */
function sigla_deactivate() {
	Sigla_Cache::purge_all();
}
register_deactivation_hook( __FILE__, 'sigla_deactivate' );
