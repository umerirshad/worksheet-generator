<?php
/**
 * Execution and public result checks for registered generator modules.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Application;

use WorksheetGenerator\Domain\Generator\GeneratorInterface;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Result\WorksheetResult;
use WorksheetGenerator\Generators\WordSearch\WordSearchGenerator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GeneratorExecutionService {
	/**
	 * Execute a registered algorithm and require a validated result boundary.
	 *
	 * @throws \RuntimeException When a module returns an invalid result.
	 */
	public function execute( GeneratorInterface $generator, WorksheetInput $input ) {
		$data = $input->to_array();
		if ( $generator->get_slug() !== $data['generator_id'] ) {
			throw new \UnexpectedValueException( 'Generator identity mismatch.' );
		}
		$generator->validate( $input );
		$result = $generator->generate( $input );
		if ( ! $result instanceof WorksheetResult ) {
			throw new \RuntimeException( 'Generator modules must return a WorksheetResult.' );
		}

		$public = $result->to_public_array();
		if ( $public['generator_id'] !== $data['generator_id'] ) {
			throw new \UnexpectedValueException( 'Generator identity mismatch.' );
		}
		if ( 'word-search' === $data['generator_id'] ) {
			WordSearchGenerator::verify( $result, $input );
		}
		if ( 'word-scramble' === $data['generator_id'] ) {
			$rows = $public['layout']['rows'] ?? array();
			if ( 1 !== $public['schema_version'] || 'word-scramble' !== ( $public['layout']['type'] ?? null ) || count( $rows ) !== count( $data['entries'] ) ) {
				throw new \UnexpectedValueException( 'Inconsistent scramble result.' );
			}
			foreach ( $rows as $i => $row ) {
				$original = $data['entries'][ $i ]['token'];
				$student  = $row['scrambled'];
				if ( $original === $student || count_chars( $original, 1 ) !== count_chars( $student, 1 ) ||
					( strlen( $original ) > 2 && $student === ( $data['previous_student_tokens'][ $i ] ?? null ) ) ) {
					throw new \UnexpectedValueException( 'Invalid scramble permutation.' );
				}
			}
		}
		return $result;
	}
}
