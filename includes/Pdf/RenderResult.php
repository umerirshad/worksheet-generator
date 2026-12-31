<?php
/** Verified bytes and physical metadata returned by the CPDF renderer. @package WorksheetGenerator */

namespace WorksheetGenerator\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class RenderResult {
	public function __construct(
		public readonly string $bytes,
		public readonly int $page_count,
		public readonly float $page_width_points,
		public readonly float $page_height_points
	) {
		if ( '' === $bytes || 0 !== strpos( $bytes, '%PDF-' ) || $page_count < 1 ||
			$page_width_points <= 0 || $page_height_points <= 0 ) {
			throw new \UnexpectedValueException( 'Invalid PDF render result.' );
		}
	}
}
