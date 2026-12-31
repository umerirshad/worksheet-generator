<?php
/** Immutable, validated presentation values stored with an export snapshot. @package WorksheetGenerator */

namespace WorksheetGenerator\Domain\Export;

use WorksheetGenerator\Domain\Input\EnglishText;
use WorksheetGenerator\Domain\Theme\ThemeCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SnapshotPresentation {
	public readonly string $title;
	public readonly string $theme_id;
	public readonly string $case_mode;
	public readonly Paper $paper;
	public readonly array $branding;

	public function __construct( array $values ) {
		$expected = array( 'branding', 'case_mode', 'paper', 'theme_id', 'title' );
		$keys     = array_keys( $values );
		sort( $keys, SORT_STRING );
		if ( $expected !== $keys ) {
			throw new \UnexpectedValueException( 'Invalid snapshot presentation.' );
		}

		$title = $values['title'];
		$brand = $values['branding'];
		$paper = is_string( $values['paper'] ) ? Paper::tryFrom( $values['paper'] ) : null;
		if ( ! is_string( $title ) || strlen( $title ) > 48 || EnglishText::normalize( $title ) !== $title ||
			! ThemeCatalog::supports( $values['theme_id'] ) ||
			! in_array( $values['case_mode'], array( 'upper', 'lower' ), true ) || ! $paper ||
			! is_array( $brand ) ) {
			throw new \UnexpectedValueException( 'Invalid snapshot presentation.' );
		}

		$brand_keys = array_keys( $brand );
		sort( $brand_keys, SORT_STRING );
		$brand_text = $brand['text'] ?? null;
		$brand_color = $brand['color'] ?? null;
		if ( array( 'color', 'text' ) !== $brand_keys || ! is_string( $brand_text ) ||
			strlen( $brand_text ) > 32 || '' === $brand_text || EnglishText::normalize( $brand_text ) !== $brand_text ||
			preg_match( '~//|www\.|(?:https?|data|javascript):~i', $brand_text ) ||
			! in_array( $brand_color, array( 'default', 'navy', 'forest', 'ink' ), true ) ) {
			throw new \UnexpectedValueException( 'Invalid snapshot branding.' );
		}

		$this->title     = $title;
		$this->theme_id  = $values['theme_id'];
		$this->case_mode = $values['case_mode'];
		$this->paper     = $paper;
		$this->branding  = array( 'text' => $brand_text, 'color' => $brand_color );
	}
}
