<?php
/** Isolated asset registration and revision checks. @package WorksheetGenerator */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

use WorksheetGenerator\Assets;

define( 'ABSPATH', __DIR__ );
define( 'WSG_URL', '/plugin/' );
define( 'WSG_VERSION', '0.1.0' );
define( 'WP_DEBUG', true );
define( 'WSG_DIR', sys_get_temp_dir() . '/wsg-assets-' . bin2hex( random_bytes( 10 ) ) . '/' );
require dirname( __DIR__ ) . '/includes/Assets.php';

function wp_get_environment_type() { return $GLOBALS['wsg_environment']; }
function add_action( $hook, $callback ) { $GLOBALS['wsg_hooks'][ $hook ][] = $callback; }
function wp_style_is( $handle, $state ) { return isset( $GLOBALS['wsg_styles'][ $handle ] ); }
function wp_script_is( $handle, $state ) { return isset( $GLOBALS['wsg_scripts'][ $handle ] ); }
function wp_register_style( $handle, ...$args ) { $GLOBALS['wsg_styles'][ $handle ][] = $args; }
function wp_register_script( $handle, ...$args ) { $GLOBALS['wsg_scripts'][ $handle ][] = $args; }
function wp_enqueue_style( $handle ) { $GLOBALS['wsg_queue']['style'][ $handle ] = true; }
function wp_enqueue_script( $handle ) { $GLOBALS['wsg_queue']['script'][ $handle ] = true; }

function wsg_asset_check( $condition, $label ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}
}

function wsg_asset_page( $environment, $css, $js ) {
	global $wsg_environment, $wsg_queue, $wsg_styles, $wsg_scripts, $wsg_hooks;
	$wsg_environment = $environment;
	$wsg_queue = $wsg_styles = $wsg_scripts = $wsg_hooks = array();
	clearstatcache();
	$assets = new Assets();
	$assets->register_hooks();
	foreach ( $wsg_hooks['wp_enqueue_scripts'] ?? array() as $hook ) {
		$hook();
	}
	wsg_asset_check( ! $wsg_queue, 'No enqueue without a shortcode' );
	if ( in_array( $environment, array( 'local', 'development' ), true ) || defined( 'SCRIPT_DEBUG' ) ) {
		wsg_asset_check( ! $wsg_styles && ! $wsg_scripts, 'Lazy development registration' );
	}
	$assets->enqueue_frontend();
	$assets->enqueue_frontend();
	$handle = 'wsg-frontend';
	wsg_asset_check( array( 'style' => array( $handle => true ), 'script' => array( $handle => true ) ) === $wsg_queue, 'Shared handles' );
	wsg_asset_check( array( array( '/plugin/assets/css/frontend.css', array(), $css ) ) === $wsg_styles[ $handle ], 'Single stylesheet revision ' . $css );
	wsg_asset_check( array( array( '/plugin/assets/js/frontend.js', array(), $js, true ) ) === $wsg_scripts[ $handle ], 'Single footer script revision ' . $js );
}

if ( ! mkdir( WSG_DIR, 0700 ) ) {
	throw new RuntimeException( 'Cannot create isolated asset directory' );
}
$style  = WSG_DIR . 'assets/css/frontend.css';
$script = WSG_DIR . 'assets/js/frontend.js';
try {
	mkdir( dirname( $style ), 0700, true );
	mkdir( dirname( $script ), 0700 );
	touch( $style, 1700000001 );
	touch( $script, 1700000002 );
	wsg_asset_page( 'production', WSG_VERSION, WSG_VERSION );
	wsg_asset_page( 'staging', WSG_VERSION, WSG_VERSION );
	wsg_asset_page( 'local', '1700000001', '1700000002' );
	wsg_asset_page( 'development', '1700000001', '1700000002' );
	touch( $style, 1700000003 );
	wsg_asset_page( 'local', '1700000003', '1700000002' );
	touch( $script, 1700000004 );
	define( 'SCRIPT_DEBUG', true );
	wsg_asset_page( 'production', '1700000003', '1700000004' );
	unlink( $style );
	wsg_asset_page( 'development', WSG_VERSION, '1700000004' );
	unlink( $script );
	wsg_asset_page( 'local', WSG_VERSION, WSG_VERSION );
} finally {
	foreach ( array( $style, $script ) as $file ) {
		if ( is_file( $file ) ) {
			unlink( $file );
		}
	}
	foreach ( array( dirname( $style ), dirname( $script ), WSG_DIR . 'assets', WSG_DIR ) as $directory ) {
		if ( is_dir( $directory ) ) {
			rmdir( $directory );
		}
	}
}
echo "Asset revision and conditional enqueue contracts passed.\n";
