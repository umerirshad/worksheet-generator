<?php
/** Same-origin v2 snapshot creation endpoint. @package WorksheetGenerator */

namespace WorksheetGenerator\Api;

use WorksheetGenerator\Application\ExportSnapshotResult;
use WorksheetGenerator\Application\ExportSnapshotService;
use WorksheetGenerator\AuthorizationPolicy;
use WorksheetGenerator\Export\CurrentOwnerContextResolver;
use WorksheetGenerator\Export\KeyDerivation;
use WorksheetGenerator\Export\CsrfProof;
use WorksheetGenerator\GeneratorRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportSnapshotController {
	private const MAX_BODY_BYTES = WorksheetRequest::MAX_BODY_BYTES;
	private $cookie_emitter;

	public function __construct(
		private ExportSnapshotService $service,
		private AuthorizationPolicy $policy,
		private GeneratorRegistry $registry,
		private KeyDerivation $keys,
		?callable $cookie_emitter = null
	) {
		$this->cookie_emitter = $cookie_emitter ?? static function ( string $header ): void {
			if ( headers_sent() ) {
				throw new \RuntimeException( 'Snapshot response headers are unavailable.' );
			}
			header( 'Set-Cookie: ' . $header, false );
		};
	}

	public function register_hooks(): void {
		add_filter( 'rest_pre_dispatch', array( $this, 'check_request_size' ), 9, 3 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route( 'worksheet-generator/v2', '/snapshots', array(
			'methods' => 'POST',
			'permission_callback' => array( $this, 'permission_callback' ),
			'callback' => array( $this, 'create' ),
		) );
	}

	public function check_request_size( $response, $server, $request ) {
		if ( null === $response && is_object( $request ) && is_callable( array( $request, 'get_method' ) ) && 'POST' === $request->get_method() && '/worksheet-generator/v2/snapshots' === strtolower( $request->get_route() ) && strlen( $request->get_body() ) > self::MAX_BODY_BYTES ) {
			return $this->error( 'wsg_invalid_input', 400, __( 'The snapshot request is invalid.', 'worksheet-generator' ) );
		}
		return $response;
	}

	public function permission_callback( $request ) {
		$context = $this->request_context( $request );
		return is_wp_error( $context ) ? $context : true;
	}

	public function create( $request ) {
		$context = $this->request_context( $request );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		if ( 'guest' === $context['owner']->owner_type() ) {
			try {
				$rest_url = rest_url( 'worksheet-generator/v2/' );
				$parts = is_string( $rest_url ) ? parse_url( $rest_url ) : false;
				$path = is_array( $parts ) && isset( $parts['path'] ) ? $parts['path'] : '/';
				call_user_func( $this->cookie_emitter, $context['owner']->guest_cookie_header( $path ) );
			} catch ( \Throwable $exception ) {
				return $this->error( 'wsg_snapshot_unavailable', 503, __( 'Snapshot creation is temporarily unavailable.', 'worksheet-generator' ) );
			}
		}
		$result = $this->service->create(
			$context['input'],
			$context['presentation'],
			$context['owner'],
			$context['generation_receipt']
		);
		switch ( $result->state ) {
			case ExportSnapshotResult::CREATED:
				return new \WP_REST_Response( array(
					'snapshot_reference' => $result->reference,
					'expires_at' => $result->expires_at,
					'generator_id' => $result->generator_id,
					'schema_version' => $result->schema_version,
				), 201, array( 'Cache-Control' => 'private, no-store' ) );
			case ExportSnapshotResult::INVALID:
				return $this->error( 'wsg_invalid_input', 400, __( 'Please correct the worksheet settings.', 'worksheet-generator' ), array( 'errors' => $result->errors ) );
			case ExportSnapshotResult::SEARCH_NO_FIT:
				return $this->error( 'wsg_search_no_fit', 422, __( 'The selected grid is too small for these words.', 'worksheet-generator' ) );
			case ExportSnapshotResult::SEARCH_EXHAUSTED:
				return $this->error( 'wsg_search_budget_exhausted', 422, __( "We couldn't fit all your words this time. Try again or increase the grid size.", 'worksheet-generator' ) );
			case ExportSnapshotResult::RATE_LIMITED:
				$retry = max( 1, min( 3600, (int) $result->retry_after ) );
				return new \WP_REST_Response( array(
					'code' => 'wsg_snapshot_rate_limited',
					'message' => __( 'Snapshot creation is temporarily unavailable.', 'worksheet-generator' ),
					'data' => array( 'status' => 429 ),
				), 429, array( 'Cache-Control' => 'private, no-store', 'Retry-After' => (string) $retry ) );
			case ExportSnapshotResult::UNAVAILABLE:
				return $this->error( 'wsg_snapshot_unavailable', 503, __( 'Snapshot creation is temporarily unavailable.', 'worksheet-generator' ) );
			default:
				return $this->error( 'wsg_snapshot_failed', 500, __( 'The snapshot could not be created.', 'worksheet-generator' ) );
		}
	}

	/** Reparse and reauthorize the exact raw body in both permission and callback paths. */
	private function request_context( $request ) {
		if ( ! is_object( $request ) || ! is_callable( array( $request, 'get_body' ) ) || strlen( $request->get_body() ) > self::MAX_BODY_BYTES ) {
			return $this->error( 'wsg_invalid_input', 400, __( 'The snapshot request is invalid.', 'worksheet-generator' ) );
		}
		$content_type = $request->get_header( 'content-type' );
		if ( ! is_string( $content_type ) || ! preg_match( '/\Aapplication\/json(?:\s*;\s*charset\s*=\s*(?:utf-8|"utf-8"))?\s*\z/i', $content_type ) ) {
			return $this->error( 'wsg_invalid_input', 400, __( 'The snapshot request is invalid.', 'worksheet-generator' ) );
		}
		try {
			$body = ( new StrictJsonDecoder() )->decode_object( $request->get_body() );
		} catch ( \Throwable $exception ) {
			return $this->error( 'wsg_invalid_input', 400, __( 'The snapshot request is invalid.', 'worksheet-generator' ) );
		}
		$allowed = array( 'generator_id', 'source_lines', 'title', 'case_mode', 'theme_id', 'generator_config', 'presentation', 'generation_receipt' );
		if ( array_diff( array_keys( $body ), $allowed ) ) {
			return $this->error( 'wsg_invalid_input', 400, __( 'The snapshot request is invalid.', 'worksheet-generator' ) );
		}
		$presentation = array();
		if ( array_key_exists( 'presentation', $body ) ) {
			if ( ! $body['presentation'] instanceof \stdClass ) {
				return $this->error( 'wsg_invalid_input', 400, __( 'The snapshot request is invalid.', 'worksheet-generator' ) );
			}
			$presentation = get_object_vars( $body['presentation'] );
		}
		if ( array_key_exists( 'generator_config', $body ) ) {
			if ( ! $body['generator_config'] instanceof \stdClass ) {
				return $this->error( 'wsg_invalid_input', 400, __( 'The snapshot request is invalid.', 'worksheet-generator' ) );
			}
			$body['generator_config'] = get_object_vars( $body['generator_config'] );
		}
		$generation_receipt = $body['generation_receipt'] ?? null;
		unset( $body['generation_receipt'] );
		if ( ( 'word-scramble' === ( $body['generator_id'] ?? null ) &&
				( ! is_string( $generation_receipt ) || strlen( $generation_receipt ) > 4096 ||
					! preg_match( '/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]{43}\z/D', $generation_receipt ) ) ) ||
			( 'word-search' === ( $body['generator_id'] ?? null ) && null !== $generation_receipt ) ) {
			return $this->error( 'wsg_invalid_input', 400, __( 'The snapshot request is invalid.', 'worksheet-generator' ) );
		}
		unset( $body['presentation'] );
		$origin = $this->origin_error( $request );
		if ( null !== $origin ) {
			return $origin;
		}
		try {
			$owner = ( new CurrentOwnerContextResolver( $this->keys ) )->resolve();
			if ( null === $owner ) {
				return $this->error( 'wsg_snapshot_unavailable', 403, __( 'Snapshot creation is unavailable.', 'worksheet-generator' ) );
			}
			if ( 'guest' === $owner->owner_type() ) {
				$proof = $request->get_header( 'x-wsg-csrf-proof' );
				if ( ! is_string( $proof ) || ! ( new \WorksheetGenerator\Export\CsrfProof( $this->keys ) )->verify( $proof, $owner, time() ) ) {
					return $this->error( 'wsg_snapshot_unavailable', 403, __( 'Snapshot creation is unavailable.', 'worksheet-generator' ) );
				}
			}
		} catch ( \Throwable $exception ) {
			return $this->error( 'wsg_snapshot_unavailable', 503, __( 'Snapshot creation is temporarily unavailable.', 'worksheet-generator' ) );
		}
		$generator_id = $body['generator_id'] ?? null;
		if ( ! is_string( $generator_id ) || ! in_array( $generator_id, array( 'word-scramble', 'word-search' ), true ) || ! $this->registry->has( $generator_id ) ) {
			return $this->error( 'wsg_invalid_input', 400, __( 'The snapshot request is invalid.', 'worksheet-generator' ) );
		}
		if ( ! $this->policy->allows( 'create_export_snapshot', $generator_id ) ) {
			return $this->error( 'wsg_snapshot_unavailable', 403, __( 'Snapshot creation is unavailable.', 'worksheet-generator' ) );
		}
		return array(
			'input' => $body,
			'presentation' => $presentation,
			'owner' => $owner,
			'generation_receipt' => $generation_receipt,
		);
	}

	private function origin_error( $request ) {
		$origin = $request->get_header( 'origin' );
		$expected = function_exists( 'home_url' ) ? $this->normalize_origin( (string) home_url( '/' ), false ) : null;
		$actual = is_string( $origin ) ? $this->normalize_origin( $origin, true ) : null;
		$fetch = $request->get_header( 'sec-fetch-site' );
		if ( null === $expected || null === $actual || ! hash_equals( $expected, $actual ) || ( is_string( $fetch ) && 'cross-site' === strtolower( trim( $fetch ) ) ) ) {
			return $this->error( 'wsg_snapshot_unavailable', 403, __( 'Snapshot creation is unavailable.', 'worksheet-generator' ) );
		}
		return null;
	}

	private function normalize_origin( string $value, bool $header ): ?string {
		if ( '' === $value || 'null' === strtolower( trim( $value ) ) ) {
			return null;
		}
		$parts = parse_url( $value );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || ( $header && ( isset( $parts['path'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) ) ) {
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

	private function error( string $code, int $status, string $message, array $extra = array() ) {
		return new \WP_Error( $code, $message, array( 'status' => $status ) + $extra );
	}
}
