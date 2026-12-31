<?php
/** Portrait media sizes independent of screen resolution. @package WorksheetGenerator */

namespace WorksheetGenerator\Domain\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

enum Paper: string {
	case LETTER = 'letter';
	case A4     = 'a4';

	public function width_mm(): float {
		return self::LETTER === $this ? 215.9 : 210.0;
	}

	public function height_mm(): float {
		return self::LETTER === $this ? 279.4 : 297.0;
	}

	public static function points( float $mm ): float {
		return $mm * 72 / 25.4;
	}
}
