<?php
/** Internal PDF bytes and metadata for the future download integration. @package WorksheetGenerator */

namespace WorksheetGenerator\Application;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PdfExportResult {
	public function __construct(
		public readonly string $bytes,
		public readonly string $filename,
		public readonly string $content_type,
		public readonly int $page_count,
		public readonly float $page_width_points,
		public readonly float $page_height_points
	) {
		if ( '' === $bytes || ! preg_match( '/\A[a-z0-9-]+\.pdf\z/D', $filename ) ||
			'application/pdf' !== $content_type || $page_count < 1 ) {
			throw new \UnexpectedValueException( 'Invalid PDF export result.' );
		}
	}
}
