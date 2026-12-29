<?php
/** Dependency-free export boundary tests. @package WorksheetGenerator */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

use WorksheetGenerator\Domain\Export\Paper;
use WorksheetGenerator\Domain\Export\PdfFilename;
use WorksheetGenerator\Domain\Export\Presentation;
use WorksheetGenerator\Domain\Export\Puzzle;
use WorksheetGenerator\Domain\Generator\GeneratorCapabilities;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Layout\LayoutModel;
use WorksheetGenerator\Domain\Result\WorksheetResult;
use WorksheetGenerator\Generators\WordScramble\WordScrambleGenerator;
use WorksheetGenerator\Generators\WordSearch\WordSearchGenerator;
use WorksheetGenerator\Generators\WordSearch\WordSearchPlacer;

require __DIR__ . '/phase3-contract-test.php';

function wsg_export_reject( callable $attempt ) {
	try {
		$attempt();
	} catch ( InvalidArgumentException | UnexpectedValueException $error ) {
		return;
	}
	throw new RuntimeException( 'Invalid export accepted.' );
}

function wsg_check_pdf_names( Puzzle $puzzle, string $generator ): void {
	$cases = array(
		'Space explorers'     => 'space-explorers',
		" -'\".,:;!?&()/#+"   => 'untitled',
		''                    => 'untitled',
		'0'                   => '0',
		'../ABC // "D" & #5-' => 'abc-d-5',
		str_repeat( 'W', 48 ) => str_repeat( 'w', 48 ),
	);
	foreach ( $cases as $title => $slug ) {
		$view = new Presentation( $puzzle, array( 'title' => (string) $title ) );
		foreach ( array( 'worksheet', 'answer-key' ) as $type ) {
			$file = PdfFilename::build( $puzzle, $view, 'answer-key' === $type );
			check( "$slug-$generator-$type.pdf" === $file, 'Only normalized title and allowed suffixes' );
			check( strlen( $file ) <= 77 && preg_match( '/\A[a-z0-9]+(?:-[a-z0-9]+)*\.pdf\z/', $file ), 'Bounded ASCII PDF filename' );
		}
	}
}

$seed  = 42;
$draws = 0;
$draw  = static function ( $min, $max ) use ( &$seed, &$draws ) {
	++$draws;
	$seed = ( 48271 * $seed ) % 2147483647;
	return $min + $seed % ( $max - $min + 1 );
};

$words = array( 'Sea   Lion', '', 'Listen', 'Silent', 'Letter', 'AB', 'abcdefghijklmno', 'abcdefghijklmnop' );
$data  = $normalizer->normalize( array( 'generator_id' => 'word-scramble', 'source_lines' => $words ) )->get_data();
$input = new WorksheetInput( $data );
$game  = new WordScrambleGenerator( new GeneratorCapabilities( $registry->get( 'word-scramble' ) ), $draw );
$first = $service->execute( $game, $input );
$data['previous_student_tokens'] = array_column( $first->to_public_array()['layout']['rows'], 'scrambled' );
$input  = new WorksheetInput( $data );
$result = $service->execute( $game, $input );
$before = $draws;
$public = $result->to_public_array();
$answers = $result->get_internal_data();
$answer  = 'Sea Lion';
$answers['display_answers'][0] = &$answer;
$copy    = new WorksheetResult( $public, new LayoutModel( $public['layout'] ), $answers );
$puzzle  = new Puzzle( $input, $copy );
$answer  = 'Wrong';
wsg_check_pdf_names( $puzzle, 'word-scramble' );
$student = $puzzle->student();
$teacher = $puzzle->teacher();
foreach ( $student['rows'] as $i => $row ) {
	check( array_keys( $row ) === array( 'number', 'scrambled', 'guides' ), 'No answer keys' );
	check( $public['layout']['rows'][ $i ]['scrambled'] === $row['scrambled'] && $teacher['rows'][ $i ]['scrambled'] === $row['scrambled'], 'Current shuffle' );
	check( $teacher['rows'][ $i ]['answer'] === $data['entries'][ $i ]['display'] && $teacher['rows'][ $i ]['line'] === $data['entries'][ $i ]['line'], 'Original association' );
	check( ( 6 === $i ? 2 : 1 ) === $row['guides'], '15/16 guide boundary' );
}
check( 'Sea Lion' === $teacher['rows'][0]['answer'] && ! str_contains( json_encode( $student ), 'Sea Lion' ), 'Phrase isolation' );
wsg_export_reject( fn() => new Puzzle( $input, $copy ) );
$bad = $public['layout'];
$bad['rows'][0]['scrambled'] = 'AA';
wsg_export_reject( fn() => new Puzzle( $input, new WorksheetResult( $public, new LayoutModel( $bad ), $result->get_internal_data() ) ) );
$mutated = $data;
$mutated['entries'][0]['token'] = 'DOG';
wsg_export_reject( fn() => new Puzzle( new WorksheetInput( $mutated ), $result ) );
check( $before === $draws, 'No Scramble draws on export' );

$words = array( 'LEVEL', 'CAT', 'TAC', 'CATS', 'AAA', 'Sea Lion', 'RAT', 'TRAIN', 'STARS', 'RAIN' );
$data  = $normalizer->normalize( array(
	'generator_id'     => 'word-search',
	'source_lines'     => $words,
	'generator_config' => array( 'rows' => 10, 'columns' => 10, 'diagonals' => true ),
) )->get_data();
$input  = new WorksheetInput( $data );
$game   = new WordSearchGenerator( new GeneratorCapabilities( $registry->get( 'word-search' ) ), new WordSearchPlacer( $draw ) );
$result = $service->execute( $game, $input );
$before = $draws;
$public = $result->to_public_array();
$paths  = $result->get_internal_data()['placements'];
$col    = $paths[0]['column'];
$paths[0]['column'] = &$col;
$copy   = new WorksheetResult( $public, new LayoutModel( $public['layout'] ), array( 'placements' => $paths ) );
$puzzle = new Puzzle( $input, $copy );
$col    = -1;
$student = $puzzle->student();
$teacher = $puzzle->teacher();
check( $student === $public['layout'] + array( 'diagonals' => true ) && $teacher['grid'] === $student['grid'], 'Exact student layout without paths' );
check( $words === $student['word_bank'] && ! str_contains( json_encode( $puzzle ), 'placements' ), 'Ordered bank and private paths' );
$cells = array();
$dirs  = array();
foreach ( $teacher['placements'] as $i => $path ) {
	$token = $data['entries'][ $i ]['token'];
	check( $path['length'] === strlen( $token ), 'Path extent' );
	foreach ( array( 'line', 'row', 'column', 'dr', 'dc' ) as $key ) {
		check( $result->get_internal_data()['placements'][ $i ][ $key ] === $path[ $key ], 'Exact official placement' );
	}
	$dirs[ $path['dr'] . ',' . $path['dc'] ] = true;
	foreach ( str_split( $token ) as $j => $letter ) {
		$r = $path['row'] + $j * $path['dr'];
		$c = $path['column'] + $j * $path['dc'];
		check( $letter === $student['grid'][ $r ][ $c ], 'Official spelling' );
		$cells[] = "$r,$c";
	}
}
check( count( array_unique( $cells ) ) < count( $cells ) && count( $dirs ) >= 3, 'Shared cells and diagonals' );
wsg_export_reject( fn() => new Puzzle( $input, $copy ) );
wsg_export_reject( fn() => new Puzzle( $input, $first ) );
$teacher['placements'][0]['row'] = -1;
check( $puzzle->teacher()['placements'][0]['row'] >= 0 && $before === $draws, 'No aliasing or redraw' );

$mutated = $data;
$mutated['generator_config']['diagonals'] = false;
wsg_export_reject( fn() => new Puzzle( new WorksheetInput( $mutated ), $result ) );
wsg_check_pdf_names( $puzzle, 'word-search' );
$default = new Presentation( $puzzle );
check( 'orbit' === $default->theme_id && 'upper' === $default->case_mode && Paper::LETTER === $default->paper && 'Worksheet Studio' === $default->branding['text'], 'Defaults' );
check( 215.9 === Paper::LETTER->width_mm() && 279.4 === Paper::LETTER->height_mm() && 210.0 === Paper::A4->width_mm() && 297.0 === Paper::A4->height_mm(), 'Portrait dimensions' );
check( abs( Paper::points( 25.4 ) - 72 ) < 0.0001 && abs( Paper::points( 215.9 ) - 612 ) < 0.0001 && abs( Paper::points( 297 ) - 841.88976 ) < 0.0001, 'PDF units' );
foreach ( array( 'orbit', 'plain', 'botanical' ) as $theme ) {
	$wsg_test_branding = static fn() => array( 'text' => str_repeat( 'é', 32 ), 'color' => 'forest' );
	check( ( new Presentation( $puzzle ) )->branding === array( 'text' => 'Worksheet Studio', 'color' => 'forest' ), 'Unicode brand fallback' );
	$label = str_repeat( 'W', 32 );
	$wsg_test_branding = static fn() => array( 'text' => $label, 'color' => 'forest' );
	$title = '  My   title ';
	$view = new Presentation( $puzzle, array( 'title' => &$title, 'theme_id' => $theme, 'case_mode' => 'lower', 'paper' => 'a4' ) );
	$title = 'changed';
	check( $theme === $view->theme_id && 'My title' === $view->title && 'lower' === $view->case_mode && Paper::A4 === $view->paper, 'Presentation isolation' );
	check( $view->branding === array( 'text' => $label, 'color' => 'forest' ) && $student === $puzzle->student(), 'Brand does not mutate identity' );
}
unset( $wsg_test_branding );
foreach ( array( '', '   ', '  Alpha   Beta ', str_repeat( 'W', 48 ), "-'\".,:;!?&()/#+" ) as $title ) {
	check( ( new Presentation( $puzzle, compact( 'title' ) ) )->title === trim( preg_replace( '/ +/', ' ', $title ) ), 'Export title' );
}
foreach ( range( 0, 127 ) as $byte ) {
	$title   = 'A' . chr( $byte ) . 'B';
	$allowed = (bool) preg_match( "~^[A-Za-z0-9 '\\\".,:;!?&()/#+-]+$~D", $title );
	if ( $allowed ) {
		check( ( new Presentation( $puzzle, compact( 'title' ) ) )->title === $title, 'Allowed byte' );
	} else {
		wsg_export_reject( fn() => new Presentation( $puzzle, array( 'title' => $title ) ) );
	}
}
$invalid_settings = array(
	array( 'title' => 'تعلیمی ادارہ' ),
	array( 'title' => "a\tb" ),
	array( 'title' => null ),
	array( 'title' => str_repeat( 'a', 49 ) ),
	array( 'title' => '<svg>' ),
	array( 'title' => "\xff" ),
	array( 'paper' => 'legal' ),
	array( 'paper' => array() ),
	array( 'theme_id' => 'other' ),
	array( 'branding' => 'override' ),
	array( 'case_mode' => null ),
	array( 'css' => 'bad' ),
);
foreach ( $invalid_settings as $bad ) {
	wsg_export_reject( fn() => new Presentation( $puzzle, $bad ) );
}
echo "Phase 7A export contracts passed.\n";
