<?php
/** Safe application result for snapshot creation. @package WorksheetGenerator */

namespace WorksheetGenerator\Application;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportSnapshotResult {
	public const CREATED = 'created';
	public const INVALID = 'invalid';
	public const SEARCH_NO_FIT = 'search_no_fit';
	public const SEARCH_EXHAUSTED = 'search_exhausted';
	public const RATE_LIMITED = 'rate_limited';
	public const UNAVAILABLE = 'unavailable';
	public const FAILED = 'failed';

	private function __construct(
		public readonly string $state,
		public readonly array $errors = array(),
		public readonly ?string $reference = null,
		public readonly ?string $expires_at = null,
		public readonly ?string $generator_id = null,
		public readonly ?int $schema_version = null,
		public readonly ?int $retry_after = null
	) {}

	public static function state( string $state, array $data = array() ): self {
		return new self( $state, $data['errors'] ?? array(), $data['reference'] ?? null, $data['expires_at'] ?? null, $data['generator_id'] ?? null, $data['schema_version'] ?? null, $data['retry_after'] ?? null );
	}
}
