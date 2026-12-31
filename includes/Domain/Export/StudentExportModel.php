<?php
/** Answer-free worksheet data for student PDF templates. @package WorksheetGenerator */

namespace WorksheetGenerator\Domain\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StudentExportModel {
	public readonly string $generator_id;
	public readonly SnapshotPresentation $presentation;
	private readonly array $puzzle;

	public function __construct( string $generator_id, SnapshotPresentation $presentation, array $puzzle ) {
		if ( 'word-scramble' === $generator_id ) {
			$this->puzzle = self::validate_scramble( $puzzle );
		} elseif ( 'word-search' === $generator_id ) {
			$this->puzzle = self::validate_search( $puzzle );
		} else {
			throw new \UnexpectedValueException( 'Unsupported snapshot generator.' );
		}
		$this->generator_id = $generator_id;
		$this->presentation = $presentation;
	}

	/** Return a detached student-only puzzle shape. */
	public function puzzle(): array {
		return $this->puzzle;
	}

	private static function validate_scramble( array $puzzle ): array {
		$keys = array_keys( $puzzle );
		sort( $keys, SORT_STRING );
		$rows = $puzzle['rows'] ?? null;
		if ( array( 'rows', 'type' ) !== $keys || 'word-scramble' !== ( $puzzle['type'] ?? null ) ||
			! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) < 1 || count( $rows ) > 20 ) {
			throw new \UnexpectedValueException( 'Invalid student Scramble snapshot.' );
		}

		$copy = array();
		foreach ( $rows as $index => $row ) {
			$row_keys = is_array( $row ) ? array_keys( $row ) : array();
			sort( $row_keys, SORT_STRING );
			if ( array( 'guides', 'number', 'scrambled' ) !== $row_keys ||
				( $index + 1 ) !== ( $row['number'] ?? null ) ||
				! in_array( $row['guides'] ?? null, array( 1, 2 ), true ) ||
				! is_string( $row['scrambled'] ?? null ) ||
				! preg_match( '/\A[A-Z]{2,30}\z/D', $row['scrambled'] ) ||
				$row['guides'] !== ( strlen( $row['scrambled'] ) >= 16 ? 2 : 1 ) ) {
				throw new \UnexpectedValueException( 'Invalid student Scramble row.' );
			}
			$copy[] = array(
				'number'    => $row['number'],
				'scrambled' => $row['scrambled'],
				'guides'    => $row['guides'],
			);
		}

		return array( 'type' => $puzzle['type'], 'rows' => $copy );
	}

	private static function validate_search( array $puzzle ): array {
		$keys = array_keys( $puzzle );
		sort( $keys, SORT_STRING );
		$height = $puzzle['height'] ?? null;
		$width = $puzzle['width'] ?? null;
		$grid = $puzzle['grid'] ?? null;
		$bank = $puzzle['word_bank'] ?? null;
		if ( array( 'diagonals', 'grid', 'height', 'type', 'width', 'word_bank' ) !== $keys ||
			'word-search' !== ( $puzzle['type'] ?? null ) ||
			! is_int( $height ) || $height < 5 || $height > 20 ||
			! is_int( $width ) || $width < 5 || $width > 20 ||
			! is_bool( $puzzle['diagonals'] ?? null ) ||
			! is_array( $grid ) || ! array_is_list( $grid ) || count( $grid ) !== $height ||
			! is_array( $bank ) || ! array_is_list( $bank ) || count( $bank ) < 1 || count( $bank ) > 17 ) {
			throw new \UnexpectedValueException( 'Invalid student Search snapshot.' );
		}

		foreach ( $grid as $row ) {
			if ( ! is_string( $row ) || strlen( $row ) !== $width || ! preg_match( '/\A[A-Z]+\z/D', $row ) ) {
				throw new \UnexpectedValueException( 'Invalid student Search grid.' );
			}
		}
		foreach ( $bank as $word ) {
			if ( ! is_string( $word ) || strlen( $word ) > 20 || ! preg_match( '/\A[A-Za-z]+(?: [A-Za-z]+)*\z/D', $word ) ) {
				throw new \UnexpectedValueException( 'Invalid student Search word bank.' );
			}
		}

		return array(
			'type'      => $puzzle['type'],
			'height'    => $height,
			'width'     => $width,
			'diagonals' => $puzzle['diagonals'],
			'grid'      => array_values( $grid ),
			'word_bank' => array_values( $bank ),
		);
	}
}
