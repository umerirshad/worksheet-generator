<?php
/** Isolated generator, transport and performance checks. @package WorksheetGenerator */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

use WorksheetGenerator\Api\GenerationController;
use WorksheetGenerator\Application\GeneratorExecutionService;
use WorksheetGenerator\AuthorizationPolicy;
use WorksheetGenerator\Domain\Generator\GeneratorCapabilities;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Input\WorksheetInputNormalizer;
use WorksheetGenerator\Domain\Layout\LayoutModel;
use WorksheetGenerator\Domain\Result\WorksheetResult;
use WorksheetGenerator\Generators\WordScramble\WordScrambleGenerator;
use WorksheetGenerator\GeneratorRegistry;
use WorksheetGenerator\Preview\PreviewFixture;

require __DIR__ . '/phase3-contract-test.php';

class WP_REST_Response {
	public function __construct( public array $data, public int $status, public array $headers ) {}
}
function _n( $single, $plural, $count, $domain ) {
	return 1 === $count ? $single : $plural;
}

$caps = new GeneratorCapabilities( $registry->get( 'word-scramble' ) );
$calls = 0;
$identity_draw = static function ( $min, $max ) use ( &$calls ) {
	++$calls;
	return $max;
};
$module = new WordScrambleGenerator( $caps, $identity_draw );
$registry->bind_module( $module );
$controller = new GenerationController( $normalizer, $policy, $registry, $service );

function wsg_test_request( array $body ) {
	return new class( $body ) {
		public function __construct( private array $body ) {}
		public function get_body() { return json_encode( $this->body ); }
	};
}

$payload = array( 'generator_id' => 'word-scramble', 'source_lines' => array( 'AB', 'AAB', 'Ice Cream', 'Apple' ) );
$previous = null;
for ( $iteration = 0; $iteration < 32; ++$iteration ) {
	$body = $payload;
	if ( $previous ) {
		$body['previous_student_tokens'] = array_map( 'strtolower', $previous );
	}
	$request = wsg_test_request( $body );
	check( true === $controller->permission_callback( $request ), 'Public generation' );
	$calls = 0;
	$response = $controller->generate( $request );
	check( 200 === $response->status && 'private, no-store' === $response->headers['Cache-Control'], 'Success headers' );
	check( array( 'generator_id', 'schema_version', 'item_count', 'layout', 'message' ) === array_keys( $response->data ), 'Public fields' );
	$rows = $response->data['layout']['rows'];
	check( 4 === count( $rows ) && 'BA' === $rows[0]['scrambled'] && 4 * ( 1 + 2 + 7 + 4 ) === $calls, 'Bounded forced fallback' );
	foreach ( $rows as $i => $row ) {
		$source = strtoupper( str_replace( ' ', '', $payload['source_lines'][ $i ] ) );
		$token = $row['scrambled'];
		check( array( 'number', 'scrambled' ) === array_keys( $row ) && $row['number'] === $i + 1, 'Student row schema' );
		check( $source !== $token && strlen( $source ) === strlen( $token ) && count_chars( $source, 1 ) === count_chars( $token, 1 ), 'Exact token and row correspondence' );
		check( ! $previous || 2 === strlen( $token ) || $token !== $previous[ $i ], 'Avoid previous when possible' );
	}
	$previous = array_column( $rows, 'scrambled' );
}
// Several rows are anagrams. Each row excludes its own source and previous draw.
$edge_words = array( 'AB', 'BA', 'AAB', 'ABA', 'BAA', 'AAAB', 'ABAB', 'AABB', 'BANANA', 'MISSISSIPPI', 'BOOKKEEPER', 'AAAAAAAAAB', str_repeat( 'A', 29 ) . 'B' );
$edge_body = array( 'generator_id' => 'word-scramble', 'source_lines' => $edge_words );
for ( $cycle = 0; $cycle < 3; ++$cycle ) {
	$edge_response = $controller->generate( wsg_test_request( $edge_body ) );
	check( 200 === $edge_response->status && count( $edge_words ) === $edge_response->data['item_count'], 'Anagram rows accepted independently' );
	foreach ( $edge_response->data['layout']['rows'] as $i => $row ) {
		$source = $edge_words[ $i ];
		$token  = $row['scrambled'];
		check( $row['number'] === $i + 1 && $token !== $source && count_chars( $source, 1 ) === count_chars( $token, 1 ), 'Edge corpus row correspondence' );
		check( strlen( $source ) === 2 || $token !== ( $edge_body['previous_student_tokens'][ $i ] ?? null ), 'Forced fallback avoids previous edge token' );
	}
	$edge_body['previous_student_tokens'] = array_column( $edge_response->data['layout']['rows'], 'scrambled' );
}
foreach ( array( null, 1, array(), array( 'BA', 'AAB', 'ICECREAM', 'APPLE' ), array( 'BA', 'ABA', 'XXXXXXXX', 'PAPLE' ), (object) $previous, array( array( 'BA' ), 'ABA', 'CREAMICE', 'PAPLE' ), array( 'B!', 'ABA', 'CREAMICE', 'PAPLE' ), array_slice( $previous, 1 ), array_fill( 0, 21, 'BA' ) ) as $bad ) {
	$failure = $controller->generate( wsg_test_request( $payload + array( 'previous_student_tokens' => $bad ) ) );
	check( 400 === $failure->data['status'] && 'invalid_previous_tokens' === $failure->data['errors'][0]['code'], 'Reject incompatible hints' );
}
foreach ( array( array( 'solution' => array() ), array( 'generator_config' => array( 'private' => true ) ), array( 'source_lines' => array( 'Apple', '', 'Mango', 'APPLE' ) ), array( 'source_lines' => array( 'AAAA' ) ) ) as $invalid ) {
	$failure = $controller->generate( wsg_test_request( array_merge( $payload, $invalid ) ) );
	check( 400 === $failure->data['status'], 'Reuse input validation' );
	if ( 4 === count( $invalid['source_lines'] ?? array() ) ) {
		check( 4 === $failure->data['errors'][0]['line'] && 1 === $failure->data['errors'][0]['duplicate_of'], 'Preserve source references' );
	}
}
foreach ( array( 'word-search', 'other' ) as $slug ) {
	check( null === $registry->module( $slug ) && 403 === $controller->permission_callback( wsg_test_request( array( 'generator_id' => $slug ) ) )->data['status'], 'Non-executable denied' );
}
$GLOBALS['wsg_test_policy_override'] = false;
check( 403 === $controller->permission_callback( wsg_test_request( $payload ) )->data['status'], 'Policy denial' );
unset( $GLOBALS['wsg_test_policy_override'] );

foreach ( array( static fn() => -1, static fn() => throw new RuntimeException( 'secret marker' ) ) as $bad_draw ) {
	$r = new GeneratorRegistry();
	$r->register_defaults();
	$r->bind_module( new WordScrambleGenerator( $caps, $bad_draw ) );
	$c = new GenerationController( new WorksheetInputNormalizer( $r ), new AuthorizationPolicy( $r ), $r, $service );
	$failure = $c->generate( wsg_test_request( $payload ) );
	check( 500 === $failure->data['status'] && ! str_contains( json_encode( $failure ), 'marker' ), 'Random failure safe' );
}
foreach ( array( array( 'number' => 2, 'scrambled' => 'BA' ), array( 'number' => 1, 'scrambled' => 'BA', 'answer' => 'AB' ), array( 'number' => 1, 'scrambled' => array() ) ) as $row ) {
	try {
		new LayoutModel( array( 'type' => 'word-scramble', 'rows' => array( $row ) ) );
		throw new LogicException( 'Bad row accepted' );
	} catch ( InvalidArgumentException $expected ) {}
}
$verified_input = new WorksheetInput( $normalizer->normalize( $payload )->get_data() );
$valid_result = $module->generate( $verified_input );
check( '{}' === json_encode( $valid_result ) && 'Ice Cream' === $valid_result->get_internal_data()['display_answers'][2], 'Request-private phrase spacing' );
$rows = $valid_result->to_public_array()['layout']['rows'];
$double = new class implements \WorksheetGenerator\Domain\Generator\GeneratorInterface {
	public WorksheetResult $result;
	public function get_slug() { return 'word-scramble'; }
	public function get_capabilities() { return array(); }
	public function validate( WorksheetInput $input ) {}
	public function generate( WorksheetInput $input ) { return $this->result; }
};
foreach ( array( 'identity', 'version', 'count', 'letters', 'unchanged' ) as $fault ) {
	$metadata = array( 'generator_id' => 'identity' === $fault ? 'other' : 'word-scramble', 'schema_version' => 'version' === $fault ? 2 : 1 );
	$bad_rows = $rows;
	if ( 'count' === $fault ) { array_pop( $bad_rows ); }
	if ( 'letters' === $fault ) { $bad_rows[0]['scrambled'] = 'XX'; }
	if ( 'unchanged' === $fault ) { $bad_rows[0]['scrambled'] = 'AB'; }
	$double->result = new WorksheetResult( $metadata, new LayoutModel( array( 'type' => 'word-scramble', 'rows' => $bad_rows ) ) );
	try {
		$service->execute( $double, $verified_input );
		throw new LogicException( 'Invalid module result accepted' );
	} catch ( UnexpectedValueException $expected ) {}
}
$sample = PreviewFixture::for_generator( 'word-scramble' )['words'];
$ordinary = array( 'Maple', 'River', 'Stone', 'Tulip', 'Cloud', 'Morning', 'Sky', 'Pear', 'Daisy', 'Garden', 'Forest', 'Mountain', 'Dawn', 'Glow', 'Lime', 'Gold', 'Leaf', 'Mint', 'Ocean', 'Rain' );
$long = array_map( static fn( $i ) => str_repeat( 'A', 29 ) . chr( 66 + $i ), range( 0, 19 ) );
$production = new WordScrambleGenerator( $caps );
foreach ( array( 'two' => array( 'AB' ), 'sample' => $sample, 'ten' => array_slice( $ordinary, 0, 10 ), 'twenty' => $ordinary, 'max' => $long, 'repeats' => array( 'AAAAB', 'ABBBB', 'APPLE' ), 'fallback' => $long ) as $label => $words ) {
	$normalized = $normalizer->normalize( array_merge( $payload, array( 'source_lines' => $words ) ) );
	check( $normalized->is_valid(), 'Benchmark inputs valid' );
	$input = new WorksheetInput( $normalized->get_data() );
	$elapsed = array();
	for ( $i = 0; $i < 200; ++$i ) {
		$start = hrtime( true );
		$generated = $service->execute( 'fallback' === $label ? $module : $production, $input );
		$elapsed[] = ( hrtime( true ) - $start ) / 1e6;
		$public = $generated->to_public_array();
		foreach ( $public['layout']['rows'] as $j => $row ) {
			$token = strtoupper( str_replace( ' ', '', $words[ $j ] ) );
			check( $token !== $row['scrambled'] && count_chars( $token, 1 ) === count_chars( $row['scrambled'], 1 ), 'Property check' );
		}
	}
	printf( "%s n=200 mean=%.4f ms max=%.4f ms peak=%d bytes\n", $label, array_sum( $elapsed ) / 200, max( $elapsed ), memory_get_peak_usage( true ) );
}
echo "Phase 4 generation checks passed.\n";
