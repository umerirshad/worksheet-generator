<?php
/**
 * Isolated CLI contracts. --browser-fixture emits a self-testing HTML document.
 *
 * @package WorksheetGenerator
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

use WorksheetGenerator\Api\ValidationController;
use WorksheetGenerator\Application\GeneratorExecutionService;
use WorksheetGenerator\AuthorizationPolicy;
use WorksheetGenerator\Domain\Generator\GeneratorInterface;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Input\WorksheetInputNormalizer;
use WorksheetGenerator\Domain\Layout\LayoutModel;
use WorksheetGenerator\Domain\Result\WorksheetResult;
use WorksheetGenerator\GeneratorRegistry;
use WorksheetGenerator\Preview\PreviewFixture;
use WorksheetGenerator\Domain\Generator\GeneratorCapabilities;
use WorksheetGenerator\Generators\WordSearch\WordSearchGenerator;
use WorksheetGenerator\Generators\WordSearch\WordSearchPlacer;

define( 'ABSPATH', __DIR__ );
function __( $text, $domain = null ) { return $text; }
function sanitize_key( $key ) { return strtolower( preg_replace( '/[^a-z0-9_-]/', '', (string) $key ) ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function trailingslashit( $value ) { return rtrim( $value, '/\\' ) . '/'; }
function apply_filters( $name, $allowed, $generator_id = null ) {
	if ( 'wsg_worksheet_branding' === $name && isset( $GLOBALS['wsg_test_branding'] ) ) {
		return $GLOBALS['wsg_test_branding']( $allowed, $generator_id );
	}
	return 'wsg_generator_access_policy' === $name && isset( $GLOBALS['wsg_test_policy_override'] ) ? $GLOBALS['wsg_test_policy_override'] : $allowed;
}
function wp_get_environment_type() { return 'production'; }
function rest_ensure_response( $value ) { return $value; }

$base = dirname( __DIR__ );
require_once $base . '/includes/Autoloader.php';
\WorksheetGenerator\Autoloader::register( $base . '/includes' );

$registry = new GeneratorRegistry();
$registry->register_defaults();
$policy     = new AuthorizationPolicy( $registry );
$normalizer = new WorksheetInputNormalizer( $registry );

/** Generate only the verified public projection, with repeatable draws for DOM tests. */
function wsg_browser_search( $registry, $normalizer, $words, $config, $seed = 42 ) {
	$draw = static function ( $min, $max ) use ( &$seed ) {
		$seed = ( 1664525 * $seed + 1013904223 ) & 0xffffffff;
		return $min + ( ( $seed >> 8 ) % ( $max - $min + 1 ) );
	};
	$generator = new WordSearchGenerator( new GeneratorCapabilities( $registry->get( 'word-search' ) ), new WordSearchPlacer( $draw ) );
	$input = $normalizer->normalize( array(
		'generator_id'     => 'word-search',
		'source_lines'     => $words,
		'generator_config' => $config,
	) );
	check( $input->is_valid(), 'Valid Search fixture input' );
	$result = ( new GeneratorExecutionService() )->execute( $generator, new WorksheetInput( $input->get_data() ) )->to_public_array();
	$result['message'] = sprintf( 1 === count( $words ) ? 'Word Search created with %d word.' : 'Word Search created with %d words.', count( $words ) );
	check( array_keys( $result ) === array( 'generator_id', 'schema_version', 'item_count', 'layout', 'message' ) &&
		array_keys( $result['layout'] ) === array( 'type', 'height', 'width', 'grid', 'word_bank' ) &&
		$result['layout']['word_bank'] === $words, 'Only public Search fixture fields' );
	return $result;
}

if ( in_array( '--browser-fixture', $argv, true ) || defined( 'WSG_TEST_BRANDING' ) ) {
	define( 'WSG_URL', '/' );
	define( 'WSG_VERSION', 'test' );
	function wp_style_is() { return true; }
	function wp_script_is() { return true; }
	$wsg_enqueued = array();
	function wp_enqueue_style( $handle ) { $GLOBALS['wsg_enqueued']['style'][] = $handle; }
	function wp_enqueue_script( $handle ) { $GLOBALS['wsg_enqueued']['script'][] = $handle; }
	function shortcode_atts( $defaults, $args ) { return array_merge( $defaults, $args ); }
	function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
	function rest_url( $route ) { return '/' . $route; }
	function is_ssl() { return true; }
	function esc_html( $value ) { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }
	function esc_attr( $value ) { return esc_html( $value ); }
	function esc_url( $value ) { return esc_attr( $value ); }
	function esc_html__( $value, $domain ) { return esc_html( $value ); }
	function esc_attr_e( $value, $domain ) { echo esc_attr( $value ); }
	function esc_html_e( $value, $domain ) { echo esc_html( $value ); }

	$shortcode = new \WorksheetGenerator\ShortcodeController( $registry, $policy, new \WorksheetGenerator\Assets() );
	if ( defined( 'WSG_TEST_BRANDING' ) ) {
		return;
	}
	$registry->register( 'extension-test', array( 'label' => 'Example & extension', 'message' => static fn() => '<b>Plain text</b>' ) );
	$placeholder = $shortcode->render( array( 'type' => 'extension-test' ) );
	check( str_contains( $placeholder, 'Example &amp; extension' ) && str_contains( $placeholder, '&lt;b&gt;Plain text&lt;/b&gt;' ) && ! str_contains( $placeholder, '<form' ), 'Extension placeholder compatibility' );
	echo '<!doctype html><html><head><meta charset="utf-8"><style>', file_get_contents( $base . '/assets/css/frontend.css' ), '</style></head><body>';
	foreach ( array( 'word-scramble', 'word-search' ) as $id ) {
		$html = $shortcode->render( array( 'type' => $id ) );
		check( str_contains( $html, '<form method="post"' ) && preg_match( '/<button type="submit"[^>]* disabled>/', $html ), 'Safe pre-init form' );
		echo $html;
	}
	$expected_handles = array_fill( 0, 3, 'wsg-frontend' );
	check( array( 'style' => $expected_handles, 'script' => $expected_handles ) === $wsg_enqueued, 'Extension and both shortcodes request the shared assets' );
	echo '<template id="late-widget">', $shortcode->render( array( 'type' => 'word-scramble' ) ), '</template>';
	foreach ( array( 'short' => 'Lab', 'medium' => str_repeat( 'M', 20 ), 'maximum' => str_repeat( 'W', 32 ), 'unicode' => str_repeat( 'É', 32 ) ) as $key => $text ) {
		$color = array( 'short' => 'navy', 'medium' => 'ink', 'maximum' => 'forest', 'unicode' => 'default' )[ $key ];
		$GLOBALS['wsg_test_branding'] = static fn() => array( 'text' => $text, 'color' => $color );
		foreach ( array( 'word-scramble', 'word-search' ) as $slug ) {
			echo '<template id="brand-', $key, '-', $slug, '">', $shortcode->render( array( 'type' => $slug ) ), '</template>';
		}
	}
	unset( $GLOBALS['wsg_test_branding'] );
	$generator = new \WorksheetGenerator\Generators\WordScramble\WordScrambleGenerator( new \WorksheetGenerator\Domain\Generator\GeneratorCapabilities( $registry->get( 'word-scramble' ) ) );
	$service = new GeneratorExecutionService();
	$cases = array();
	foreach ( array(
		'sample' => PreviewFixture::for_generator( 'word-scramble' )['words'],
		'custom' => array( 'Ice Cream', 'AAB', 'AB' ),
		'ordinary' => explode( ' ', 'Maple River Stone Tulip Cloud Morning Sky Pear Daisy Garden Forest Mountain Dawn Glow Lime Gold Leaf Mint Ocean Rain' ),
		'vocabulary' => explode( ' ', 'Apple Mango Orange Banana Elephant Computer School Teacher Student Education Planet Rocket Galaxy Meteor Garden Window Pencil Notebook Mountain River' ),
		'phrases' => explode( '|', 'International Communication|Environmental Protection|Information Technology|Artificial Intelligence|Computer Programming|Scientific Investigation|Educational Development|Professional Experience|Business Administration|Creative Problem Solving|Geographical Exploration|Mathematical Calculation|Transportation Management|Agricultural Development|Communication Technology|Organizational Structure|Environmental Conservation|Technological Advancement|International Cooperation|Scientific Research Methods' ),
		'mixed' => array( 'AB', 'ABCDEFGHIJKLMNO', 'ABCDEFGHIJKLMNOP', str_repeat( 'AB', 15 ) ),
		'maximum' => array_map( static fn( $i ) => str_repeat( 'A', 28 ) . 'B' . chr( 65 + $i ), range( 0, 19 ) ),
		'long' => array_map( static fn( $i ) => str_repeat( 'A', 14 ) . ' ' . str_repeat( 'B', 14 ) . chr( 65 + $i ), range( 0, 19 ) ),
	) as $name => $words ) {
		$data = $normalizer->normalize( array( 'generator_id' => 'word-scramble', 'source_lines' => $words ) )->get_data();
		$cases[ $name ] = array( 'words' => $words );
		foreach ( array( 'create', 'shuffle' ) as $action ) {
			$result = $service->execute( $generator, new WorksheetInput( $data ) )->to_public_array();
			$result['message'] = sprintf( 'Worksheet created with %d questions.', count( $words ) );
			$cases[ $name ][ $action ] = $result;
			$data['previous_student_tokens'] = array_column( $result['layout']['rows'], 'scrambled' );
		}
	}
	$sample = PreviewFixture::for_generator( 'word-search' );
	$config = $sample['config'];
	$search = array();
	foreach ( array( 'sample' => $sample['words'], 'shuffle' => $sample['words'], 'custom' => array( 'Custom' ), 'retry' => array( 'Orange' ) ) as $name => $words ) {
		$search[ $name ] = wsg_browser_search( $registry, $normalizer, $words, $config, 'shuffle' === $name ? 81 : 42 );
	}
	$config['diagonals'] = true;
	$search['phrase'] = wsg_browser_search( $registry, $normalizer, array( 'Ice Cream', 'Meteor' ), $config );
	foreach ( array( '5x5', '8x8', '10x10', '12x12', '15x15', '17x17', '20x20', '5x20', '20x5', '10x15', '15x10' ) as $size ) {
		list( $config['rows'], $config['columns'] ) = array_map( 'intval', explode( 'x', $size ) );
		$search[ $size ] = wsg_browser_search( $registry, $normalizer, array( 'Moon', 'Star' ), $config );
	}
	$ordinary = explode( ' ', 'Maple River Stone Tulip Cloud Sky Pear Daisy Garden Forest Mountain Dawn Glow Lime Gold Leaf Mint' );
	$long = explode( '|', 'International Travel|Quiet Observatory|Silver Constellation|White Dwarf|Moon|Outer Space|Orbit|Celestial Navigation|Solar Eclipse|Meteor Shower|Starlight|Oxygen|Planetary Science|Interstellar Flight|Lunar Module|Milky Way|Space Exploration' );
	foreach ( array(
		'one'   => array( 5, array( 'Moon' ) ),
		'three' => array( 8, array( 'Ill', 'Owl', 'Quiz' ) ),
		'ten'   => array( 10, array_slice( $ordinary, 0, 10 ) ),
		'full'  => array( 20, $ordinary ),
		'long'  => array( 20, $long ),
	) as $name => list( $size, $words ) ) {
		$search[ $name ] = wsg_browser_search( $registry, $normalizer, $words, array(
			'rows' => $size, 'columns' => $size, 'diagonals' => true,
		) );
	}
	echo '<template id="late-search">', $shortcode->render( array( 'type' => 'word-search' ) ), '</template>';
	echo '<script>window.wsgCases=', json_encode( $cases ), ';window.wsgSearchCases=', json_encode( $search ), ';</script>';
	$frontend = file_get_contents( $base . '/assets/js/frontend.js' );
	if ( in_array( '--screenshots', $argv, true ) ) {
		echo '<script>', $frontend, '</script>';
	} elseif ( in_array( '--visual', $argv, true ) ) {
		echo '<script>', $frontend, '</script><script>window.fetch=async()=>({ok:true,json:async()=>window.wsgCases.sample.create});document.querySelector("[data-wsg-sample]").click();</script>';
	} else {
		echo '<script>', file_get_contents( __DIR__ . '/browser-harness.js' ), '</script>';
		echo '<script>if (window !== window.top) {', $frontend, '}</script>';
		foreach ( array( 'phase3', 'phase4', 'phase5', 'phase7d' ) as $suite ) {
			echo '<script>', file_get_contents( __DIR__ . "/$suite-browser-test.js" ), '</script>';
		}
	}
	echo '</body></html>';
	exit;
}

function check( $ok, $name ) {
	if ( ! $ok ) {
		throw new RuntimeException( $name );
	}
}

foreach ( array( 'word-search' => array( 17, 20 ), 'word-scramble' => array( 20, 30 ) ) as $id => list( $max, $length ) ) {
	$lines = array();
	for ( $i = 0; $i < $max; ++$i ) {
		$lines[] = str_repeat( 'z', $length - 1 ) . chr( 65 + $i );
	}
	$input = array( 'generator_id' => $id, 'source_lines' => $lines, 'title' => str_repeat( 'A', 48 ) );
	if ( 'word-search' === $id ) {
		$input['generator_config'] = array( 'rows' => 20, 'columns' => 5 );
	}
	check( $normalizer->normalize( $input )->is_valid(), "$id inclusive limits" );
	foreach ( array(
		array( 'source_lines' => array() ),
		array( 'source_lines' => array_merge( $lines, array( 'Extra' ) ) ),
		array( 'source_lines' => array( $lines[0] . 'x' ) ),
		array( 'source_lines' => array( array() ) ),
		array( 'source_lines' => new stdClass() ),
		array( 'source_lines' => array( 'key' => 'Apple' ) ),
		array( 'title' => str_repeat( 'a', 49 ) ),
		array( 'title' => array() ),
		array( 'title' => str_repeat( 'é', 48 ) ),
		array( 'title' => "\xff" ),
		array( 'generator_id' => 'unknown' ),
		array( 'generator_config' => array( 'other' => 1 ) ),
		array( 'generator_config' => 'wrong' ),
		array( 'theme_id' => 'orbit!' ),
		array( 'case_mode' => null ),
		array( 'theme_id' => new stdClass() ),
		array( 'case_mode' => 'upper!' ),
	) as $invalid ) {
		check( ! $normalizer->normalize( array_merge( $input, $invalid ) )->is_valid(), "$id rejects invalid field" );
	}
	foreach ( array( 'orbit', 'botanical', 'plain' ) as $theme ) {
		check( $normalizer->normalize( $input + array( 'theme_id' => $theme ) )->is_valid(), 'Allowed theme' );
	}
	foreach ( array( '123', 'Apple123', 'Apple@', 'café', "Apple\t", "AB\n", 'New-York', "a\u{00a0}b" ) as $invalid ) {
		$errors = $normalizer->normalize( array_merge( $input, array( 'source_lines' => array( '', $invalid ) ) ) )->to_array();
		check( 1 === count( $errors ) && 'unsupported_characters' === $errors[0]['code'] && 2 === $errors[0]['line'], "$id character policy" );
	}
	foreach ( array( array( '   ' ), array( 'A' ) ) as $invalid ) {
		check( ! $normalizer->normalize( array_merge( $input, array( 'source_lines' => $invalid ) ) )->is_valid(), "$id minimum" );
	}
	foreach ( array( array( 'Apple', 'Apple' ), array( 'Apple', 'APPLE' ), array( 'Banana', '  Banana' ), array( 'Ice Cream', 'IceCream' ), array( 'IceCream', 'ICE CREAM' ) ) as $pair ) {
		$errors = $normalizer->normalize( array_merge( $input, array( 'source_lines' => array( $pair[0], '', 'Pear', $pair[1] ), 'case_mode' => 'lower' ) ) )->to_array();
		check( array( 'code' => 'duplicate_entry', 'field' => 'source_lines', 'message' => 'Line 4: This entry duplicates line 1.', 'line' => 4, 'duplicate_of' => 1 ) === $errors[0], "$id duplicate provenance" );
	}
	$input['source_lines'] = array( '', '  Ice   Cream  ', '', 'AB' );
	$data = $normalizer->normalize( $input )->get_data();
	check( array( 'Ice Cream', 'AB' ) === $data['source_lines'] && array( 'line' => 2, 'original' => '  Ice   Cream  ', 'display' => 'Ice Cream', 'token' => 'ICECREAM' ) === $data['entries'][0], "$id normalized representations" );
	$phrase = str_repeat( 'a', $length - 2 ) . ' b';
	$at_limit = array_merge( $input, array( 'source_lines' => array( $phrase ) ) );
	check( $normalizer->normalize( $at_limit )->is_valid(), 'Display limit includes phrase space' );
	$at_limit['source_lines'][0] .= 'b';
	check( 'entry_too_long' === $normalizer->normalize( $at_limit )->to_array()[0]['code'], 'Reject excess display characters even if token fits' );
	$too_large = array_merge( $input, array( 'source_lines' => array( str_repeat( ' ', 800 ) . 'AB' ) ) );
	check( 'source_too_large' === $normalizer->normalize( $too_large )->to_array()[0]['code'], 'Check original size before normalization' );
	$fingerprint = $data['input_fingerprint'];
	$input['source_lines'] = $data['source_lines'];
	check( $normalizer->normalize( $input )->get_data()['input_fingerprint'] === $fingerprint, 'Stable normalized fingerprint' );
}
foreach ( array( 'AA', 'AAAA', 'A A A', 'AB', 'ABA' ) as $word ) {
	$result = $normalizer->normalize( array( 'generator_id' => 'word-scramble', 'source_lines' => array( $word ) ) );
	check( in_array( $word, array( 'AB', 'ABA' ), true ) === $result->is_valid(), 'Scramble distinct letters' );
}
$input = array( 'generator_id' => 'word-search', 'source_lines' => array( 'Architecture', 'AAAA' ) );
foreach ( array( false, true ) as $diagonals ) {
	foreach ( array( array( 10, 10, 12, false ), array( 12, 12, 12, true ), array( 10, 15, 15, true ), array( 15, 10, 16, false ), array( 5, 5, 5, true ) ) as list( $rows, $columns, $size, $ok ) ) {
		$word   = 12 === $size ? 'Architecture' : str_repeat( 'A', $size );
		$result = $normalizer->normalize( array_merge( $input, array( 'source_lines' => array( $word, 'Pear' ), 'generator_config' => compact( 'rows', 'columns', 'diagonals' ) ) ) );
		check( $ok === $result->is_valid(), 'Individual grid limit' );
		if ( ! $ok ) {
			$error = $result->to_array()[0];
			check( 'word_exceeds_grid' === $error['code'] && $size === $error['actual'] && max( $rows, $columns ) === $error['maximum'], 'Grid metadata' );
		}
	}
}
foreach ( array( array( 'rows' => 4 ), array( 'columns' => 21 ), array( 'rows' => 6.5 ), array( 'diagonals' => 'false' ), array( 'rows' => array() ) ) as $config ) {
	$errors = $normalizer->normalize( $input + array( 'generator_config' => $config ) )->to_array();
	check( 1 === count( $errors ) && 'word_exceeds_grid' !== $errors[0]['code'], 'Validate grid before feasibility' );
}
check( $policy->allows( 'view_generator', 'word-search' ) && $policy->allows( 'validate_input', 'word-scramble' ), 'Public actions' );
check( ! $policy->allows( 'download', 'word-search' ) && ! $policy->allows( 'validate_input', 'unknown' ), 'Denied actions' );

$GLOBALS['wsg_test_policy_override'] = false;
check( ! $policy->allows( 'validate_input', 'word-search' ), 'Policy can restrict public validation' );
$GLOBALS['wsg_test_policy_override'] = true;
check( ! $policy->allows( 'download', 'word-search' ) && ! $policy->allows( 'validate_input', 'unknown' ), 'Unknown targets denied before filters' );
unset( $GLOBALS['wsg_test_policy_override'] );

$request = new class( $input ) {
	public function __construct( private array $input ) {}
	public function get_body() { return json_encode( (object) $this->input ); }
	public function get_json_params() { return $this->input; }
};
$controller = new ValidationController( $normalizer, $policy );
check( $controller->permission_callback( $request ), 'Isolated permission callback' );
$response = $controller->validate( $request );
check( true === $response['valid'] && 2 === $response['normalized_count'] && array( 'valid', 'generator_id', 'input_fingerprint', 'normalized_count', 'message' ) === array_keys( $response ), 'Public response allowlist' );

$GLOBALS['wsg_test_policy_override'] = false;
check( 403 === $controller->validate( $request )->data['status'], 'Validation respects a veto after permission' );
unset( $GLOBALS['wsg_test_policy_override'] );
$changed = new class {
	public function get_json_params() { return array( 'generator_id' => 'word-search' ); }
	public function get_body() { return '{"generator_id":"unknown"}'; }
};
check( false === $controller->permission_callback( $changed ), 'Permission uses the consumed validation body' );
check( 'Your worksheet settings are valid.' === $response['message'], 'Public success copy' );
class WP_Error {
	public function __construct( public $code, public $message, public $data ) {}
}
foreach ( array(
	'{"generator_id":"word-search","source_lines":["PrivateWord","","PRIVATEWORD"]}',
	'{"generator_id":"word-search","source_lines":{"0":"PrivateWord"}}',
	'{"generator_id":"word-search","source_lines":["PrivateWord"],"generator_config":[]}',
	'{"generator_id":"word-search","source_lines":[{"word":"PrivateWord"}]}',
	str_repeat( 'x', 16385 ),
) as $body ) {
	$raw_request = new class( $body ) {
		public function __construct( private string $body ) {}
		public function get_body() { return $this->body; }
	};
	$failure = $controller->validate( $raw_request );
	check( $failure instanceof WP_Error && 400 === $failure->data['status'] && 'wsg_invalid_input' === $failure->code && false === stripos( json_encode( $failure ), 'PrivateWord' ), 'Isolated 400 envelope and privacy' );
}
$errors = $normalizer->normalize( array_merge( $input, array( 'source_lines' => array_fill( 0, 300, '@' ) ) ) )->to_array();
check( count( $errors ) <= 25 && in_array( 'entry_count', array_column( $errors, 'code' ), true ), 'Bounded error list' );
$oversized = new class {
	public $route = '/worksheet-generator/v1/validate';
	public function get_method() { return 'POST'; }
	public function get_route() { return $this->route; }
	public function get_body() { return str_repeat( 'x', 16385 ); }
};
check( 400 === $controller->check_request_size( null, null, $oversized )->data['status'], 'Early body limit' );
$oversized->route = '/other';
check( null === $controller->check_request_size( null, null, $oversized ), 'Body limit scoped to validation' );
foreach ( array( 'word-scramble', 'word-search' ) as $id ) {
	$sample = PreviewFixture::for_generator( $id );
	check( $normalizer->normalize( array( 'generator_id' => $id, 'source_lines' => $sample['words'], 'generator_config' => $sample['config'] ?? array() ) )->is_valid(), 'Reviewed fixture passes policy' );
}
foreach ( array( 'word-search', 'word-scramble' ) as $id ) {
	$exact = $normalizer->normalize( array( 'generator_id' => $id, 'source_lines' => array( 'Apple', '', 'Mango', 'APPLE' ) ) )->to_array();
	check( 1 === count( $exact ) && 'duplicate_entry' === $exact[0]['code'] && 4 === $exact[0]['line'] && 1 === $exact[0]['duplicate_of'], 'Exact blank-line duplicate case' );
}
$blocks = array( 'worksheet_blocks' => array( array( 'text' => 'Student instructions' ) ) );
$text = 'Student instructions';
$linked = new LayoutModel( array( 'worksheet_blocks' => array( array( 'text' => &$text ) ) ) );
$text = array( 'private-marker' );
check( $linked->to_array() === $blocks, 'Legacy text is detached from caller references' );
$token = 'BA';
$slug = 'word-scramble';
$linked = new WorksheetResult(
	array( 'generator_id' => &$slug, 'schema_version' => 1 ),
	new LayoutModel( array( 'type' => 'word-scramble', 'rows' => array( array( 'number' => 1, 'scrambled' => &$token ) ) ) )
);
$token = $slug = array( 'private-marker' );
check( 'word-scramble' === $linked->to_public_array()['generator_id'] && 'BA' === $linked->to_public_array()['layout']['rows'][0]['scrambled'], 'Scramble projection owns scalar values' );
$layout = new LayoutModel( $blocks );
check( $blocks === $layout->to_array(), 'Ordered layout round trip' );
foreach ( array(
	array( 'answer_key_blocks' => array() ),
	array( 'worksheet_blocks' => array( 2 => array( 'text' => 'gap' ) ) ),
	array( 'worksheet_blocks' => array( array( 'text' => array( 'answers' => array() ) ) ) ),
	array( 'worksheet_blocks' => array( array( 'text' => 'row', 'coordinates' => array() ) ) ),
) as $bad_layout ) {
	try {
		new LayoutModel( $bad_layout );
		throw new RuntimeException( 'Unexpected public layout accepted' );
	} catch ( InvalidArgumentException $expected ) {
		continue;
	}
}
$private = array( 'nested' => array( 'answers' => 'private-marker' ) );
$registry->register( 'contract-example', array( 'label' => 'Example', 'message' => 'Example' ) );
$data = $normalizer->normalize( array( 'generator_id' => 'contract-example', 'source_lines' => array( 'Pear' ) ) )->get_data();
$result  = new WorksheetResult( $data + $private, $layout, $private );
check( $private === $result->get_internal_data() && false === strpos( json_encode( $result->to_public_array() ), 'private-marker' ), 'Internal data exclusion' );

$generator = new class implements GeneratorInterface {
	public $result;
	public $calls = array();
	public function get_slug() { return 'contract-example'; }
	public function get_capabilities() { return array(); }
	public function validate( WorksheetInput $input ) { $this->calls[] = 'validate'; }
	public function generate( WorksheetInput $input ) { $this->calls[] = 'generate'; return $this->result; }
};
$service = new GeneratorExecutionService();
$value   = new WorksheetInput( $data );
$generator->result = $result;
check( $service->execute( $generator, $value ) === $result && array( 'validate', 'generate' ) === $generator->calls, 'Execution service contract' );
$generator->result = null;
try {
	$service->execute( $generator, $value );
	throw new LogicException( 'Expected invalid result rejection' );
} catch ( RuntimeException $expected ) {
	check( 'Generator modules must return a WorksheetResult.' === $expected->getMessage(), 'Invalid result rejection' );
}

$scramble = PreviewFixture::for_generator( 'word-scramble' );
check( 6 === count( $scramble['words'] ) && ! isset( $scramble['scrambled'] ), 'Scramble sample supplies input only' );
$search = PreviewFixture::for_generator( 'word-search' );
check( ! isset( $search['grid'] ) && 6 === count( $search['words'] ), 'Search sample supplies input only' );
$grid = wsg_browser_search( $registry, $normalizer, $search['words'], $search['config'] )['layout']['grid'];
check( count( $grid ) === $search['config']['rows'], 'Search row count' );
foreach ( $grid as $row ) {
	check( $search['config']['columns'] === strlen( $row ), 'Search column count' );
}
$lines = $grid;
foreach ( range( 0, 11 ) as $column ) {
	$lines[] = implode( '', array_column( array_map( 'str_split', $grid ), $column ) );
}
foreach ( $search['words'] as $word ) {
	check( (bool) array_filter( $lines, static fn( $line ) => str_contains( $line, strtoupper( $word ) ) ), 'Search word presence ' . $word );
}
echo "Phase 3 contracts and both six-word sample fixtures passed.\n";
