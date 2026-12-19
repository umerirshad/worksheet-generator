<?php
/**
 * Immutable normalized worksheet request data.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WorksheetInput {
	/** @var array<string, mixed> */
	private $data;

	public function __construct( array $data ) {
		$this->data = $data;
	}

	public function to_array() {
		return $this->data;
	}
}
