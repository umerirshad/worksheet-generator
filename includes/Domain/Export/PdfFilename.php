<?php
/**
 * ASCII download names for the two built-in worksheet projections.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Export;

use WorksheetGenerator\Domain\Input\EnglishText;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PdfFilename {
	/** The validated title contributes at most 48 bytes. Only fixed suffixes follow. */
	public static function build( Puzzle $puzzle, Presentation $view, bool $answer_key ): string {
		return self::build_values( $puzzle->generator_id, $view->title, $answer_key );
	}

	/** Reuse the filename contract for a verified persisted snapshot. */
	public static function build_values( string $generator_id, string $title, bool $answer_key ): string {
		if ( ! in_array( $generator_id, array( 'word-scramble', 'word-search' ), true ) ||
			strlen( $title ) > 48 || EnglishText::normalize( $title ) !== $title ) {
			throw new \InvalidArgumentException( 'Invalid PDF filename input.' );
		}
		$slug = trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( $title ) ), '-' );
		$type = $answer_key ? 'answer-key' : 'worksheet';

		return ( '' === $slug ? 'untitled' : $slug ) . '-' . $generator_id . '-' . $type . '.pdf';
	}
}
