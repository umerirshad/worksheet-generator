<?php
/** Purpose-separated keys derived from WordPress server salts. @package WorksheetGenerator */

namespace WorksheetGenerator\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class KeyDerivation {
	private const PURPOSES = array(
		'guest-owner',
		'logged-in-session',
		'logged-in-owner',
		'csrf-proof',
		'scramble-generation-proof',
		'snapshot-reference',
		'snapshot-payload-mac',
	);

	/** Derive a stable, purpose-specific 256-bit key from WordPress auth salts. */
	public function derive( string $purpose ): string {
		if ( ! in_array( $purpose, self::PURPOSES, true ) ) {
			throw new \InvalidArgumentException( 'Unsupported key purpose.' );
		}
		if ( ! function_exists( 'wp_salt' ) ) {
			throw new \RuntimeException( 'Key material is unavailable.' );
		}

		$salt = wp_salt( 'auth' );
		if ( ! is_string( $salt ) || strlen( $salt ) < 32 ) {
			throw new \RuntimeException( 'Key material is unavailable.' );
		}

		return hash_hmac( 'sha256', "WSG-PURPOSE-KEY\0" . $purpose, $salt, true );
	}
}
