<?php
/** Internal PDF generation from verified snapshots; intentionally exposes no HTTP response. @package WorksheetGenerator */

namespace WorksheetGenerator\Application;

use WorksheetGenerator\Domain\Export\PdfFilename;
use WorksheetGenerator\Pdf\PaginationPlanner;
use WorksheetGenerator\Pdf\PdfRenderer;
use WorksheetGenerator\Pdf\Templates\WordScramblePdfTemplate;
use WorksheetGenerator\Pdf\Templates\WordSearchPdfTemplate;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PdfExportService {
	public function __construct(
		private ExportSnapshotRetrievalService $snapshots,
		private PdfRenderer $renderer,
		private PaginationPlanner $pagination
	) {}

	public function student( string $reference ): PdfExportResult {
		return $this->render( $reference, false );
	}

	/** Render the answer key from the verified snapshot. */
	public function teacher( string $reference ): PdfExportResult {
		return $this->render( $reference, true );
	}

	private function render( string $reference, bool $answer_key ): PdfExportResult {
		$snapshot = $this->snapshots->retrieve( $reference );
		if ( null === $snapshot ) {
			throw new \RuntimeException( 'Worksheet snapshot is unavailable.' );
		}
		return $this->render_verified_snapshot( $snapshot, $answer_key );
	}

	public function student_from_verified_snapshot( VerifiedExportSnapshot $snapshot ): PdfExportResult {
		return $this->render_verified_snapshot( $snapshot, false );
	}

	public function teacher_from_verified_snapshot( VerifiedExportSnapshot $snapshot ): PdfExportResult {
		return $this->render_verified_snapshot( $snapshot, true );
	}

	private function render_verified_snapshot( VerifiedExportSnapshot $snapshot, bool $answer_key ): PdfExportResult {
		$student = $snapshot->student;
		$teacher = $snapshot->teacher;
		$plan = $this->pagination->plan( $student, $teacher );
		$filename = PdfFilename::build_values(
			$student->generator_id,
			$student->presentation->title,
			$answer_key
		);
		if ( 'word-scramble' === $student->generator_id ) {
			$template = new WordScramblePdfTemplate();
			$html = $answer_key ? $template->teacher( $teacher, $plan ) : $template->student( $student, $plan );
		} else {
			$template = new WordSearchPdfTemplate();
			$html = $answer_key ? $template->teacher( $teacher, $plan ) : $template->student( $student, $plan );
		}

		$rendered = $this->renderer->render( $html, $student->presentation->paper, count( $plan->pages ) );
		return new PdfExportResult(
			$rendered->bytes,
			$filename,
			'application/pdf',
			$rendered->page_count,
			$rendered->page_width_points,
			$rendered->page_height_points
		);
	}
}
