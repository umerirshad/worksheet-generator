<?php
/** Phase 7D isolated owner-authorized PDF download checks. @package WorksheetGenerator */

if ( 'cli' !== PHP_SAPI ) {
	exit( 2 );
}

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WSG_DIR', dirname( __DIR__ ) . '/' );
define( 'LOGGED_IN_COOKIE', 'wordpress_logged_in_phase7d_test' );
require_once __DIR__ . '/../includes/Autoloader.php';

function __( string $text, string $domain = '' ): string { return $text; }
function trailingslashit( string $value ): string { return rtrim( $value, '/\\' ) . '/'; }
function sanitize_key( string $value ): string { return strtolower( preg_replace( '/[^a-z0-9_-]/', '', $value ) ); }
function wp_json_encode( $value ): string { return json_encode( $value ); }
function wp_salt( string $scheme = 'auth' ): string { return 'phase7d-isolated-salt-material-that-is-long-enough'; }
function get_current_blog_id(): int { return $GLOBALS['wsg_phase7d_site']; }
function get_current_user_id(): int { return 7; }
function wp_get_session_token(): string { return 'phase7d-isolated-session-token'; }
function is_user_logged_in(): bool { return $GLOBALS['wsg_phase7d_logged_in']; }
function wp_verify_nonce( string $nonce, string $action ) { return 'valid-wp-rest-nonce' === $nonce && 'wp_rest' === $action ? 1 : false; }
function home_url( string $path = '/' ): string { return 'https://worksheets.example' . $path; }
function apply_filters( string $tag, $value, ...$args ) {
	if ( 'wsg_generator_access_policy' === $tag ) {
		$GLOBALS['wsg_phase7d_policy_calls'][] = array( $args[0] ?? '', $args[1] ?? '' );
		if ( ( $GLOBALS['wsg_phase7d_veto_action'] ?? '' ) === ( $args[0] ?? '' ) ) {
			return false;
		}
	}
	return $value;
}
function add_filter( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): void {}
function add_action( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): void {}
function register_rest_route( string $namespace, string $route, array $args ): void {
	$GLOBALS['wsg_phase7d_routes'][ $namespace . $route ] = $args;
}
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
\WorksheetGenerator\Autoloader::register( dirname( __DIR__ ) . '/includes' );

final class WP_Error {
	public function __construct( private string $code, private string $message, private array $data = array() ) {}
	public function get_error_code(): string { return $this->code; }
	public function get_error_message(): string { return $this->message; }
	public function get_error_data(): array { return $this->data; }
}

final class WP_REST_Response {
	public function __construct( private $data, private int $status = 200, private array $headers = array() ) {}
	public function get_data() { return $this->data; }
	public function get_status(): int { return $this->status; }
	public function get_headers(): array { return $this->headers; }
	public function set_data( $data ): void { $this->data = $data; }
	public function set_status( int $status ): void { $this->status = $status; }
}

final class Wsg7dRequest {
	public function __construct( private string $route, private array $headers, private string $body ) {}
	public function get_route(): string { return $this->route; }
	public function get_method(): string { return 'POST'; }
	public function get_body(): string { return $this->body; }
	public function get_header( string $name ) { return $this->headers[ strtolower( $name ) ] ?? null; }
}

final class Wsg7dServer {
	public function remove_header( string $name ): void {}
}

final class Wsg7dMemoryAdmission extends \WorksheetGenerator\Infrastructure\ExportSnapshotAdmission {
	public function reserve( \WorksheetGenerator\Export\OwnerContext $owner, int $request_started_at, ?int $now = null ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state( \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::RESERVED, str_repeat( 'r', 16 ) );
	}
	public function renew( string $reservation_id, int $now ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state( \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::RESERVED, $reservation_id );
	}
	public function release( string $reservation_id, int $now ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state( \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::RELEASED, $reservation_id );
	}
	public function finalize( string $reservation_id, callable $record_factory, int $now ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		$GLOBALS['wsg_phase7d_records'][] = $record_factory( $now );
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state( \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::FINALIZED, $reservation_id, 1 );
	}
}

final class Wsg7dMemoryStore implements \WorksheetGenerator\Infrastructure\ExportSnapshotLookup {
	public int $lookups = 0;
	private array $records = array();

	public function add( \WorksheetGenerator\Infrastructure\ExportSnapshotRecord $record ): void {
		$this->records[ $record->reference_hash ] = $record;
	}

	public function find_unexpired( string $reference_hash, int $now_utc ): \WorksheetGenerator\Infrastructure\ExportSnapshotStoreResult {
		++$this->lookups;
		$record = $this->records[ $reference_hash ] ?? null;
		if ( ! $record instanceof \WorksheetGenerator\Infrastructure\ExportSnapshotRecord ||
			( new DateTimeImmutable( $record->expires_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp() <= $now_utc ) {
			return \WorksheetGenerator\Infrastructure\ExportSnapshotStoreResult::not_found_or_expired();
		}
		return \WorksheetGenerator\Infrastructure\ExportSnapshotStoreResult::found( $record );
	}
}

ob_start();
$GLOBALS['wsg_phase7d_site'] = 1;
$GLOBALS['wsg_phase7d_logged_in'] = false;
$GLOBALS['wsg_phase7d_veto_action'] = '';
$GLOBALS['wsg_phase7d_policy_calls'] = array();
$GLOBALS['wsg_phase7d_routes'] = array();
$GLOBALS['wsg_phase7d_records'] = array();

$checks = 0;
function wsg_7d_check( bool $condition, string $label ): void {
	global $checks;
	++$checks;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL {$checks}: {$label}\n" );
		exit( 1 );
	}
	echo "PASS {$checks}: {$label}\n";
}

$registry = new \WorksheetGenerator\GeneratorRegistry();
$registry->register_defaults();
foreach ( array( 'word-scramble', 'word-search' ) as $generator_id ) {
	$definition = $registry->get( $generator_id );
	$capabilities = new \WorksheetGenerator\Domain\Generator\GeneratorCapabilities( $definition );
	$module = 'word-scramble' === $generator_id
		? new \WorksheetGenerator\Generators\WordScramble\WordScrambleGenerator( $capabilities )
		: new \WorksheetGenerator\Generators\WordSearch\WordSearchGenerator( $capabilities );
	$registry->bind_module( $module );
}

$keys = new \WorksheetGenerator\Export\KeyDerivation();
$normalizer = new \WorksheetGenerator\Domain\Input\WorksheetInputNormalizer( $registry );
$store = new Wsg7dMemoryStore();
$snapshot_service = new \WorksheetGenerator\Application\ExportSnapshotService(
	$normalizer,
	$registry,
	new \WorksheetGenerator\Application\GeneratorExecutionService(),
	$keys,
	new Wsg7dMemoryAdmission()
);
$make_snapshot = static function ( \WorksheetGenerator\Export\OwnerContext $owner ) use ( $snapshot_service, $store ): string {
	$result = $snapshot_service->create(
		array(
			'generator_id' => 'word-scramble',
			'source_lines' => array( 'Maple Tree', 'Silver Moon' ),
			'title' => 'Phase Seven',
			'theme_id' => 'orbit',
			'case_mode' => 'upper',
		),
		array(),
		$owner
	);
	if ( \WorksheetGenerator\Application\ExportSnapshotResult::CREATED !== $result->state ) {
		throw new RuntimeException( 'Could not create isolated download snapshot.' );
	}
	$record = end( $GLOBALS['wsg_phase7d_records'] );
	$store->add( $record );
	return $result->reference;
};

$guest = \WorksheetGenerator\Export\OwnerContext::guest( null, 1, $keys );
$_COOKIE['wsg_guest_owner'] = $guest->guest_cookie_value();
$guest_reference = $make_snapshot( $guest );
$guest_proof = ( new \WorksheetGenerator\Export\CsrfProof( $keys ) )->issue( $guest, time() );
$retrieval = new \WorksheetGenerator\Application\ExportSnapshotRetrievalService(
	$snapshot_service,
	$store,
	new \WorksheetGenerator\Export\SnapshotReference( $keys ),
	new \WorksheetGenerator\Export\CurrentOwnerContextResolver( $keys )
);
$exports = new \WorksheetGenerator\Application\PdfExportService(
	$retrieval,
	new \WorksheetGenerator\Pdf\PdfRenderer(),
	new \WorksheetGenerator\Pdf\PaginationPlanner()
);
$controller = new \WorksheetGenerator\Api\PdfDownloadController(
	$retrieval,
	$exports,
	new \WorksheetGenerator\AuthorizationPolicy( $registry ),
	$keys
);
$controller->register_routes();
$controller->register_hooks();

$request_for = static function ( string $route, string $reference, string $generator, array $headers = array() ): Wsg7dRequest {
	return new Wsg7dRequest(
		$route,
		array_merge( array(
			'content-type' => 'application/json',
			'origin' => 'https://worksheets.example',
			'sec-fetch-site' => 'same-origin',
			'x-wsg-csrf-proof' => $GLOBALS['wsg_phase7d_proof'] ?? '',
		), $headers ),
		json_encode( array( 'snapshot_reference' => $reference, 'generator_id' => $generator ) )
	);
};
$GLOBALS['wsg_phase7d_proof'] = $guest_proof;
$worksheet_route = '/worksheet-generator/v2/exports/worksheet';
$answer_route = '/worksheet-generator/v2/exports/answer-key';
wsg_7d_check( isset( $GLOBALS['wsg_phase7d_routes']['worksheet-generator/v2/exports/worksheet'] ) &&
	isset( $GLOBALS['wsg_phase7d_routes']['worksheet-generator/v2/exports/answer-key'] ), 'Both POST download routes register with explicit permission callbacks' );

$guest_request = $request_for( $worksheet_route, $guest_reference, 'word-scramble' );
wsg_7d_check( true === $controller->worksheet_permission_callback( $guest_request ), 'Guest cookie, exact Origin, and bound CSRF proof authorize the student action' );
$student_response = $controller->download_worksheet( $guest_request );
wsg_7d_check( $student_response instanceof WP_REST_Response && 200 === $student_response->get_status(), 'Verified guest snapshot renders through the student export service' );
$student_payload = $student_response->get_data();
wsg_7d_check( $student_payload instanceof \WorksheetGenerator\Api\PdfDownloadPayload &&
	0 === strpos( $student_payload->bytes(), '%PDF-' ) &&
	'phase-seven-word-scramble-worksheet.pdf' === $student_payload->filename(), 'Student response contains valid PDF bytes and the existing safe filename contract' );
wsg_7d_check( '{}' === json_encode( $student_payload ) &&
	'application/pdf' === $student_response->get_headers()['Content-Type'] &&
	'attachment; filename="phase-seven-word-scramble-worksheet.pdf"' === $student_response->get_headers()['Content-Disposition'] &&
	false !== strpos( $student_response->get_headers()['Cache-Control'], 'no-store' ) &&
	'nosniff' === $student_response->get_headers()['X-Content-Type-Options'], 'JSON serialization hides PDF bytes and response headers are private attachment headers' );

ob_start();
$served = $controller->serve_pdf( false, $student_response, $guest_request, new Wsg7dServer() );
$served_bytes = ob_get_clean();
wsg_7d_check( true === $served && $served_bytes === $student_payload->bytes(), 'REST serving emits only the binary PDF before JSON serialization' );

$lookups_before_veto = $store->lookups;
$GLOBALS['wsg_phase7d_veto_action'] = 'download_answer_key_pdf';
$vetoed = $controller->answer_key_permission_callback( $request_for( $answer_route, $guest_reference, 'word-scramble' ) );
$GLOBALS['wsg_phase7d_veto_action'] = '';
wsg_7d_check( is_wp_error( $vetoed ) && 403 === $vetoed->get_error_data()['status'] &&
	$lookups_before_veto === $store->lookups, 'Teacher policy veto denies before snapshot lookup' );

$wrong_origin = $request_for( $worksheet_route, $guest_reference, 'word-scramble', array( 'origin' => 'https://attacker.example' ) );
$origin_result = $controller->worksheet_permission_callback( $wrong_origin );
wsg_7d_check( is_wp_error( $origin_result ) && 403 === $origin_result->get_error_data()['status'], 'Cross-origin download request is rejected' );

$duplicate_body = '{"snapshot_reference":"' . $guest_reference . '","generator_id":"word-scramble","snapshot_reference":"' . $guest_reference . '"}';
$duplicate = new Wsg7dRequest( $worksheet_route, array(
	'content-type' => 'application/json',
	'origin' => 'https://worksheets.example',
	'x-wsg-csrf-proof' => $guest_proof,
), $duplicate_body );
$duplicate_result = $controller->worksheet_permission_callback( $duplicate );
wsg_7d_check( is_wp_error( $duplicate_result ) && 400 === $duplicate_result->get_error_data()['status'], 'Duplicate or malformed export fields are rejected before retrieval' );

$unknown_reference = str_repeat( 'A', 43 );
$unknown_request = $request_for( $worksheet_route, $unknown_reference, 'word-scramble' );
$unknown_result = $controller->download_worksheet( $unknown_request );
$unknown_code = is_wp_error( $unknown_result ) ? $unknown_result->get_error_code() : '';
$unknown_status = is_wp_error( $unknown_result ) ? $unknown_result->get_error_data()['status'] : 0;
$other_guest = \WorksheetGenerator\Export\OwnerContext::guest( null, 1, $keys );
$_COOKIE['wsg_guest_owner'] = $other_guest->guest_cookie_value();
$GLOBALS['wsg_phase7d_proof'] = ( new \WorksheetGenerator\Export\CsrfProof( $keys ) )->issue( $other_guest, time() );
$foreign_result = $controller->download_worksheet( $request_for( $worksheet_route, $guest_reference, 'word-scramble' ) );
wsg_7d_check( is_wp_error( $unknown_result ) && is_wp_error( $foreign_result ) &&
	410 === $unknown_status && 410 === $foreign_result->get_error_data()['status'] &&
	$unknown_code === $foreign_result->get_error_code(), 'Unknown and foreign snapshot references have the same generic 410 response' );

$_COOKIE['wsg_guest_owner'] = $guest->guest_cookie_value();
$GLOBALS['wsg_phase7d_proof'] = $guest_proof;
$mismatch = $controller->download_worksheet( $request_for( $worksheet_route, $guest_reference, 'word-search' ) );
wsg_7d_check( is_wp_error( $mismatch ) && 410 === $mismatch->get_error_data()['status'] &&
	'wsg_export_unavailable' === $mismatch->get_error_code(), 'Client generator hint cannot select or mislabel the verified snapshot' );

$GLOBALS['wsg_phase7d_logged_in'] = true;
$_COOKIE[ LOGGED_IN_COOKIE ] = 'present';
$user_owner = \WorksheetGenerator\Export\OwnerContext::current_user( $keys );
$user_reference = $make_snapshot( $user_owner );
$user_request = $request_for( $answer_route, $user_reference, 'word-scramble', array(
	'x-wp-nonce' => 'valid-wp-rest-nonce',
) );
unset( $_COOKIE['wsg_guest_owner'] );
$user_permission = $controller->answer_key_permission_callback( $user_request );
wsg_7d_check( true === $user_permission, 'Logged-in owner uses the authenticated session and WordPress REST nonce without guest proof' );
$teacher_response = $controller->download_answer_key( $user_request );
$teacher_payload = $teacher_response instanceof WP_REST_Response ? $teacher_response->get_data() : null;
wsg_7d_check( $teacher_payload instanceof \WorksheetGenerator\Api\PdfDownloadPayload &&
	'phase-seven-word-scramble-answer-key.pdf' === $teacher_payload->filename() &&
	$teacher_payload->bytes() !== $student_payload->bytes(), 'Teacher endpoint produces its distinct answer-key PDF' );
$GLOBALS['wsg_phase7d_logged_in'] = false;
$missing_nonce = $controller->worksheet_permission_callback( $request_for( $worksheet_route, $user_reference, 'word-scramble' ) );
wsg_7d_check( is_wp_error( $missing_nonce ) && 403 === $missing_nonce->get_error_data()['status'], 'Missing logged-in REST nonce cannot downgrade to guest access' );

$oversized = new Wsg7dRequest( $worksheet_route, array(), str_repeat( 'x', 1025 ) );
$size_result = $controller->check_request_size( null, null, $oversized );
wsg_7d_check( is_wp_error( $size_result ) && 400 === $size_result->get_error_data()['status'], 'Download request bodies are bounded' );

$test_output = ob_get_clean();
echo $test_output;
echo "Phase 7D download assertions: {$checks}\n";
