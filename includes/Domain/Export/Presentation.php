<?php
/** Export settings for an already authorized built-in worksheet. @package WorksheetGenerator */

namespace WorksheetGenerator\Domain\Export;

use WorksheetGenerator\Domain\Input\WorksheetInputNormalizer;
use WorksheetGenerator\Domain\Theme\ThemeCatalog;
use WorksheetGenerator\Domain\Validation\ValidationResult;
use WorksheetGenerator\WorksheetBranding;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Presentation {
	public readonly string $title;
	public readonly string $theme_id;
	public readonly string $case_mode;
	public readonly Paper $paper;
	public readonly array $branding;

	/** Accept only presentation fields. The template must escape the plain title. */
	public function __construct( Puzzle $puzzle, array $settings = array() ) {
		$defaults = array(
			'title'     => '',
			'theme_id'  => ThemeCatalog::DEFAULT_ID,
			'case_mode' => 'upper',
			'paper'     => Paper::LETTER->value,
		);
		$settings += $defaults;
		$paper     = is_string( $settings['paper'] ) ? Paper::tryFrom( $settings['paper'] ) : null;
		if ( array_diff_key( $settings, $defaults ) || ! $paper || ! ThemeCatalog::supports( $settings['theme_id'] ) ||
			! is_string( $settings['title'] ) ) {
			throw new \InvalidArgumentException( 'Invalid export settings.' );
		}

		$validation = new ValidationResult();
		$title      = WorksheetInputNormalizer::normalize_title( $settings['title'], $validation );
		WorksheetInputNormalizer::validate_case( $settings['case_mode'], $validation );
		if ( ! $validation->is_valid() ) {
			throw new \InvalidArgumentException( 'Invalid export title or case.' );
		}

		$this->title     = $title;
		$this->theme_id  = $settings['theme_id'];
		$this->case_mode = $settings['case_mode'];
		$this->paper     = $paper;
		$this->branding  = WorksheetBranding::resolve( $puzzle->generator_id );
	}
}
