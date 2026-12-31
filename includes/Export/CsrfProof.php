<?php
/** Domain-separated guest CSRF proofs. @package WorksheetGenerator */

namespace WorksheetGenerator\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CsrfProof {
	private const VERSION = 1;
	private const LIFETIME = 1800;
	private const BINARY_LENGTH = 76;

	public function __construct( private KeyDerivation $keys ) {}

	/** Issue one opaque proof bound to the current site and guest owner digest. */
	public function issue( OwnerContext $owner, int $issued_at ): string {
		if ( 'guest' !== $owner->owner_type() || $issued_at < 0 || $issued_at > 4294967295 - self::LIFETIME || 32 !== strlen( $owner->owner_hash() ) ) {
			throw new \RuntimeException( 'CSRF proof is unavailable.' );
		}

		try {
			$nonce = random_bytes( 32 );
		} catch ( \Throwable $exception ) {
			throw new \RuntimeException( 'CSRF proof is unavailable.' );
		}

		$expires_at = $issued_at + self::LIFETIME;
		$mac = hash_hmac( 'sha256', self::authenticated_bytes( self::VERSION, $owner->site_id(), $owner->owner_hash(), $issued_at, $expires_at, $nonce ), $this->keys->derive( 'csrf-proof' ), true );
		return self::encode( pack( 'N3', self::VERSION, $issued_at, $expires_at ) . $nonce . $mac );
	}

	/** Verify a proof against the exact site and current guest owner digest. */
	public function verify( string $proof, OwnerContext $owner, int $now ): bool {
		if ( 'guest' !== $owner->owner_type() || $now < 0 || 32 !== strlen( $owner->owner_hash() ) ) {
			return false;
		}

		$binary = self::decode( $proof );
		if ( null === $binary || self::BINARY_LENGTH !== strlen( $binary ) ) {
			return false;
		}

		$times = unpack( 'Nversion/Nissued_at/Nexpires_at', substr( $binary, 0, 12 ) );
		if ( ! is_array( $times ) ) {
			return false;
		}
		$version = (int) $times['version'];
		$issued_at = (int) $times['issued_at'];
		$expires_at = (int) $times['expires_at'];
		if ( self::VERSION !== $version || $issued_at > $now + 60 || $expires_at <= $now || $expires_at <= $issued_at || $expires_at - $issued_at > self::LIFETIME ) {
			return false;
		}

		$nonce = substr( $binary, 12, 32 );
		$provided_mac = substr( $binary, 44, 32 );
		try {
			$expected_mac = hash_hmac( 'sha256', self::authenticated_bytes( $version, $owner->site_id(), $owner->owner_hash(), $issued_at, $expires_at, $nonce ), $this->keys->derive( 'csrf-proof' ), true );
		} catch ( \Throwable $exception ) {
			return false;
		}

		return hash_equals( $expected_mac, $provided_mac );
	}

	private static function authenticated_bytes( int $version, int $site_id, string $owner_hash, int $issued_at, int $expires_at, string $nonce ): string {
		$fields = array( (string) $version, (string) $site_id, $owner_hash, (string) $issued_at, (string) $expires_at, $nonce );
		$bytes = "WSG-CSRF-PROOF\0";
		foreach ( $fields as $field ) {
			$bytes .= pack( 'N', strlen( $field ) ) . $field;
		}
		return $bytes;
	}

	private static function encode( string $binary ): string {
		return rtrim( strtr( base64_encode( $binary ), '+/', '-_' ), '=' );
	}

	private static function decode( string $proof ): ?string {
		if ( ! preg_match( '/\A[A-Za-z0-9_-]{102}\z/D', $proof ) ) {
			return null;
		}
		$binary = base64_decode( strtr( $proof, '-_', '+/' ) . '==', true );
		if ( ! is_string( $binary ) || self::encode( $binary ) !== $proof ) {
			return null;
		}
		return $binary;
	}
}
