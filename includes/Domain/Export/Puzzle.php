<?php
/** Detached, request-local export projections for the two built-ins. @package WorksheetGenerator */

namespace WorksheetGenerator\Domain\Export;

use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Result\WorksheetResult;
use WorksheetGenerator\Generators\WordSearch\WordSearchGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Puzzle {
	public readonly string $generator_id;
	private readonly array $layout;
	private readonly array $solutions;

	/**
	 * Pair the normalized input with its execution service result, never browser data.
	 * LayoutModel has already detached the public scalars. Copy private fields
	 * individually so nested references cannot change an accepted answer.
	 */
	public function __construct( WorksheetInput $input, WorksheetResult $result ) {
		$data    = $input->to_array();
		$public  = $result->to_public_array();
		$private = $result->get_internal_data();
		$layout  = $public['layout'];
		$type    = $layout['type'] ?? null;
		if ( ! in_array( $type, array( 'word-scramble', 'word-search' ), true ) ||
			$type !== ( $data['generator_id'] ?? null ) || ! is_array( $data['entries'] ?? null ) ||
			! array_is_list( $data['entries'] ) || count( $data['entries'] ) !== $public['item_count'] ) {
			throw new \UnexpectedValueException( 'Incompatible worksheet result.' );
		}

		$previous_line = 0;
		foreach ( $data['entries'] as $entry ) {
			if ( ! is_int( $entry['line'] ?? null ) || $entry['line'] <= $previous_line ||
				! is_string( $entry['display'] ?? null ) || ! is_string( $entry['token'] ?? null ) ||
				strtoupper( str_replace( ' ', '', $entry['display'] ) ) !== $entry['token'] ) {
				throw new \UnexpectedValueException( 'Inconsistent normalized entry.' );
			}
			$previous_line = $entry['line'];
		}

		$search = 'word-search' === $type;
		if ( $search ) {
			$config = $data['generator_config'] ?? array();
			if ( ! is_bool( $config['diagonals'] ?? null ) || ! isset( $config['rows'], $config['columns'] ) ) {
				throw new \UnexpectedValueException( 'Missing grid settings.' );
			}
			WordSearchGenerator::verify( $result, $input );
			$layout['diagonals'] = $data['generator_config']['diagonals'];
		} elseif ( ( $private['display_answers'] ?? null ) !== array_column( $data['entries'], 'display' ) ) {
			throw new \UnexpectedValueException( 'Inconsistent scramble answers.' );
		}

		$solutions = array();
		foreach ( $data['entries'] as $i => $entry ) {
			$token = $entry['token'];
			if ( $search ) {
				$path        = $private['placements'][ $i ];
				$solutions[] = array(
					'line'   => $path['line'],
					'row'    => $path['row'],
					'column' => $path['column'],
					'dr'     => $path['dr'],
					'dc'     => $path['dc'],
					'length' => strlen( $token ),
				);
			} else {
				$student = $layout['rows'][ $i ]['scrambled'];
				if ( $student === $token || count_chars( $student, 1 ) !== count_chars( $token, 1 ) ) {
					throw new \UnexpectedValueException( 'Inconsistent question.' );
				}
				$solutions[] = array(
					'line'   => $entry['line'],
					'answer' => $entry['display'],
				);
			}
		}

		$this->generator_id = $type;
		$this->layout       = $layout;
		$this->solutions    = $solutions;
	}

	/** Student renderers receive only this projection, never the Puzzle itself. */
	public function student(): array {
		$layout = $this->layout;
		foreach ( $layout['rows'] ?? array() as $i => $row ) {
			$layout['rows'][ $i ]['guides'] = strlen( $row['scrambled'] ) >= 16 ? 2 : 1;
		}
		return $layout;
	}

	/** Internal only. Callers must independently authorize teacher output. */
	public function teacher(): array {
		if ( 'word-search' === $this->generator_id ) {
			return $this->layout + array( 'placements' => $this->solutions );
		}
		$layout = $this->layout;
		foreach ( $this->solutions as $i => $answer ) {
			$layout['rows'][ $i ] += $answer;
		}
		return $layout;
	}

	/** Return only authoritative private answer associations for the canonical snapshot. */
	public function solutions(): array {
		return $this->solutions;
	}
}
