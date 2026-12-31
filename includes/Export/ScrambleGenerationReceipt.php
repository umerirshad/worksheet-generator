<?php
/** Signed proof of the exact student scramble returned by the v1 generator. @package WorksheetGenerator */

namespace WorksheetGenerator\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ScrambleGenerationReceipt {
	private const MAX_AGE = 1800;
	private const MAX_BYTES = 4096;

	public function __construct( private KeyDerivation $keys ) {}

	public function issue( array $source_tokens, array $scrambled_tokens, int $site_id, ?int $issued_at = null ): string {
		$issued_at = $issued_at ?? time();
		if ( $site_id < 1 || $issued_at < 0 || ! self::valid_pairs( $source_tokens, $scrambled_tokens ) ) {
			throw new \InvalidArgumentException( 'Invalid scramble generation receipt data.' );
		}

		$payload = ( new CanonicalJson() )->encode( array(
			'issued_at' => $issued_at,
			'schema_version' => 1,
			'scrambled_tokens' => $scrambled_tokens,
			'site_id' => $site_id,
			'source_tokens' => $source_tokens,
		) );
		$encoded = self::encode( $payload );
		$signature = hash_hmac(
			'sha256',
			"WSG-SCRAMBLE-GENERATION\0" . $encoded,
			$this->keys->derive( 'scramble-generation-proof' ),
			true
		);
		$receipt = $encoded . '.' . self::encode( $signature );
		if ( strlen( $receipt ) > self::MAX_BYTES ) {
			throw new \InvalidArgumentException( 'Scramble generation receipt is too large.' );
		}
		return $receipt;
	}

	/** Return signed student tokens only when they match this normalized input and site. */
	public function verify( string $receipt, array $source_tokens, int $site_id, ?int $now = null ): ?array {
		$now = $now ?? time();
		if ( $site_id < 1 || $now < 0 || strlen( $receipt ) > self::MAX_BYTES ||
			! preg_match( '/\A([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]{43})\z/D', $receipt, $matches ) ) {
			return null;
		}

		$payload_json = self::decode( $matches[1] );
		$signature = self::decode( $matches[2] );
		if ( false === $payload_json || false === $signature || 32 !== strlen( $signature ) ) {
			return null;
		}
		$expected = hash_hmac(
			'sha256',
			"WSG-SCRAMBLE-GENERATION\0" . $matches[1],
			$this->keys->derive( 'scramble-generation-proof' ),
			true
		);
		if ( ! hash_equals( $expected, $signature ) ) {
			return null;
		}

		try {
			$payload = ( new CanonicalJson() )->decode( $payload_json );
		} catch ( \Throwable $exception ) {
			return null;
		}
		$keys = array_keys( $payload );
		sort( $keys, SORT_STRING );
		if ( array( 'issued_at', 'schema_version', 'scrambled_tokens', 'site_id', 'source_tokens' ) !== $keys ||
			1 !== $payload['schema_version'] || $site_id !== $payload['site_id'] ||
			! is_int( $payload['issued_at'] ) || $payload['issued_at'] > $now + 60 ||
			$now - $payload['issued_at'] > self::MAX_AGE ||
			$source_tokens !== $payload['source_tokens'] ||
			! self::valid_pairs( $payload['source_tokens'], $payload['scrambled_tokens'] ) ) {
			return null;
		}
		return $payload['scrambled_tokens'];
	}

	private static function valid_pairs( array $source_tokens, array $scrambled_tokens ): bool {
		if ( ! array_is_list( $source_tokens ) || ! array_is_list( $scrambled_tokens ) ||
			count( $source_tokens ) < 1 || count( $source_tokens ) > 20 ||
			count( $source_tokens ) !== count( $scrambled_tokens ) ) {
			return false;
		}
		foreach ( $source_tokens as $index => $source ) {
			$scrambled = $scrambled_tokens[ $index ];
			if ( ! is_string( $source ) || ! preg_match( '/\A[A-Z]{2,30}\z/D', $source ) ||
				! is_string( $scrambled ) || ! preg_match( '/\A[A-Z]{2,30}\z/D', $scrambled ) ||
				$source === $scrambled || strlen( $source ) !== strlen( $scrambled ) ||
				count_chars( $source, 1 ) !== count_chars( $scrambled, 1 ) ) {
				return false;
			}
		}
		return true;
	}

	private static function encode( string $value ): string {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	private static function decode( string $value ) {
		$decoded = base64_decode( strtr( $value, '-_', '+/' ) . str_repeat( '=', ( 4 - strlen( $value ) % 4 ) % 4 ), true );
		return is_string( $decoded ) && self::encode( $decoded ) === $value ? $decoded : false;
	}
}
