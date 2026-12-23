<?php
/** Isolated Word Search contracts, properties and benchmarks. @package WorksheetGenerator */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

use WorksheetGenerator\Application\GeneratorExecutionService;
use WorksheetGenerator\Domain\Generator\GeneratorCapabilities;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Layout\LayoutModel;
use WorksheetGenerator\Domain\Result\WorksheetResult;
use WorksheetGenerator\Generators\WordSearch\PlacementFailure;
use WorksheetGenerator\Generators\WordSearch\WordSearchGenerator;
use WorksheetGenerator\Generators\WordSearch\WordSearchPlacer;
use WorksheetGenerator\Preview\PreviewFixture;

require __DIR__ . '/phase3-contract-test.php';

function wsg_search_draw( int $seed ): callable {
	return static function ( $low, $high ) use ( &$seed ) {
		$seed = ( $seed * 48271 ) % 2147483647;
		return $low + $seed % ( $high - $low + 1 );
	};
}

function wsg_search_input( $words, $rows, $cols, $diagonals ): WorksheetInput {
	global $normalizer;
	$result = $normalizer->normalize( array(
		'generator_id' => 'word-search', 'source_lines' => $words,
		'generator_config' => array( 'rows' => $rows, 'columns' => $cols, 'diagonals' => $diagonals ),
	) );
	check( $result->is_valid(), 'Valid test input' );
	return new WorksheetInput( $result->get_data() );
}

/** Independently reconstruct, intersect and spell paths without production mask or step logic. */
function wsg_search_oracle( $input, $result ): array {
	$data = $input->to_array();
	$config = $data['generator_config'];
	$public = $result->to_public_array();
	$layout = $public['layout'];
	$paths = $result->get_internal_data()['placements'];
	$bank = array_column( $data['entries'], 'display' );
	check( array_keys( $public ) === array( 'generator_id', 'schema_version', 'item_count', 'layout' ) &&
		'word-search' === $public['generator_id'] && 1 === $public['schema_version'] && count( $bank ) === $public['item_count'], 'Public metadata' );
	check( array_keys( $layout ) === array( 'type', 'height', 'width', 'grid', 'word_bank' ) && 'word-search' === $layout['type'] &&
		$layout['word_bank'] === $bank && $config['rows'] === $layout['height'] && $config['columns'] === $layout['width'], 'Exact public layout' );
	check( count( $layout['grid'] ) === $config['rows'] && array_keys( $paths ) === array_keys( $bank ), 'No omitted entries' );
	foreach ( $layout['grid'] as $row ) {
		check( strlen( $row ) === $config['columns'] && 1 === preg_match( '/\A[A-Z]+\z/', $row ), 'Complete rectangular grid' );
	}
	$owners = array();
	$all_cells = array();
	$dirs = array();
	foreach ( $paths as $id => $path ) {
		$token = strtoupper( str_replace( ' ', '', $bank[ $id ] ) );
		$direction = $path['dr'] . ',' . $path['dc'];
		$dirs[ $direction ] = true;
		check( in_array( $direction, $config['diagonals'] ? array( '0,1', '1,0', '1,1', '1,-1' ) : array( '0,1', '1,0' ), true ), 'Permitted direction' );
		check( $data['entries'][ $id ]['line'] === $path['line'], 'Original line' );
		$cells = array();
		foreach ( str_split( $token ) as $offset => $letter ) {
			$r = $path['row'] + $offset * $path['dr'];
			$c = $path['column'] + $offset * $path['dc'];
			check( $r >= 0 && $r < $config['rows'] && $c >= 0 && $c < $config['columns'] && $layout['grid'][ $r ][ $c ] === $letter, 'Official spelling and bounds' );
			$key = "$r,$c";
			$cells[] = $key;
			$owners[ $key ][] = $id;
			check( count( $owners[ $key ] ) <= 2, 'Cell ownership' );
		}
		foreach ( $all_cells as $other ) {
			check( count( array_intersect( $cells, $other ) ) <= 1, 'Pairwise overlap' );
		}
		$all_cells[] = $cells;
	}
	// Check each word introduced a new cell in actual longest-first, stable order.
	$order = array_keys( $bank );
	usort( $order, static fn( $a, $b ) => count( $all_cells[ $b ] ) <=> count( $all_cells[ $a ] ) );
	$used = array();
	foreach ( $order as $id ) {
		check( array_diff( $all_cells[ $id ], $used ), 'No completely covered new path' );
		$used = array_merge( $used, $all_cells[ $id ] );
	}
	return $dirs;
}

function wsg_search_limits( $s ) {
	foreach ( array( 'probes' => 80000, 'comparisons' => 500000, 'applications' => 512, 'backtracks' => 256, 'restarts' => 1, 'refills' => 2, 'scan_visits' => 96000 ) as $key => $limit ) {
		check( $s[ $key ] <= $limit, 'Global limit ' . $key );
	}
}

function wsg_search_fixtures(): array {
	$sample = PreviewFixture::for_generator( 'word-search' )['words'];
	$ordinary = explode( ' ', 'Maple River Stone Tulip Cloud Morning Sky Pear Daisy Garden Forest Mountain Dawn Glow Lime Gold Leaf' );
	$long = array_map( static fn( $c ) => str_repeat( chr( $c ), 20 ), range( 65, 81 ) );
	$dense = explode( ' ', 'APPLE PEARS MANGO PLUM LIME FIG' );
	return array(
		'short' => array( array( 'AB' ), 5, 5, false, 200 ),
		'sample' => array( $sample, 12, 12, false, 200 ),
		'ten' => array( array_slice( $ordinary, 0, 10 ), 12, 12, true, 200 ),
		'seventeen' => array( $ordinary, 20, 20, true, 200 ),
		'long' => array( array_slice( $long, 0, 4 ), 20, 20, true, 200 ),
		'dense' => array( $dense, 5, 5, true, 200 ),
		'repeats' => array( array( 'AA', 'AAA', 'AAAA', 'ABBA', 'ABA', 'BAAB' ), 8, 8, true, 200 ),
		'wide' => array( array( $long[0], 'Ice Cream', 'River', 'Rock' ), 5, 20, true, 200 ),
		'tall' => array( array( $long[0], 'Ice Cream', 'River', 'Rock' ), 20, 5, false, 200 ),
		'diagonal' => array( $ordinary, 12, 12, true, 200 ),
		'impossible' => array( array_map( static fn( $c ) => str_repeat( chr( $c ), 5 ), range( 65, 75 ) ), 5, 5, true, 200 ),
		'backtrack' => array( $dense, 5, 5, true, 200 ),
		'exhausted' => array( array( 'AAAAA', 'BBBBB', 'CCCCC', 'DDDDD', 'EEEEE', 'FFFFF' ), 5, 5, true, 200 ),
		'incidental' => array( array( 'AA', 'AAA' ), 5, 5, false, 200 ),
		'maximum' => array( $long, 20, 20, true, 200 ),
	);
}

function wsg_search_benchmarks( $caps, $service ) {
	$fixtures = wsg_search_fixtures();
	$fixtures['production-sample'] = $fixtures['sample'];
	$fixtures['production-seventeen'] = $fixtures['seventeen'];
	echo "fixture,n,grid,outcome,count,mean_ms,median_ms,p95_ms,max_ms,peak_KiB,max_probes,max_comparisons,max_backtracks,max_restarts,max_refills\n";
	foreach ( $fixtures as $name => list( $words, $rows, $cols, $diag, $runs ) ) {
		$input = wsg_search_input( $words, $rows, $cols, $diag );
		$groups = array();
		// Warm the fixture once before the measured seeds.
		for ( $i = 0; $i <= $runs; ++$i ) {
			$draw = wsg_search_draw( 'backtrack' === $name ? 10 : max( 1, $i ) );
			if ( str_starts_with( $name, 'production-' ) ) {
				$draw = null;
			} elseif ( 'incidental' === $name ) {
				$draw = static fn( $lo, $hi ) => 25 === $hi ? 0 : $hi;
			}
			$placer = new WordSearchPlacer( $draw );
			$module = new WordSearchGenerator( $caps, $placer );
			if ( function_exists( 'memory_reset_peak_usage' ) ) {
				memory_reset_peak_usage();
			}
			$base = memory_get_usage();
			$start = hrtime( true );
			$outcome = 'ok';
			try {
				$result = $service->execute( $module, $input );
			} catch ( PlacementFailure $failure ) {
				$outcome = $failure->getMessage();
			}
			$elapsed = ( hrtime( true ) - $start ) / 1e6;
			$peak = ( memory_get_peak_usage() - $base ) / 1024;
			if ( 'ok' === $outcome ) {
				wsg_search_oracle( $input, $result );
				unset( $result );
			}
			$s = $placer->statistics();
			wsg_search_limits( $s );
			if ( 0 === $i ) {
				continue;
			}
			$groups[ $outcome ]['times'][] = $elapsed;
			$groups[ $outcome ]['peaks'][] = $peak;
			$groups[ $outcome ]['work'][] = $s;
		}
		foreach ( $groups as $outcome => $group ) {
			$t = $group['times'];
			sort( $t );
			$n = count( $t );
			$median = ( $t[ intdiv( $n - 1, 2 ) ] + $t[ intdiv( $n, 2 ) ] ) / 2;
			printf( "%s,%d,%dx%d,%s,%d,%.3f,%.3f,%.3f,%.3f,%.1f", $name, count( $words ), $rows, $cols, $outcome, $n, array_sum( $t ) / $n, $median, $t[ (int) ceil( 0.95 * $n ) - 1 ], max( $t ), max( $group['peaks'] ) );
			foreach ( array( 'probes', 'comparisons', 'backtracks', 'restarts', 'refills' ) as $key ) {
				echo ',', max( array_column( $group['work'], $key ) );
			}
			echo "\n";
		}
	}
}

$caps = new GeneratorCapabilities( $registry->get( 'word-search' ) );
$service = new GeneratorExecutionService();
check( null === $registry->module( 'word-search' ) && ! $policy->allows( 'generate_worksheet', 'word-search' ), 'Unbound Search fixture denies generation' );
if ( in_array( '--benchmark', $argv, true ) ) {
	wsg_search_benchmarks( $caps, $service );
	exit;
}

function wsg_search_raises( callable $run, string $class, ?string $reason = null ) {
	try {
		$run();
	} catch ( Throwable $error ) {
		check( $error instanceof $class && ( null === $reason || $reason === $error->getMessage() ), 'Expected classified failure' );
		return;
	}
	throw new RuntimeException( 'Missing expected failure.' );
}

$input = wsg_search_input( array( '', ' Ice   Cream ', 'Stream', 'STEAM', 'MEATS', 'TEAM', 'AA', 'LEVEL' ), 8, 12, true );
$placer = new WordSearchPlacer( wsg_search_draw( 9 ), static fn() => 0 );
$module = new WordSearchGenerator( $caps, $placer );
$result = $service->execute( $module, $input );
wsg_search_oracle( $input, $result );
check( '{}' === json_encode( $result ) && str_starts_with( json_encode( array( $result ) ), '[{}]' ), 'Nested object privacy' );
$meta = array( 'generator_id' => 'word-search', 'schema_version' => 1 );
$layout = $result->to_public_array()['layout'];
$private = $result->get_internal_data();
$poison = new WorksheetResult( $meta + array( 'secret' => $private ), new LayoutModel( $layout ), array( 'secret' => array( $result, $private ) ) );
check( $result->to_public_array() === $poison->to_public_array(), 'Private data cannot reach student projection' );
// Mutating a caller-held reference after validation cannot introduce a private object.
$referenced = $layout;
$first_row = $layout['grid'][0];
$first_word = $layout['word_bank'][0];
$referenced['grid'][0] =& $first_row;
$referenced['word_bank'][0] =& $first_word;
$isolated = new LayoutModel( $referenced );
$first_row = $result;
$first_word = $private;
check( $isolated->to_array() === $layout, 'Nested layout values are isolated from caller references' );
foreach ( array( $layout + array( 'placements' => $private ), array_merge( $layout, array( 'word_bank' => array( $private ) ) ), array_merge( $layout, array( 'grid' => array( $private ) ) ) ) as $invalid ) {
	wsg_search_raises( static fn() => new LayoutModel( $invalid ), InvalidArgumentException::class );
}
foreach ( array( 'row' => -1, 'column' => 99, 'dr' => -1, 'line' => 99 ) as $field => $bad ) {
	$wrong = $private;
	$wrong['placements'][0][ $field ] = $bad;
	wsg_search_raises( static fn() => WordSearchGenerator::verify( new WorksheetResult( $meta, new LayoutModel( $layout ), $wrong ), $input ), UnexpectedValueException::class );
}
$data = $input->to_array();
foreach ( array( array( 'entries' => array() ), array( 'generator_config' => array( 'rows' => 0 ) ), array( 'entries' => array( array( 'display' => 'A', 'token' => 'A', 'line' => 1 ) ) ) ) as $bad ) {
	wsg_search_raises( static fn() => $service->execute( $module, new WorksheetInput( array_merge( $data, $bad ) ) ), PlacementFailure::class, PlacementFailure::INVALID_INPUT );
}
$data['generator_config']['rows'] = 5;
$data['generator_config']['columns'] = 5;
wsg_search_raises( static fn() => $service->execute( $module, new WorksheetInput( $data ) ), PlacementFailure::class, PlacementFailure::WORD_TOO_LONG );
foreach ( array( static fn() => -1, static fn() => '0', static fn() => throw new RuntimeException( 'secret' ) ) as $bad_draw ) {
	wsg_search_raises( static fn() => $service->execute( new WordSearchGenerator( $caps, new WordSearchPlacer( $bad_draw ) ), $input ), UnexpectedValueException::class );
}
$ticks = 0;
$clock = static function () use ( &$ticks ) { return 150000000 * $ticks++; };
wsg_search_raises( static fn() => $service->execute( new WordSearchGenerator( $caps, new WordSearchPlacer( null, $clock ) ), $input ), PlacementFailure::class, PlacementFailure::EXHAUSTED );

// The first probe is in time but the last shortlist expires before application.
$ticks = 0;
$clock = static function () use ( &$ticks ) { return ++$ticks >= 5 ? WordSearchPlacer::PLACEMENT_NS : 0; };
$late = new WordSearchPlacer( wsg_search_draw( 7 ), $clock );
wsg_search_raises( static fn() => $late->place( array( 'AB' ), 5, 5, false ), PlacementFailure::class, PlacementFailure::EXHAUSTED );
check( 0 === $late->statistics()['applications'] && 8 === $late->statistics()['probes'], 'Expired shortlist cannot be applied' );

// Explicit boundary-to-boundary paths, including southwest from the top right.
$input = wsg_search_input( array( 'ABCDE' ), 5, 5, true );
foreach ( array( array( 4, 0, 0, 1 ), array( 0, 4, 1, 0 ), array( 0, 0, 1, 1 ), array( 0, 4, 1, -1 ) ) as list( $r, $c, $dr, $dc ) ) {
	$grid = array_fill( 0, 5, 'XXXXX' );
	foreach ( str_split( 'ABCDE' ) as $i => $ch ) {
		$grid[ $r + $dr * $i ][ $c + $dc * $i ] = $ch;
	}
	$layout = array( 'type' => 'word-search', 'height' => 5, 'width' => 5, 'grid' => $grid, 'word_bank' => array( 'ABCDE' ) );
	$path = array( 'row' => $r, 'column' => $c, 'dr' => $dr, 'dc' => $dc, 'line' => 1 );
	$result = new WorksheetResult( $meta, new LayoutModel( $layout ), array( 'placements' => array( $path ) ) );
	WordSearchGenerator::verify( $result, $input );
	wsg_search_oracle( $input, $result );
	if ( $dr && $dc ) {
		$off = wsg_search_input( array( 'ABCDE' ), 5, 5, false );
		wsg_search_raises( static fn() => WordSearchGenerator::verify( $result, $off ), UnexpectedValueException::class );
	}
}

// Fabricated paths exercise invalid pair overlap and triple ownership with matching letters.
foreach ( array(
	array( array( 'AAA', 'AA' ), array( array( 0, 0, 0, 1 ), array( 0, 1, 0, 1 ) ) ),
	array( array( 'AAAA', 'AAA', 'AA' ), array( array( 1, 0, 0, 1 ), array( 0, 1, 1, 0 ), array( 0, 0, 1, 1 ) ) ),
) as list( $words, $vectors ) ) {
	$input = wsg_search_input( $words, 5, 5, true );
	$paths = array();
	foreach ( $vectors as $id => list( $r, $c, $dr, $dc ) ) {
		$paths[] = array( 'row' => $r, 'column' => $c, 'dr' => $dr, 'dc' => $dc, 'line' => $id + 1 );
	}
	$layout = array( 'type' => 'word-search', 'height' => 5, 'width' => 5, 'grid' => array_fill( 0, 5, 'AAAAA' ), 'word_bank' => $words );
	$result = new WorksheetResult( $meta, new LayoutModel( $layout ), array( 'placements' => $paths ) );
	wsg_search_raises( static fn() => WordSearchGenerator::verify( $result, $input ), UnexpectedValueException::class );
}

// All-A 5x5 has 40 distinct AA segments and 30 AAA segments (east and south).
// Each has one official path. Counting reverse rays again would double the score.
$input = wsg_search_input( array( 'AA', 'AAA' ), 5, 5, false );
$placer = new WordSearchPlacer( static fn( $lo, $hi ) => 25 === $hi ? 0 : $hi, static fn() => 0 );
$result = $service->execute( new WordSearchGenerator( $caps, $placer ), $input );
check( 68 === $placer->statistics()['incidental'] && 2 === $placer->statistics()['contained'], 'Exact palindrome and substring score' );
$input = wsg_search_input( array( 'AA' ), 5, 5, false );
$filler_draws = 0;
$draw = static function ( $lo, $hi ) use ( &$filler_draws ) {
	if ( 25 === $hi ) {
		return ++$filler_draws <= 23 ? 0 : 25;
	}
	return $lo;
};
$placer = new WordSearchPlacer( $draw, static fn() => 0 );
$result = $service->execute( new WordSearchGenerator( $caps, $placer ), $input );
check( 1 === $placer->statistics()['refills'] && 0 === $placer->statistics()['incidental'] &&
	23 === substr_count( implode( '', $result->to_public_array()['layout']['grid'] ), 'Z' ), 'Better fill replaces first and preserves both official letters' );
// Expire optional scoring on the first or second fill, before the hard deadline.
foreach ( array( 23, 46 ) as $cutoff ) {
	$filler_draws = 0;
	$draw = static function ( $lo, $hi ) use ( &$filler_draws ) {
		if ( 25 === $hi ) {
			++$filler_draws;
			return $filler_draws <= 23 ? 0 : 25;
		}
		return $lo;
	};
	$clock = static function () use ( &$filler_draws, $cutoff ) {
		return $filler_draws >= $cutoff ? WordSearchPlacer::SCORING_NS : 0;
	};
	$placer = new WordSearchPlacer( $draw, $clock );
	$result = $service->execute( new WordSearchGenerator( $caps, $placer ), $input );
	wsg_search_oracle( $input, $result );
	check( ( 46 === $cutoff ) === $placer->statistics()['score_complete'], 'Score completion reflects retained fill' );
	check( array_fill( 0, 5, 'AAAAA' ) === $result->to_public_array()['layout']['grid'], 'Incomplete score keeps valid baseline' );
}
// The initial score completed but no time remains to start another fill.
$checks = 0;
$filler_draws = 0;
$clock = static function () use ( &$checks, &$filler_draws ) {
	return 23 === $filler_draws && ++$checks >= 3 ? WordSearchPlacer::SCORING_NS : 0;
};
$placer = new WordSearchPlacer( $draw, $clock );
wsg_search_oracle( $input, $service->execute( new WordSearchGenerator( $caps, $placer ), $input ) );
check( 23 === $filler_draws && 0 === $placer->statistics()['refills'], 'Skip optional refill when scoring time is exhausted' );

$input = wsg_search_input( array( 'AB', 'BA' ), 5, 5, false );
$placer = new WordSearchPlacer( static fn( $lo, $hi ) => 25 === $hi ? 25 : 0, static fn() => 0 );
$result = $service->execute( new WordSearchGenerator( $caps, $placer ), $input );
check( $placer->statistics()['contained'] >= 2, 'Reverse targets each see the other official segment' );
wsg_search_oracle( $input, $result );

$directions = array();
foreach ( wsg_search_fixtures() as $name => list( $words, $rows, $cols, $diag ) ) {
	$input = wsg_search_input( $words, $rows, $cols, $diag );
	for ( $i = 1; $i <= 20; ++$i ) {
		$draw = wsg_search_draw( 'backtrack' === $name ? 10 : $i );
		if ( 'incidental' === $name ) {
			$draw = static fn( $lo, $hi ) => 25 === $hi ? 0 : $hi;
		}
		$placer = new WordSearchPlacer( $draw, static fn() => 0 );
		$module = new WordSearchGenerator( $caps, $placer );
		try {
			$result = $service->execute( $module, $input );
			$directions += wsg_search_oracle( $input, $result );
			check( ! in_array( $name, array( 'impossible', 'exhausted' ), true ), 'Known unsatisfiable fixture' );
			$s = $placer->statistics();
			if ( 'backtrack' === $name ) {
				check( $s['backtracks'] > 0 && 1 === $s['restarts'], 'Successful restart after rollback' );
			}
			if ( 'incidental' === $name ) {
				check( 2 === $s['refills'] && $s['contained'] > 0 && $s['filler'] > 0, 'Fixed substring and unavoidable repeated draw' );
			}
		} catch ( PlacementFailure $failure ) {
			check( ( 'impossible' === $name && PlacementFailure::NO_FIT === $failure->getMessage() ) ||
				( in_array( $name, array( 'exhausted', 'dense', 'maximum' ), true ) && PlacementFailure::EXHAUSTED === $failure->getMessage() ), 'Ordinary fixtures must succeed: ' . $name );
		}
		wsg_search_limits( $placer->statistics() );
	}
}
check( 4 === count( $directions ), 'All four directions independently observed' );

// Cover every permitted rectangle independently of the randomized property distribution.
for ( $height = 5; $height <= 20; ++$height ) {
	for ( $width = 5; $width <= 20; ++$width ) {
		$input = wsg_search_input( array( 'Moon', 'Star' ), $height, $width, true );
		$placer = new WordSearchPlacer( wsg_search_draw( $height * 100 + $width ), static fn() => 0 );
		wsg_search_oracle( $input, $service->execute( new WordSearchGenerator( $caps, $placer ), $input ) );
		wsg_search_limits( $placer->statistics() );
	}
}

$totals = array( 'ok' => 0, PlacementFailure::NO_FIT => 0, PlacementFailure::EXHAUSTED => 0 );
for ( $seed = 1; $seed <= 1000; ++$seed ) {
	$draw = wsg_search_draw( $seed );
	$rows = $draw( 5, 20 );
	$cols = $draw( 5, 20 );
	$count = $draw( 1, 17 );
	$words = array();
	for ( $i = 0; $i < $count; ++$i ) {
		$length = $draw( 2, max( $rows, $cols ) );
		$word = chr( 65 + $i );
		for ( $j = 1; $j < $length; ++$j ) {
			$word .= chr( 65 + $draw( 0, $seed % 3 ? 25 : 2 ) );
		}
		$words[] = $word;
	}
	$input = wsg_search_input( $words, $rows, $cols, (bool) ( $seed % 2 ) );
	$placer = new WordSearchPlacer( $draw, static fn() => 0 );
	try {
		$result = $service->execute( new WordSearchGenerator( $caps, $placer ), $input );
		wsg_search_oracle( $input, $result );
		++$totals['ok'];
	} catch ( PlacementFailure $failure ) {
		check( isset( $totals[ $failure->getMessage() ] ), 'Property failure category' );
		++$totals[ $failure->getMessage() ];
	}
	wsg_search_limits( $placer->statistics() );
}
check( $totals['ok'] > 0, 'Successful property coverage' );
echo 'Phase 5A deterministic contracts passed. Property outcomes: ', json_encode( $totals ), "\n";
