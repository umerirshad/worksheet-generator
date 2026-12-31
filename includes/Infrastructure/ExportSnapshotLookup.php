<?php
/** Read-only snapshot lookup boundary for trusted internal consumers. @package WorksheetGenerator */

namespace WorksheetGenerator\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface ExportSnapshotLookup {
	public function find_unexpired( string $reference_hash, int $now_utc ): ExportSnapshotStoreResult;
}
