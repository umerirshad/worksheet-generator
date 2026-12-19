<?php
/**
 * Allowlisted generator capability metadata.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Generator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GeneratorCapabilities {
	/** @var array<string, mixed> */
	private $values;

	public function __construct( array $values ) {
		$this->values = array(
			'max_entries'      => isset( $values['max_entries'] ) ? (int) $values['max_entries'] : 0,
			'max_entry_length' => isset( $values['max_entry_length'] ) ? (int) $values['max_entry_length'] : 0,
			'options'          => isset( $values['options'] ) && is_array( $values['options'] ) ? array_values( $values['options'] ) : array(),
		);
	}

	public function to_array() {
		return $this->values;
	}
}
