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
		$this->metadata     = $metadata;
		$this->layout       = $layout;
		$this->internal_data = $internal_data;
	}

	public function to_public_array() {
		$layout = $this->layout->to_array();
		if ( isset( $layout['rows'] ) ) {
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
