<?php
/** Teacher-only answer data paired with one student export model. @package WorksheetGenerator */

namespace WorksheetGenerator\Domain\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TeacherExportModel {
	private readonly array $solutions;
	private readonly array $search_highlights;

	public function __construct( private StudentExportModel $student, array $solutions ) {
		if ( ! array_is_list( $solutions ) ) {
			throw new \UnexpectedValueException( 'Invalid teacher solutions.' );
		}
		$puzzle = $student->puzzle();
		if ( 'word-scramble' === $student->generator_id ) {
			$this->solutions = self::validate_scramble_solutions( $puzzle, $solutions );
			$this->search_highlights = array();
			return;
		}
		$this->search_highlights = self::validate_search_solutions( $puzzle, $solutions );
		$this->solutions = array();
	}

	public function student(): StudentExportModel {
		return $this->student;
	}

	/** Return answer strings only to the teacher template. */
	public function scramble_answers(): array {
		return $this->solutions;
	}

	/** Return path-derived cell outline masks only to the teacher template. */
	public function search_highlight_mask( int $row, int $column ): int {
		return $this->search_highlights[ $row ][ $column ] ?? 0;
	}

	private static function validate_scramble_solutions( array $puzzle, array $solutions ): array {
		if ( count( $solutions ) !== count( $puzzle['rows'] ) ) {
			throw new \UnexpectedValueException( 'Scramble answer count does not match the worksheet.' );
		}
		$answers = array();
		$previous_line = 0;
		foreach ( $solutions as $index => $solution ) {
			$keys = is_array( $solution ) ? array_keys( $solution ) : array();
			sort( $keys, SORT_STRING );
			$answer = $solution['answer'] ?? null;
			$line = $solution['line'] ?? null;
			$scrambled = $puzzle['rows'][ $index ]['scrambled'];
			if ( array( 'answer', 'line' ) !== $keys || ! is_int( $line ) || $line <= $previous_line ||
				! is_string( $answer ) || strlen( $answer ) > 30 ||
				! preg_match( '/\A[A-Za-z]+(?: [A-Za-z]+)*\z/D', $answer ) ||
				strtoupper( str_replace( ' ', '', $answer ) ) === $scrambled ||
				count_chars( strtoupper( str_replace( ' ', '', $answer ) ), 1 ) !== count_chars( $scrambled, 1 ) ) {
				throw new \UnexpectedValueException( 'Invalid teacher Scramble answer.' );
			}
			$previous_line = $line;
			$answers[] = $answer;
		}
		return $answers;
	}

	private static function validate_search_solutions( array $puzzle, array $solutions ): array {
		$bank = $puzzle['word_bank'];
		if ( count( $solutions ) !== count( $bank ) ) {
			throw new \UnexpectedValueException( 'Search path count does not match the worksheet.' );
		}
		$allowed = $puzzle['diagonals']
			? array( array( 0, 1 ), array( 1, 0 ), array( 1, 1 ), array( 1, -1 ) )
			: array( array( 0, 1 ), array( 1, 0 ) );
		$highlights = array();
		$previous_line = 0;
		foreach ( $solutions as $index => $solution ) {
			$keys = is_array( $solution ) ? array_keys( $solution ) : array();
			sort( $keys, SORT_STRING );
			if ( array( 'column', 'dc', 'dr', 'length', 'line', 'row' ) !== $keys ) {
				throw new \UnexpectedValueException( 'Invalid teacher Search path.' );
			}
			$line = $solution['line'];
			$row = $solution['row'];
			$column = $solution['column'];
			$dr = $solution['dr'];
			$dc = $solution['dc'];
			$length = $solution['length'];
			$token = strtoupper( str_replace( ' ', '', $bank[ $index ] ) );
			if ( ! is_int( $line ) || $line <= $previous_line ||
				! is_int( $row ) || ! is_int( $column ) ||
				! is_int( $dr ) || ! is_int( $dc ) ||
				! is_int( $length ) || strlen( $token ) !== $length ||
				! in_array( array( $dr, $dc ), $allowed, true ) ) {
				throw new \UnexpectedValueException( 'Invalid teacher Search path metadata.' );
			}
			$previous_line = $line;

			$path_cells = array();
			for ( $offset = 0; $offset < $length; ++$offset ) {
				$path_row = $row + $dr * $offset;
				$path_column = $column + $dc * $offset;
				if ( $path_row < 0 || $path_row >= $puzzle['height'] ||
					$path_column < 0 || $path_column >= $puzzle['width'] ||
					$puzzle['grid'][ $path_row ][ $path_column ] !== $token[ $offset ] ) {
					throw new \UnexpectedValueException( 'Teacher Search path does not match the stored grid.' );
				}
				$path_cells[ $path_row . ':' . $path_column ] = array( $path_row, $path_column );
			}

			foreach ( $path_cells as $cell ) {
				$path_row = $cell[0];
				$path_column = $cell[1];
				$mask = 0;
				if ( ! isset( $path_cells[ ( $path_row - 1 ) . ':' . $path_column ] ) ) { $mask |= 1; }
				if ( ! isset( $path_cells[ $path_row . ':' . ( $path_column + 1 ) ] ) ) { $mask |= 2; }
				if ( ! isset( $path_cells[ ( $path_row + 1 ) . ':' . $path_column ] ) ) { $mask |= 4; }
				if ( ! isset( $path_cells[ $path_row . ':' . ( $path_column - 1 ) ] ) ) { $mask |= 8; }
				$highlights[ $path_row ][ $path_column ] = ( $highlights[ $path_row ][ $path_column ] ?? 0 ) | $mask;
			}
		}
		return $highlights;
	}
}
