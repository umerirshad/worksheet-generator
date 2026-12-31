<?php
/** Phase 7C verified snapshot-to-PDF integration fixtures. @package WorksheetGenerator */

if ( 'cli' !== PHP_SAPI ) { exit( 2 ); }
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WSG_DIR', dirname( __DIR__ ) . '/' );
define( 'LOGGED_IN_COOKIE', 'wordpress_logged_in_phase7c_test' );
require_once __DIR__ . '/../includes/Autoloader.php';

function __( string $text, string $domain = '' ): string { return $text; }
function _n( string $single, string $plural, int $number, string $domain = '' ): string { return 1 === $number ? $single : $plural; }
function apply_filters( string $tag, $value, ...$args ) { return $value; }
function wp_salt( string $scheme = 'auth' ): string { return 'phase7c-isolated-salt-material-that-is-long-enough'; }
function wp_json_encode( $value ): string { return json_encode( $value ); }
function get_current_blog_id(): int { return 1; }
function get_current_user_id(): int { return 7; }
function wp_get_session_token(): string { return 'phase7c-isolated-session-token'; }
function is_user_logged_in(): bool { return false; }
function trailingslashit( string $path ): string { return rtrim( $path, '/\\' ) . '/'; }
function sanitize_key( string $value ): string { return strtolower( preg_replace( '/[^a-z0-9_-]/', '', $value ) ); }
final class WP_REST_Response {
	public function __construct( public array $data, public int $status, public array $headers ) {}
}

\WorksheetGenerator\Autoloader::register( dirname( __DIR__ ) . '/includes' );

final class Wsg7cMemoryAdmission extends \WorksheetGenerator\Infrastructure\ExportSnapshotAdmission {
	public ?\WorksheetGenerator\Infrastructure\ExportSnapshotRecord $record = null;

	public function reserve( \WorksheetGenerator\Export\OwnerContext $owner, int $request_started_at, ?int $now = null ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state(
			\WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::RESERVED,
			str_repeat( 'r', 16 )
		);
	}

	public function renew( string $reservation_id, int $now ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state(
			\WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::RESERVED,
			$reservation_id
		);
	}

	public function release( string $reservation_id, int $now ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state(
			\WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::RELEASED,
			$reservation_id
		);
	}

	public function finalize( string $reservation_id, callable $record_factory, int $now ): \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult {
		$this->record = $record_factory( $now );
		return \WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::state(
			\WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult::FINALIZED,
			$reservation_id,
			1
		);
	}
}

final class Wsg7cMemoryStore implements \WorksheetGenerator\Infrastructure\ExportSnapshotLookup {
	public function __construct( private \WorksheetGenerator\Infrastructure\ExportSnapshotRecord $record ) {}

	public function find_unexpired( string $reference_hash, int $now_utc ): \WorksheetGenerator\Infrastructure\ExportSnapshotStoreResult {
		if ( $now_utc < ( new DateTimeImmutable( $this->record->expires_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp() &&
			hash_equals( $this->record->reference_hash, $reference_hash ) ) {
			return \WorksheetGenerator\Infrastructure\ExportSnapshotStoreResult::found( $this->record );
		}
		return \WorksheetGenerator\Infrastructure\ExportSnapshotStoreResult::not_found_or_expired();
	}
}

$checks = 0;
function wsg_7c_check( bool $condition, string $label ): void {
	global $checks;
	++$checks;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL {$checks}: {$label}\n" );
		exit( 1 );
	}
	echo "PASS {$checks}: {$label}\n";
}

$output_dir = getenv( 'WSG_PHASE7C_PDF_DIR' );
if ( false !== $output_dir && ( ! is_string( $output_dir ) || ! is_dir( $output_dir ) || ! is_writable( $output_dir ) ) ) {
	fwrite( STDERR, "WSG_PHASE7C_PDF_DIR must name an existing writable directory.\n" );
	exit( 2 );
}

$keys = new \WorksheetGenerator\Export\KeyDerivation();
$owner = \WorksheetGenerator\Export\OwnerContext::guest( null, 1, $keys );
$_COOKIE['wsg_guest_owner'] = $owner->guest_cookie_value();

$scramble_draws = 0;
$registry = new \WorksheetGenerator\GeneratorRegistry();
$registry->register_defaults();
$registry->bind_module( new \WorksheetGenerator\Generators\WordScramble\WordScrambleGenerator(
	new \WorksheetGenerator\Domain\Generator\GeneratorCapabilities( $registry->get( 'word-scramble' ) ),
	static function ( int $min, int $max ) use ( &$scramble_draws ): int {
		++$scramble_draws;
		return random_int( $min, $max );
	}
) );
$registry->bind_module( new \WorksheetGenerator\Generators\WordSearch\WordSearchGenerator(
	new \WorksheetGenerator\Domain\Generator\GeneratorCapabilities( $registry->get( 'word-search' ) )
) );
$normalizer = new \WorksheetGenerator\Domain\Input\WorksheetInputNormalizer( $registry );
$snapshot_reference = new \WorksheetGenerator\Export\SnapshotReference( $keys );

$generate_scramble_preview = static function ( array $words, string $title ) use ( $normalizer, $registry, $keys ): array {
	$controller = new \WorksheetGenerator\Api\GenerationController(
		$normalizer,
		new \WorksheetGenerator\AuthorizationPolicy( $registry ),
		$registry,
		new \WorksheetGenerator\Application\GeneratorExecutionService(),
		new \WorksheetGenerator\Export\ScrambleGenerationReceipt( $keys )
	);
	$input = array(
		'generator_id' => 'word-scramble',
		'source_lines' => $words,
		'title' => $title,
		'theme_id' => 'botanical',
		'case_mode' => 'upper',
	);
	$request = new class( json_encode( $input ) ) {
		public function __construct( private string $body ) {}
		public function get_body(): string { return $this->body; }
	};
	$response = $controller->generate( $request );
	if ( ! $response instanceof WP_REST_Response || 200 !== $response->status ||
		! isset( $response->headers['X-WSG-Scramble-Receipt'] ) ) {
		throw new RuntimeException( 'The v1 Scramble preview did not return a signed generation receipt.' );
	}
	$tokens = array_column( $response->data['layout']['rows'], 'scrambled' );
	wsg_7c_check( count( $tokens ) === $response->data['item_count'], 'v1 preview returns the full generated Scramble arrangement' );
	return array( $tokens, $response->headers['X-WSG-Scramble-Receipt'] );
};

$create_snapshot = static function ( string $generator, array $words, array $config, string $paper, string $title, ?array $preview = null ) use ( $normalizer, $registry, $keys, $owner, $generate_scramble_preview, &$scramble_draws ): array {
	$admission = new Wsg7cMemoryAdmission();
	$service = new \WorksheetGenerator\Application\ExportSnapshotService(
		$normalizer,
		$registry,
		new \WorksheetGenerator\Application\GeneratorExecutionService(),
		$keys,
		$admission
	);
	$input = array(
		'generator_id' => $generator,
		'source_lines' => $words,
		'title' => $title,
		'theme_id' => 'botanical',
		'case_mode' => 'upper',
	);
	if ( 'word-search' === $generator ) {
		$input['generator_config'] = $config;
	}
	$preview_tokens = null;
	$receipt = null;
	if ( 'word-scramble' === $generator ) {
		$normalized = $normalizer->normalize( $input );
		if ( ! $normalized->is_valid() ) {
			throw new RuntimeException( 'The Scramble preview fixture did not validate.' );
		}
		$normalized_data = $normalized->get_data();
		$preview = $preview ?? $generate_scramble_preview( $words, $title );
		$preview_tokens = $preview[0];
		$receipt = $preview[1];
		$draws_before_snapshot = $scramble_draws;
		$receipt_verifier = new \WorksheetGenerator\Export\ScrambleGenerationReceipt( $keys );
		wsg_7c_check(
			$preview_tokens === $receipt_verifier->verify( $receipt, array_column( $normalized_data['entries'], 'token' ), $owner->site_id() ),
			'Signed generation receipt returns the exact v1 student tokens'
		);
		wsg_7c_check(
			null === $receipt_verifier->verify( $receipt, array( 'NOTTHEINPUT' ), $owner->site_id() ),
			'Signed generation receipt cannot be reused with different source entries'
		);
		$last_character = substr( $receipt, -1 );
		$tampered_receipt = substr( $receipt, 0, -1 ) . ( 'A' === $last_character ? 'B' : 'A' );
		wsg_7c_check(
			null === $receipt_verifier->verify( $tampered_receipt, array_column( $normalized_data['entries'], 'token' ), $owner->site_id() ),
			'Signed generation receipt rejects signature tampering'
		);
		wsg_7c_check(
			null === $receipt_verifier->verify( $receipt, array_column( $normalized_data['entries'], 'token' ), $owner->site_id(), time() + 1801 ),
			'Signed generation receipt expires after its bounded lifetime'
		);
		wsg_7c_check(
			null === $receipt_verifier->verify(
				$receipt,
				array_column( $normalized_data['entries'], 'token' ),
				$owner->site_id() + 1
			),
			'Scramble generation receipt is bound to the current site'
		);
	}
	$result = $service->create( $input, array( 'paper' => $paper ), $owner, $receipt );
	if ( 'word-scramble' === $generator ) {
		wsg_7c_check( $draws_before_snapshot === $scramble_draws, 'Snapshot creation does not invoke the Scramble randomizer again' );
	}
	if ( \WorksheetGenerator\Application\ExportSnapshotResult::CREATED !== $result->state ||
		! $admission->record instanceof \WorksheetGenerator\Infrastructure\ExportSnapshotRecord ) {
		throw new RuntimeException( 'The Phase 7C fixture snapshot was not created: ' . $result->state . ' ' . json_encode( $result->errors ) );
	}
	if ( null !== $preview_tokens ) {
		$payload = ( new \WorksheetGenerator\Export\CanonicalJson() )->decode( $admission->record->payload_json );
		$stored_tokens = array_column( $payload['puzzle']['rows'], 'scrambled' );
		wsg_7c_check( $preview_tokens === $stored_tokens, 'Verified snapshot preserves every exact generated Scramble token in order' );
	}
	return array( $result->reference, $admission->record, $preview_tokens );
};

$make_export = static function ( \WorksheetGenerator\Infrastructure\ExportSnapshotRecord $record ) use ( $keys, $snapshot_reference, $normalizer, $registry ): \WorksheetGenerator\Application\PdfExportService {
	$verifier = new \WorksheetGenerator\Application\ExportSnapshotService(
		$normalizer,
		$registry,
		new \WorksheetGenerator\Application\GeneratorExecutionService(),
		$keys
	);
	$resolved_owner = ( new \WorksheetGenerator\Export\CurrentOwnerContextResolver( $keys ) )->resolve();
	wsg_7c_check( null !== $resolved_owner && hash_equals( $record->owner_hash, $resolved_owner->owner_hash() ), 'Retrieval derives the same owner from the current guest cookie' );
	$created = ( new DateTimeImmutable( $record->created_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	$expires = ( new DateTimeImmutable( $record->expires_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	wsg_7c_check( $created <= time() && time() < $expires && 1800 === $expires - $created, 'Fixture snapshot is within its exact stored expiry window' );
	wsg_7c_check( ( new \WorksheetGenerator\Export\SnapshotIntegrity( $keys ) )->verify( $record, 1 ), 'Fixture snapshot MAC is valid for this site' );
	$verified_payload = $verifier->verify_record( $record, $resolved_owner, time() );
	wsg_7c_check( null !== $verified_payload, 'Fixture snapshot passes the existing expiry, owner, MAC, and payload verifier' );
	$retrieval = new \WorksheetGenerator\Application\ExportSnapshotRetrievalService(
		$verifier,
		new Wsg7cMemoryStore( $record ),
		$snapshot_reference,
		new \WorksheetGenerator\Export\CurrentOwnerContextResolver( $keys )
	);
	return new \WorksheetGenerator\Application\PdfExportService(
		$retrieval,
		new \WorksheetGenerator\Pdf\PdfRenderer(),
		new \WorksheetGenerator\Pdf\PaginationPlanner()
	);
};

$scramble_words = array(
	'Maple Tree', 'Silver Moon', 'Bright Star', 'Golden Apple', 'Quiet River',
	'Happy Garden', 'Orange Basket', 'Winter Cabin', 'Clever Rabbit', 'Purple Flower',
	'Green Valley', 'Morning Cloud', 'The Quick Brown Fox', 'Paper Lantern', 'Mountain Path',
	'Fresh Lemon', 'Curious Bird', 'Ocean Breeze', 'Warm Blanket', str_repeat( 'W', 28 ) . 'AB',
);
$search_words = array( 'Maple', 'River', 'Planet', 'Orchid', 'Sunset', 'Garden', 'Pocket', 'Silver', 'Candle', 'Winter', 'Basket', 'Cloud', 'Bridge', 'Market', 'Bird', 'Music', 'School' );

$scramble_fixture = $create_snapshot(
	'word-scramble',
	$scramble_words,
	array(),
	'letter',
	'Scramble Max',
	$generate_scramble_preview( $scramble_words, 'Scramble Max' )
);
$six_words = array_slice( $scramble_words, 0, 6 );
$scramble_six_fixture = $create_snapshot( 'word-scramble', $six_words, array(), 'letter', 'Six Scrambles', $generate_scramble_preview( $six_words, 'Six Scrambles' ) );
$eight_words = array_slice( $scramble_words, 0, 8 );
$scramble_eight_fixture = $create_snapshot( 'word-scramble', $eight_words, array(), 'letter', 'Eight Scrambles', $generate_scramble_preview( $eight_words, 'Eight Scrambles' ) );
$search_fixture = $create_snapshot(
	'word-search',
	$search_words,
	array( 'rows' => 20, 'columns' => 20, 'diagonals' => true ),
	'a4',
	'Search Max'
);

$workspace = \WorksheetGenerator\Pdf\PrivateWorkspace::create();
$workspace_path = $workspace->directory();
$workspace_mode = fileperms( $workspace_path ) & 0777;
$cache_mode = fileperms( $workspace->font_cache() ) & 0777;
$workspace->cleanup();
wsg_7c_check( 0700 === $workspace_mode && 0700 === $cache_mode && ! file_exists( $workspace_path ), 'Private temporary and font-cache directories are mode 0700 and cleaned' );

$renderer = new \WorksheetGenerator\Pdf\PdfRenderer();
$resource_rejected = true;
foreach ( array(
	'<html><body><img src="https://example.invalid/a.png"></body></html>',
	'<html><body><img src="file:///etc/passwd"></body></html>',
	'<html><head><style>body{background-image:url(file:///etc/passwd)}</style></head></html>',
) as $resource_html ) {
	try {
		$renderer->render( $resource_html, \WorksheetGenerator\Domain\Export\Paper::LETTER, 1 );
		$resource_rejected = false;
	} catch ( InvalidArgumentException $exception ) {
	}
}
wsg_7c_check( $resource_rejected, 'Renderer rejects remote and arbitrary local resources before invoking Dompdf' );

$scramble_export = $make_export( $scramble_fixture[1] );
$scramble_six_export = $make_export( $scramble_six_fixture[1] );
$scramble_eight_export = $make_export( $scramble_eight_fixture[1] );
$search_export = $make_export( $search_fixture[1] );
$render_workspaces_before = glob( sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wsg-pdf-*' ) ?: array();
$output_before = ob_get_level();
ob_start();
$scramble_student = $scramble_export->student( $scramble_fixture[0] );
$scramble_teacher = $scramble_export->teacher( $scramble_fixture[0] );
$scramble_six_student = $scramble_six_export->student( $scramble_six_fixture[0] );
$scramble_six_teacher = $scramble_six_export->teacher( $scramble_six_fixture[0] );
$scramble_eight_student = $scramble_eight_export->student( $scramble_eight_fixture[0] );
$scramble_eight_teacher = $scramble_eight_export->teacher( $scramble_eight_fixture[0] );
$search_student = $search_export->student( $search_fixture[0] );
$search_teacher = $search_export->teacher( $search_fixture[0] );
$captured_output = ob_get_clean();
$render_workspaces_after = glob( sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wsg-pdf-*' ) ?: array();
sort( $render_workspaces_before, SORT_STRING );
sort( $render_workspaces_after, SORT_STRING );
wsg_7c_check( '' === $captured_output && ob_get_level() === $output_before, 'PDF generation emits no output and preserves caller output buffering' );
wsg_7c_check( $render_workspaces_before === $render_workspaces_after, 'Renderer removes every private workspace after successful generation' );
wsg_7c_check( 2 === $scramble_student->page_count && 2 === $scramble_teacher->page_count, 'Scramble student and teacher PDFs share two planned page ranges' );
wsg_7c_check( 2 === $search_student->page_count && 2 === $search_teacher->page_count, 'Search student and teacher PDFs share two planned page ranges' );
wsg_7c_check( 612.0 === $scramble_student->page_width_points && 792.0 === $scramble_student->page_height_points, 'Scramble output has Letter portrait page dimensions' );
wsg_7c_check( abs( 595.276 - $search_student->page_width_points ) < 0.1 && abs( 841.89 - $search_student->page_height_points ) < 0.1, 'Search output has A4 portrait page dimensions' );
wsg_7c_check( 'scramble-max-word-scramble-worksheet.pdf' === $scramble_student->filename && 'scramble-max-word-scramble-answer-key.pdf' === $scramble_teacher->filename, 'Scramble filenames reuse the validated PdfFilename contract' );
wsg_7c_check( 'search-max-word-search-worksheet.pdf' === $search_student->filename && 'search-max-word-search-answer-key.pdf' === $search_teacher->filename, 'Search filenames reuse the validated PdfFilename contract' );
wsg_7c_check( $scramble_student->bytes !== $scramble_teacher->bytes && $search_student->bytes !== $search_teacher->bytes, 'Student and teacher artifacts are independently rendered' );
wsg_7c_check(
	1 === $scramble_six_student->page_count && 1 === $scramble_six_teacher->page_count &&
	1 === $scramble_eight_student->page_count && 1 === $scramble_eight_teacher->page_count &&
	2 === $scramble_student->page_count && 2 === $scramble_teacher->page_count,
	'Six-, eight-, and twenty-entry Scramble PDFs retain planned pagination'
);

if ( is_string( $output_dir ) ) {
	foreach ( array(
		'scramble-student' => $scramble_student,
		'scramble-teacher' => $scramble_teacher,
		'scramble-six-student' => $scramble_six_student,
		'scramble-six-teacher' => $scramble_six_teacher,
		'scramble-eight-student' => $scramble_eight_student,
		'scramble-eight-teacher' => $scramble_eight_teacher,
		'search-student' => $search_student,
		'search-teacher' => $search_teacher,
	) as $name => $pdf ) {
		$written = file_put_contents( $output_dir . DIRECTORY_SEPARATOR . $name . '.pdf', $pdf->bytes, LOCK_EX );
		if ( false === $written || $written !== strlen( $pdf->bytes ) ) {
			throw new RuntimeException( 'A generated PDF fixture could not be written for inspection.' );
		}
	}
	$expected = array(
		'six' => $scramble_six_fixture[2],
		'eight' => $scramble_eight_fixture[2],
		'twenty' => $scramble_fixture[2],
		'answers_six' => array_slice( $scramble_words, 0, 6 ),
		'answers_eight' => array_slice( $scramble_words, 0, 8 ),
		'answers_twenty' => $scramble_words,
	);
	$written = file_put_contents(
		$output_dir . DIRECTORY_SEPARATOR . 'scramble-expected.json',
		json_encode( $expected, JSON_THROW_ON_ERROR ),
		LOCK_EX
	);
	if ( false === $written ) {
		throw new RuntimeException( 'Scramble PDF expectations could not be written for inspection.' );
	}
}

echo "Phase 7C PDF assertions: {$checks}\n";
if ( is_string( $output_dir ) ) {
	echo "PDF inspection directory: {$output_dir}\n";
}
