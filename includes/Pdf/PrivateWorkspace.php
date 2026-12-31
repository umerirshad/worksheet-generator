<?php
/** Private temporary Dompdf directories, always explicitly removed by the renderer. @package WorksheetGenerator */

namespace WorksheetGenerator\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PrivateWorkspace {
	private string $directory;
	private string $font_cache;

	private function __construct( string $directory, string $font_cache ) {
		$this->directory = $directory;
		$this->font_cache = $font_cache;
	}

	public static function create(): self {
		$base = realpath( sys_get_temp_dir() );
		if ( false === $base || ! is_dir( $base ) || ! is_writable( $base ) ) {
			throw new \RuntimeException( 'Private PDF storage is unavailable.' );
		}
		$document_root = isset( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] )
			? realpath( $_SERVER['DOCUMENT_ROOT'] )
			: false;
		if ( PHP_SAPI !== 'cli' && false === $document_root ) {
			throw new \RuntimeException( 'Private PDF storage location cannot be verified.' );
		}
		$wordpress_root = defined( 'ABSPATH' ) ? realpath( ABSPATH ) : false;
		if ( self::within( $base, $document_root ) || self::within( $base, $wordpress_root ) ) {
			throw new \RuntimeException( 'Private PDF storage must be outside the public webroot.' );
		}

		try {
			$directory = $base . DIRECTORY_SEPARATOR . 'wsg-pdf-' . bin2hex( random_bytes( 16 ) );
		} catch ( \Throwable $exception ) {
			throw new \RuntimeException( 'Private PDF storage is unavailable.', 0, $exception );
		}
		if ( file_exists( $directory ) || is_link( $directory ) || ! mkdir( $directory, 0700 ) ) {
			throw new \RuntimeException( 'Private PDF storage could not be created.' );
		}
		$font_cache = $directory . DIRECTORY_SEPARATOR . 'font-cache';
		if ( ! chmod( $directory, 0700 ) || ! mkdir( $font_cache, 0700 ) || ! chmod( $font_cache, 0700 ) ||
			0700 !== ( fileperms( $directory ) & 0777 ) || 0700 !== ( fileperms( $font_cache ) & 0777 ) ) {
			self::remove_tree( $directory );
			throw new \RuntimeException( 'Private PDF storage permissions are unavailable.' );
		}
		return new self( $directory, $font_cache );
	}

	public function directory(): string {
		return $this->directory;
	}

	public function font_cache(): string {
		return $this->font_cache;
	}

	public function cleanup(): void {
		self::remove_tree( $this->directory );
	}

	private static function within( string $path, string|false $root ): bool {
		if ( false === $root || '' === $root ) {
			return false;
		}
		$root = rtrim( $root, DIRECTORY_SEPARATOR );
		return $path === $root || str_starts_with( $path, $root . DIRECTORY_SEPARATOR );
	}

	private static function remove_tree( string $directory ): void {
		if ( is_link( $directory ) || ! is_dir( $directory ) ) {
			if ( file_exists( $directory ) || is_link( $directory ) ) {
				if ( ! unlink( $directory ) ) {
					throw new \RuntimeException( 'Private PDF storage cleanup failed.' );
				}
			}
			return;
		}
		$entries = scandir( $directory );
		if ( false === $entries ) {
			throw new \RuntimeException( 'Private PDF storage cleanup failed.' );
		}
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			self::remove_tree( $directory . DIRECTORY_SEPARATOR . $entry );
		}
		if ( ! rmdir( $directory ) ) {
			throw new \RuntimeException( 'Private PDF storage cleanup failed.' );
		}
	}
}
