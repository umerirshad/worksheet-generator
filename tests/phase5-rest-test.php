<?php
/** Phase 5B isolated production wiring, REST contracts and stage timings. @package WorksheetGenerator */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

use WorksheetGenerator\Api\GenerationController;
use WorksheetGenerator\Api\WorksheetRequest;
use WorksheetGenerator\Application\GeneratorExecutionService;
use WorksheetGenerator\AuthorizationPolicy;
use WorksheetGenerator\Domain\Generator\GeneratorCapabilities;
use WorksheetGenerator\Domain\Generator\GeneratorInterface;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Input\WorksheetInputNormalizer;
use WorksheetGenerator\GeneratorRegistry;
use WorksheetGenerator\Generators\WordSearch\WordSearchGenerator;
use WorksheetGenerator\Generators\WordSearch\WordSearchPlacer;
use WorksheetGenerator\Plugin;
use WorksheetGenerator\Preview\PreviewFixture;

require __DIR__ . '/phase3-contract-test.php';

class WP_REST_Response {
	public function __construct( public array $data, public int $status, public array $headers ) {}
}
function _n( $one, $many, $count, $domain ) {
	check( 'worksheet-generator' === $domain, 'Translation domain' );
	return 1 === $count ? $one : $many;
}
function add_action( $name, $callback ) { $GLOBALS['wsg_test_hooks'][ $name ][] = $callback; }
function add_filter( $name, $callback, $priority, $args ) {}
function wp_next_scheduled( $hook ) { return false; }
function wp_schedule_event( $timestamp, $recurrence, $hook ) { return true; }
function add_shortcode( $name, $callback ) {}
function register_rest_route( $namespace, $route, $args ) {
	$established_v1 = 'worksheet-generator/v1' === $namespace && 'POST' === $args['methods'];
	$owner_context_v2 = 'worksheet-generator/v2' === $namespace && '/owner-context' === $route && 'POST' === $args['methods'];
	$snapshot_create_v2 = 'worksheet-generator/v2' === $namespace && '/snapshots' === $route && 'POST' === $args['methods'];
	$worksheet_pdf_v2 = 'worksheet-generator/v2' === $namespace && '/exports/worksheet' === $route && 'POST' === $args['methods'];
	$answer_key_pdf_v2 = 'worksheet-generator/v2' === $namespace && '/exports/answer-key' === $route && 'POST' === $args['methods'];
	check( $established_v1 || $owner_context_v2 || $snapshot_create_v2 || $worksheet_pdf_v2 || $answer_key_pdf_v2,
		'Established POST routes and the v2 owner-context, snapshot, and PDF routes' );
	check( ! isset( $GLOBALS['wsg_test_routes'][ $route ] ), 'No duplicate route registration' );
	$GLOBALS['wsg_test_routes'][ $route ] = $args;
}
function get_current_user_id() { return $GLOBALS['wsg_test_user'] ?? 0; }
function is_user_logged_in() { return get_current_user_id() > 0; }

function wsg_rest_request( array $payload ) {
	return new class( json_encode( (object) $payload ) ) {
		public function __construct( private string $json ) {}
		public function get_body() { return $this->json; }
		public function get_json_params() { return json_decode( $this->json, true ); }
	};
}

function wsg_rest_dispatch( $route, $payload ) {
	$request = wsg_rest_request( $payload );
	$permission = $route['permission_callback']( $request );
	return true === $permission ? $route['callback']( $request ) : $permission;
}

function wsg_rest_error( $response, $status, $code, $detail = null ) {
	check( $response instanceof WP_Error && $code === $response->code && $status === $response->data['status'], 'Error contract ' . $code );
	check( is_string( $response->message ) && '' !== $response->message, 'Public error message' );
	check( array_keys( $response->data ) === ( 400 === $status ? array( 'status', 'errors' ) : array( 'status' ) ), 'No failure layout or diagnostics' );
	if ( null !== $detail ) {
		$errors = $response->data['errors'];
		check( count( $errors ) <= 25 && in_array( $detail, array_column( $errors, 'code' ), true ), 'Field validation ' . $detail );
		foreach ( $errors as $error ) {
			check( ! array_diff( array_keys( $error ), array( 'code', 'field', 'message', 'line', 'duplicate_of', 'minimum', 'maximum', 'actual' ) ), 'Field error allowlist' );
		}
	}
}

function wsg_rest_success( $response, $bank, $height, $width ) {
	check( $response instanceof WP_REST_Response && 200 === $response->status && 'private, no-store' === $response->headers['Cache-Control'], 'Success status and cache policy' );
	$data = json_decode( json_encode( $response->data ), true );
	check( array_keys( $data ) === array( 'generator_id', 'schema_version', 'item_count', 'layout', 'message' ), 'Student envelope' );
	check( 'word-search' === $data['generator_id'] && 1 === $data['schema_version'] && count( $bank ) === $data['item_count'], 'Student metadata' );
	check( sprintf( 1 === count( $bank ) ? 'Word Search created with %d word.' : 'Word Search created with %d words.', count( $bank ) ) === $data['message'], 'Localized count message' );
	$layout = $data['layout'];
	check( array_keys( $layout ) === array( 'type', 'height', 'width', 'grid', 'word_bank' ) && 'word-search' === $layout['type'], 'No private fields' );
	check( $height === $layout['height'] && $width === $layout['width'] && $bank === $layout['word_bank'], 'Dimensions and ordered display bank' );
	check( array_is_list( $layout['grid'] ) && $height === count( $layout['grid'] ), 'Row count' );
	foreach ( $layout['grid'] as $row ) {
		check( is_string( $row ) && strlen( $row ) === $width && preg_match( '/\A[A-Z]+\z/', $row ), 'Normalized grid letters' );
	}
}

define( 'WSG_MINIMUM_WP', '6.5' );
$wp_version = '6.5';
Plugin::instance()->init();
Plugin::instance()->init();
foreach ( $GLOBALS['wsg_test_hooks']['rest_api_init'] as $register ) {
	$register();
}
$generate = $GLOBALS['wsg_test_routes']['/generate'];
$validate = $GLOBALS['wsg_test_routes']['/validate'];
check( isset( $GLOBALS['wsg_test_routes']['/owner-context'] ), 'Plugin registers the v2 owner-context route without replacing v1 routes' );
check( isset( $GLOBALS['wsg_test_routes']['/exports/worksheet'], $GLOBALS['wsg_test_routes']['/exports/answer-key'] ),
	'Plugin registers separate worksheet and answer-key PDF routes' );
$sample = PreviewFixture::for_generator( 'word-search' )['words'];
$ordinary = explode( ' ', 'Maple River Stone Tulip Cloud Morning Sky Pear Daisy Garden Forest Mountain Dawn Glow Lime Gold Leaf' );
$base_payload = array( 'generator_id' => 'word-search', 'source_lines' => $sample );
foreach ( array( 0, 123 ) as $user ) {
	$GLOBALS['wsg_test_user'] = $user;
	wsg_rest_success( wsg_rest_dispatch( $generate, $base_payload ), $sample, 12, 12 );
	$scramble = wsg_rest_dispatch( $generate, array( 'generator_id' => 'word-scramble', 'source_lines' => array( 'Pear' ) ) );
	check( 200 === $scramble->status && 'word-scramble' === $scramble->data['layout']['type'], 'Production Scramble binding' );
}
check( wsg_rest_dispatch( $validate, $base_payload )['valid'], 'Validation route remains available' );
$GLOBALS['wsg_test_branding'] = static function () {
	throw new RuntimeException( 'REST must not resolve shortcode branding.' );
};
foreach ( array( 'word-search', 'word-scramble' ) as $slug ) {
	$payload = array( 'generator_id' => $slug, 'source_lines' => array( 'Pear' ) );
	foreach ( array( $validate, $generate ) as $endpoint ) {
		foreach ( array( 'English Vocabulary Practice', 'Grade 5 - English Vocabulary', "John's English Worksheet", 'Science & Technology', 'English Practice (Level 2)', 'Chapter 3: Animals', 'Unit 1 / Week 2', 'Reading, Writing & Grammar', 'Find the Words!', "What's Missing?", 'Lesson #10', 'English + Science', 'The "Space" Worksheet', "-'\".,:;!?&()/#+", '', '   ', str_repeat( 'A', 48 ) ) as $title ) {
			$response = wsg_rest_dispatch( $endpoint, $payload + compact( 'title' ) );
			check( $endpoint === $validate ? $response['valid'] : 200 === $response->status, 'English title' );
		}
		foreach ( array( 'تعلیمی ادارہ', 'ABC اردو', 'عربي', 'café', '🌙', '“words”', "a\u{00a0}b", "\u{2003}", '<', '>', '<svg>', "\u{202e}", "\u{200b}", "\t", "a\nb", "\0", "\x01", chr( 96 ), '@', '_' ) as $title ) {
			$response = wsg_rest_dispatch( $endpoint, $payload + compact( 'title' ) );
			wsg_rest_error( $response, 400, 'wsg_invalid_input', 'title_unsupported_characters' );
			check( 'title' === $response->data['errors'][0]['field'], 'Title field' );
		}
		wsg_rest_error( wsg_rest_dispatch( $endpoint, $payload + array( 'title' => str_repeat( 'A', 49 ) ) ), 400, 'wsg_invalid_input', 'title_too_long' );
		$mixed = wsg_rest_dispatch( $endpoint, array( 'generator_id' => $slug, 'title' => 'é', 'source_lines' => array( 'A2' ) ) );
		wsg_rest_error( $mixed, 400, 'wsg_invalid_input', 'title_unsupported_characters' );
		wsg_rest_error( $mixed, 400, 'wsg_invalid_input', 'unsupported_characters' );
		foreach ( array( null, array(), 'Orbit', 'space', '../plain' ) as $bad_theme ) {
			wsg_rest_error( wsg_rest_dispatch( $endpoint, $payload + array( 'theme_id' => $bad_theme ) ), 400, 'wsg_invalid_input', 'invalid_theme' );
		}
		wsg_rest_error( wsg_rest_dispatch( $endpoint, $payload + array( 'branding' => 'Other' ) ), 400, 'wsg_invalid_input', 'invalid_payload' );
	}
	foreach ( array( 'orbit', 'botanical', 'plain' ) as $theme ) {
		$request = $payload + array( 'theme_id' => $theme );
		$validation = wsg_rest_dispatch( $validate, $request );
		check( $validation['valid'] && ! array_key_exists( 'branding', $validation ), 'Theme validation without branding' );
		$response = wsg_rest_dispatch( $generate, $request );
		check( 200 === $response->status && ! array_key_exists( 'branding', $response->data ) &&
			! array_key_exists( 'branding', $response->data['layout'] ), 'Theme generation without branding' );
	}
}
unset( $GLOBALS['wsg_test_branding'] );
foreach ( array(
	array( array( 'AA' ), 5, 5, false ),
	array( array_slice( $ordinary, 0, 10 ), 12, 12, true ),
	array( $ordinary, 20, 20, false ),
	array( array( 'Ice   Cream', 'STEAM', 'MEATS', 'AAB' ), 5, 20, true ),
	array( array( 'Ice   Cream', 'STEAM', 'MEATS', 'AAB' ), 20, 5, false ),
) as list( $words, $rows, $columns, $diagonals ) ) {
	foreach ( array( 'orbit', 'plain', 'botanical' ) as $theme ) {
		foreach ( array( 'upper', 'lower' ) as $case ) {
			$p = array( 'generator_id' => 'word-search', 'source_lines' => $words, 'generator_config' => compact( 'rows', 'columns', 'diagonals' ), 'case_mode' => $case, 'theme_id' => $theme );
			wsg_rest_success( wsg_rest_dispatch( $generate, $p ), preg_replace( '/ +/', ' ', $words ), $rows, $columns );
		}
	}
}

// Count actual module calls across authorization, normalization, Shuffle and failures.
$placer = new WordSearchPlacer( static function ( $min, $max ) {
	static $seed = 10;
	$seed = ( $seed * 48271 ) % 2147483647;
	return $min + $seed % ( $max - $min + 1 );
}, static fn() => 0 );
$caps = new GeneratorCapabilities( $registry->get( 'word-search' ) );
$search = new class( new WordSearchGenerator( $caps, $placer ) ) implements GeneratorInterface {
	public int $calls = 0;
	public $override_result;
	public function __construct( public WordSearchGenerator $module ) {}
	public function get_slug() { return 'word-search'; }
	public function get_capabilities() { return $this->module->get_capabilities(); }
	public function validate( WorksheetInput $input ) { $this->module->validate( $input ); }
	public function generate( WorksheetInput $input ) {
		++$this->calls;
		return $this->override_result ?? $this->module->generate( $input );
	}
};
$registry->bind_module( $search );
$controller = new GenerationController( $normalizer, $policy, $registry, $service );
$route = array( 'permission_callback' => array( $controller, 'permission_callback' ), 'callback' => array( $controller, 'generate' ) );
foreach ( array(
	array( array(), 'entry_count' ), array( array( '   ' ), 'entry_count' ), array( array( 'A' ), 'entry_too_short' ),
	array( array( 'A-B' ), 'unsupported_characters' ), array( array( '21' ), 'unsupported_characters' ),
	array( array( 'AB2' ), 'unsupported_characters' ), array( array( 'école' ), 'unsupported_characters' ),
	array( array( 'AB', 'ab' ), 'duplicate_entry' ), array( array_merge( $ordinary, array( 'Extra' ) ), 'entry_count' ),
	array( array( str_repeat( 'A', 21 ) ), 'entry_too_long' ),
	array( array( str_repeat( 'A', 13 ) ), 'word_exceeds_grid' ),
) as list( $lines, $detail ) ) {
	wsg_rest_error( wsg_rest_dispatch( $route, array_merge( $base_payload, array( 'source_lines' => $lines ) ) ), 400, 'wsg_invalid_input', $detail );
}
$duplicate = wsg_rest_dispatch( $route, array_merge( $base_payload, array( 'source_lines' => array( '', 'Ice Cream', '', 'ICECREAM' ) ) ) );
wsg_rest_error( $duplicate, 400, 'wsg_invalid_input', 'duplicate_entry' );
check( 4 === $duplicate->data['errors'][0]['line'] && 2 === $duplicate->data['errors'][0]['duplicate_of'], 'Original duplicate line references' );
foreach ( array(
	array( array( 'rows' => 4 ), 'invalid_rows' ), array( array( 'columns' => 21 ), 'invalid_columns' ),
	array( array( 'diagonals' => 'true' ), 'invalid_diagonals' ), array( array( 'extra' => true ), 'unknown_configuration' ),
	array( array(), 'invalid_configuration' ),
) as list( $config, $detail ) ) {
	wsg_rest_error( wsg_rest_dispatch( $route, $base_payload + array( 'generator_config' => $config ) ), 400, 'wsg_invalid_input', $detail );
}
foreach ( array( null, array() ) as $hint ) {
	wsg_rest_error( wsg_rest_dispatch( $route, $base_payload + array( 'previous_student_tokens' => $hint ) ), 400, 'wsg_invalid_input', 'unsupported_previous_tokens' );
}
$GLOBALS['wsg_test_policy_override'] = false;
wsg_rest_error( wsg_rest_dispatch( $route, $base_payload ), 403, 'wsg_generation_unavailable' );
wsg_rest_error( $controller->generate( wsg_rest_request( $base_payload ) ), 403, 'wsg_generation_unavailable' );
unset( $GLOBALS['wsg_test_policy_override'] );
foreach ( array( 'contract-example', 'unknown' ) as $slug ) {
	wsg_rest_error( wsg_rest_dispatch( $route, array( 'generator_id' => $slug ) ), 403, 'wsg_generation_unavailable' );
}
$mutable = new class( $base_payload ) {
	public function __construct( public array $payload ) {}
	public function get_body() { return json_encode( $this->payload ); }
};
check( true === $controller->permission_callback( $mutable ), 'Initial identity allowed' );
$mutable->payload['generator_id'] = 'contract-example';
wsg_rest_error( $controller->generate( $mutable ), 403, 'wsg_generation_unavailable' );
check( ! $policy->allows( 'download', 'word-search' ) && 0 === $search->calls, 'Denied and invalid requests never generate' );

$dense = array( 'generator_id' => 'word-search', 'source_lines' => explode( ' ', 'APPLE PEARS MANGO PLUM LIME FIG' ), 'generator_config' => array( 'rows' => 5, 'columns' => 5, 'diagonals' => true ) );
wsg_rest_success( wsg_rest_dispatch( $route, $dense ), $dense['source_lines'], 5, 5 );
check( $placer->statistics()['backtracks'] > 0 && 1 === $placer->statistics()['restarts'], 'Successful deterministic rollback and restart' );
for ( $i = 0; $i < 2; ++$i ) {
	wsg_rest_success( wsg_rest_dispatch( $route, $base_payload ), $sample, 12, 12 );
}
check( 3 === $search->calls, 'One fresh execution per accepted request' );
$disjoint = array_map( static fn( $letter ) => str_repeat( $letter, 5 ), range( 'A', 'K' ) );
wsg_rest_error( wsg_rest_dispatch( $route, array_merge( $dense, array( 'source_lines' => $disjoint ) ) ), 422, 'wsg_search_no_fit' );
wsg_rest_error( wsg_rest_dispatch( $route, array_merge( $dense, array( 'source_lines' => array_slice( $disjoint, 0, 6 ) ) ) ), 422, 'wsg_search_budget_exhausted' );
$search->module = new WordSearchGenerator( $caps, new WordSearchPlacer( static fn() => throw new RuntimeException( 'private-sentinel' ) ) );
$failure = wsg_rest_dispatch( $route, $base_payload );
wsg_rest_error( $failure, 500, 'wsg_generation_failed' );
check( ! str_contains( json_encode( $failure ), 'sentinel' ), 'Generic internal failure' );

// A Search identity cannot substitute a legacy layout, even from a module double.
$search->override_result = new \WorksheetGenerator\Domain\Result\WorksheetResult(
	array( 'generator_id' => 'word-search' ),
	new \WorksheetGenerator\Domain\Layout\LayoutModel(),
	array( 'private' => 'private-sentinel' )
);
wsg_rest_error( wsg_rest_dispatch( $route, $base_payload ), 500, 'wsg_generation_failed' );

echo "Phase 5B production wiring and isolated REST contracts passed.\n";

if ( in_array( '--benchmark', $argv, true ) ) {
	$module = new WordSearchGenerator( $caps );
	$request = wsg_rest_request( $base_payload );
	$times = array();
	for ( $i = 0; $i <= 100; ++$i ) {
		$marks = array( hrtime( true ) );
		$decoded = WorksheetRequest::decode( $request );
		$marks[] = hrtime( true );
		$input = new WorksheetInput( $normalizer->normalize( $decoded )->get_data() );
		$marks[] = hrtime( true );
		$module->validate( $input );
		$result = $module->generate( $input );
		$marks[] = hrtime( true );
		WordSearchGenerator::verify( $result, $input );
		$marks[] = hrtime( true );
		json_encode( $result->to_public_array() );
		$marks[] = hrtime( true );
		$response = wsg_rest_dispatch( $generate, $base_payload );
		$marks[] = hrtime( true );
		check( 200 === $response->status, 'Benchmark dispatch' );
		if ( $i ) {
			foreach ( array( 'decode', 'normalize', 'generate', 'verify', 'project_json', 'separate_dispatch' ) as $index => $label ) {
				$times[ $label ][] = ( $marks[ $index + 1 ] - $marks[ $index ] ) / 1e6;
			}
		}
	}
	foreach ( $times as $label => $ms ) {
		sort( $ms );
		printf( "%s mean %.4f p95 %.4f ms\n", $label, array_sum( $ms ) / count( $ms ), $ms[94] );
	}
}
