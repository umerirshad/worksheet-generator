<?php
/**
 * Validation result collection.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Validation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ValidationResult {
	/** @var array<int, ValidationError> */
	private $errors = array();

	/** @var array<string, mixed> */
	private $data = array();

	public function add_error( ValidationError $error ) {
		if ( count( $this->errors ) < 25 ) {
			$this->errors[] = $error;
		}
	}

	public function is_valid() {
		return empty( $this->errors );
	}

	public function set_data( array $data ) {
		$this->data = $data;
	}

	public function get_data() {
		return $this->data;
	}

	public function to_array() {
		return array_map(
			static function ( ValidationError $error ) {
				return $error->to_array();
			},
			$this->errors
		);
	}
}
