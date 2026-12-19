<?php
/**
 * Safe validation error value object.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Validation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ValidationError {
	/** @var string */
	private $code;

	/** @var string */
	private $field;

	/** @var string */
	private $message;

	private $metadata = array();

	public function __construct( $code, $field, $message, array $metadata = array() ) {
		$this->code    = (string) $code;
		$this->field   = (string) $field;
		$this->message = (string) $message;
		foreach ( array( 'line', 'duplicate_of', 'minimum', 'maximum', 'actual' ) as $key ) {
			if ( isset( $metadata[ $key ] ) && is_int( $metadata[ $key ] ) ) {
				$this->metadata[ $key ] = $metadata[ $key ];
			}
		}
	}

	public function to_array() {
		return array(
			'code'    => $this->code,
			'field'   => $this->field,
			'message' => $this->message,
		) + $this->metadata;
	}
}
