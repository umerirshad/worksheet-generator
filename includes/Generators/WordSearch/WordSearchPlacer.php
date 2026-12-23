<?php
/** Request-local bounded Word Search placement. @package WorksheetGenerator */

namespace WorksheetGenerator\Generators\WordSearch;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WordSearchPlacer {
	// Positive row delta points down the worksheet.
	const DIRECTIONS = array( array( 0, 1 ), array( 1, 0 ), array( 1, 1 ), array( 1, -1 ) );
	const PROBES = 80000;
	const COMPARISONS = 500000;
	const BACKTRACKS = 256;
	const APPLICATIONS = 512;
	const PLACEMENT_NS = 120000000;
	const SCORING_NS = 145000000;
	const TOTAL_NS = 150000000;

	private $draw;
	private $clock;
	private array $stats = array();
	private int $started;
	private int $attempt;

	public function __construct( ?callable $draw = null, ?callable $clock = null ) {
		$this->draw  = $draw ?? 'random_int';
		$this->clock = $clock ?? static fn() => hrtime( true );
	}

	/** Aggregate counters only; no board or paths survive here. */
	public function statistics(): array {
		return $this->stats;
	}

	private function random( int $max ): int {
		try {
			$value = ( $this->draw )( 0, $max );
		} catch ( \Throwable $failure ) {
			throw new \UnexpectedValueException( 'Word Search random source failed.' );
		}
		if ( ! is_int( $value ) || $value < 0 || $value > $max ) {
			throw new \UnexpectedValueException( 'Invalid Word Search random draw.' );
		}
		return $value;
	}

	/** Keep half the work available for one fresh board. No counters reset on restart. */
	private function available( string $counter, int $limit ): bool {
		return $this->stats[ $counter ] < intdiv( $limit * ( 1 + $this->attempt ), 2 );
	}

	private function elapsed(): int {
		return ( $this->clock )() - $this->started;
	}

	/** Internal entry point for the module's validated canonical tokens. */
	public function place( array $tokens, int $height, int $width, bool $diagonals ): array {
		$this->stats = array_fill_keys( array( 'probes', 'comparisons', 'applications', 'backtracks', 'restarts', 'refills', 'scan_visits', 'incidental', 'contained', 'fixed', 'filler' ), 0 );
		$this->stats['score_complete'] = false;
		$this->started = ( $this->clock )();
		if ( $height < 5 || $height > 20 || $width < 5 || $width > 20 || ! array_is_list( $tokens ) || ! $tokens || count( $tokens ) > 17 ) {
			throw new PlacementFailure( PlacementFailure::INVALID_INPUT );
		}
		foreach ( $tokens as $token ) {
			if ( ! is_string( $token ) || ! preg_match( '/\A[A-Z]{2,20}\z/', $token ) ) {
				throw new PlacementFailure( PlacementFailure::INVALID_INPUT );
			}
			if ( strlen( $token ) > max( $width, $height ) ) {
				throw new PlacementFailure( PlacementFailure::WORD_TOO_LONG );
			}
		}
		$area = $height * $width;
		if ( array_sum( array_map( 'strlen', $tokens ) ) > 2 * $area ) {
			throw new PlacementFailure( PlacementFailure::NO_FIT );
		}
		$directions = $diagonals ? self::DIRECTIONS : array_slice( self::DIRECTIONS, 0, 2 );
		$order = array_keys( $tokens );
		// PHP 8 stable sort preserves source order on equal lengths.
		usort( $order, static fn( $a, $b ) => strlen( $tokens[ $b ] ) <=> strlen( $tokens[ $a ] ) );
		for ( $this->attempt = 0; $this->attempt < 2; ++$this->attempt ) {
			if ( $this->elapsed() >= self::PLACEMENT_NS ) {
				break;
			}
			$this->stats['restarts'] = $this->attempt;
			$result = $this->search( $tokens, $order, $height, $width, $directions, str_repeat( '.', $area ), array_fill( 0, $area, 0 ), array() );
			if ( null !== $result ) {
				list( $board, $owners, $paths ) = $result;
				ksort( $paths );
				$filled = $this->fill( $board, $owners, $tokens, $height, $width, $directions );
				if ( $this->elapsed() >= self::TOTAL_NS ) {
					break;
				}
				return array( str_split( $filled, $width ), $paths );
			}
		}
		throw new PlacementFailure( PlacementFailure::EXHAUSTED );
	}

	/**
	 * Child boards and owner masks are copy-on-write snapshots. Returning from
	 * a failed branch restores the exact parent, including intersecting paths.
	 */
	private function search( array $tokens, array $order, int $height, int $width, array $directions, string $board, array $owners, array $paths ): ?array {
		$depth = count( $paths );
		if ( $depth === count( $order ) ) {
			return array( $board, $owners, $paths );
		}
		if ( $this->elapsed() >= self::PLACEMENT_NS ) {
			return null;
		}
		$id = $order[ $depth ];
		$token = $tokens[ $id ];
		$choices = $this->candidates( $token, $height, $width, $directions, $board, $owners );
		foreach ( $choices as $choice ) {
			// The final shortlist may finish between periodic probe checks.
			if ( $this->elapsed() >= self::PLACEMENT_NS ) {
				return null;
			}
			if ( ! $this->available( 'applications', self::APPLICATIONS ) || ! $this->available( 'backtracks', self::BACKTRACKS ) || ! $this->available( 'probes', self::PROBES ) || ! $this->available( 'comparisons', self::COMPARISONS ) ) {
				break;
			}
			++$this->stats['applications'];
			list( $start, $dr, $dc ) = $choice;
			$next_board = $board;
			$next_owners = $owners;
			$step = $dr * $width + $dc;
			for ( $i = 0, $cell = $start; $i < strlen( $token ); ++$i, $cell += $step ) {
				$next_board[ $cell ] = $token[ $i ];
				$next_owners[ $cell ] |= 1 << $id;
			}
			$paths[ $id ] = array( 'row' => intdiv( $start, $width ), 'column' => $start % $width, 'dr' => $dr, 'dc' => $dc );
			$result = $this->search( $tokens, $order, $height, $width, $directions, $next_board, $next_owners, $paths );
			if ( null !== $result ) {
				return $result;
			}
			if ( ! $this->available( 'backtracks', self::BACKTRACKS ) ) {
				break;
			}
			++$this->stats['backtracks'];
		}
		return null;
	}

	/** Random cyclic traversal of each in-bounds rectangle, interleaved by direction. */
	private function candidates( string $token, int $height, int $width, array $directions, string $board, array $owners ): array {
		$length = strlen( $token );
		$ranges = array();
		foreach ( $directions as list( $dr, $dc ) ) {
			$cols = $width - abs( $dc ) * ( $length - 1 );
			$rows = $height - $dr * ( $length - 1 );
			if ( $cols > 0 && $rows > 0 ) {
				$count = $cols * $rows;
				$ranges[] = array( $dr, $dc, $cols, $count, $this->random( $count - 1 ), $this->random( 1 ) ? 1 : -1 );
			}
		}
		for ( $i = count( $ranges ) - 1; $i > 0; --$i ) {
			$j = $this->random( $i );
			list( $ranges[ $i ], $ranges[ $j ] ) = array( $ranges[ $j ], $ranges[ $i ] );
		}
		$choices = array();
		$rounds = max( array_column( $ranges, 3 ) );
		for ( $n = 0; $n < $rounds; ++$n ) {
			foreach ( $ranges as list( $dr, $dc, $cols, $count, $offset, $stride ) ) {
				if ( $n >= $count ) {
					continue;
				}
				if ( ! $this->available( 'probes', self::PROBES ) || ! $this->available( 'comparisons', self::COMPARISONS ) || ( 0 === $this->stats['probes'] % 64 && $this->elapsed() >= self::PLACEMENT_NS ) ) {
					return array();
				}
				++$this->stats['probes'];
				$index = ( $offset + $n * $stride + $count ) % $count;
				$start = intdiv( $index, $cols ) * $width + $index % $cols + ( $dc < 0 ? $length - 1 : 0 );
				$seen = 0;
				$shared = 0;
				for ( $i = 0, $cell = $start; $i < $length; ++$i, $cell += $dr * $width + $dc ) {
					if ( ! $this->available( 'comparisons', self::COMPARISONS ) ) {
						return array();
					}
					++$this->stats['comparisons'];
					$mask = $owners[ $cell ];
					if ( 0 === $mask ) {
						continue;
					}
					if ( $board[ $cell ] !== $token[ $i ] || ( $mask & ( $mask - 1 ) ) || ( $mask & $seen ) ) {
						break;
					}
					$seen |= $mask;
					++$shared;
				}
				if ( $length === $i && $shared < $length ) {
					$choices[] = array( $start, $dr, $dc, $shared );
					if ( 8 === count( $choices ) ) {
						break 2;
					}
				}
			}
		}
		usort( $choices, static fn( $a, $b ) => $b[3] <=> $a[3] );
		return $choices;
	}

	/** Score forward and reverse spellings in one traversal of each physical ray. */
	private function fill( string $board, array $owners, array $tokens, int $height, int $width, array $directions ): string {
		$prefix = array();
		$targets = array();
		foreach ( $tokens as $id => $token ) {
			foreach ( array_unique( array( $token, strrev( $token ) ) ) as $reading ) {
				$targets[ $reading ][] = $id;
				for ( $n = 1; $n <= strlen( $reading ); ++$n ) {
					$prefix[ substr( $reading, 0, $n ) ] = true;
				}
			}
		}
		$best = '';
		$best_score = PHP_INT_MAX;
		for ( $pass = 0; $pass < 3; ++$pass ) {
			if ( $pass && $this->elapsed() >= self::SCORING_NS ) {
				break;
			}
			$this->stats['refills'] = $pass;
			$filled = $board;
			foreach ( $owners as $cell => $mask ) {
				if ( 0 === $mask ) {
					$filled[ $cell ] = chr( 65 + $this->random( 25 ) );
				}
			}
			$counts = $this->score_fill( $filled, $owners, $height, $width, $directions, $prefix, $targets );
			if ( null === $counts ) {
				return '' === $best ? $filled : $best;
			}
			if ( $counts['filler'] < $best_score ) {
				$best = $filled;
				$best_score = $counts['filler'];
				$this->stats['score_complete'] = true;
				$this->stats = array_merge( $this->stats, $counts );
				$this->stats['incidental'] = array_sum( $counts );
			}
			if ( 0 === $best_score ) {
				break;
			}
		}
		return $best;
	}

	/**
	 * One forward ray per physical direction, with both spellings indexed.
	 * Three fills x 400 starts x four rays x max dimension 20 bounds visits.
	 */
	private function score_fill( string $filled, array $owners, int $height, int $width, array $directions, array $prefix, array $targets ): ?array {
		$counts = array( 'contained' => 0, 'fixed' => 0, 'filler' => 0 );
		foreach ( $owners as $start => $unused ) {
			if ( 0 === $start % 16 && $this->elapsed() >= self::SCORING_NS ) {
				return null;
			}
			foreach ( $directions as list( $dr, $dc ) ) {
				$text = '';
				$common = -1;
				$has_filler = false;
				$r = intdiv( $start, $width );
				$c = $start % $width;
				while ( $r < $height && $c >= 0 && $c < $width ) {
					++$this->stats['scan_visits'];
					$cell = $r * $width + $c;
					$text .= $filled[ $cell ];
					if ( ! isset( $prefix[ $text ] ) ) {
						break;
					}
					$common &= $owners[ $cell ];
					$has_filler = $has_filler || 0 === $owners[ $cell ];
					foreach ( $targets[ $text ] ?? array() as $id ) {
						// A target's own straight path has exactly its token length.
						if ( $common & ( 1 << $id ) ) {
							continue;
						}
						if ( $has_filler ) {
							++$counts['filler'];
						} elseif ( $common ) {
							++$counts['contained'];
						} else {
							++$counts['fixed'];
						}
					}
					$r += $dr;
					$c += $dc;
				}
			}
		}
		return $counts;
	}
}
