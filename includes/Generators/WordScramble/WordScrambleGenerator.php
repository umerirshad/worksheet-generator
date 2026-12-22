<?php
/** Server-side Word Scramble module. @package WorksheetGenerator */

namespace WorksheetGenerator\Generators\WordScramble;

use WorksheetGenerator\Domain\Generator\GeneratorCapabilities;
use WorksheetGenerator\Domain\Generator\GeneratorInterface;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Layout\LayoutModel;
use WorksheetGenerator\Domain\Result\WorksheetResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WordScrambleGenerator implements GeneratorInterface {
	private $draw;
	private $capabilities;

	public function __construct( GeneratorCapabilities $capabilities, ?callable $draw = null ) {
		$this->capabilities = $capabilities;
		$this->draw         = $draw ?? 'random_int';
	}

	public function get_slug() {
		return 'word-scramble';
	}

	public function get_capabilities() {
		return $this->capabilities;
	}

	public function validate( WorksheetInput $input ) {
		$data = $input->to_array();
		if ( $this->get_slug() !== $data['generator_id'] || empty( $data['entries'] ) ) {
			throw new \LogicException( 'Expected normalized scramble input.' );
		}
	}

	public function generate( WorksheetInput $input ) {
		$data = $input->to_array();
		$rows = array();
		foreach ( $data['entries'] as $i => $entry ) {
			$rows[] = array(
				'number'    => $i + 1,
				'scrambled' => $this->scramble( $entry['token'], $data['previous_student_tokens'][ $i ] ?? null ),
			);
		}

		return new WorksheetResult(
			array( 'generator_id' => $this->get_slug(), 'schema_version' => 1 ),
			new LayoutModel( array( 'type' => $this->get_slug(), 'rows' => $rows ) ),
			array( 'display_answers' => array_column( $data['entries'], 'display' ) )
		);
	}

	/** Each swap preserves the multiset. Different unequal index pairs yield distinct alternatives. */
	private function scramble( string $token, ?string $previous ): string {
		$length = strlen( $token );
		for ( $attempt = 0; $attempt < 4; ++$attempt ) {
			$candidate = $token;
			for ( $i = $length - 1; $i > 0; --$i ) {
				$j = ( $this->draw )( 0, $i );
				if ( ! is_int( $j ) || $j < 0 || $j > $i ) {
					throw new \UnexpectedValueException( 'Invalid random draw.' );
				}
				$tmp             = $candidate[ $i ];
				$candidate[ $i ] = $candidate[ $j ];
				$candidate[ $j ] = $tmp;
			}
			if ( $candidate !== $token && $candidate !== $previous ) {
				return $candidate;
			}
		}
		for ( $i = 0; $i < $length - 1; ++$i ) {
			for ( $j = $i + 1; $j < $length; ++$j ) {
				if ( $token[ $i ] === $token[ $j ] ) {
					continue;
				}
				$candidate       = $token;
				$candidate[ $i ] = $token[ $j ];
				$candidate[ $j ] = $token[ $i ];
				if ( 2 === $length || $candidate !== $previous ) {
					return $candidate;
				}
			}
		}
		throw new \LogicException( 'Expected two distinct letters.' );
	}
}
