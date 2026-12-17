<?php
/**
 * Deactivation behavior.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Deactivator {
	/**
	 * Deactivate without deleting data or changing site structure.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Foundation has no scheduled events, rewrites, tables, or options to remove.
	}
}
