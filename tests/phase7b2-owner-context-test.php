<?php
/** Isolated owner-context, key separation, and CSRF proof contracts. @package WorksheetGenerator */

namespace {
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}

	define( 'ABSPATH', __DIR__ . '/' );
	define( 'LOGGED_IN_COOKIE', 'wordpress_logged_in_test' );

	$GLOBALS['wsg_owner_test_salt'] = 'isolated-test-salt-material-not-a-site-secret';
	$GLOBALS['wsg_owner_test_blog_id'] = 3;
	$GLOBALS['wsg_owner_test_user_id'] = 41;
	$GLOBALS['wsg_owner_test_session'] = 'isolated-session-token-for-test-only';
	$GLOBALS['wsg_owner_test_logged_in'] = false;
	$GLOBALS['wsg_owner_test_actions'] = array();
	$GLOBALS['wsg_owner_test_filters'] = array();
	$GLOBALS['wsg_owner_test_routes'] = array();
	$GLOBALS['wsg_owner_test_translation_calls'] = 0;
	$GLOBALS['wsg_owner_test_init_done'] = false;
	$GLOBALS['wsg_owner_test_cookie_headers'] = array();

	function wsg_owner_assert( bool $condition, string $label ): void {
		if ( ! $condition ) {
			fwrite( STDERR, "FAIL: {$label}\n" );
			exit( 1 );
		}
		echo "PASS: {$label}\n";
	}

	function add_action( string $tag, $callback ): void {
		$GLOBALS['wsg_owner_test_actions'][ $tag ][] = $callback;
	}

	function add_filter( string $tag, $callback, int $priority = 10, int $accepted_args = 1 ): void {
		$GLOBALS['wsg_owner_test_filters'][ $tag ][] = array( $callback, $priority, $accepted_args );
	}

	function do_action( string $tag ): void {
		if ( 'init' === $tag ) {
			$GLOBALS['wsg_owner_test_init_done'] = true;
		}
		foreach ( $GLOBALS['wsg_owner_test_actions'][ $tag ] ?? array() as $callback ) {
			call_user_func( $callback );
		}
	}

	function register_rest_route( string $namespace, string $route, array $args ): bool {
		$GLOBALS['wsg_owner_test_routes'][] = array( $namespace, $route, $args );
		return true;
	}

	function wp_salt( string $scheme = 'auth' ): string {
		return $GLOBALS['wsg_owner_test_salt'];
	}

	function home_url( string $path = '/' ): string {
		return 'https://example.test/site' . $path;
	}

	function rest_url( string $path = '' ): string {
		return 'https://example.test/site/wp-json/' . ltrim( $path, '/' );
	}

	function get_current_blog_id(): int {
		return $GLOBALS['wsg_owner_test_blog_id'];
	}

	function get_current_user_id(): int {
		return $GLOBALS['wsg_owner_test_user_id'];
	}

	function is_user_logged_in(): bool {
		return $GLOBALS['wsg_owner_test_logged_in'];
	}

	function wp_get_session_token(): string {
		return $GLOBALS['wsg_owner_test_session'];
	}

	function __( string $text, string $domain = '' ): string {
		++$GLOBALS['wsg_owner_test_translation_calls'];
		return $text;
	}

	final class WsgOwnerTestRequest {
		private array $headers;

		public function __construct( private string $body = '', array $headers = array(), private string $route = '/worksheet-generator/v2/owner-context', private string $method = 'POST' ) {
			$this->headers = array_change_key_case( $headers, CASE_LOWER );
		}

		public function get_body(): string {
			return $this->body;
		}

		public function get_header( string $name ) {
			return $this->headers[ strtolower( $name ) ] ?? null;
		}

		public function get_route(): string {
			return $this->route;
		}

		public function get_method(): string {
			return $this->method;
		}
	}

	class WP_Error {
		public function __construct( public string $code, private string $message, public array $data = array() ) {}

		public function get_error_message(): string {
			return $this->message;
		}
	}

	class WP_REST_Response {
		public function __construct( private array $data, public int $status = 200, public array $headers = array() ) {}

		public function get_data(): array {
			return $this->data;
		}

		public function header( string $name, string $value ): void {
			$this->headers[ $name ] = $value;
		}
	}

	final class WsgOwnerTestRestServer {
		public array $headers = array();

		public function remove_header( string $name ): void {
			foreach ( array_keys( $this->headers ) as $key ) {
				if ( 0 === strcasecmp( $key, $name ) ) {
					unset( $this->headers[ $key ] );
				}
			}
		}
	}
}

namespace WorksheetGenerator\Export {
	require __DIR__ . '/../includes/Export/KeyDerivation.php';
	require __DIR__ . '/../includes/Export/OwnerContext.php';
	require __DIR__ . '/../includes/Export/CsrfProof.php';
}

namespace WorksheetGenerator\Api {
	require __DIR__ . '/../includes/Api/OwnerContextController.php';
}

namespace {
	use WorksheetGenerator\Api\OwnerContextController;
	use WorksheetGenerator\Export\CsrfProof;
	use WorksheetGenerator\Export\KeyDerivation;
	use WorksheetGenerator\Export\OwnerContext;

	$keys = new KeyDerivation();
	$key_guest = $keys->derive( 'guest-owner' );
	$key_csrf = $keys->derive( 'csrf-proof' );
	wsg_owner_assert( 32 === strlen( $key_guest ) && hash_equals( $key_guest, $keys->derive( 'guest-owner' ) ), 'Purpose key derivation is 256-bit and stable for the same salts' );
	wsg_owner_assert( ! hash_equals( $key_guest, $key_csrf ), 'Guest-owner and CSRF purposes derive different keys' );
	try {
		$keys->derive( 'unknown-purpose' );
		wsg_owner_assert( false, 'Unknown key purpose fails closed' );
	} catch ( \InvalidArgumentException $exception ) {
		wsg_owner_assert( false === strpos( $exception->getMessage(), $GLOBALS['wsg_owner_test_salt'] ), 'Unknown-purpose failure does not expose salt material' );
	}

	$secret = random_bytes( 32 );
	$cookie = OwnerContext::encode_cookie( $secret );
	$owner = OwnerContext::guest( $cookie, 3, $keys );
	$owner_again = OwnerContext::guest( $cookie, 3, $keys );
	$owner_other_site = OwnerContext::guest( $cookie, 4, $keys );
	wsg_owner_assert( 'guest' === $owner->owner_type() && hash_equals( $owner->owner_hash(), $owner_again->owner_hash() ), 'Guest refresh preserves the owner digest for the same site and cookie' );
	wsg_owner_assert( ! hash_equals( $owner->owner_hash(), $owner_other_site->owner_hash() ), 'Guest owner digest is bound to the current site' );
	wsg_owner_assert( $cookie === $owner->guest_cookie_value() && false === strpos( json_encode( $owner ), $cookie ), 'Valid guest cookie value is preserved but omitted from JSON serialization' );
	$rotated_owner = OwnerContext::guest( $cookie, 3, $keys, true );
	wsg_owner_assert( ! hash_equals( $owner->owner_hash(), $rotated_owner->owner_hash() ), 'Explicit rotation creates an owner context with a different digest' );
	$invalid_cookie_owner = OwnerContext::guest( 'malformed', 3, $keys );
	wsg_owner_assert( ! hash_equals( $owner->owner_hash(), $invalid_cookie_owner->owner_hash() ), 'Malformed guest cookie is replaced with a fresh owner context' );

	$GLOBALS['wsg_owner_test_logged_in'] = true;
	$user_owner = OwnerContext::current_user( $keys );
	$token = $GLOBALS['wsg_owner_test_session'];
	$GLOBALS['wsg_owner_test_session'] = 'rotated-isolated-session-token';
	$rotated_session_owner = OwnerContext::current_user( $keys );
	$GLOBALS['wsg_owner_test_session'] = $token;
	$GLOBALS['wsg_owner_test_blog_id'] = 4;
	$other_site_user_owner = OwnerContext::current_user( $keys );
	$GLOBALS['wsg_owner_test_blog_id'] = 3;
	wsg_owner_assert( 'user' === $user_owner->owner_type() && null === $user_owner->guest_cookie_value(), 'Logged-in owner context does not create a guest cookie' );
	wsg_owner_assert( ! hash_equals( $user_owner->owner_hash(), $rotated_session_owner->owner_hash() ) && ! hash_equals( $user_owner->owner_hash(), $other_site_user_owner->owner_hash() ), 'Logged-in owner digest binds the exact session token and site' );
	wsg_owner_assert( false === strpos( serialize( $user_owner ), $token ), 'Raw logged-in session token is not retained in the owner context' );
	$GLOBALS['wsg_owner_test_session'] = '';
	try {
		OwnerContext::current_user( $keys );
		wsg_owner_assert( false, 'Empty logged-in session token fails closed' );
	} catch ( \RuntimeException $exception ) {
		wsg_owner_assert( false === strpos( $exception->getMessage(), $token ), 'Empty-session failure does not disclose session material' );
	}
	$GLOBALS['wsg_owner_test_session'] = $token;
	$GLOBALS['wsg_owner_test_logged_in'] = false;

	$csrf = new CsrfProof( $keys );
	$issued_at = time();
	$proof = $csrf->issue( $owner, $issued_at );
	wsg_owner_assert( $csrf->verify( $proof, $owner, $issued_at ), 'CSRF proof verifies against its guest owner context' );
	wsg_owner_assert( ! $csrf->verify( $proof, $owner_other_site, $issued_at ), 'CSRF proof cannot move across sites or owner digests' );
	wsg_owner_assert( ! $csrf->verify( $proof, $owner, $issued_at + 1800 ), 'CSRF proof expires at its exact expiry boundary' );
	wsg_owner_assert( $csrf->verify( $csrf->issue( $owner, $issued_at + 60 ), $owner, $issued_at ), 'CSRF proof permits at most 60 seconds of future clock skew' );
	wsg_owner_assert( ! $csrf->verify( $csrf->issue( $owner, $issued_at + 61 ), $owner, $issued_at ), 'CSRF proof rejects more than 60 seconds of future clock skew' );
	$proof_binary = base64_decode( strtr( $proof, '-_', '+/' ) . '==', true );
	$wrong_version_proof = rtrim( strtr( base64_encode( "\0\0\0\2" . substr( $proof_binary, 4 ) ), '+/', '-_' ), '=' );
	wsg_owner_assert( ! $csrf->verify( $wrong_version_proof, $owner, $issued_at ), 'CSRF proof version is authenticated by the MAC' );
	$wrong_mac_proof = substr( $proof, 0, -1 ) . ( 'A' === substr( $proof, -1 ) ? 'B' : 'A' );
	wsg_owner_assert( ! $csrf->verify( $wrong_mac_proof, $owner, $issued_at ), 'CSRF proof MAC tampering fails verification' );

	$controller = new OwnerContextController(
		$keys,
		static function ( string $header ): void {
			$GLOBALS['wsg_owner_test_cookie_headers'][] = $header;
		}
	);
	$controller->register_hooks();
	wsg_owner_assert( 0 === $GLOBALS['wsg_owner_test_translation_calls'], 'Controller hook registration makes no translation calls before init' );
	wsg_owner_assert( 1 === count( $GLOBALS['wsg_owner_test_filters']['rest_post_dispatch'] ) && 1 === count( $GLOBALS['wsg_owner_test_filters']['rest_pre_serve_request'] ), 'Registers response-cache and late CORS filters' );
	do_action( 'init' );
	do_action( 'rest_api_init' );
	wsg_owner_assert( 1 === count( $GLOBALS['wsg_owner_test_routes'] ), 'Registers the v2 owner-context route after REST initialization' );
	$route = $GLOBALS['wsg_owner_test_routes'][0];
	wsg_owner_assert( 'worksheet-generator/v2' === $route[0] && '/owner-context' === $route[1] && 'POST' === $route[2]['methods'] && isset( $route[2]['permission_callback'] ), 'Owner-context endpoint is POST-only with an explicit permission callback' );

	$origin_headers = array( 'origin' => 'https://example.test' );
	$first_request = new WsgOwnerTestRequest( '', $origin_headers );
	wsg_owner_assert( true === $controller->permission_callback( $first_request ), 'Same-origin HTTPS guest request is accepted' );
	ob_start();
	$first_response = $controller->establish( $first_request );
	$unexpected_output = ob_get_clean();
	wsg_owner_assert( '' === $unexpected_output && $first_response instanceof WP_REST_Response, 'Successful owner-context response emits no output or diagnostics' );
	$first_data = $first_response->get_data();
	$first_cookie_header = end( $GLOBALS['wsg_owner_test_cookie_headers'] );
	preg_match( '/\Awsg_guest_owner=([A-Za-z0-9_-]{43});/', $first_cookie_header, $cookie_match );
	$issued_cookie = $cookie_match[1] ?? '';
	$issued_owner = OwnerContext::guest( $issued_cookie, 3, $keys );
	wsg_owner_assert( 200 === $first_response->status && 1800 === $first_data['expires_in'] && ! isset( $first_data['csrf_proof'] ), 'First-use JSON contains only the proof lifetime, not the proof' );
	wsg_owner_assert( '' !== $issued_cookie && 32 === strlen( base64_decode( strtr( $issued_cookie, '-_', '+/' ) . '=', true ) ), 'Guest owner secret is a 256-bit cookie value' );
	wsg_owner_assert( false !== strpos( $first_cookie_header, 'Max-Age=1800; Path=/site/wp-json/worksheet-generator/v2/; Secure; HttpOnly; SameSite=Strict' ) && false === stripos( $first_cookie_header, 'Domain=' ), 'Cookie uses fixed lifetime, narrow host-only path, Secure, HttpOnly, and Strict attributes' );
	$first_proof = $first_response->headers['X-WSG-CSRF-Proof'] ?? '';
	wsg_owner_assert( '' !== $first_proof && false !== $csrf->verify( $first_proof, $issued_owner, time() ), 'Dedicated response header carries a proof bound to the issued guest cookie' );
	$first_json = json_encode( $first_data );
	wsg_owner_assert( false === strpos( $first_json, $issued_cookie ) && false === strpos( $first_json, $first_proof ), 'Owner cookie and CSRF proof are absent from response JSON' );
	wsg_owner_assert( 'private, no-store' === $first_response->headers['Cache-Control'] && ! isset( $first_data['owner_secret'] ), 'Owner-context response disables caching and includes no owner secret' );
	$error_response = new WP_REST_Response( array( 'code' => 'wsg_owner_context_unavailable' ), 403 );
	$cached_error = $controller->set_v2_private_cache_header( $error_response, null, $first_request );
	wsg_owner_assert( 'private, no-store' === $cached_error->headers['Cache-Control'], 'V2 error responses are also private and no-store' );

	$v2_error_request = new WsgOwnerTestRequest( '', $origin_headers, '/worksheet-generator/v2/owner-context', 'OPTIONS' );
	$v2_server = new WsgOwnerTestRestServer();
	$v2_server->headers = array(
		'Access-Control-Allow-Origin'      => 'https://attacker.test',
		'Access-Control-Allow-Credentials' => 'true',
		'Access-Control-Allow-Methods'     => 'OPTIONS, POST',
		'Access-Control-Allow-Headers'     => 'Content-Type',
		'Access-Control-Expose-Headers'    => 'X-WSG-CSRF-Proof',
		'Vary'                             => 'Origin',
	);
	$served = $controller->remove_v2_core_cors_headers( false, $error_response, $v2_error_request, $v2_server );
	wsg_owner_assert( false === $served && ! isset( $v2_server->headers['Access-Control-Allow-Origin'], $v2_server->headers['Access-Control-Allow-Credentials'], $v2_server->headers['Access-Control-Allow-Methods'] ), 'V2 OPTIONS/error preflight removes all three core CORS permission headers' );
	wsg_owner_assert( isset( $v2_server->headers['Access-Control-Allow-Headers'], $v2_server->headers['Access-Control-Expose-Headers'], $v2_server->headers['Vary'] ), 'V2 filtering preserves unrelated response headers' );
	$other_route_headers = new WsgOwnerTestRestServer();
	$other_route_headers->headers = array( 'Access-Control-Allow-Origin' => 'https://other.test', 'Access-Control-Allow-Credentials' => 'true', 'Access-Control-Allow-Methods' => 'GET' );
	$controller->remove_v2_core_cors_headers( false, $error_response, new WsgOwnerTestRequest( '', array(), '/worksheet-generator/v1/generate', 'OPTIONS' ), $other_route_headers );
	$controller->remove_v2_core_cors_headers( false, $error_response, new WsgOwnerTestRequest( '', array(), '/wp/v2/posts', 'OPTIONS' ), $other_route_headers );
	wsg_owner_assert( isset( $other_route_headers->headers['Access-Control-Allow-Origin'], $other_route_headers->headers['Access-Control-Allow-Credentials'], $other_route_headers->headers['Access-Control-Allow-Methods'] ), 'V1 and unrelated REST routes retain their CORS headers' );
	$v1_error = new WP_REST_Response( array( 'code' => 'wsg_v1_error' ), 403 );
	$controller->set_v2_private_cache_header( $v1_error, null, new WsgOwnerTestRequest( '', array(), '/worksheet-generator/v1/generate' ) );
	wsg_owner_assert( ! isset( $v1_error->headers['Cache-Control'] ), 'V2 private cache override does not affect v1 responses' );

	$_COOKIE = array( 'wsg_guest_owner' => $issued_cookie );
	$refresh_request = new WsgOwnerTestRequest( '{}', array_merge( $origin_headers, array( 'content-type' => 'application/json' ) ) );
	$refresh_response = $controller->establish( $refresh_request );
	$refresh_data = $refresh_response->get_data();
	$refresh_cookie_header = end( $GLOBALS['wsg_owner_test_cookie_headers'] );
	wsg_owner_assert( $issued_cookie === ( preg_match( '/\Awsg_guest_owner=([A-Za-z0-9_-]{43});/', $refresh_cookie_header, $refresh_match ) ? $refresh_match[1] : '' ), 'Refresh preserves and reissues the stable guest cookie' );
	$refresh_proof = $refresh_response->headers['X-WSG-CSRF-Proof'] ?? '';
	wsg_owner_assert( $refresh_proof !== $first_proof && $csrf->verify( $refresh_proof, $issued_owner, time() ), 'Refresh returns a fresh header proof bound to the same owner' );

	$rotate_request = new WsgOwnerTestRequest( '{ "rotate" : true }', array_merge( $origin_headers, array( 'content-type' => 'application/json; charset=utf-8' ) ) );
	$rotate_response = $controller->establish( $rotate_request );
	$rotate_data = $rotate_response->get_data();
	$rotate_cookie_header = end( $GLOBALS['wsg_owner_test_cookie_headers'] );
	preg_match( '/\Awsg_guest_owner=([A-Za-z0-9_-]{43});/', $rotate_cookie_header, $rotate_match );
	$rotated_cookie = $rotate_match[1] ?? '';
	$rotated_context = OwnerContext::guest( $rotated_cookie, 3, $keys );
	$rotated_proof = $rotate_response->headers['X-WSG-CSRF-Proof'] ?? '';
	wsg_owner_assert( '' !== $rotated_cookie && $rotated_cookie !== $issued_cookie && $csrf->verify( $rotated_proof, $rotated_context, time() ), 'Explicit rotate produces and proves a fresh owner cookie' );
	wsg_owner_assert( ! $csrf->verify( $first_proof, $rotated_context, time() ), 'Rotation invalidates proof binding to the prior owner context' );

	$header_count = count( $GLOBALS['wsg_owner_test_cookie_headers'] );
	$cross_site_rotate = new WsgOwnerTestRequest( '{"rotate":true}', array( 'origin' => 'https://attacker.test', 'content-type' => 'application/json', 'referer' => 'https://example.test/site/', 'x-forwarded-host' => 'example.test' ) );
	$cross_site_result = $controller->permission_callback( $cross_site_rotate );
	wsg_owner_assert( $cross_site_result instanceof WP_Error && 403 === $cross_site_result->data['status'] && $header_count === count( $GLOBALS['wsg_owner_test_cookie_headers'] ), 'Cross-site rotation is rejected before changing the cookie' );
	$missing_origin = new WsgOwnerTestRequest( '{"rotate":true}', array( 'content-type' => 'application/json', 'referer' => 'https://example.test/site/' ) );
	wsg_owner_assert( $controller->permission_callback( $missing_origin ) instanceof WP_Error, 'Referer is not a fallback when Origin is absent' );
	$null_origin = new WsgOwnerTestRequest( '', array( 'origin' => 'null' ) );
	$malformed_origin = new WsgOwnerTestRequest( '', array( 'origin' => 'https://example.test/path' ) );
	wsg_owner_assert( $controller->permission_callback( $null_origin ) instanceof WP_Error && $controller->permission_callback( $malformed_origin ) instanceof WP_Error, 'Null and malformed Origin values are rejected' );
	$fetch_cross_site = new WsgOwnerTestRequest( '', array_merge( $origin_headers, array( 'sec-fetch-site' => 'cross-site' ) ) );
	wsg_owner_assert( $controller->permission_callback( $fetch_cross_site ) instanceof WP_Error, 'Cross-site Fetch Metadata is supplementary rejection evidence' );
	$proxy_header_request = new WsgOwnerTestRequest( '', array_merge( $origin_headers, array( 'x-forwarded-host' => 'attacker.test', 'x-forwarded-proto' => 'http' ) ) );
	wsg_owner_assert( true === $controller->permission_callback( $proxy_header_request ), 'Proxy headers do not alter configured-origin validation' );

	$invalid_bodies = array( '{"rotate":false}', '{"rotate":true,"rotate":true}', '{"unknown":true}', '[]', 'null' );
	$invalid_rejected = true;
	foreach ( $invalid_bodies as $body ) {
		$invalid_request = new WsgOwnerTestRequest( $body, array_merge( $origin_headers, array( 'content-type' => 'application/json' ) ) );
		if ( ! $controller->permission_callback( $invalid_request ) instanceof WP_Error ) {
			$invalid_rejected = false;
		}
	}
	wsg_owner_assert( $invalid_rejected, 'Unknown fields, duplicate fields, and non-true rotate values are rejected' );
	$oversized_request = new WsgOwnerTestRequest( str_repeat( ' ', 1025 ), array_merge( $origin_headers, array( 'content-type' => 'application/json' ) ) );
	$wrong_content_request = new WsgOwnerTestRequest( '{}', array_merge( $origin_headers, array( 'content-type' => 'text/plain' ) ) );
	wsg_owner_assert( $controller->permission_callback( $oversized_request ) instanceof WP_Error && $controller->permission_callback( $wrong_content_request ) instanceof WP_Error, 'Oversized and non-JSON request bodies are rejected' );

	$_COOKIE = array( LOGGED_IN_COOKIE => 'private-invalid-nonce-cookie' );
	$GLOBALS['wsg_owner_test_logged_in'] = false;
	$logged_cookie_without_nonce = new WsgOwnerTestRequest( '', $origin_headers );
	$logged_cookie_result = $controller->permission_callback( $logged_cookie_without_nonce );
	wsg_owner_assert( $logged_cookie_result instanceof WP_Error && 403 === $logged_cookie_result->data['status'], 'Logged-in cookie without a valid REST nonce cannot downgrade to guest ownership' );
	wsg_owner_assert( false === strpos( $logged_cookie_result->get_error_message(), 'private-invalid-nonce-cookie' ) && $header_count === count( $GLOBALS['wsg_owner_test_cookie_headers'] ), 'Invalid logged-in cookie is absent from errors and causes no guest cookie' );
	$GLOBALS['wsg_owner_test_logged_in'] = true;
	$logged_in_with_nonce = $controller->permission_callback( $logged_cookie_without_nonce );
	wsg_owner_assert( $logged_in_with_nonce instanceof WP_Error && 403 === $logged_in_with_nonce->data['status'], 'Authenticated users do not receive a guest owner context' );
	$GLOBALS['wsg_owner_test_logged_in'] = false;
	$_COOKIE = array();

	$secret_before_failure = $GLOBALS['wsg_owner_test_salt'];
	$GLOBALS['wsg_owner_test_salt'] = '';
	$fail_closed_response = $controller->establish( new WsgOwnerTestRequest( '', $origin_headers ) );
	$GLOBALS['wsg_owner_test_salt'] = $secret_before_failure;
	wsg_owner_assert( $fail_closed_response instanceof WP_Error && 503 === $fail_closed_response->data['status'], 'Unavailable key material fails closed with a generic error' );
	wsg_owner_assert( false === strpos( $fail_closed_response->get_error_message(), $secret_before_failure ) && $header_count === count( $GLOBALS['wsg_owner_test_cookie_headers'] ), 'Key failure exposes no secret and emits no cookie' );
	$throwing_controller = new OwnerContextController(
		$keys,
		static function ( string $header ): void {
			throw new \RuntimeException( 'private cookie header: ' . $header );
		}
	);
	ob_start();
	$throwing_response = $throwing_controller->establish( new WsgOwnerTestRequest( '', $origin_headers ) );
	$throwing_output = ob_get_clean();
	wsg_owner_assert( $throwing_response instanceof WP_Error && '' === $throwing_output, 'Cookie-emitter exception is contained without output' );
	wsg_owner_assert( false === strpos( $throwing_response->get_error_message(), 'wsg_guest_owner=' ), 'Cookie-emitter exception text cannot leak into errors' );

	echo "All Phase 7B.2 Milestone 2 owner-context checks passed.\n";
}
