<?php
/** Opaque snapshot references and purpose-specific lookup digests. @package WorksheetGenerator */

namespace WorksheetGenerator\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SnapshotReference {
	public function __construct( private KeyDerivation $keys ) {}

	/** Return a raw reference for one response and its stored keyed digest. */
	public function create(): array {
		try {
			$raw = random_bytes( 32 );
		} catch ( \Throwable $exception ) {
			throw new \RuntimeException( 'Snapshot reference is unavailable.', 0, $exception );
		}
		$reference = rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' );
		return array( 'reference' => $reference, 'hash' => $this->digest( $reference ) );
	}

	/** Resolve only canonical 256-bit base64url references. */
	public function digest( string $reference ): string {
		if ( ! preg_match( '/\A[A-Za-z0-9_-]{43}\z/D', $reference ) ) {
			throw new \InvalidArgumentException( 'Invalid snapshot reference.' );
		}
		$raw = base64_decode( strtr( $reference, '-_', '+/' ) . '=', true );
		if ( ! is_string( $raw ) || 32 !== strlen( $raw ) || rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' ) !== $reference ) {
			throw new \InvalidArgumentException( 'Invalid snapshot reference.' );
		}
		return hash_hmac( 'sha256', "WSG-SNAPSHOT-REFERENCE\0" . pack( 'N', strlen( $raw ) ) . $raw, $this->keys->derive( 'snapshot-reference' ), true );
	}
}
