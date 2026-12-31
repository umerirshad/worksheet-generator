<?php
/** One contiguous item range in a worksheet PDF. @package WorksheetGenerator */

namespace WorksheetGenerator\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PaginationPage {
	public function __construct(
		public readonly int $item_start,
		public readonly int $item_end,
		public readonly bool $includes_grid = false
	) {
		if ( $item_start < 0 || $item_end <= $item_start ) {
			throw new \InvalidArgumentException( 'Invalid PDF page range.' );
		}
	}
}
