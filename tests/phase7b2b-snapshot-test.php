<?php
/** Phase 7B.2B strict parsing, generation capture, canonical payload and integrity tests. @package WorksheetGenerator */

if ( 'cli' !== PHP_SAPI ) { exit( 2 ); }
define( 'ABSPATH', dirname( __DIR__, 4 ) . '/' );
define( 'LOGGED_IN_COOKIE', 'wordpress_logged_in_snapshot_test' );
require_once __DIR__ . '/../includes/Autoloader.php';

function __( string $text, string $domain = '' ): string { return $text; }
function apply_filters( string $tag, $value, ...$args ) {
	foreach ( $GLOBALS['wsg_7b2b_filters'][ $tag ] ?? array() as $filter ) { $value = $filter( $value, ...$args ); }
	return $value;
}
function wp_salt( string $scheme = 'auth' ): string { return 'phase-7b2b-isolated-test-salt-material-0123456789'; }
function get_current_blog_id(): int { return 1; }
function get_current_user_id(): int { return 7; }
function wp_get_session_token(): string { return 'isolated-phase-7b2b-session-token'; }
function home_url( string $path = '/' ): string { return 'https://example.test' . $path; }
function rest_url( string $path = '' ): string { return 'https://example.test/wp-json/' . $path; }
function is_user_logged_in(): bool { return (bool) ( $GLOBALS['wsg_7b2b_logged_in'] ?? false ); }
function add_action( string $tag, $callback ): void { $GLOBALS['wsg_7b2b_actions'][ $tag ][] = $callback; }
function add_filter( string $tag, $callback, int $priority = 10, int $args = 1 ): void { $GLOBALS['wsg_7b2b_filters'][ $tag ][] = $callback; }
function register_rest_route( string $namespace, string $route, array $args ): void { $GLOBALS['wsg_7b2b_routes'][ $namespace . $route ] = $args; }
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function trailingslashit( string $path ): string { return rtrim( $path, '/\\' ) . '/'; }
function sanitize_key( string $value ): string { return strtolower( preg_replace( '/[^a-z0-9_-]/', '', $value ) ); }
function wp_json_encode( $value ): string { return json_encode( $value ); }

ob_start();

final class WP_Error {
	public function __construct( public string $code, public string $message = '', public array $data = array() ) {}
}
final class WP_REST_Response {
	public function __construct( public $data, public int $status = 200, public array $headers = array() ) {}
}
final class Wsg7b2bRequest {
	public function __construct( private string $body, private array $headers = array() ) {}
	public function get_body(): string { return $this->body; }
	public function get_header( string $name ) { return $this->headers[ strtolower( $name ) ] ?? null; }
	public function get_method(): string { return 'POST'; }
	public function get_route(): string { return '/worksheet-generator/v2/snapshots'; }
}

\WorksheetGenerator\Autoloader::register( dirname( __DIR__ ) . '/includes' );

final class Wsg7b2bAdmission extends \WorksheetGenerator\Infrastructure\ExportSnapshotAdmission {
	public int $reserve_calls = 0;
	public int $finalize_calls = 0;
	public int $successful_events = 0;
	public array $records = array();
	public int $delay_microseconds = 0;
	public $on_reserve = null;

	public function reserve( \WorksheetGenerator\Export\OwnerContext $owner, int $request_started_at, ?int $now = null ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		++$this->reserve_calls;
		if ( is_callable( $this->on_reserve ) ) {
			call_user_func( $this->on_reserve );
		}
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state( \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::RESERVED, str_repeat( 'r', 16 ) );
	}

	public function renew( string $reservation_id, int $now ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state( \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::RESERVED, $reservation_id );
	}

	public function release( string $reservation_id, int $now ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state( \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::RELEASED, $reservation_id );
	}

	public function finalize( string $reservation_id, callable $record_factory, int $now ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		++$this->finalize_calls;
		if ( $this->delay_microseconds > 0 ) {
			usleep( $this->delay_microseconds );
		}
		$record = $record_factory( time() );
		if ( ! $record instanceof \WorksheetGenerator\Infrastructure\ExportSnapshotRecord ) {
			return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state( \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::UNAVAILABLE );
		}
		$this->records[] = $record;
		++$this->successful_events;
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state( \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::FINALIZED, $reservation_id, 100 + $this->successful_events );
	}
}

$checks = 0;
function wsg_7b2b_check( bool $condition, string $label ): void {
	global $checks;
	++$checks;
	if ( ! $condition ) { fwrite( STDERR, "FAIL {$checks}: {$label}\n" ); exit( 1 ); }
	echo "PASS {$checks}: {$label}\n";
}

use WorksheetGenerator\Application\ExportSnapshotService;
use WorksheetGenerator\Application\GeneratorExecutionService;
use WorksheetGenerator\Api\ExportSnapshotController;
use WorksheetGenerator\AuthorizationPolicy;
use WorksheetGenerator\Domain\Export\Presentation;
use WorksheetGenerator\Domain\Export\Puzzle;
use WorksheetGenerator\Domain\Generator\GeneratorCapabilities;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Input\WorksheetInputNormalizer;
use WorksheetGenerator\Export\CanonicalJson;
use WorksheetGenerator\Export\KeyDerivation;
use WorksheetGenerator\Export\SnapshotIntegrity;
use WorksheetGenerator\Export\SnapshotReference;
use WorksheetGenerator\GeneratorRegistry;
use WorksheetGenerator\Infrastructure\ExportSnapshotRecord;

$decoder = new \WorksheetGenerator\Api\StrictJsonDecoder();
$valid = $decoder->decode_object( '{"generator_id":"word-scramble","source_lines":["Ice Cream"],"generator_config":{}}' );
wsg_7b2b_check( $valid['generator_config'] instanceof stdClass, 'Strict decoder preserves nested JSON object identity' );
foreach ( array(
	'{"x":1,"x":2}',
	'{"outer":{"x":1,"x":2}}',
	'{"x":1,"\\u0078":2}',
	'{"x":1} trailing',
	'[1,2]',
	"{\"x\":\"\xFF\"}",
) as $bad_json ) {
	$rejected = false;
	try { $decoder->decode_object( $bad_json ); } catch ( InvalidArgumentException $exception ) { $rejected = true; }
	wsg_7b2b_check( $rejected, 'Strict decoder rejects malformed, duplicate, non-object or invalid UTF-8 JSON' );
}

$canonical = new CanonicalJson();
$first = $canonical->encode( array( 'z' => 1, 'nested' => array( 'b' => true, 'a' => 'x' ), 'list' => array( 2, 1 ) ) );
$second = $canonical->encode( array( 'list' => array( 2, 1 ), 'nested' => array( 'a' => 'x', 'b' => true ), 'z' => 1 ) );
wsg_7b2b_check( $first === $second && '{"list":[2,1],"nested":{"a":"x","b":true},"z":1}' === $first, 'Canonical JSON sorts objects recursively while preserving list order' );
$at_limit = $canonical->encode( array( 'x' => str_repeat( 'a', 65528 ) ) );
wsg_7b2b_check( 65536 === strlen( $at_limit ), 'Canonical payload accepts exactly 65,536 bytes' );
$over_limit = false;
try { $canonical->encode( array( 'x' => str_repeat( 'a', 65529 ) ) ); } catch ( InvalidArgumentException $exception ) { $over_limit = true; }
wsg_7b2b_check( $over_limit, 'Canonical payload rejects 65,537 bytes' );
$float_rejected = false;
try { $canonical->encode( array( 'x' => 1.5 ) ); } catch ( InvalidArgumentException $exception ) { $float_rejected = true; }
wsg_7b2b_check( $float_rejected, 'Canonical payload rejects floating point values' );

$registry = new GeneratorRegistry();
$registry->register_defaults();
$registry->bind_module( new \WorksheetGenerator\Generators\WordScramble\WordScrambleGenerator( new GeneratorCapabilities( $registry->get( 'word-scramble' ) ) ) );
$registry->bind_module( new \WorksheetGenerator\Generators\WordSearch\WordSearchGenerator( new GeneratorCapabilities( $registry->get( 'word-search' ) ) ) );
$normalizer = new WorksheetInputNormalizer( $registry );
$execution = new GeneratorExecutionService();
$scramble_valid = $normalizer->normalize( array( 'generator_id' => 'word-scramble', 'source_lines' => array( 'Ice Cream', 'Teacher' ) ) );
$scramble_data = $scramble_valid->get_data();
$scramble_result = $execution->execute( $registry->module( 'word-scramble' ), new WorksheetInput( $scramble_data ) );
$scramble = new Puzzle( new WorksheetInput( $scramble_data ), $scramble_result );
$scramble_teacher = $scramble->teacher();
wsg_7b2b_check( ! isset( $scramble->student()['rows'][0]['answer'] ) && 'Ice Cream' === $scramble_teacher['rows'][0]['answer'], 'Scramble student projection omits answers and teacher projection retains generated answers' );

$search_valid = $normalizer->normalize( array( 'generator_id' => 'word-search', 'source_lines' => array( 'MAPLE', 'RIVER' ), 'generator_config' => array( 'rows' => 8, 'columns' => 8, 'diagonals' => true ) ) );
$search_data = $search_valid->get_data();
$search_result = $execution->execute( $registry->module( 'word-search' ), new WorksheetInput( $search_data ) );
$search = new Puzzle( new WorksheetInput( $search_data ), $search_result );
wsg_7b2b_check( ! array_key_exists( 'placements', $search->student() ) && $search->solutions() === $search->teacher()['placements'], 'Search student projection omits paths and teacher projection preserves official generator paths' );

$GLOBALS['wsg_7b2b_filters']['wsg_worksheet_branding'] = array( static fn( $value ) => $value );
$presentation = new Presentation( $scramble, array( 'title' => 'Practice', 'theme_id' => 'botanical', 'case_mode' => 'upper', 'paper' => 'a4' ) );
wsg_7b2b_check( 'a4' === $presentation->paper->value && 'botanical' === $presentation->theme_id && isset( $presentation->branding['text'], $presentation->branding['color'] ), 'Presentation retains validated paper, theme and server branding contracts' );

$keys = new KeyDerivation();
$reference = new SnapshotReference( $keys );
$generated_reference = $reference->create();
wsg_7b2b_check( 43 === strlen( $generated_reference['reference'] ) && 32 === strlen( $generated_reference['hash'] ) && hash_equals( $generated_reference['hash'], $reference->digest( $generated_reference['reference'] ) ), 'Snapshot reference is opaque 256-bit data with a keyed 32-byte stored digest' );
$purposes = array( 'snapshot-reference', 'snapshot-payload-mac' );
wsg_7b2b_check( ! hash_equals( $keys->derive( $purposes[0] ), $keys->derive( $purposes[1] ) ), 'Reference and payload MAC use separate derived key purposes' );
$payload = $canonical->encode( array( 'schema_version' => 1, 'generator_id' => 'word-scramble', 'generator_version' => 1, 'puzzle' => $scramble->student(), 'solutions' => $scramble->solutions(), 'presentation' => array( 'title' => $presentation->title, 'theme_id' => $presentation->theme_id, 'case_mode' => $presentation->case_mode, 'paper' => $presentation->paper->value, 'branding' => $presentation->branding ) ) );
$now = time();
$owner_digest = str_repeat( 'o', 32 );
$record = new ExportSnapshotRecord( $generated_reference['hash'], 'guest', $owner_digest, 'word-scramble', 1, 1, gmdate( 'Y-m-d H:i:s', $now ), gmdate( 'Y-m-d H:i:s', $now + 1800 ), $payload, str_repeat( "\0", 32 ) );
$integrity = new SnapshotIntegrity( $keys );
$record = new ExportSnapshotRecord( $record->reference_hash, $record->owner_type, $record->owner_hash, $record->generator_id, $record->schema_version, $record->generator_version, $record->created_at, $record->expires_at, $record->payload_json, $integrity->mac( $record, 1 ) );
wsg_7b2b_check( $integrity->verify( $record, 1 ), 'Snapshot MAC verifies against exact canonical bytes and site binding' );
$wrong_site = false;
try { $wrong_site = ! $integrity->verify( $record, 2 ); } catch ( Throwable $exception ) {}
wsg_7b2b_check( $wrong_site, 'Snapshot MAC rejects a different WordPress site binding' );
$tampered = new ExportSnapshotRecord( $record->reference_hash, $record->owner_type, $record->owner_hash, $record->generator_id, $record->schema_version, $record->generator_version, $record->created_at, $record->expires_at, str_replace( 'Practice', 'Changed', $record->payload_json ), $record->payload_mac );
wsg_7b2b_check( ! $integrity->verify( $tampered, 1 ), 'Snapshot MAC rejects payload tampering' );
$service = new ExportSnapshotService( $normalizer, $registry, $execution, $keys );
$verified_owner = \WorksheetGenerator\Export\OwnerContext::from_digest( 'guest', $owner_digest, 1 );
wsg_7b2b_check( is_array( $service->verify_record( $record, $verified_owner, $now ) ) && null === $service->verify_record( $tampered, $verified_owner, $now ), 'Internal read helper verifies owner, expiry, MAC and canonical payload before returning data' );
wsg_7b2b_check( null === $service->verify_record( $record, \WorksheetGenerator\Export\OwnerContext::from_digest( 'guest', str_repeat( 'x', 32 ), 1 ), $now ), 'Internal snapshot verification rejects the wrong owner digest' );
wsg_7b2b_check( null === $service->verify_record( $record, $verified_owner, $now + 1800 ), 'Internal snapshot verification rejects exact expiry' );

$controller = new ExportSnapshotController( $service, new AuthorizationPolicy( $registry ), $registry, $keys );
$controller->register_hooks();
( $GLOBALS['wsg_7b2b_actions']['rest_api_init'][0] )();
$route = $GLOBALS['wsg_7b2b_routes']['worksheet-generator/v2/snapshots'] ?? null;
wsg_7b2b_check( is_array( $route ) && 'POST' === $route['methods'] && isset( $route['permission_callback'] ), 'Snapshot route is POST-only and has an explicit permission callback' );
$owner = \WorksheetGenerator\Export\OwnerContext::guest( null, 1, $keys );
$guest_cookie = $owner->guest_cookie_value();
$proof = ( new \WorksheetGenerator\Export\CsrfProof( $keys ) )->issue( $owner, time() );
$generation_receipt = ( new \WorksheetGenerator\Export\ScrambleGenerationReceipt( $keys ) )->issue(
	array( 'TEACHER' ),
	array( 'EACREHT' ),
	1
);
$_COOKIE = array( 'wsg_guest_owner' => $guest_cookie );
$headers = array( 'content-type' => 'application/json', 'origin' => 'https://example.test', 'x-wsg-csrf-proof' => $proof );
$valid_scramble_json = json_encode( array(
	'generator_id' => 'word-scramble',
	'source_lines' => array( 'Teacher' ),
	'generation_receipt' => $generation_receipt,
) );
$valid_request = new Wsg7b2bRequest( $valid_scramble_json, $headers );
wsg_7b2b_check( true === $controller->permission_callback( $valid_request ), 'Valid guest cookie, proof and exact HTTPS Origin pass snapshot authorization' );
$missing_generation_receipt = $controller->permission_callback( new Wsg7b2bRequest(
	'{"generator_id":"word-scramble","source_lines":["Teacher"]}',
	$headers
) );
wsg_7b2b_check( is_wp_error( $missing_generation_receipt ) && 400 === $missing_generation_receipt->data['status'], 'Scramble snapshot requests require the signed v1 generation receipt' );
$bad_content = $controller->permission_callback( new Wsg7b2bRequest( '{"generator_id":"word-scramble","source_lines":["Teacher"]}', array_merge( $headers, array( 'content-type' => 'text/plain' ) ) ) );
wsg_7b2b_check( is_wp_error( $bad_content ) && 400 === $bad_content->data['status'], 'Snapshot route requires application/json content type' );
$oversized = $controller->check_request_size( null, null, new Wsg7b2bRequest( str_repeat( ' ', 16385 ), $headers ) );
wsg_7b2b_check( is_wp_error( $oversized ) && 400 === $oversized->data['status'], 'Snapshot route enforces the existing 16,384-byte request limit' );
$missing_proof_headers = $headers;
unset( $missing_proof_headers['x-wsg-csrf-proof'] );
$missing_proof = $controller->permission_callback( new Wsg7b2bRequest( $valid_scramble_json, $missing_proof_headers ) );
wsg_7b2b_check( is_wp_error( $missing_proof ) && 403 === $missing_proof->data['status'], 'Guest snapshot request without CSRF proof is rejected' );
$duplicate_request = $controller->permission_callback( new Wsg7b2bRequest( '{"generator_id":"word-scramble","generator_id":"word-search"}', $headers ) );
wsg_7b2b_check( is_wp_error( $duplicate_request ) && 400 === $duplicate_request->data['status'], 'REST permission path rejects duplicate raw JSON keys before generation' );
$unknown_field = $controller->permission_callback( new Wsg7b2bRequest( '{"generator_id":"word-scramble","source_lines":["Teacher"],"answers":["Teacher"]}', $headers ) );
wsg_7b2b_check( is_wp_error( $unknown_field ) && 400 === $unknown_field->data['status'], 'REST permission path rejects client answer injection fields' );
$wrong_config_type = $controller->permission_callback( new Wsg7b2bRequest( '{"generator_id":"word-search","source_lines":["MAPLE"],"generator_config":[]}', $headers ) );
wsg_7b2b_check( is_wp_error( $wrong_config_type ) && 400 === $wrong_config_type->data['status'], 'REST permission path distinguishes generator configuration objects from arrays' );
$invalid_input = $controller->create( new Wsg7b2bRequest( json_encode( array(
	'generator_id' => 'word-scramble',
	'source_lines' => array( 9 ),
	'generation_receipt' => $generation_receipt,
) ), $headers ) );
wsg_7b2b_check( is_wp_error( $invalid_input ) && 400 === $invalid_input->data['status'], 'Shared normalizer rejects invalid worksheet value types before admission' );
$origin_headers = $headers;
$origin_headers['origin'] = 'https://attacker.test';
$foreign_origin = $controller->permission_callback( new Wsg7b2bRequest( $valid_scramble_json, $origin_headers ) );
wsg_7b2b_check( is_wp_error( $foreign_origin ) && 403 === $foreign_origin->data['status'], 'Snapshot authorization rejects cross-origin requests' );
$GLOBALS['wsg_7b2b_filters']['wsg_generator_access_policy'][] = static fn( $allowed, $action ) => 'create_export_snapshot' === $action ? false : $allowed;
$policy_veto = $controller->permission_callback( $valid_request );
wsg_7b2b_check( is_wp_error( $policy_veto ) && 403 === $policy_veto->data['status'], 'Distinct snapshot-creation policy veto is enforced before admission' );

$GLOBALS['wsg_7b2b_filters']['wsg_generator_access_policy'] = array();
$delayed_admission = new Wsg7b2bAdmission();
$delayed_admission->delay_microseconds = 1100000;
$delayed_service = new ExportSnapshotService( $normalizer, $registry, $execution, $keys, $delayed_admission );
$emitted_cookies = array();
$lifecycle = array();
$delayed_admission->on_reserve = static function () use ( &$lifecycle ): void { $lifecycle[] = 'reserve'; };
$delayed_controller = new ExportSnapshotController(
	$delayed_service,
	new AuthorizationPolicy( $registry ),
	$registry,
	$keys,
	static function ( string $header ) use ( &$emitted_cookies, &$lifecycle ): void {
		if ( headers_sent() ) {
			throw new RuntimeException( 'Headers already sent.' );
		}
		header( 'Set-Cookie: ' . $header, false );
		$emitted_cookies[] = $header;
		$lifecycle[] = 'cookie-header-queued';
	}
);
$create_request = new Wsg7b2bRequest( $valid_scramble_json, $headers );
$request_started_at = time();
$created_response = $delayed_controller->create( $create_request );
$stored_record = $delayed_admission->records[0] ?? null;
$stored_created_at = $stored_record instanceof ExportSnapshotRecord ? ( new DateTimeImmutable( $stored_record->created_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp() : 0;
$stored_expires_at = $stored_record instanceof ExportSnapshotRecord ? ( new DateTimeImmutable( $stored_record->expires_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp() : 0;
wsg_7b2b_check( $created_response instanceof WP_REST_Response && 201 === $created_response->status && 1 === count( $emitted_cookies ) && $owner->guest_cookie_header( '/wp-json/worksheet-generator/v2/' ) === $emitted_cookies[0] && array( 'cookie-header-queued', 'reserve' ) === $lifecycle, 'Actual Set-Cookie emitter queues the same owner cookie before admission reservation' );
wsg_7b2b_check( hash_equals( $owner->owner_hash(), \WorksheetGenerator\Export\OwnerContext::guest( $guest_cookie, 1, $keys )->owner_hash() ) && str_contains( $emitted_cookies[0], '; Max-Age=1800; Path=/wp-json/worksheet-generator/v2/; Secure; HttpOnly; SameSite=Strict' ), 'Refresh preserves guest identity and approved cookie attributes' );
wsg_7b2b_check( $stored_created_at > $request_started_at && 1800 === $stored_expires_at - $stored_created_at && gmdate( 'Y-m-d\\TH:i:s\\Z', $stored_expires_at ) === $created_response->data['expires_at'], 'Delayed finalization sets stored and response expiry exactly 1,800 seconds after finalization time' );
wsg_7b2b_check( $stored_record instanceof ExportSnapshotRecord && ( new SnapshotIntegrity( $keys ) )->verify( $stored_record, 1 ) && is_array( $delayed_service->verify_record( $stored_record, $owner, $stored_created_at + 1799 ) ) && null === $delayed_service->verify_record( $stored_record, $owner, $stored_expires_at ), 'Final persisted metadata retains a valid MAC and exact expiry rejection' );
wsg_7b2b_check( 1 === $delayed_admission->reserve_calls && 1 === $delayed_admission->finalize_calls && 1 === $delayed_admission->successful_events && 1 === count( $delayed_admission->records ), 'Delayed successful creation uses one reservation, one finalization, and one persisted snapshot' );

$failed_cookie_registry = new GeneratorRegistry();
$failed_cookie_registry->register_defaults();
$generator_draws = 0;
$failed_cookie_registry->bind_module( new \WorksheetGenerator\Generators\WordScramble\WordScrambleGenerator(
	new GeneratorCapabilities( $failed_cookie_registry->get( 'word-scramble' ) ),
	static function ( int $min, int $max ) use ( &$generator_draws ): int { ++$generator_draws; return $max; }
) );
$failed_cookie_normalizer = new WorksheetInputNormalizer( $failed_cookie_registry );
$failed_cookie_admission = new Wsg7b2bAdmission();
$failed_cookie_service = new ExportSnapshotService( $failed_cookie_normalizer, $failed_cookie_registry, $execution, $keys, $failed_cookie_admission );
$failed_emitter_calls = 0;
$failed_cookie_controller = new ExportSnapshotController(
	$failed_cookie_service,
	new AuthorizationPolicy( $failed_cookie_registry ),
	$failed_cookie_registry,
	$keys,
	static function ( string $header ) use ( &$failed_emitter_calls ): void { ++$failed_emitter_calls; throw new RuntimeException( 'simulated Set-Cookie failure' ); }
);
$failed_cookie_response = $failed_cookie_controller->create( $create_request );
wsg_7b2b_check( $failed_cookie_response instanceof WP_Error && 503 === $failed_cookie_response->data['status'] && 1 === $failed_emitter_calls, 'Cookie-emitter failure returns the existing generic unavailable response' );
wsg_7b2b_check( 0 === $failed_cookie_admission->reserve_calls && 0 === $failed_cookie_admission->finalize_calls && 0 === $failed_cookie_admission->successful_events && empty( $failed_cookie_admission->records ), 'Cookie-emitter failure occurs before reservation, finalization, persistence, or quota use' );
wsg_7b2b_check( 0 === $generator_draws, 'Cookie-emitter failure prevents generator execution' );

$GLOBALS['wsg_7b2b_logged_in'] = true;
$_COOKIE = array( LOGGED_IN_COOKIE => 'authenticated-session-cookie' );
$logged_admission = new Wsg7b2bAdmission();
$logged_emitter_calls = 0;
$logged_service = new ExportSnapshotService( $normalizer, $registry, $execution, $keys, $logged_admission );
$logged_controller = new ExportSnapshotController( $logged_service, new AuthorizationPolicy( $registry ), $registry, $keys, static function ( string $header ) use ( &$logged_emitter_calls ): void { ++$logged_emitter_calls; } );
$logged_response = $logged_controller->create( new Wsg7b2bRequest( $valid_scramble_json, array( 'content-type' => 'application/json', 'origin' => 'https://example.test' ) ) );
wsg_7b2b_check( $logged_response instanceof WP_REST_Response && 201 === $logged_response->status && 1 === $logged_admission->reserve_calls && 1 === $logged_admission->successful_events && 0 === $logged_emitter_calls, 'Logged-in snapshot creation succeeds without guest cookie emission' );

echo "Phase 7B.2B snapshot assertions: {$checks}\n";
ob_end_flush();
