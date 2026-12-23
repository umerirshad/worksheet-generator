<?php
/**
 * Server-owned worksheet footer presentation.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator;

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
			'text'  => __( 'Worksheet Studio', 'worksheet-generator' ),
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

	/** Bound work before validating UTF-8 and counting Unicode code points. */
	private static function label( $text ): ?string {
		if ( ! is_string( $text ) || strlen( $text ) > 128 ||
			0 !== preg_match( '~[<>\p{Cc}\p{Cf}\p{Zl}\p{Zp}]|//|www\.|(?:https?|data|javascript):~iu', $text ) ) {
			return null;
		}

		$text = trim( preg_replace( '/\p{Zs}+/u', ' ', $text ) );
		return preg_match( '/\A.{1,32}\z/u', $text ) ? $text : null;
	}
}
