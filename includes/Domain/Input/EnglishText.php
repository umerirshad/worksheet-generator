<?php
/** Plain worksheet titles and branding. @package WorksheetGenerator */

namespace WorksheetGenerator\Domain\Input;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EnglishText {
	public const PUNCTUATION = "-'\".,:;!?&()/#+";

	/** Check every raw byte before folding ordinary spaces. Null means invalid. */
	public static function normalize( string $raw ): ?string {
		$allowed = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789 ' . self::PUNCTUATION;
		if ( strspn( $raw, $allowed ) !== strlen( $raw ) ) {
			return null;
		}

		return preg_replace( '/ +/', ' ', trim( $raw, ' ' ) );
	}
}
