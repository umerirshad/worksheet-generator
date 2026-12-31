<?php
/** Server-derived guest or logged-in worksheet owner context. @package WorksheetGenerator */

namespace WorksheetGenerator\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OwnerContext {
	private function __construct(
		private readonly string $owner_type,
		private readonly int $site_id,
		private readonly string $owner_hash,
		private readonly ?string $guest_secret
	) {}

	/** Reuse a valid guest cookie unless rotation was explicitly requested. */
	public static function guest( ?string $cookie_value, int $site_id, KeyDerivation $keys, bool $rotate = false ): self {
		if ( $site_id < 1 ) {
			throw new \RuntimeException( 'Owner context is unavailable.' );
		}

		$secret = false === $rotate ? self::decode_cookie( $cookie_value ) : null;
		if ( null === $secret ) {
			try {
				$secret = random_bytes( 32 );
			} catch ( \Throwable $exception ) {
				throw new \RuntimeException( 'Owner context is unavailable.' );
			}
		}

		$site = (string) $site_id;
		$bytes = "WSG-GUEST-OWNER\0" . self::field( $site ) . self::field( $secret );
		$owner_hash = hash_hmac( 'sha256', $bytes, $keys->derive( 'guest-owner' ), true );

		return new self( 'guest', $site_id, $owner_hash, $secret );
	}

	/** Bind authenticated ownership to site, user, and the exact active WP session token. */
	public static function current_user( KeyDerivation $keys ): self {
		if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() || ! function_exists( 'get_current_blog_id' ) || ! function_exists( 'get_current_user_id' ) || ! function_exists( 'wp_get_session_token' ) ) {
			throw new \RuntimeException( 'Owner context is unavailable.' );
		}

		$site_id = (int) get_current_blog_id();
		$user_id = (int) get_current_user_id();
		$session_token = wp_get_session_token();
		if ( $site_id < 1 || $user_id < 1 || ! is_string( $session_token ) || '' === $session_token ) {
			throw new \RuntimeException( 'Owner context is unavailable.' );
		}

		$session_digest = hash_hmac(
			'sha256',
			"WSG-SESSION-TOKEN\0" . self::field( $session_token ),
			$keys->derive( 'logged-in-session' ),
			true
		);
		$owner_hash = hash_hmac(
			'sha256',
			"WSG-LOGGED-IN-OWNER\0" . self::field( (string) $site_id ) . self::field( (string) $user_id ) . self::field( $session_digest ),
			$keys->derive( 'logged-in-owner' ),
			true
		);

		return new self( 'user', $site_id, $owner_hash, null );
	}

	public function owner_type(): string {
		return $this->owner_type;
	}

	/** Rehydrate only the owner identity fields stored by trusted admission infrastructure. */
	public static function from_digest( string $owner_type, string $owner_hash, int $site_id ): self {
		if ( ! in_array( $owner_type, array( 'user', 'guest' ), true ) || 32 !== strlen( $owner_hash ) || $site_id < 1 ) {
			throw new \InvalidArgumentException( 'Invalid owner identity.' );
		}
		return new self( $owner_type, $site_id, $owner_hash, null );
	}

	public function site_id(): int {
		return $this->site_id;
	}

	/** Return raw digest bytes for authenticated envelopes only. */
	public function owner_hash(): string {
		return $this->owner_hash;
	}

	/** Return a cookie value only for the response header; never serialize it as JSON. */
	public function guest_cookie_value(): ?string {
		return null === $this->guest_secret ? null : self::encode_cookie( $this->guest_secret );
	}

	/** Build the exact guest cookie header with a host-only scope. */
	public function guest_cookie_header( string $path ): string {
		$value = $this->guest_cookie_value();
		if ( null === $value || '' === $path || '/' !== $path[0] || preg_match( '/[\r\n;]/', $path ) ) {
			throw new \RuntimeException( 'Owner context is unavailable.' );
		}

		return 'wsg_guest_owner=' . $value . '; Max-Age=1800; Path=' . $path . '; Secure; HttpOnly; SameSite=Strict';
	}

	/** Encode an exact 256-bit guest secret using canonical unpadded base64url. */
	public static function encode_cookie( string $secret ): string {
		if ( 32 !== strlen( $secret ) ) {
			throw new \InvalidArgumentException( 'Invalid owner secret.' );
		}
		return rtrim( strtr( base64_encode( $secret ), '+/', '-_' ), '=' );
	}

	private static function decode_cookie( ?string $value ): ?string {
		if ( ! is_string( $value ) || ! preg_match( '/\A[A-Za-z0-9_-]{43}\z/D', $value ) ) {
			return null;
		}

		$decoded = base64_decode( strtr( $value, '-_', '+/' ) . '=', true );
		if ( ! is_string( $decoded ) || 32 !== strlen( $decoded ) || self::encode_cookie( $decoded ) !== $value ) {
			return null;
		}
		return $decoded;
	}

	private static function field( string $value ): string {
		return pack( 'N', strlen( $value ) ) . $value;
	}
}
