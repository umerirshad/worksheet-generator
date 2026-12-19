<?php
/**
 * Reviewed student samples. Grid rows and scrambled tokens are fixed data.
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
			$sample['grid'] = array(
				'QPLANETUXYKL', 'KSZVJBCHFDWO', 'DAXQROCKETJV',
				'XJVOFHKWBQZA', 'BZORBITXQJKA', 'CYKWJXFVQLHB',
				'QWDXCOMETJXZ', 'LXAVCQZKJYFH', 'BGALAXYHQXJK',
				'QVXJLKHWYBZC', 'JXWZQMETEORL', 'ZVYQWJXKBLHF',
			);
			$sample['config'] = array(
				'rows'      => count( $sample['grid'] ),
				'columns'   => strlen( $sample['grid'][0] ),
				'diagonals' => false,
			);
		} else {
			$sample['scrambled'] = array( 'TNALPE', 'KETROC', 'TIBOR', 'TEMOC', 'XAGYAL', 'TORMEE' );
		}

		return $sample;
	}
}
