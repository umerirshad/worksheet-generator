<?php
/**
 * Versioned worksheet result boundary.
 *
 * Internal answer data is intentionally not serialized by this class.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Result;

use WorksheetGenerator\Domain\Layout\LayoutModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WorksheetResult {
	/** @var array<string, mixed> */
	private $metadata;

	/** @var LayoutModel */
	private $layout;

	/** @var array<string, mixed> */
	private $internal_data;

	public function __construct( array $metadata, LayoutModel $layout, array $internal_data = array() ) {
		// Copy only public scalar metadata, detaching any caller-held references.
		$this->metadata = array();
		foreach ( array( 'generator_id', 'schema_version', 'result_id', 'input_fingerprint' ) as $key ) {
			if ( isset( $metadata[ $key ] ) && is_scalar( $metadata[ $key ] ) ) {
				$this->metadata[ $key ] = $metadata[ $key ];
			}
		}
		$this->layout       = $layout;
		$this->internal_data = $internal_data;
	}

	public function to_public_array() {
		$layout = $this->layout->to_array();
		if ( 'word-search' === ( $layout['type'] ?? null ) ) {
			if ( 'word-search' !== ( $this->metadata['generator_id'] ?? null ) || 1 !== ( $this->metadata['schema_version'] ?? null ) ) {
				throw new \UnexpectedValueException( 'Invalid Word Search metadata.' );
			}
			return array(
				'generator_id'   => 'word-search',
				'schema_version' => 1,
				'item_count'     => count( $layout['word_bank'] ),
				'layout'         => $layout,
			);
		}
		if ( isset( $layout['rows'] ) ) {
			if ( 'word-scramble' !== ( $this->metadata['generator_id'] ?? null ) || 1 !== ( $this->metadata['schema_version'] ?? null ) ) {
				throw new \UnexpectedValueException( 'Invalid Word Scramble metadata.' );
			}
			return array(
				'generator_id'   => $this->metadata['generator_id'] ?? null,
				'schema_version' => $this->metadata['schema_version'] ?? null,
				'item_count'     => count( $layout['rows'] ),
				'layout'         => $layout,
			);
		}
		return array(
			'result_id'         => isset( $this->metadata['result_id'] ) ? (string) $this->metadata['result_id'] : '',
			'schema_version'    => isset( $this->metadata['schema_version'] ) ? (string) $this->metadata['schema_version'] : '1',
			'generator_id'      => isset( $this->metadata['generator_id'] ) ? (string) $this->metadata['generator_id'] : '',
			'input_fingerprint' => isset( $this->metadata['input_fingerprint'] ) ? (string) $this->metadata['input_fingerprint'] : '',
			'layout'            => $this->layout->to_array(),
		);
	}

	public function get_internal_data() {
		return $this->internal_data;
	}
}
