<?php
/** Typed student/teacher projections created only after snapshot verification. @package WorksheetGenerator */

namespace WorksheetGenerator\Application;

use WorksheetGenerator\Domain\Export\SnapshotPresentation;
use WorksheetGenerator\Domain\Export\StudentExportModel;
use WorksheetGenerator\Domain\Export\TeacherExportModel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class VerifiedExportSnapshot {
	public readonly StudentExportModel $student;
	public readonly TeacherExportModel $teacher;

	/** The caller must pass the payload returned by ExportSnapshotService::verify_record(). */
	public function __construct( array $payload ) {
		$presentation = new SnapshotPresentation( $payload['presentation'] ?? array() );
		$this->student = new StudentExportModel(
			$payload['generator_id'] ?? '',
			$presentation,
			$payload['puzzle'] ?? array()
		);
		$this->teacher = new TeacherExportModel(
			$this->student,
			$payload['solutions'] ?? array()
		);
	}
}
