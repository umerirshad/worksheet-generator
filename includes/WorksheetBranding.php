<?php
/**
 * Server-owned worksheet footer presentation.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

use WorksheetGenerator\Domain\Input\EnglishText;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WorksheetBranding {
	private const COLORS = array( 'default', 'navy', 'forest', 'ink' );

	/**
	 * Resolve once per worksheet, independently of student input and results.
	 *
	 * @return array{text:string,color:string}
	 */
	public static function resolve( string $generator_id ): array {
		$defaults = array(
			'text'  => self::label( __( 'Worksheet Studio', 'worksheet-generator' ) ) ?? 'Worksheet Studio',
			'color' => 'default',
		);

		/**
		 * Filter the worksheet footer label and predefined color.
		 *
		 * @param array  $defaults     Plain text and color ID.
		 * @param string $generator_id Built-in generator slug.
		 */
		$config = apply_filters( 'wsg_worksheet_branding', $defaults, $generator_id );
		if ( ! is_array( $config ) || array_diff_key( $config, $defaults ) ) {
			return $defaults;
		}

		$text  = $config['text'] ?? null;
		$color = $config['color'] ?? null;
		return array(
			'text'  => self::label( $text ) ?? $defaults['text'],
			'color' => in_array( $color, self::COLORS, true ) ? $color : $defaults['color'],
		);
	}

	/** Keep the preliminary byte cap and branding-only URL restrictions. */
	private static function label( $text ): ?string {
		if ( ! is_string( $text ) || strlen( $text ) > 128 ) {
			return null;
		}

		$text = EnglishText::normalize( $text );
		if ( null === $text || '' === $text || strlen( $text ) > 32 ||
			preg_match( '~//|www\.|(?:https?|data|javascript):~i', $text ) ) {
			return null;
		}
		return $text;
	}
}
