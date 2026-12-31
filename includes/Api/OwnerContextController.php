<?php
/** Guest owner-context establishment and CSRF proof route. @package WorksheetGenerator */

namespace WorksheetGenerator\Api;

use WorksheetGenerator\Export\CsrfProof;
use WorksheetGenerator\Export\KeyDerivation;
use WorksheetGenerator\Export\OwnerContext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OwnerContextController {
	/** @var callable(string):void */
	private $cookie_emitter;

	public function __construct( private KeyDerivation $keys, ?callable $cookie_emitter = null ) {
		$this->cookie_emitter = $cookie_emitter ?? static function ( string $header ): void {
			if ( headers_sent() ) {
				throw new \RuntimeException( 'Owner context is unavailable.' );
			}
			header( 'Set-Cookie: ' . $header, false );
		};
	}

	/** Register the route without loading translated strings during plugin bootstrap. */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'set_v2_private_cache_header' ), 999, 3 );
		add_filter( 'rest_pre_serve_request', array( $this, 'remove_v2_core_cors_headers' ), 9999, 4 );
	}

	public function register_routes(): void {
		register_rest_route(
			'worksheet-generator/v2',
			'/owner-context',
			array(
				'methods'             => 'POST',
				'permission_callback' => array( $this, 'permission_callback' ),
				'callback'            => array( $this, 'establish' ),
			)
		);
	}

	public function permission_callback( $request ) {
		$origin = $this->origin_error( $request );
		if ( null !== $origin ) {
			return $origin;
		}
		if ( $this->has_authenticated_cookie() ) {
			return $this->unavailable( 403 );
		}

		return $this->request_error( $request );
	}

	public function establish( $request ) {
		$permission = $this->permission_callback( $request );
		if ( true !== $permission ) {
			return $permission;
		}

		try {
			$body = trim( (string) $request->get_body() );
			$rotate = 1 === preg_match( '/\A\{\s*"rotate"\s*:\s*true\s*\}\z/D', $body );
			$site_id = (int) get_current_blog_id();
			$cookie = isset( $_COOKIE['wsg_guest_owner'] ) && is_string( $_COOKIE['wsg_guest_owner'] ) ? $_COOKIE['wsg_guest_owner'] : null;
			$owner = OwnerContext::guest( $cookie, $site_id, $this->keys, $rotate );
			$proof = ( new CsrfProof( $this->keys ) )->issue( $owner, time() );
			$rest_url = rest_url( 'worksheet-generator/v2/' );
			$parts = is_string( $rest_url ) ? parse_url( $rest_url ) : false;
			$path = is_array( $parts ) && isset( $parts['path'] ) ? $parts['path'] : '/';
			$cookie_header = $owner->guest_cookie_header( $path );
			call_user_func( $this->cookie_emitter, $cookie_header );

			return new \WP_REST_Response(
				array(
					'expires_in' => 1800,
				),
				200,
				array(
					'Cache-Control'       => 'private, no-store',
					'X-WSG-CSRF-Proof'    => $proof,
				)
			);
		} catch ( \Throwable $exception ) {
			return $this->unavailable( 503 );
		}
	}

	/** Apply private no-store caching to every v2 REST response, including errors. */
	public function set_v2_private_cache_header( $response, $server, $request ) {
		if ( ! $this->is_v2_request( $request ) ) {
			return $response;
		}
		if ( is_object( $response ) && is_callable( array( $response, 'header' ) ) ) {
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	/** Remove only WordPress core CORS headers for the v2 namespace, after core sends them. */
	public function remove_v2_core_cors_headers( $served, $result, $request, $server ) {
		if ( ! $this->is_v2_request( $request ) ) {
			return $served;
		}

		foreach ( array( 'Access-Control-Allow-Origin', 'Access-Control-Allow-Credentials', 'Access-Control-Allow-Methods' ) as $header ) {
			if ( is_object( $server ) && is_callable( array( $server, 'remove_header' ) ) ) {
				$server->remove_header( $header );
			} elseif ( ! headers_sent() ) {
				header_remove( $header );
			}
		}

		return $served;
	}

	private function is_v2_request( $request ): bool {
		if ( ! is_object( $request ) || ! is_callable( array( $request, 'get_route' ) ) ) {
			return false;
		}
		$route = $request->get_route();
		return is_string( $route ) && 1 === preg_match( '#\A/worksheet-generator/v2(?:/|\z)#D', $route );
	}

	private function request_error( $request ) {
		$body = (string) $request->get_body();
		if ( strlen( $body ) > 1024 ) {
			return new \WP_Error( 'wsg_owner_context_invalid', __( 'The owner-context request is invalid.', 'worksheet-generator' ), array( 'status' => 400 ) );
		}
		$content_type = $request->get_header( 'content-type' );
		if ( '' === $body && ( null === $content_type || '' === $content_type ) ) {
			return true;
		}
		if ( ! is_string( $content_type ) || ! preg_match( '/\Aapplication\/json(?:\s*;\s*charset\s*=\s*(?:utf-8|"utf-8"))?\s*\z/i', $content_type ) ) {
			return new \WP_Error( 'wsg_owner_context_invalid', __( 'The owner-context request is invalid.', 'worksheet-generator' ), array( 'status' => 400 ) );
		}

		$trimmed = trim( $body );
		if ( '' === $trimmed || '{}' === $trimmed || 1 === preg_match( '/\A\{\s*"rotate"\s*:\s*true\s*\}\z/D', $trimmed ) ) {
			return true;
		}
		return new \WP_Error( 'wsg_owner_context_invalid', __( 'The owner-context request is invalid.', 'worksheet-generator' ), array( 'status' => 400 ) );
	}

	private function origin_error( $request ) {
		$origin = $request->get_header( 'origin' );
		$expected = $this->configured_origin();
		$actual = is_string( $origin ) ? $this->normalize_origin( $origin, true ) : null;
		$fetch_site = $request->get_header( 'sec-fetch-site' );
		if ( null === $expected || null === $actual || ! hash_equals( $expected, $actual ) || ( is_string( $fetch_site ) && 'cross-site' === strtolower( trim( $fetch_site ) ) ) ) {
			return $this->unavailable( 403 );
		}
		return null;
	}

	private function configured_origin(): ?string {
		if ( ! function_exists( 'home_url' ) ) {
			return null;
		}
		$url = home_url( '/' );
		return is_string( $url ) ? $this->normalize_origin( $url, false ) : null;
	}

	/** Normalize only the configured URL or an Origin serialization, never proxy headers. */
	private function normalize_origin( string $value, bool $header ): ?string {
		if ( 'null' === strtolower( trim( $value ) ) || '' === $value ) {
			return null;
		}
		$parts = parse_url( $value );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		if ( $header && ( isset( $parts['path'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) ) {
			return null;
		}
		$scheme = strtolower( (string) $parts['scheme'] );
		if ( 'https' !== $scheme ) {
			return null;
		}
		$host = strtolower( (string) $parts['host'] );
		$port = isset( $parts['port'] ) ? (int) $parts['port'] : null;
		if ( null !== $port && ( $port < 1 || $port > 65535 ) ) {
			return null;
		}
		if ( 443 === $port ) {
			$port = null;
		}
		if ( false !== strpos( $host, ':' ) && '[' !== $host[0] ) {
			$host = '[' . $host . ']';
		}
		return 'https://' . $host . ( null === $port ? '' : ':' . $port );
	}

	private function has_authenticated_cookie(): bool {
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			return true;
		}
		if ( ! defined( 'LOGGED_IN_COOKIE' ) ) {
			return false;
		}
		return isset( $_COOKIE ) && is_array( $_COOKIE ) && array_key_exists( LOGGED_IN_COOKIE, $_COOKIE );
	}

	private function unavailable( int $status ) {
		return new \WP_Error( 'wsg_owner_context_unavailable', __( 'The owner context is unavailable.', 'worksheet-generator' ), array( 'status' => $status ) );
	}
}
