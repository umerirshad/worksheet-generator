<?php
/** Prepared database operations for temporary snapshots. @package WorksheetGenerator */

namespace WorksheetGenerator\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportSnapshotStore implements ExportSnapshotLookup {
	public const MAX_DELETE_BATCH = 200;

	/** @return ExportSnapshotStoreResult */
	public function insert( ExportSnapshotRecord $record ): ExportSnapshotStoreResult {
		global $wpdb;
		if ( 32 !== strlen( $record->reference_hash ) || strlen( $record->payload_json ) > ExportSnapshotRecord::MAX_PAYLOAD_BYTES ) {
			return ExportSnapshotStoreResult::failure();
		}
		$table = ExportSchema::table_name();
		$wpdb->last_error = '';
		$inserted = $wpdb->insert( $table, $record->to_row(), array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s' ) );
		if ( false !== $inserted && '' === $wpdb->last_error ) {
			return ExportSnapshotStoreResult::inserted();
		}
		$wpdb->last_error = '';
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT snapshot_id FROM {$table} WHERE reference_hash = %s LIMIT 1", $record->reference_hash ) );
		if ( '' !== $wpdb->last_error ) {
			return ExportSnapshotStoreResult::failure();
		}
		return null !== $existing ? ExportSnapshotStoreResult::duplicate_reference() : ExportSnapshotStoreResult::failure();
	}

	/** Lookup is owner-neutral and preserves payload bytes; integrity verification must precede later decoding. */
	public function find_unexpired( string $reference_hash, int $now_utc ): ExportSnapshotStoreResult {
		global $wpdb;
		if ( 32 !== strlen( $reference_hash ) || $now_utc < 0 ) {
			return ExportSnapshotStoreResult::failure();
		}
		$table = ExportSchema::table_name();
		$now   = gmdate( 'Y-m-d H:i:s', $now_utc );
		$wpdb->last_error = '';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT reference_hash, owner_type, owner_hash, generator_id, schema_version, generator_version, created_at, expires_at, payload_json, payload_mac FROM {$table} WHERE reference_hash = %s AND expires_at > %s LIMIT 1", $reference_hash, $now ), ARRAY_A );
		if ( '' !== $wpdb->last_error ) {
			return ExportSnapshotStoreResult::failure();
		}
		if ( null === $row ) {
			return ExportSnapshotStoreResult::not_found_or_expired();
		}
		if ( ! is_array( $row ) || ! is_string( $row['payload_json'] ?? null ) || strlen( $row['payload_json'] ) > ExportSnapshotRecord::MAX_PAYLOAD_BYTES ) {
			return ExportSnapshotStoreResult::failure();
		}
		try {
			$record = ExportSnapshotRecord::from_row( $row );
		} catch ( \InvalidArgumentException $exception ) {
			return ExportSnapshotStoreResult::failure();
		}
		if ( ( new \DateTimeImmutable( $record->expires_at, new \DateTimeZone( 'UTC' ) ) )->getTimestamp() <= $now_utc ) {
			return ExportSnapshotStoreResult::not_found_or_expired();
		}
		return ExportSnapshotStoreResult::found( $record );
	}

	/** Delete at most MAX_DELETE_BATCH expired rows. Zero is successful. */
	public function delete_expired_batch( int $now_utc, int $limit ): ExportSnapshotStoreResult {
		global $wpdb;
		if ( $now_utc < 0 || $limit < 1 ) {
			return ExportSnapshotStoreResult::failure();
		}
		$limit = min( self::MAX_DELETE_BATCH, $limit );
		$table = ExportSchema::table_name();
		$now   = gmdate( 'Y-m-d H:i:s', $now_utc );
		$wpdb->last_error = '';
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE expires_at <= %s ORDER BY expires_at ASC LIMIT %d", $now, $limit ) );
		if ( false === $deleted || '' !== $wpdb->last_error || ! is_int( $deleted ) ) {
			return ExportSnapshotStoreResult::failure();
		}
		return ExportSnapshotStoreResult::deleted( $deleted );
	}
}
