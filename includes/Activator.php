<?php
/**
 * Activation checks.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Activator {
	/**
	 * Validate compatibility without creating data.
	 *
	 * @return void
	 */
	public static function activate() {
		global $wp_version;

		if ( PHP_VERSION_ID < 80100 ) {
			deactivate_plugins( plugin_basename( WSG_FILE ) );
			wp_die( esc_html__( 'Worksheet Generator requires PHP 8.1 or newer.', 'worksheet-generator' ) );
		}

		if ( ! isset( $wp_version ) || version_compare( $wp_version, WSG_MINIMUM_WP, '<' ) ) {
			deactivate_plugins( plugin_basename( WSG_FILE ) );
			wp_die( esc_html__( 'Worksheet Generator requires WordPress 6.5 or newer.', 'worksheet-generator' ) );
		}
	}
}
