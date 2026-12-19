<?php
/**
 * Renderer-neutral semantic layout model.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Layout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LayoutModel {
	/** @var array<string, mixed> */
	private $blocks;

	public function __construct( array $blocks = array() ) {
		// Only ordered student text blocks are defined at this phase.
		$items = array_key_exists( 'worksheet_blocks', $blocks ) ? $blocks['worksheet_blocks'] : array();
		if ( array_diff( array_keys( $blocks ), array( 'worksheet_blocks' ) ) || ! is_array( $items ) || ! array_is_list( $items ) ) {
			throw new \InvalidArgumentException( 'Expected an ordered student worksheet layout.' );
		}
		foreach ( $items as $block ) {
			if ( ! is_array( $block ) || array( 'text' ) !== array_keys( $block ) || ! is_string( $block['text'] ) ) {
				throw new \InvalidArgumentException( 'Unsupported student worksheet block.' );
			}
		}
		$this->blocks = array( 'worksheet_blocks' => $items );
	}

	public function to_array() {
		return $this->blocks;
	}
}
