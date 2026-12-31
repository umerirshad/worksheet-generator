<?php
/** Owner-authorized binary PDF delivery for verified snapshot references. @package WorksheetGenerator */

namespace WorksheetGenerator\Api;

use WorksheetGenerator\Application\ExportSnapshotRetrievalService;
use WorksheetGenerator\Application\PdfExportResult;
use WorksheetGenerator\Application\PdfExportService;
use WorksheetGenerator\AuthorizationPolicy;
use WorksheetGenerator\Export\CurrentOwnerContextResolver;
use WorksheetGenerator\Export\CsrfProof;
use WorksheetGenerator\Export\KeyDerivation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PdfDownloadController {
	private const MAX_REQUEST_BYTES = 1024;
	private const GENERATORS = array( 'word-scramble', 'word-search' );
	private KeyDerivation $keys;

	public function __construct(
		private ExportSnapshotRetrievalService $snapshots,
		private PdfExportService $exports,
		private AuthorizationPolicy $policy,
		KeyDerivation $keys
	) {
		$this->keys = $keys;
	}

	public function register_hooks(): void {
		add_filter( 'rest_pre_dispatch', array( $this, 'check_request_size' ), 9, 3 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_pre_serve_request', array( $this, 'serve_pdf' ), 10000, 4 );
	}

	public function register_routes(): void {
		register_rest_route( 'worksheet-generator/v2', '/exports/worksheet', array(
			'methods' => 'POST',
			'permission_callback' => array( $this, 'worksheet_permission_callback' ),
			'callback' => array( $this, 'download_worksheet' ),
		) );
		register_rest_route( 'worksheet-generator/v2', '/exports/answer-key', array(
			'methods' => 'POST',
			'permission_callback' => array( $this, 'answer_key_permission_callback' ),
			'callback' => array( $this, 'download_answer_key' ),
		) );
	}

	public function check_request_size( $response, $server, $request ) {
		if ( null === $response && $this->is_download_request( $request ) &&
			is_callable( array( $request, 'get_body' ) ) &&
			strlen( (string) $request->get_body() ) > self::MAX_REQUEST_BYTES ) {
			return $this->error( 'wsg_invalid_export', 400, __( 'The PDF request is invalid.', 'worksheet-generator' ) );
		}
		return $response;
	}

	public function worksheet_permission_callback( $request ) {
		$context = $this->request_context( $request, 'download_worksheet_pdf' );
		return is_wp_error( $context ) ? $context : true;
	}

	public function answer_key_permission_callback( $request ) {
		$context = $this->request_context( $request, 'download_answer_key_pdf' );
		return is_wp_error( $context ) ? $context : true;
	}

	public function download_worksheet( $request ) {
		return $this->download( $request, false );
	}

	public function download_answer_key( $request ) {
		return $this->download( $request, true );
	}

	/** Intercept only successful PDF payloads; all failures remain ordinary private REST errors. */
	public function serve_pdf( $served, $result, $request, $server ) {
		if ( true === $served || ! $this->is_download_request( $request ) ||
			! is_object( $result ) || ! is_callable( array( $result, 'get_data' ) ) ) {
			return $served;
		}

		$payload = $result->get_data();
		if ( ! $payload instanceof PdfDownloadPayload ) {
			return $served;
		}
		if ( headers_sent() ) {
			if ( is_callable( array( $result, 'set_data' ) ) && is_callable( array( $result, 'set_status' ) ) ) {
				$result->set_status( 503 );
				$result->set_data( array(
					'code' => 'wsg_pdf_render_failed',
					'message' => __( 'The PDF could not be prepared. Please try again.', 'worksheet-generator' ),
					'data' => array( 'status' => 503 ),
				) );
			}
			return false;
		}

		if ( is_object( $server ) && is_callable( array( $server, 'remove_header' ) ) ) {
			$server->remove_header( 'Content-Type' );
		}
		header_remove( 'Content-Type' );
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $payload->filename() . '"' );
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Referrer-Policy: no-referrer' );
		echo $payload->bytes();
		return true;
	}

	private function download( $request, bool $answer_key ) {
		$action = $answer_key ? 'download_answer_key_pdf' : 'download_worksheet_pdf';
		$context = $this->request_context( $request, $action );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		if ( headers_sent() ) {
			return $this->error( 'wsg_pdf_render_failed', 503, __( 'The PDF could not be prepared. Please try again.', 'worksheet-generator' ) );
		}

		try {
			$snapshot = $this->snapshots->retrieve( $context['reference'] );
			if ( null === $snapshot || $snapshot->student->generator_id !== $context['generator_id'] ) {
				return $this->unavailable();
			}
			if ( ! $this->policy->allows( $action, $snapshot->student->generator_id, $this->policy_context( $context ) ) ) {
				return $this->forbidden();
			}

			$pdf = $answer_key
				? $this->exports->teacher_from_verified_snapshot( $snapshot )
				: $this->exports->student_from_verified_snapshot( $snapshot );

			$rechecked_context = $this->request_context( $request, $action );
			if ( is_wp_error( $rechecked_context ) ) {
				return $rechecked_context;
			}
			$still_available = $this->snapshots->retrieve( $context['reference'] );
			if ( null === $still_available || $still_available->student->generator_id !== $context['generator_id'] ) {
				return $this->unavailable();
			}
			if ( ! $this->policy->allows( $action, $still_available->student->generator_id, $this->policy_context( $rechecked_context ) ) ) {
				return $this->forbidden();
			}

			return $this->pdf_response( $pdf );
		} catch ( \Throwable $exception ) {
			return $this->error( 'wsg_pdf_render_failed', 503, __( 'The PDF could not be prepared. Please try again.', 'worksheet-generator' ) );
		}
	}

	/** Parse and authorize the exact request in both the REST permission and callback paths. */
	private function request_context( $request, string $action ) {
		if ( ! $this->is_download_request( $request ) || ! is_object( $request ) ||
			! is_callable( array( $request, 'get_body' ) ) || ! is_callable( array( $request, 'get_header' ) ) ||
			strlen( $request->get_body() ) > self::MAX_REQUEST_BYTES ) {
			return $this->error( 'wsg_invalid_export', 400, __( 'The PDF request is invalid.', 'worksheet-generator' ) );
		}

		$content_type = $request->get_header( 'content-type' );
		if ( ! is_string( $content_type ) || ! preg_match( '/\Aapplication\/json(?:\s*;\s*charset\s*=\s*(?:utf-8|"utf-8"))?\s*\z/i', $content_type ) ) {
			return $this->error( 'wsg_invalid_export', 400, __( 'The PDF request is invalid.', 'worksheet-generator' ) );
		}
		try {
			$body = ( new StrictJsonDecoder() )->decode_object( $request->get_body() );
		} catch ( \Throwable $exception ) {
			return $this->error( 'wsg_invalid_export', 400, __( 'The PDF request is invalid.', 'worksheet-generator' ) );
		}
		$keys = array_keys( $body );
		sort( $keys, SORT_STRING );
		if ( array( 'generator_id', 'snapshot_reference' ) !== $keys ||
			! is_string( $body['generator_id'] ) || ! in_array( $body['generator_id'], self::GENERATORS, true ) ||
			! is_string( $body['snapshot_reference'] ) || ! preg_match( '/\A[A-Za-z0-9_-]{43}\z/D', $body['snapshot_reference'] ) ) {
			return $this->error( 'wsg_invalid_export', 400, __( 'The PDF request is invalid.', 'worksheet-generator' ) );
		}
		if ( null !== $this->origin_error( $request ) ) {
			return $this->forbidden();
		}

		try {
			$owner = ( new CurrentOwnerContextResolver( $this->keys ) )->resolve();
			if ( null === $owner ) {
				return $this->forbidden();
			}
			if ( 'guest' === $owner->owner_type() ) {
				$proof = $request->get_header( 'x-wsg-csrf-proof' );
				if ( ! is_string( $proof ) || ! ( new CsrfProof( $this->keys ) )->verify( $proof, $owner, time() ) ) {
					return $this->forbidden();
				}
			} else {
				$nonce = $request->get_header( 'x-wp-nonce' );
				if ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() ||
					! is_string( $nonce ) || ! function_exists( 'wp_verify_nonce' ) || false === wp_verify_nonce( $nonce, 'wp_rest' ) ) {
					return $this->forbidden();
				}
			}
		} catch ( \Throwable $exception ) {
			return $this->error( 'wsg_pdf_unavailable', 503, __( 'PDF downloads are temporarily unavailable.', 'worksheet-generator' ) );
		}

		if ( ! $this->policy->allows( $action, $body['generator_id'], array( 'owner_type' => $owner->owner_type() ) ) ) {
			return $this->forbidden();
		}

		return array(
			'generator_id' => $body['generator_id'],
			'owner_type' => $owner->owner_type(),
			'reference' => $body['snapshot_reference'],
		);
	}

	private function policy_context( array $context ): array {
		return array( 'owner_type' => $context['owner_type'] );
	}

	private function pdf_response( PdfExportResult $pdf ) {
		$payload = PdfDownloadPayload::from_export( $pdf );
		return new \WP_REST_Response( $payload, 200, array(
			'Content-Type' => 'application/pdf',
			'Content-Disposition' => 'attachment; filename="' . $payload->filename() . '"',
			'Cache-Control' => 'private, no-store, no-cache, must-revalidate, max-age=0',
			'Pragma' => 'no-cache',
			'Expires' => '0',
			'X-Content-Type-Options' => 'nosniff',
			'Referrer-Policy' => 'no-referrer',
		) );
	}

	private function is_download_request( $request ): bool {
		if ( ! is_object( $request ) || ! is_callable( array( $request, 'get_route' ) ) ||
			! is_callable( array( $request, 'get_method' ) ) || 'POST' !== strtoupper( (string) $request->get_method() ) ) {
			return false;
		}
		return in_array(
			strtolower( (string) $request->get_route() ),
			array( '/worksheet-generator/v2/exports/worksheet', '/worksheet-generator/v2/exports/answer-key' ),
			true
		);
	}

	private function origin_error( $request ): ?string {
		$origin = $request->get_header( 'origin' );
		$expected = function_exists( 'home_url' ) ? $this->normalize_origin( (string) home_url( '/' ), false ) : null;
		$actual = is_string( $origin ) ? $this->normalize_origin( $origin, true ) : null;
		$fetch_site = $request->get_header( 'sec-fetch-site' );
		if ( null === $expected || null === $actual || ! hash_equals( $expected, $actual ) ||
			( is_string( $fetch_site ) && 'cross-site' === strtolower( trim( $fetch_site ) ) ) ) {
			return 'invalid-origin';
		}
		return null;
	}

	private function normalize_origin( string $value, bool $header ): ?string {
		if ( '' === $value || 'null' === strtolower( trim( $value ) ) ) {
			return null;
		}
		$parts = parse_url( $value );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) ||
			empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ||
			( $header && ( isset( $parts['path'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) ) ) {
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

	private function forbidden() {
		return $this->error( 'wsg_pdf_download_unavailable', 403, __( 'PDF downloads are unavailable for this request.', 'worksheet-generator' ) );
	}

	private function unavailable() {
		return $this->error( 'wsg_export_unavailable', 410, __( 'This worksheet has expired or is unavailable. Create the worksheet again to download a new PDF.', 'worksheet-generator' ) );
	}

	private function error( string $code, int $status, string $message ) {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
