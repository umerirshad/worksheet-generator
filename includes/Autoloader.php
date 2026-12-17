<?php
/**
 * Namespace autoloader.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Autoloader {
	/**
	 * Plugin namespace prefix.
	 *
	 * @var string
	 */
	private const PREFIX = __NAMESPACE__ . '\\';

	/**
	 * Base directory for plugin classes.
	 *
	 * @var string
	 */
	private static $base_directory = '';

	/**
	 * Register this autoloader.
	 *
	 * @param string $base_directory Plugin includes directory.
	 * @return void
	 */
	public static function register( $base_directory ) {
		self::$base_directory = trailingslashit( $base_directory );
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load a plugin class from its namespace-relative path.
	 *
	 * @param string $class Fully qualified class name.
	 * @return void
	 */
	public static function load( $class ) {
		if ( 0 !== strpos( $class, self::PREFIX ) ) {
			return;
		}

		$relative_class = substr( $class, strlen( self::PREFIX ) );

		if ( '' === $relative_class || ! preg_match( '/^[A-Za-z0-9_\\\\]+$/D', $relative_class ) ) {
			return;
		}

		$relative_path  = str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class ) . '.php';
		$file           = self::$base_directory . $relative_path;

		if ( is_file( $file ) ) {
			require_once $file;
		}
	}
}
