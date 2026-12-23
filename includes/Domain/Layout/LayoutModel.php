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
		if ( 'word-search' === ( $blocks['type'] ?? null ) ) {
			$height = $blocks['height'] ?? null;
			$width  = $blocks['width'] ?? null;
			$grid   = $blocks['grid'] ?? null;
			$bank   = $blocks['word_bank'] ?? null;
			if ( 5 !== count( $blocks ) || ! is_int( $height ) || $height < 5 || $height > 20 ||
				! is_int( $width ) || $width < 5 || $width > 20 || ! is_array( $grid ) || ! array_is_list( $grid ) ||
				count( $grid ) !== $height || ! is_array( $bank ) || ! array_is_list( $bank ) || ! $bank || count( $bank ) > 17 ) {
				throw new \InvalidArgumentException( 'Invalid student grid layout.' );
			}
			$student_grid = array();
			foreach ( $grid as $row ) {
				if ( ! is_string( $row ) || strlen( $row ) !== $width || ! preg_match( '/\A[A-Z]+\z/', $row ) ) {
					throw new \InvalidArgumentException( 'Invalid student grid row.' );
				}
				$student_grid[] = $row;
			}
			$student_bank = array();
			foreach ( $bank as $display ) {
				if ( ! is_string( $display ) || strlen( $display ) > 20 || ! preg_match( '/\A[A-Za-z]+(?: [A-Za-z]+)*\z/', $display ) ) {
					throw new \InvalidArgumentException( 'Invalid student word bank.' );
				}
				$student_bank[] = $display;
			}
			$this->blocks = array(
				'type'      => 'word-search',
				'height'    => $height,
				'width'     => $width,
				'grid'      => $student_grid,
				'word_bank' => $student_bank,
			);
			return;
		}
		if ( 'word-scramble' === ( $blocks['type'] ?? null ) ) {
			$rows = $blocks['rows'] ?? null;
			if ( 2 !== count( $blocks ) || ! is_array( $rows ) || ! array_is_list( $rows ) || ! $rows || count( $rows ) > 20 ) {
				throw new \InvalidArgumentException( 'Invalid scramble layout.' );
			}
			$student_rows = array();
			foreach ( $rows as $i => $row ) {
				if ( ! is_array( $row ) || count( $row ) !== 2 || ( $row['number'] ?? null ) !== $i + 1 || ! is_string( $row['scrambled'] ?? null ) || ! preg_match( '/\A[A-Z]{2,30}\z/', $row['scrambled'] ) ) {
					throw new \InvalidArgumentException( 'Invalid student row.' );
				}
				$student_rows[] = array( 'number' => $i + 1, 'scrambled' => $row['scrambled'] );
			}
			$this->blocks = array( 'type' => 'word-scramble', 'rows' => $student_rows );
			return;
		}
		$items = array_key_exists( 'worksheet_blocks', $blocks ) ? $blocks['worksheet_blocks'] : array();
		if ( array_diff( array_keys( $blocks ), array( 'worksheet_blocks' ) ) || ! is_array( $items ) || ! array_is_list( $items ) ) {
			throw new \InvalidArgumentException( 'Expected an ordered student worksheet layout.' );
		}
		$student_items = array();
		foreach ( $items as $block ) {
			if ( ! is_array( $block ) || array( 'text' ) !== array_keys( $block ) || ! is_string( $block['text'] ) ) {
				throw new \InvalidArgumentException( 'Unsupported student worksheet block.' );
			}
			$student_items[] = array( 'text' => $block['text'] );
		}
		$this->blocks = array( 'worksheet_blocks' => $student_items );
	}

	public function to_array() {
		return $this->blocks;
	}
}
