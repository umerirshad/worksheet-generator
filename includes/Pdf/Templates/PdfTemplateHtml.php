<?php
/** Fixed, escaped HTML primitives shared by the four worksheet PDF views. @package WorksheetGenerator */

namespace WorksheetGenerator\Pdf\Templates;

use WorksheetGenerator\Domain\Export\Paper;
use WorksheetGenerator\Domain\Export\SnapshotPresentation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PdfTemplateHtml {
	public static function begin( Paper $paper, string $theme_id ): string {
		$colors = self::theme_colors( $theme_id );
		$content_height = Paper::points( $paper->height_mm() ) - 72.0;
		$css = '<style>
			@page { margin: 0; }
			html, body { margin: 0; padding: 0; color: #252525; font-family: Helvetica, sans-serif; font-size: 10pt; }
			.wsg-page { position: relative; height: ' . self::number( $content_height ) . 'pt; margin: 0 36pt; padding-top: 36pt; page-break-after: always; }
			.wsg-page:last-child { page-break-after: auto; }
			.wsg-page-header { border-bottom: 2pt solid ' . $colors['accent'] . '; margin-bottom: 10pt; padding-bottom: 7pt; }
			.wsg-page-header h1 { color: ' . $colors['accent'] . '; font-size: 18pt; line-height: 22pt; margin: 0 0 3pt; }
			.wsg-header-row { border-collapse: collapse; table-layout: fixed; width: 100%; }
			.wsg-header-row td { padding: 0; vertical-align: middle; }
			.wsg-header-row .wsg-theme-art { text-align: right; width: 66pt; }
			.wsg-theme-art img { height: 45pt; width: 65pt; }
			.wsg-heading-meta { border-collapse: collapse; width: 100%; margin: 0 0 5pt; }
			.wsg-heading-meta td { color: #444; font-size: 9pt; padding: 0; }
			.wsg-heading-meta td:last-child { text-align: right; font-weight: bold; }
			.wsg-instructions { background: ' . $colors['pale'] . '; margin: 0; padding: 5pt 7pt; font-size: 9pt; }
			.wsg-page-body { padding-bottom: 32pt; }
			.wsg-student-meta { border-collapse: collapse; margin: 0 0 8pt; width: 100%; }
			.wsg-student-meta td { padding: 0 12pt 3pt 0; width: 50%; }
			.wsg-student-meta span { border-bottom: 0.7pt solid #555; display: inline-block; height: 11pt; width: 72%; }
			.wsg-footer { position: absolute; bottom: 0; left: 0; width: 100%; border-collapse: collapse; border-top: 0.7pt solid #8a8a8a; color: #555; font-size: 8pt; }
			.wsg-footer td { height: 22pt; padding: 5pt 0 0; vertical-align: top; width: 34%; }
			.wsg-footer td:nth-child(2) { text-align: center; width: 32%; }
			.wsg-footer td:last-child { text-align: right; }
			.wsg-brand--navy { color: #234b8b; }
			.wsg-brand--forest { color: #126353; }
			.wsg-brand--ink { color: #252525; }
			.wsg-brand--default { color: #54646d; }
			.wsg-table { border-collapse: collapse; table-layout: fixed; width: 100%; }
			.wsg-table th { border-bottom: 1pt solid #555; color: ' . $colors['accent'] . '; font-size: 8.5pt; padding: 3pt 4pt 5pt; text-align: left; }
			.wsg-table td { border-bottom: 0.5pt solid #c6c6c6; padding: 4pt; vertical-align: middle; }
			.wsg-number { width: 8%; }
			.wsg-token { font-family: Helvetica, sans-serif; font-size: 11pt; font-weight: bold; letter-spacing: 0.2pt; width: 37%; }
			.wsg-answer { width: 55%; }
			.wsg-writing-line { border-bottom: 0.7pt solid #555; display: block; height: 13pt; margin: 1pt 0; }
			.wsg-grid-wrap { text-align: center; margin: 0 0 10pt; }
			.wsg-grid { border-collapse: collapse; margin: 0 auto; table-layout: fixed; }
			.wsg-grid td { border: 0.55pt solid #444; font-family: Helvetica, sans-serif; font-size: 10pt; font-weight: bold; height: 24pt; line-height: 24pt; padding: 0; text-align: center; vertical-align: middle; width: 24pt; }
			.wsg-grid .wsg-hit { background: #e7efff; }
			.wsg-grid .wsg-hit-top { border-top: 2pt solid ' . $colors['accent'] . '; }
			.wsg-grid .wsg-hit-right { border-right: 2pt solid ' . $colors['accent'] . '; }
			.wsg-grid .wsg-hit-bottom { border-bottom: 2pt solid ' . $colors['accent'] . '; }
			.wsg-grid .wsg-hit-left { border-left: 2pt solid ' . $colors['accent'] . '; }
			.wsg-bank-title { color: ' . $colors['accent'] . '; font-size: 11pt; margin: 0 0 4pt; }
			.wsg-bank { border-collapse: collapse; table-layout: fixed; width: 100%; }
			.wsg-bank td { height: 22pt; padding: 2pt 5pt 2pt 0; vertical-align: middle; width: 50%; }
			.wsg-checkbox { border: 0.8pt solid #333; display: inline-block; height: 9pt; margin-right: 5pt; vertical-align: -1pt; width: 9pt; }
		</style>';
		return '<!doctype html><html><head><meta charset="UTF-8">' . $css . '</head><body>';
	}

	public static function page(
		SnapshotPresentation $presentation,
		string $generator_label,
		string $instruction,
		bool $answer_key,
		int $page_number,
		int $page_count,
		bool $last_page,
		string $body
	): string {
		$title = '' === $presentation->title ? $generator_label : $presentation->title;
		$mode = $answer_key ? 'Answer Key' : 'Student Worksheet';
		$brand_class = 'wsg-brand--' . $presentation->branding['color'];
		$page_class = 'wsg-page' . ( $last_page ? ' wsg-page--last' : '' );
		$illustration = self::theme_illustration( $presentation->theme_id );
		$title_markup = '' === $illustration
			? '<h1>' . self::escape( $title ) . '</h1>'
			: '<table class="wsg-header-row"><tr><td><h1>' . self::escape( $title ) .
				'</h1></td><td class="wsg-theme-art">' . $illustration . '</td></tr></table>';
		return '<section class="' . $page_class . '"><header class="wsg-page-header">' .
			$title_markup . '<table class="wsg-heading-meta"><tr><td>' .
			self::escape( $generator_label ) . '</td><td>' . $mode . '</td></tr></table><p class="wsg-instructions">' .
			self::escape( $instruction ) . '</p></header><main class="wsg-page-body">' . $body .
			'</main><table class="wsg-footer"><tr><td class="' . $brand_class . '">' .
			self::escape( $presentation->branding['text'] ) . '</td><td>Page ' . $page_number . ' of ' . $page_count .
			'</td><td></td></tr></table></section>';
	}

	public static function end(): string {
		return '</body></html>';
	}

	public static function escape( string $value ): string {
		return htmlspecialchars( $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	public static function displayed_case( string $value, string $case_mode ): string {
		return 'lower' === $case_mode ? strtolower( $value ) : strtoupper( $value );
	}

	public static function wrap_ascii_words( string $value, int $line_length ): string {
		if ( $line_length < 1 ) {
			throw new \InvalidArgumentException( 'Invalid PDF line length.' );
		}
		$lines = array();
		$line = '';
		foreach ( explode( ' ', $value ) as $word ) {
			if ( strlen( $word ) > $line_length ) {
				if ( '' !== $line ) {
					$lines[] = $line;
					$line = '';
				}
				$chunks = str_split( $word, $line_length );
				while ( count( $chunks ) > 1 ) {
					$lines[] = array_shift( $chunks );
				}
				$line = $chunks[0];
				continue;
			}
			$next = '' === $line ? $word : $line . ' ' . $word;
			if ( strlen( $next ) > $line_length ) {
				$lines[] = $line;
				$line = $word;
			} else {
				$line = $next;
			}
		}
		if ( '' !== $line ) {
			$lines[] = $line;
		}
		return implode( '<br>', array_map( array( self::class, 'escape' ), $lines ) );
	}

	public static function theme_colors( string $theme_id ): array {
		return match ( $theme_id ) {
			'botanical' => array( 'accent' => '#126353', 'pale' => '#def5ea' ),
			'plain' => array( 'accent' => '#252525', 'pale' => '#eff1f3' ),
			default => array( 'accent' => '#234b8b', 'pale' => '#e7efff' ),
		};
	}

	private static function theme_illustration( string $theme_id ): string {
		if ( ! in_array( $theme_id, array( 'orbit', 'botanical' ), true ) ) {
			return '';
		}
		$asset_root = realpath( __DIR__ . DIRECTORY_SEPARATOR . 'assets' );
		$asset = realpath( __DIR__ . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $theme_id . '.svg' );
		if ( false === $asset_root || false === $asset || ! str_starts_with( $asset, $asset_root . DIRECTORY_SEPARATOR ) ) {
			throw new \RuntimeException( 'The approved PDF theme artwork is unavailable.' );
		}
		$source = 'file://' . $asset;
		return '<img class="wsg-theme-art__image" alt="" src="' . self::escape( $source ) . '" width="65" height="45">';
	}

	private static function number( float $value ): string {
		return rtrim( rtrim( sprintf( '%.3F', $value ), '0' ), '.' );
	}
}
