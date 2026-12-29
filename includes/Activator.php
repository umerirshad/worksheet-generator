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
	 * Validate compatibility, prepare storage, and schedule snapshot cleanup.
	 *
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		global $wp_version;

		if ( PHP_VERSION_ID < 80100 ) {
			deactivate_plugins( plugin_basename( WSG_FILE ) );
			wp_die( esc_html__( 'Worksheet Generator requires PHP 8.1 or newer.', 'worksheet-generator' ) );
		}

		if ( ! isset( $wp_version ) || version_compare( $wp_version, WSG_MINIMUM_WP, '<' ) ) {
			deactivate_plugins( plugin_basename( WSG_FILE ) );
			wp_die( esc_html__( 'Worksheet Generator requires WordPress 6.5 or newer.', 'worksheet-generator' ) );
		}

		if ( ! Infrastructure\ExportSchema::install_or_upgrade() ) {
			wp_die( esc_html__( 'Worksheet Generator could not prepare its snapshot storage. Retry plugin activation or contact the site administrator.', 'worksheet-generator' ) );
		}
		if ( $network_wide && is_multisite() ) {
			update_site_option( Infrastructure\ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, 1 );
		}
		Infrastructure\ExportCleanup::schedule();
	}
}
