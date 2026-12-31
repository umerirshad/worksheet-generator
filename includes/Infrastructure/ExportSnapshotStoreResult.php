<?php
/** Explicit snapshot store outcomes. @package WorksheetGenerator */

namespace WorksheetGenerator\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportSnapshotStoreResult {
	public const INSERTED = 'inserted';
	public const DUPLICATE_REFERENCE = 'duplicate_reference';
	public const FOUND = 'found';
	public const NOT_FOUND_OR_EXPIRED = 'not_found_or_expired';
	public const DELETED = 'deleted';
	public const FAILURE = 'failure';

	private function __construct(
		public readonly string $state,
		public readonly ?ExportSnapshotRecord $record = null,
		public readonly int $count = 0
	) {}

	public static function inserted(): self { return new self( self::INSERTED ); }
	public static function duplicate_reference(): self { return new self( self::DUPLICATE_REFERENCE ); }
	public static function found( ExportSnapshotRecord $record ): self { return new self( self::FOUND, $record ); }
	public static function not_found_or_expired(): self { return new self( self::NOT_FOUND_OR_EXPIRED ); }
	public static function deleted( int $count ): self { return new self( self::DELETED, null, $count ); }
	public static function failure(): self { return new self( self::FAILURE ); }
}
