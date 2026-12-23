<?php
/**
 * Ordered worksheet themes shared by validation and presentation.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Theme;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ThemeCatalog {
	public const DEFAULT_ID = 'orbit';

	/** @return array<string,string> Stable IDs mapped to localized labels, default first. */
	public static function options(): array {
		return array(
			self::DEFAULT_ID => __( 'Orbit', 'worksheet-generator' ),
			'botanical'      => __( 'Botanical', 'worksheet-generator' ),
			'plain'          => __( 'Plain', 'worksheet-generator' ),
		);
	}

	public static function supports( $id ): bool {
		return is_string( $id ) && isset( self::options()[ $id ] );
	}
}
