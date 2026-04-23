<?php
/**
 * Plugin Name: WP Source Finder
 * Plugin URI: https://example.com/wp-source-finder
 * Description: Find the source of any text, HTML, CSS class, or ID within your WordPress installation. Searches themes, plugins, and database.
 * Version: 1.2.0
 * Author: ZFGX
 * Author URI: https://connect-zfgx.onrender.com/portfolio
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wpsf
 * Domain Path: /languages
 *
 * @package WP_Source_Finder
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants.
define( 'WPSF_VERSION', '1.0.0' );
define( 'WPSF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPSF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPSF_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'WPSF_RESULTS_PER_PAGE', 50 );
define( 'WPSF_FILE_CHUNK_SIZE', 100 );

// Autoloader.
spl_autoload_register( 'wpsf_autoloader' );

/**
 * Autoloader function
 *
 * @param string $class Class name.
 */
function wpsf_autoloader( $class ) {
	$prefix = 'WPSF_';

	// If the class does not use our prefix, bail.
	if ( 0 !== strpos( $class, $prefix ) ) {
		return;
	}

	// Remove prefix.
	$class = str_replace( $prefix, '', $class );

	// Convert to file path.
	$file = WPSF_PLUGIN_DIR . 'includes/class-' . str_replace( '_', '-', strtolower( $class ) ) . '.php';

	// If file exists, include it.
	if ( file_exists( $file ) ) {
		require_once $file;
	}
}

/**
 * Initialize the plugin
 */
function wpsf_init() {
	// Load admin functionality.
	if ( is_admin() ) {
		WPSF_Admin::instance();
		WPSF_Ajax_Handler::instance();
	}
}
add_action( 'plugins_loaded', 'wpsf_init' );

/**
 * Activation hook
 */
function wpsf_activate() {
	// Set default capabilities.
	$role = get_role( 'administrator' );
	if ( $role ) {
		$role->add_cap( 'wpsf_access' );
	}

	// Create search history table.
	global $wpdb;
	$table_name      = $wpdb->prefix . 'wpsf_search_history';
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		search_id varchar(50) NOT NULL,
		search_term text NOT NULL,
		search_type varchar(20) NOT NULL DEFAULT 'all',
		results longtext NOT NULL,
		created_at datetime NOT NULL,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY (id),
		KEY search_id (search_id),
		KEY created_at (created_at)
	) {$charset_collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );

	do_action( 'wpsf_activated' );
}
register_activation_hook( __FILE__, 'wpsf_activate' );

/**
 * Deactivation hook
 */
function wpsf_deactivate() {
	// Remove capabilities.
	$role = get_role( 'administrator' );
	if ( $role ) {
		$role->remove_cap( 'wpsf_access' );
	}

	do_action( 'wpsf_deactivated' );
}
register_deactivation_hook( __FILE__, 'wpsf_deactivate' );