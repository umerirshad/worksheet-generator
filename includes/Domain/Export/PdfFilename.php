<?php
/**
 * ASCII download names for the two built-in worksheet projections.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PdfFilename {
	/** The validated title contributes at most 48 bytes. Only fixed suffixes follow. */
	public static function build( Puzzle $puzzle, Presentation $view, bool $answer_key ): string {
		$slug = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $view->title ) ), '-' );
		$type = $answer_key ? 'answer-key' : 'worksheet';

		return ( '' === $slug ? 'untitled' : $slug ) . '-' . $puzzle->generator_id . '-' . $type . '.pdf';
	}
}
