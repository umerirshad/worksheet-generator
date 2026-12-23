<?php
/** Expected bounded Word Search outcomes. @package WorksheetGenerator */

namespace WorksheetGenerator\Generators\WordSearch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PlacementFailure extends \RuntimeException {
	const INVALID_INPUT = 'invalid_normalized_input';
	const WORD_TOO_LONG = 'word_exceeds_grid';
	const NO_FIT        = 'search_no_fit';
	const EXHAUSTED     = 'search_budget_exhausted';
}
