<?php
/** Plan conservative page ranges once for both student and teacher projections. @package WorksheetGenerator */

namespace WorksheetGenerator\Pdf;

use WorksheetGenerator\Domain\Export\Paper;
use WorksheetGenerator\Domain\Export\StudentExportModel;
use WorksheetGenerator\Domain\Export\TeacherExportModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PaginationPlanner {
	private const SCRAMBLE_ROWS_PER_PAGE = 10;
	private const SEARCH_HEADER_POINTS = 102.0;
	private const SEARCH_FOOTER_POINTS = 34.0;
	private const SEARCH_BANK_HEADING_POINTS = 22.0;
	private const SEARCH_BANK_ROW_POINTS = 22.0;
	private const SEARCH_GRID_GAP_POINTS = 12.0;

	public function plan( StudentExportModel $student, TeacherExportModel $teacher ): PaginationPlan {
		if ( $teacher->student() !== $student ) {
			throw new \InvalidArgumentException( 'Student and teacher exports must share a verified snapshot.' );
		}
		$puzzle = $student->puzzle();
		$count = 'word-scramble' === $student->generator_id ? count( $puzzle['rows'] ) : count( $puzzle['word_bank'] );
		if ( 'word-scramble' === $student->generator_id ) {
			$pages = array();
			for ( $start = 0; $start < $count; $start += self::SCRAMBLE_ROWS_PER_PAGE ) {
				$pages[] = new PaginationPage( $start, min( $count, $start + self::SCRAMBLE_ROWS_PER_PAGE ) );
			}
			return new PaginationPlan( $student->generator_id, $pages, $count );
		}

		$paper = $student->presentation->paper;
		$content_height = Paper::points( $paper->height_mm() ) - 72.0;
		$content_width = Paper::points( $paper->width_mm() ) - 72.0;
		$cell = min( 24.0, $content_width / $puzzle['width'], ( $content_height - 120.0 ) / $puzzle['height'] );
		if ( $cell < 18.0 ) {
			throw new \UnexpectedValueException( 'The Search grid cannot fit the approved page size.' );
		}
		$grid_height = $cell * $puzzle['height'];
		$first_page_space = $content_height - self::SEARCH_HEADER_POINTS - $grid_height -
			self::SEARCH_GRID_GAP_POINTS - self::SEARCH_BANK_HEADING_POINTS - self::SEARCH_FOOTER_POINTS;
		$first_capacity = max( 2, (int) floor( ( $first_page_space - self::SEARCH_BANK_ROW_POINTS ) / self::SEARCH_BANK_ROW_POINTS ) * 2 );
		$continuation_space = $content_height - self::SEARCH_HEADER_POINTS -
			self::SEARCH_BANK_HEADING_POINTS - self::SEARCH_FOOTER_POINTS;
		$continuation_capacity = max( 2, (int) floor( ( $continuation_space - self::SEARCH_BANK_ROW_POINTS ) / self::SEARCH_BANK_ROW_POINTS ) * 2 );

		$pages = array();
		$start = 0;
		$end = min( $count, $first_capacity );
		$pages[] = new PaginationPage( $start, $end, true );
		$start = $end;
		while ( $start < $count ) {
			$end = min( $count, $start + $continuation_capacity );
			$pages[] = new PaginationPage( $start, $end );
			$start = $end;
		}
		return new PaginationPlan( $student->generator_id, $pages, $count, $cell );
	}
}
