<?php
/** Ephemeral student worksheet generation. @package WorksheetGenerator */

namespace WorksheetGenerator\Api;

use WorksheetGenerator\Application\GeneratorExecutionService;
use WorksheetGenerator\AuthorizationPolicy;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Input\WorksheetInputNormalizer;
use WorksheetGenerator\Domain\Validation\ValidationError;
use WorksheetGenerator\GeneratorRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GenerationController {
	public function __construct(
		private WorksheetInputNormalizer $normalizer,
		private AuthorizationPolicy $policy,
		private GeneratorRegistry $registry,
		private GeneratorExecutionService $execution
	) {}

	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route( 'worksheet-generator/v1', '/generate', array(
			'methods'             => 'POST',
			'permission_callback' => array( $this, 'permission_callback' ),
			'callback'            => array( $this, 'generate' ),
		) );
	}

	public function permission_callback( $request ) {
		$payload = WorksheetRequest::decode( $request );
		if ( $payload instanceof \WP_Error ) {
			return $payload;
		}
		if ( ! is_array( $payload ) || ! is_string( $payload['generator_id'] ?? null ) ) {
			return $this->invalid( array( ( new ValidationError( 'invalid_payload', 'generator_id', __( 'Select a supported worksheet generator.', 'worksheet-generator' ) ) )->to_array() ) );
		}
		if ( ! $this->policy->allows( 'generate_worksheet', $payload['generator_id'] ) ) {
			return new \WP_Error( 'wsg_generation_unavailable', __( 'Generation is unavailable for this worksheet.', 'worksheet-generator' ), array( 'status' => 403 ) );
		}
		return true;
	}

	private function invalid( array $errors ) {
		return new \WP_Error( 'wsg_invalid_input', __( 'Please correct the highlighted worksheet settings.', 'worksheet-generator' ), array( 'status' => 400, 'errors' => $errors ) );
	}

	/** Hints can exclude only an existing student permutation at the same position. */
	private function previous_tokens( $hints, array $entries ): ?array {
		if ( ! is_array( $hints ) || ! array_is_list( $hints ) || count( $hints ) !== count( $entries ) ) {
			return null;
		}
		$tokens = array();
		foreach ( $hints as $i => $hint ) {
			$original = $entries[ $i ]['token'];
			if ( ! is_string( $hint ) || strlen( $hint ) !== strlen( $original ) || ! preg_match( '/\A[A-Za-z]+\z/', $hint ) ) {
				return null;
			}
			$hint = strtoupper( $hint );
			if ( $hint === $original || count_chars( $hint, 1 ) !== count_chars( $original, 1 ) ) {
				return null;
			}
			$tokens[] = $hint;
		}
		return $tokens;
	}

	public function generate( $request ) {
		try {
			$payload = WorksheetRequest::decode( $request );
			if ( $payload instanceof \WP_Error ) {
				return $payload;
			}
			$has_hints = is_array( $payload ) && array_key_exists( 'previous_student_tokens', $payload );
			$hints     = $payload['previous_student_tokens'] ?? null;
			unset( $payload['previous_student_tokens'] );
			$result = $this->normalizer->normalize( $payload );
			if ( ! $result->is_valid() ) {
				return $this->invalid( $result->to_array() );
			}
			$data   = $result->get_data();
			$module = $this->registry->module( $data['generator_id'] );
			if ( ! $module ) {
				return new \WP_Error( 'wsg_generation_unavailable', __( 'Generation is unavailable for this worksheet.', 'worksheet-generator' ), array( 'status' => 403 ) );
			}
			if ( $has_hints ) {
				$data['previous_student_tokens'] = $this->previous_tokens( $hints, $data['entries'] );
				if ( null === $data['previous_student_tokens'] ) {
					return $this->invalid( array( ( new ValidationError( 'invalid_previous_tokens', 'previous_student_tokens', __( 'Create the worksheet again before shuffling.', 'worksheet-generator' ) ) )->to_array() ) );
				}
			}
			$worksheet = $this->execution->execute( $module, new WorksheetInput( $data ) );
			$public    = $worksheet->to_public_array();
			$count     = $public['item_count'];
			/* translators: %d: number of questions on the worksheet. */
			$public['message'] = sprintf( _n( 'Worksheet created with %d question.', 'Worksheet created with %d questions.', $count, 'worksheet-generator' ), $count );
			return new \WP_REST_Response( $public, 200, array( 'Cache-Control' => 'private, no-store' ) );
		} catch ( \Throwable $failure ) {
			return new \WP_Error( 'wsg_generation_failed', __( "We couldn't create your worksheet. Please try again.", 'worksheet-generator' ), array( 'status' => 500 ) );
		}
	}
}
