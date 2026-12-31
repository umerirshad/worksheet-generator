<?php
/**
 * Reviewed sample inputs for generation.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Preview;

use WorksheetGenerator\Domain\Input\EnglishText;
use WorksheetGenerator\Domain\Theme\ThemeCatalog;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PreviewFixture {
	public static function for_generator( $generator_id ) {
		$title  = EnglishText::normalize( __( 'Space explorers', 'worksheet-generator' ) );
		$sample = array(
			'title' => null !== $title && '' !== $title && strlen( $title ) <= 48 ? $title : 'Space explorers',
			'words' => array( 'Planet', 'Rocket', 'Orbit', 'Comet', 'Galaxy', 'Meteor' ),
		);

		if ( 'word-search' === $generator_id ) {
			$sample['theme_id']  = ThemeCatalog::DEFAULT_ID;
			$sample['case_mode'] = 'upper';
			$sample['config']    = array(
				'rows'      => 12,
				'columns'   => 12,
				'diagonals' => false,
			);
		}

		return $sample;
	}
}
