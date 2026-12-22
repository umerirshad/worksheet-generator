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
		if ( 'word-scramble' === ( $blocks['type'] ?? null ) ) {
			$rows = $blocks['rows'] ?? null;
			if ( 2 !== count( $blocks ) || ! is_array( $rows ) || ! array_is_list( $rows ) || ! $rows || count( $rows ) > 20 ) {
				throw new \InvalidArgumentException( 'Invalid scramble layout.' );
			}
			foreach ( $rows as $i => $row ) {
				if ( ! is_array( $row ) || count( $row ) !== 2 || ( $row['number'] ?? null ) !== $i + 1 || ! is_string( $row['scrambled'] ?? null ) || ! preg_match( '/\A[A-Z]{2,30}\z/', $row['scrambled'] ) ) {
					throw new \InvalidArgumentException( 'Invalid student row.' );
				}
			}
			$this->blocks = $blocks;
			return;
		}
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
