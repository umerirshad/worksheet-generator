<?php
/** Fixed CPDF-only renderer for trusted internal worksheet templates. @package WorksheetGenerator */

namespace WorksheetGenerator\Pdf;

use WorksheetGenerator\Domain\Export\Paper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PdfRenderer {
	private const SCOPE = 'WSG\\Vendor\\Dompdf\\';

	public function render( string $html, Paper $paper, int $expected_pages ): RenderResult {
		if ( $expected_pages < 1 || $this->contains_unapproved_resources( $html ) ) {
			throw new \InvalidArgumentException( 'PDF templates may not request external or active resources.' );
		}
		$this->load_scoped_autoloader();
		$workspace = PrivateWorkspace::create();
		try {
			$options = $this->options( $workspace );
			if ( 'CPDF' !== $options->getPdfBackend() || $options->getIsRemoteEnabled() ||
				$options->getIsPhpEnabled() || $options->getIsJavascriptEnabled() ||
				'Helvetica' !== $options->getDefaultFont() ||
				array( 'file://' ) !== array_keys( $options->getAllowedProtocols() ) ||
				1 !== count( $options->getChroot() ) ||
				$options->getTempDir() !== $workspace->directory() ||
				$options->getFontCache() !== $workspace->font_cache() ) {
				throw new \RuntimeException( 'The required PDF renderer configuration is unavailable.' );
			}
			$dompdf_class = self::SCOPE . 'Dompdf\\Dompdf';
			$dompdf = new $dompdf_class( $options );
			$dompdf->setPaper( $paper->value, 'portrait' );
			$dompdf->loadHtml( $html, 'UTF-8' );
			$dompdf->render();
			$canvas = $dompdf->getCanvas();
			$cpdf_class = self::SCOPE . 'Dompdf\\Adapter\\CPDF';
			if ( ! $canvas instanceof $cpdf_class ) {
				throw new \RuntimeException( 'The renderer did not select the CPDF backend.' );
			}
			$page_count = $canvas->get_page_count();
			if ( $page_count !== $expected_pages ) {
				throw new \UnexpectedValueException( 'Rendered page count differs from the shared pagination plan.' );
			}
			$width = $canvas->get_width();
			$height = $canvas->get_height();
			if ( abs( Paper::points( $paper->width_mm() ) - $width ) > 0.1 ||
				abs( Paper::points( $paper->height_mm() ) - $height ) > 0.1 ) {
				throw new \UnexpectedValueException( 'Rendered page dimensions differ from the selected paper.' );
			}
			return new RenderResult(
				$dompdf->output(),
				$page_count,
				$width,
				$height
			);
		} finally {
			$workspace->cleanup();
		}
	}

	private function options( PrivateWorkspace $workspace ) {
		$options_class = self::SCOPE . 'Dompdf\\Options';
		$options = new $options_class();
		$vendor = rtrim( WSG_DIR, '/\\' ) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'wsg-scoped-dompdf';
		$template_root = realpath( rtrim( WSG_DIR, '/\\' ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'Pdf' . DIRECTORY_SEPARATOR . 'Templates' );
		$font_directory = realpath( $vendor . DIRECTORY_SEPARATOR . 'dompdf' . DIRECTORY_SEPARATOR . 'dompdf' . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'fonts' );
		if ( false === $template_root || false === $font_directory ) {
			throw new \RuntimeException( 'The approved PDF template or core-font directory is unavailable.' );
		}
		$options->setPdfBackend( 'CPDF' );
		$options->setTempDir( $workspace->directory() );
		$options->setFontDir( $font_directory );
		$options->setFontCache( $workspace->font_cache() );
		$options->setChroot( array( $template_root ) );
		$options->setAllowedProtocols( array( 'file://' => array( 'rules' => array() ) ) );
		$options->setIsRemoteEnabled( false );
		$options->setIsPhpEnabled( false );
		$options->setIsJavascriptEnabled( false );
		$options->setDefaultFont( 'Helvetica' );
		if ( array( $template_root ) !== $options->getChroot() ||
			$font_directory !== $options->getFontDir() ) {
			throw new \RuntimeException( 'The PDF resource boundary could not be enforced.' );
		}
		return $options;
	}

	private function load_scoped_autoloader(): void {
		if ( ! defined( 'WSG_DIR' ) ) {
			throw new \RuntimeException( 'The plugin directory is unavailable.' );
		}
		$autoload = rtrim( WSG_DIR, '/\\' ) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR .
			'wsg-scoped-dompdf' . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
		if ( ! is_file( $autoload ) || ! is_readable( $autoload ) ) {
			throw new \RuntimeException( 'The scoped PDF dependency is unavailable.' );
		}
		require_once $autoload;
	}

	private function contains_unapproved_resources( string $html ): bool {
		if ( ! defined( 'WSG_DIR' ) ) {
			return true;
		}
		foreach ( array( 'orbit', 'botanical' ) as $theme ) {
			$asset = realpath( rtrim( WSG_DIR, '/\\' ) . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR .
				'Pdf' . DIRECTORY_SEPARATOR . 'Templates' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $theme . '.svg' );
			if ( false === $asset ) {
				continue;
			}
			$tag = '<img class="wsg-theme-art__image" alt="" src="' . htmlspecialchars( 'file://' . $asset, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) . '" width="65" height="45">';
			$html = str_replace( $tag, '', $html );
		}
		return (bool) preg_match( '/<(?:script|iframe|object|embed|img)\b|\b(?:src|href)\s*=|url\s*\(|@import|@font-face/i', $html );
	}
}
