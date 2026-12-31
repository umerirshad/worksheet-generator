<?php
/** Word Search student and teacher PDF templates. @package WorksheetGenerator */

namespace WorksheetGenerator\Pdf\Templates;

use WorksheetGenerator\Domain\Export\StudentExportModel;
use WorksheetGenerator\Domain\Export\TeacherExportModel;
use WorksheetGenerator\Pdf\PaginationPlan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WordSearchPdfTemplate {
	public function student( StudentExportModel $model, PaginationPlan $plan ): string {
		$this->assert_plan( $model, $plan );
		return $this->render( $model, null, $plan, false );
	}

	public function teacher( TeacherExportModel $model, PaginationPlan $plan ): string {
		$student = $model->student();
		$this->assert_plan( $student, $plan );
		return $this->render( $student, $model, $plan, true );
	}

	private function render(
		StudentExportModel $student,
		?TeacherExportModel $teacher,
		PaginationPlan $plan,
		bool $answer_key
	): string {
		$puzzle = $student->puzzle();
		$html = PdfTemplateHtml::begin( $student->presentation->paper, $student->presentation->theme_id );
		foreach ( $plan->pages as $page_index => $page ) {
			$body = '';
			if ( $page->includes_grid ) {
				$body .= '<div class="wsg-grid-wrap"><table class="wsg-grid"><tbody>';
				for ( $row = 0; $row < $puzzle['height']; ++$row ) {
					$body .= '<tr>';
					for ( $column = 0; $column < $puzzle['width']; ++$column ) {
						$letter = PdfTemplateHtml::displayed_case( $puzzle['grid'][ $row ][ $column ], $student->presentation->case_mode );
						$mask = null === $teacher ? 0 : $teacher->search_highlight_mask( $row, $column );
						$body .= '<td' . $this->highlight_attributes( $mask ) . '>' . PdfTemplateHtml::escape( $letter ) . '</td>';
					}
					$body .= '</tr>';
				}
				$body .= '</tbody></table></div>';
			}
			$body .= '<h2 class="wsg-bank-title">Word Bank</h2><table class="wsg-bank"><tbody>';
			for ( $index = $page->item_start; $index < $page->item_end; $index += 2 ) {
				$body .= '<tr>' . $this->bank_cell( $puzzle['word_bank'][ $index ], $student ) .
					$this->bank_cell( $puzzle['word_bank'][ $index + 1 ] ?? null, $student ) . '</tr>';
			}
			$body .= '</tbody></table>';
			$html .= PdfTemplateHtml::page(
				$student->presentation,
				'Word Search',
				$answer_key ? 'Answer Key: official word paths are outlined in the grid.' : 'Find and check each word in the word bank.',
				$answer_key,
				$page_index + 1,
				count( $plan->pages ),
				$page_index === count( $plan->pages ) - 1,
				$body
			);
		}
		return $html . PdfTemplateHtml::end();
	}

	private function bank_cell( ?string $word, StudentExportModel $student ): string {
		if ( null === $word ) {
			return '<td></td>';
		}
		$display = PdfTemplateHtml::displayed_case( $word, $student->presentation->case_mode );
		return '<td><span class="wsg-checkbox"></span>' . PdfTemplateHtml::escape( $display ) . '</td>';
	}

	private function highlight_attributes( int $mask ): string {
		if ( 0 === $mask ) {
			return '';
		}
		$classes = array( 'wsg-hit' );
		foreach ( array( 1 => 'top', 2 => 'right', 4 => 'bottom', 8 => 'left' ) as $flag => $side ) {
			if ( 0 !== ( $mask & $flag ) ) {
				$classes[] = 'wsg-hit-' . $side;
			}
		}
		return ' class="' . implode( ' ', $classes ) . '"';
	}

	private function assert_plan( StudentExportModel $model, PaginationPlan $plan ): void {
		$puzzle = $model->puzzle();
		if ( 'word-search' !== $model->generator_id || 'word-search' !== $plan->generator_id ||
			count( $puzzle['word_bank'] ) !== $plan->item_count ) {
			throw new \InvalidArgumentException( 'Search pagination does not match the worksheet.' );
		}
	}
}
