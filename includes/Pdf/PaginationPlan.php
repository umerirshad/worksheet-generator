<?php
/** Shared page ranges consumed unchanged by student and teacher templates. @package WorksheetGenerator */

namespace WorksheetGenerator\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PaginationPlan {
	public readonly array $pages;

	public function __construct(
		public readonly string $generator_id,
		array $pages,
		public readonly int $item_count,
		public readonly float $grid_cell_points = 0.0
	) {
		if ( ! in_array( $generator_id, array( 'word-scramble', 'word-search' ), true ) ||
			! $pages || ! array_is_list( $pages ) || $item_count < 1 ) {
			throw new \InvalidArgumentException( 'Invalid PDF pagination plan.' );
		}
		$next = 0;
		foreach ( $pages as $index => $page ) {
			if ( ! $page instanceof PaginationPage || $page->item_start !== $next ||
				( $page->includes_grid && ( 'word-search' !== $generator_id || 0 !== $index ) ) ) {
				throw new \InvalidArgumentException( 'Invalid PDF page sequence.' );
			}
			$next = $page->item_end;
		}
		if ( $next !== $item_count ||
			( 'word-search' === $generator_id && ( $grid_cell_points <= 0 || ! $pages[0]->includes_grid ) ) ||
			( 'word-scramble' === $generator_id && 0.0 !== $grid_cell_points ) ) {
			throw new \InvalidArgumentException( 'Incomplete PDF pagination plan.' );
		}
		$this->pages = array_values( $pages );
	}
}
