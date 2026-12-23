<?php
/** Isolated Word Search module. @package WorksheetGenerator */

namespace WorksheetGenerator\Generators\WordSearch;

use WorksheetGenerator\Domain\Generator\GeneratorCapabilities;
use WorksheetGenerator\Domain\Generator\GeneratorInterface;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Layout\LayoutModel;
use WorksheetGenerator\Domain\Result\WorksheetResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WordSearchGenerator implements GeneratorInterface {
	public function __construct( private GeneratorCapabilities $capabilities, private WordSearchPlacer $placer = new WordSearchPlacer() ) {}

	public function get_slug() {
		return 'word-search';
	}

	public function get_capabilities() {
		return $this->capabilities;
	}

	/** Guard the normalized contract; the shared normalizer owns raw request validation. */
	public function validate( WorksheetInput $input ) {
		$data = $input->to_array();
		$config = $data['generator_config'] ?? null;
		$entries = $data['entries'] ?? null;
		if ( 'word-search' !== ( $data['generator_id'] ?? null ) || ! is_array( $config ) || count( $config ) !== 3 ||
			! is_bool( $config['diagonals'] ?? null ) || ! is_array( $entries ) || ! array_is_list( $entries ) ||
			! $entries || count( $entries ) > 17 ) {
			throw new PlacementFailure( PlacementFailure::INVALID_INPUT );
		}
		foreach ( array( 'rows', 'columns' ) as $axis ) {
			if ( ! is_int( $config[ $axis ] ?? null ) || $config[ $axis ] < 5 || $config[ $axis ] > 20 ) {
				throw new PlacementFailure( PlacementFailure::INVALID_INPUT );
			}
		}
		$previous_line = 0;
		$seen = array();
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) ) {
				throw new PlacementFailure( PlacementFailure::INVALID_INPUT );
			}
			$display = $entry['display'] ?? null;
			$token = $entry['token'] ?? null;
			$line = $entry['line'] ?? null;
			if ( ! is_string( $display ) || strlen( $display ) > 20 || ! preg_match( '/\A[A-Za-z]+(?: [A-Za-z]+)*\z/', $display ) ||
				strtoupper( str_replace( ' ', '', $display ) ) !== $token || strlen( $token ) < 2 || isset( $seen[ $token ] ) ||
				! is_int( $line ) || $line <= $previous_line ) {
				throw new PlacementFailure( PlacementFailure::INVALID_INPUT );
			}
			if ( strlen( $token ) > max( $config['rows'], $config['columns'] ) ) {
				throw new PlacementFailure( PlacementFailure::WORD_TOO_LONG );
			}
			$previous_line = $line;
			$seen[ $token ] = true;
		}
	}

	/** Called after validate by the shared execution service. */
	public function generate( WorksheetInput $input ) {
		$data = $input->to_array();
		$config = $data['generator_config'];
		$entries = $data['entries'];
		list( $grid, $paths ) = $this->placer->place( array_column( $entries, 'token' ), $config['rows'], $config['columns'], $config['diagonals'] );
		foreach ( $entries as $id => $entry ) {
			$paths[ $id ]['line'] = $entry['line'];
		}
		return new WorksheetResult(
			array( 'generator_id' => $this->get_slug(), 'schema_version' => 1 ),
			new LayoutModel( array(
				'type'      => $this->get_slug(),
				'height'    => $config['rows'],
				'width'     => $config['columns'],
				'grid'      => $grid,
				'word_bank' => array_column( $entries, 'display' ),
			) ),
			array( 'placements' => $paths )
		);
	}

	/** Replay official paths on the completed student grid before returning either view. */
	public static function verify( WorksheetResult $result, WorksheetInput $input ): void {
		$data = $input->to_array();
		$entries = $data['entries'];
		$config = $data['generator_config'];
		$layout = $result->to_public_array()['layout'];
		$paths = $result->get_internal_data()['placements'] ?? null;
		if ( 'word-search' !== ( $layout['type'] ?? null ) || $config['rows'] !== $layout['height'] ||
			$config['columns'] !== $layout['width'] || $layout['word_bank'] !== array_column( $entries, 'display' ) ||
			! is_array( $paths ) || array_keys( $paths ) !== array_keys( $entries ) ) {
			throw new \UnexpectedValueException( 'Inconsistent Word Search result.' );
		}
		$owners = array();
		$directions = $config['diagonals'] ? WordSearchPlacer::DIRECTIONS : array_slice( WordSearchPlacer::DIRECTIONS, 0, 2 );
		$order = array_keys( $entries );
		usort( $order, static fn( $a, $b ) => strlen( $entries[ $b ]['token'] ) <=> strlen( $entries[ $a ]['token'] ) );
		foreach ( $order as $id ) {
			$entry = $entries[ $id ];
			$path = $paths[ $id ];
			if ( ( $path['line'] ?? null ) !== $entry['line'] || ! is_int( $path['row'] ?? null ) || ! is_int( $path['column'] ?? null ) ||
				! in_array( array( $path['dr'] ?? null, $path['dc'] ?? null ), $directions, true ) ) {
				throw new \UnexpectedValueException( 'Invalid official path.' );
			}
			$r = $path['row'];
			$c = $path['column'];
			$met = 0;
			$fresh = false;
			foreach ( str_split( $entry['token'] ) as $letter ) {
				if ( $r < 0 || $r >= $layout['height'] || $c < 0 || $c >= $layout['width'] || $layout['grid'][ $r ][ $c ] !== $letter ) {
					throw new \UnexpectedValueException( 'Invalid official path letters.' );
				}
				$cell = $r * $layout['width'] + $c;
				$mask = $owners[ $cell ] ?? 0;
				if ( ( $mask & $met ) || ( $mask & ( $mask - 1 ) ) ) {
					throw new \UnexpectedValueException( 'Invalid official intersection.' );
				}
				$fresh = $fresh || 0 === $mask;
				$met |= $mask;
				$owners[ $cell ] = $mask | ( 1 << $id );
				$r += $path['dr'];
				$c += $path['dc'];
			}
			if ( ! $fresh ) {
				throw new \UnexpectedValueException( 'Fully covered official path.' );
			}
		}
	}
}
