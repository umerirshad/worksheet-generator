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
		if ( null === $response && 'POST' === $request->get_method() && in_array( strtolower( $request->get_route() ), array( '/worksheet-generator/v1/validate', '/worksheet-generator/v1/generate' ), true ) && strlen( $request->get_body() ) > WorksheetRequest::MAX_BODY_BYTES ) {
			return WorksheetRequest::oversized_request();
		}
		return $response;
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
		$json = WorksheetRequest::decode( $request );
		if ( $json instanceof \WP_Error ) {
			return $json;
		}
		$generator_id = $json['generator_id'] ?? null;
		return $generator_id === ( $request->get_json_params()['generator_id'] ?? null )
			&& $this->authorization->allows( 'validate_input', $generator_id );
	}

	public function validate( $request ) {
		$input = WorksheetRequest::decode( $request );
		if ( $input instanceof \WP_Error ) {
			return $input;
		}
		// Recheck the body consumed here in case it changed after permission dispatch.
		if ( ! $this->authorization->allows( 'validate_input', $input['generator_id'] ?? null ) ) {
			return new \WP_Error( 'wsg_validation_unavailable', __( 'Validation is unavailable for this worksheet.', 'worksheet-generator' ), array( 'status' => 403 ) );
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
