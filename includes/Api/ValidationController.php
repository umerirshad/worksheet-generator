<?php
/**
 * Stateless REST validation endpoint for the Phase 3 form foundation.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Api;

use WorksheetGenerator\AuthorizationPolicy;
use WorksheetGenerator\Domain\Input\WorksheetInputNormalizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ValidationController {
	private const MAX_BODY_BYTES = 16384;

	/** @var WorksheetInputNormalizer */
	private $normalizer;

	/** @var AuthorizationPolicy */
	private $authorization;

	public function __construct( WorksheetInputNormalizer $normalizer, AuthorizationPolicy $authorization ) {
		$this->normalizer    = $normalizer;
		$this->authorization = $authorization;
	}

	public function register_hooks() {
		add_filter( 'rest_pre_dispatch', array( $this, 'check_request_size' ), 10, 3 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/** Apply the route's body budget before REST argument validation decodes JSON. */
	public function check_request_size( $response, $server, $request ) {
		if ( null === $response && 'POST' === $request->get_method() && 0 === strcasecmp( '/worksheet-generator/v1/validate', $request->get_route() ) && strlen( $request->get_body() ) > self::MAX_BODY_BYTES ) {
			return $this->oversized_request();
		}
		return $response;
	}

	private function oversized_request() {
		return new \WP_Error( 'wsg_invalid_input', __( 'Shorten the worksheet input and try again.', 'worksheet-generator' ), array( 'status' => 400, 'errors' => array() ) );
	}

	public function register_routes() {
		register_rest_route(
			'worksheet-generator/v1',
			'/validate',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'validate' ),
				'permission_callback' => array( $this, 'permission_callback' ),
				'args'                => array( 'generator_id' => array( 'required' => true, 'type' => 'string' ) ),
			)
		);
	}

	public function permission_callback( $request ) {
		// Authorize the generator in the JSON body consumed by validate().
		$json         = $request->get_json_params();
		$generator_id = is_array( $json ) ? ( $json['generator_id'] ?? null ) : null;
		return $this->authorization->allows( 'validate_input', $generator_id );
	}

	public function validate( $request ) {
		$body = $request->get_body();
		if ( strlen( $body ) > self::MAX_BODY_BYTES ) {
			return $this->oversized_request();
		}

		// Preserve JSON object/list distinctions, including empty and numeric-key objects.
		$input = json_decode( $body, false, 16 );
		if ( $input instanceof \stdClass ) {
			$input = get_object_vars( $input );
			if ( array_key_exists( 'generator_config', $input ) ) {
				$config = $input['generator_config'];
				$input['generator_config'] = $config instanceof \stdClass ? get_object_vars( $config ) : null;
			}
		} else {
			$input = null;
		}
		$result = $this->normalizer->normalize( $input );
		if ( ! $result->is_valid() ) {
			return new \WP_Error( 'wsg_invalid_input', __( 'Please correct the highlighted worksheet settings.', 'worksheet-generator' ), array( 'status' => 400, 'errors' => $result->to_array() ) );
		}

		$data = $result->get_data();
		return rest_ensure_response(
			array(
				'valid'             => true,
				'generator_id'      => $data['generator_id'],
				'input_fingerprint' => $data['input_fingerprint'],
				'normalized_count'  => count( $data['source_lines'] ),
				'message'           => __( 'Your worksheet settings are valid.', 'worksheet-generator' ),
			)
		);
	}
}
