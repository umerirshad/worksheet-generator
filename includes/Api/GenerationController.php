<?php
/** Ephemeral student worksheet generation. @package WorksheetGenerator */

namespace WorksheetGenerator\Api;

use WorksheetGenerator\Application\GeneratorExecutionService;
use WorksheetGenerator\AuthorizationPolicy;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Input\WorksheetInputNormalizer;
use WorksheetGenerator\Domain\Validation\ValidationError;
use WorksheetGenerator\Export\ScrambleGenerationReceipt;
use WorksheetGenerator\GeneratorRegistry;
use WorksheetGenerator\Generators\WordSearch\PlacementFailure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GenerationController {
	public function __construct(
		private WorksheetInputNormalizer $normalizer,
		private AuthorizationPolicy $policy,
		private GeneratorRegistry $registry,
		private GeneratorExecutionService $execution,
		private ?ScrambleGenerationReceipt $scramble_receipts = null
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
		return $this->authorize( WorksheetRequest::decode( $request ) );
	}

	private function authorize( $payload ) {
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
			// Authorize the exact body used below, including for direct callback invocation.
			$permission = $this->authorize( $payload );
			if ( true !== $permission ) {
				return $permission;
			}
			$has_hints = array_key_exists( 'previous_student_tokens', $payload );
			if ( $has_hints && 'word-scramble' !== $payload['generator_id'] ) {
				return $this->invalid( array( ( new ValidationError( 'unsupported_previous_tokens', 'previous_student_tokens', __( 'Remove previous word arrangements for Word Search.', 'worksheet-generator' ) ) )->to_array() ) );
			}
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
			if ( 'word-search' === $data['generator_id'] ) {
				/* translators: %d: number of words or phrases in the word bank. */
				$format = _n( 'Word Search created with %d word.', 'Word Search created with %d words.', $count, 'worksheet-generator' );
			} else {
				/* translators: %d: number of questions on the worksheet. */
				$format = _n( 'Worksheet created with %d question.', 'Worksheet created with %d questions.', $count, 'worksheet-generator' );
			}
			$public['message'] = sprintf( $format, $count );
			$headers = array( 'Cache-Control' => 'private, no-store' );
			if ( 'word-scramble' === $data['generator_id'] && $this->scramble_receipts instanceof ScrambleGenerationReceipt &&
				function_exists( 'get_current_blog_id' ) ) {
				$headers['X-WSG-Scramble-Receipt'] = $this->scramble_receipts->issue(
					array_column( $data['entries'], 'token' ),
					array_column( $public['layout']['rows'], 'scrambled' ),
					(int) get_current_blog_id()
				);
			}
			return new \WP_REST_Response( $public, 200, $headers );
		} catch ( PlacementFailure $failure ) {
			switch ( $failure->getMessage() ) {
				case PlacementFailure::NO_FIT:
					return new \WP_Error( 'wsg_search_no_fit', __( 'The selected grid is too small for these words. Increase the grid size or reduce your word list.', 'worksheet-generator' ), array( 'status' => 422 ) );
				case PlacementFailure::EXHAUSTED:
					return new \WP_Error( 'wsg_search_budget_exhausted', __( "We couldn't fit all your words this time. Try again or increase the grid size.", 'worksheet-generator' ), array( 'status' => 422 ) );
				case PlacementFailure::INVALID_INPUT:
				case PlacementFailure::WORD_TOO_LONG:
					return $this->invalid( array( ( new ValidationError( $failure->getMessage(), 'source_lines', __( 'Check the word list and selected grid dimensions.', 'worksheet-generator' ) ) )->to_array() ) );
			}
		} catch ( \Throwable $failure ) {
			// Keep internal exceptions outside the REST response.
		}
		return new \WP_Error( 'wsg_generation_failed', __( "We couldn't create your worksheet. Please try again.", 'worksheet-generator' ), array( 'status' => 500 ) );
	}
}
