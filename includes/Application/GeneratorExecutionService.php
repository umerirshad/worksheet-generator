<?php
/**
 * Shared generator execution seam for later algorithm modules.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Application;

use WorksheetGenerator\Domain\Generator\GeneratorInterface;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Result\WorksheetResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GeneratorExecutionService {
	/**
	 * Execute a registered algorithm and require a validated result boundary.
	 *
	 * No built-in algorithm is registered during Phase 3.
	 *
	 * @throws \RuntimeException When a module returns an invalid result.
	 */
	public function execute( GeneratorInterface $generator, WorksheetInput $input ) {
		$generator->validate( $input );
		$result = $generator->generate( $input );
		if ( ! $result instanceof WorksheetResult ) {
			throw new \RuntimeException( 'Generator modules must return a WorksheetResult.' );
		}

		return $result;
	}
}
