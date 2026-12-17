<?php
/**
 * Plugin Name: Worksheet Generator
 * Description: Extensible educational worksheet generator foundation.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.1
 * Text Domain: worksheet-generator
 *
 * @package WorksheetGenerator
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Keep this bootstrap parseable on older PHP versions so compatibility can fail gracefully.
if ( PHP_VERSION_ID < 80100 ) {
	add_action(
		'admin_notices',
		static function () {
			if ( current_user_can( 'activate_plugins' ) ) {
				echo '<div class="notice notice-error"><p>' . esc_html__( 'Worksheet Generator requires PHP 8.1 or newer.', 'worksheet-generator' ) . '</p></div>';
			}
		}
	);
	return;
}

define( 'WSG_VERSION', '0.1.0' );
define( 'WSG_FILE', __FILE__ );
define( 'WSG_DIR', plugin_dir_path( __FILE__ ) );
define( 'WSG_URL', plugin_dir_url( __FILE__ ) );
define( 'WSG_MINIMUM_PHP', '8.1' );
define( 'WSG_MINIMUM_WP', '6.5' );

require_once WSG_DIR . 'includes/Autoloader.php';

\WorksheetGenerator\Autoloader::register( WSG_DIR . 'includes' );

register_activation_hook( __FILE__, array( '\WorksheetGenerator\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\WorksheetGenerator\Deactivator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\WorksheetGenerator\Plugin::instance()->init();
	}
);
