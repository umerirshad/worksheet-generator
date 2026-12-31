<?php
/** Internal admission outcomes; no public REST route is registered for these values. @package WorksheetGenerator */

namespace WorksheetGenerator\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportSnapshotAdmissionResult {
	public const RESERVED = 'reserved';
	public const FINALIZED = 'finalized';
	public const RELEASED = 'released';
	public const RATE_LIMITED = 'rate_limited';
	public const SITE_CAPACITY = 'site_capacity';
	public const UNAVAILABLE = 'unavailable';
	public const EXPIRED = 'expired';
	public const INVALID = 'invalid';

	private function __construct(
		public readonly string $state,
		public readonly ?string $reservation_id = null,
		public readonly ?int $snapshot_id = null,
		public readonly ?int $retry_after = null
	) {}

	public static function state( string $state, ?string $reservation_id = null, ?int $snapshot_id = null, ?int $retry_after = null ): self {
		return new self( $state, $reservation_id, $snapshot_id, $retry_after );
	}
}
