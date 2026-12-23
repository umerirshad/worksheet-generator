<?php
/**
 * Reviewed sample inputs for generation.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Preview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class PreviewFixture {
	public static function for_generator( $generator_id ) {
		$sample = array(
			'title' => __( 'Space explorers', 'worksheet-generator' ),
			'words' => array( 'Planet', 'Rocket', 'Orbit', 'Comet', 'Galaxy', 'Meteor' ),
		);

		if ( 'word-search' === $generator_id ) {
			$sample['theme_id']  = 'orbit';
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
