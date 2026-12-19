<?php
/**
 * Contract for future generator modules.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Generator;

use WorksheetGenerator\Domain\Input\WorksheetInput;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface GeneratorInterface {
	public function get_slug();

	public function get_capabilities();

	public function validate( WorksheetInput $input );

	public function generate( WorksheetInput $input );
}
