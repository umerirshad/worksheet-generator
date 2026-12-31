<?php
/** Snapshot payload MAC over the approved metadata and exact canonical payload bytes. @package WorksheetGenerator */

namespace WorksheetGenerator\Export;

use WorksheetGenerator\Infrastructure\ExportSnapshotRecord;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SnapshotIntegrity {
	public function __construct( private KeyDerivation $keys ) {}

	public function mac( ExportSnapshotRecord $record, int $site_id ): string {
		if ( $site_id < 1 ) {
			throw new \InvalidArgumentException( 'Invalid snapshot site.' );
		}
		$fields = array(
			'wsg-snapshot-v1', $record->reference_hash, $record->owner_type, $record->owner_hash, (string) $site_id,
			$record->generator_id, (string) $record->schema_version, (string) $record->generator_version,
			(string) ( new \DateTimeImmutable( $record->created_at, new \DateTimeZone( 'UTC' ) ) )->getTimestamp(),
			(string) ( new \DateTimeImmutable( $record->expires_at, new \DateTimeZone( 'UTC' ) ) )->getTimestamp(), $record->payload_json,
		);
		$bytes = '';
		foreach ( $fields as $field ) {
			$bytes .= pack( 'N', strlen( $field ) ) . $field;
		}
		return hash_hmac( 'sha256', $bytes, $this->keys->derive( 'snapshot-payload-mac' ), true );
	}

	public function verify( ExportSnapshotRecord $record, int $site_id ): bool {
		try {
			return hash_equals( $this->mac( $record, $site_id ), $record->payload_mac );
		} catch ( \Throwable $exception ) {
			return false;
		}
	}
}
