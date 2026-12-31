<?php
/** Word Scramble student and teacher PDF templates. @package WorksheetGenerator */

namespace WorksheetGenerator\Pdf\Templates;

use WorksheetGenerator\Domain\Export\StudentExportModel;
use WorksheetGenerator\Domain\Export\TeacherExportModel;
use WorksheetGenerator\Pdf\PaginationPlan;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WordScramblePdfTemplate {
	public function student( StudentExportModel $model, PaginationPlan $plan ): string {
		$this->assert_plan( $model, $plan );
		$html = PdfTemplateHtml::begin( $model->presentation->paper, $model->presentation->theme_id );
		$rows = $model->puzzle()['rows'];
		foreach ( $plan->pages as $page_index => $page ) {
			$body = '<table class="wsg-student-meta"><tr><td>Name: <span></span></td><td>Date: <span></span></td></tr></table>' .
				'<table class="wsg-table"><thead><tr><th class="wsg-number">No.</th><th class="wsg-token">Scrambled Word</th><th class="wsg-answer">Your Answer</th></tr></thead><tbody>';
			for ( $index = $page->item_start; $index < $page->item_end; ++$index ) {
				$row = $rows[ $index ];
				$token = PdfTemplateHtml::displayed_case( $row['scrambled'], $model->presentation->case_mode );
				$guides = str_repeat( '<span class="wsg-writing-line"></span>', $row['guides'] );
				$body .= '<tr><td class="wsg-number">' . ( $index + 1 ) . '.</td><td class="wsg-token">' .
					PdfTemplateHtml::wrap_ascii_words( $token, 18 ) . '</td><td class="wsg-answer">' . $guides . '</td></tr>';
			}
			$body .= '</tbody></table>';
			$html .= PdfTemplateHtml::page(
				$model->presentation,
				'Word Scramble',
				'Unscramble each group of letters. Write your answer on the line.',
				false,
				$page_index + 1,
				count( $plan->pages ),
				$page_index === count( $plan->pages ) - 1,
				$body
			);
		}
		return $html . PdfTemplateHtml::end();
	}

	public function teacher( TeacherExportModel $model, PaginationPlan $plan ): string {
		$student = $model->student();
		$this->assert_plan( $student, $plan );
		$html = PdfTemplateHtml::begin( $student->presentation->paper, $student->presentation->theme_id );
		$rows = $student->puzzle()['rows'];
		$answers = $model->scramble_answers();
		foreach ( $plan->pages as $page_index => $page ) {
			$body = '<table class="wsg-table"><thead><tr><th class="wsg-number">No.</th><th class="wsg-token">Scrambled Word</th><th class="wsg-answer">Answer</th></tr></thead><tbody>';
			for ( $index = $page->item_start; $index < $page->item_end; ++$index ) {
				$token = PdfTemplateHtml::displayed_case( $rows[ $index ]['scrambled'], $student->presentation->case_mode );
				$answer = PdfTemplateHtml::displayed_case( $answers[ $index ], $student->presentation->case_mode );
				$body .= '<tr><td class="wsg-number">' . ( $index + 1 ) . '.</td><td class="wsg-token">' .
					PdfTemplateHtml::wrap_ascii_words( $token, 18 ) . '</td><td class="wsg-answer">' .
					PdfTemplateHtml::wrap_ascii_words( $answer, 18 ) . '</td></tr>';
			}
			$body .= '</tbody></table>';
			$html .= PdfTemplateHtml::page(
				$student->presentation,
				'Word Scramble',
				'Answer Key',
				true,
				$page_index + 1,
				count( $plan->pages ),
				$page_index === count( $plan->pages ) - 1,
				$body
			);
		}
		return $html . PdfTemplateHtml::end();
	}

	private function assert_plan( StudentExportModel $model, PaginationPlan $plan ): void {
		if ( 'word-scramble' !== $model->generator_id || 'word-scramble' !== $plan->generator_id ||
			count( $model->puzzle()['rows'] ) !== $plan->item_count ) {
			throw new \InvalidArgumentException( 'Scramble pagination does not match the worksheet.' );
		}
	}
}
