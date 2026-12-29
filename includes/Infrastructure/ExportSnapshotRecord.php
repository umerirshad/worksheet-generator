<?php
/** Database record; payload bytes remain opaque until a trusted integrity boundary verifies them. @package WorksheetGenerator */

namespace WorksheetGenerator\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportSnapshotRecord {
	public const MAX_PAYLOAD_BYTES = 65536;

	/**
	 * @param string $payload_json Exact bytes from the trusted canonical serializer; never decoded here.
	 */
	public function __construct(
		public readonly string $reference_hash,
		public readonly string $owner_type,
		public readonly string $owner_hash,
		public readonly string $generator_id,
		public readonly int $schema_version,
		public readonly int $generator_version,
		public readonly string $created_at,
		public readonly string $expires_at,
		public readonly string $payload_json,
		public readonly string $payload_mac
	) {
		if ( 32 !== strlen( $reference_hash ) || 32 !== strlen( $owner_hash ) || 32 !== strlen( $payload_mac ) ) {
			throw new \InvalidArgumentException( 'Invalid snapshot digest length.' );
		}
		if ( ! in_array( $owner_type, array( 'user', 'guest' ), true ) ) {
			throw new \InvalidArgumentException( 'Invalid snapshot owner type.' );
		}
		if ( ! in_array( $generator_id, array( 'word-scramble', 'word-search' ), true ) || $schema_version < 1 || $schema_version > 65535 || $generator_version < 1 || $generator_version > 65535 ) {
			throw new \InvalidArgumentException( 'Invalid snapshot version metadata.' );
		}
		// Keep payload bytes opaque here; the trusted creation/integrity boundary owns canonical JSON validation.
		if ( strlen( $payload_json ) > self::MAX_PAYLOAD_BYTES ) {
			throw new \InvalidArgumentException( 'Snapshot payload exceeds the byte limit.' );
		}
		foreach ( array( $created_at, $expires_at ) as $timestamp ) {
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $timestamp, new \DateTimeZone( 'UTC' ) );
			if ( false === $date || $date->format( 'Y-m-d H:i:s' ) !== $timestamp ) {
				throw new \InvalidArgumentException( 'Invalid snapshot timestamp.' );
			}
		}
		$created = new \DateTimeImmutable( $created_at, new \DateTimeZone( 'UTC' ) );
		$expires = new \DateTimeImmutable( $expires_at, new \DateTimeZone( 'UTC' ) );
		if ( 1800 !== $expires->getTimestamp() - $created->getTimestamp() ) {
			throw new \InvalidArgumentException( 'Invalid snapshot expiry interval.' );
		}
	}

	/** @return array<string, mixed> */
	public function to_row(): array {
		return array(
			'reference_hash'   => $this->reference_hash,
			'owner_type'       => $this->owner_type,
			'owner_hash'       => $this->owner_hash,
			'generator_id'     => $this->generator_id,
			'schema_version'   => $this->schema_version,
			'generator_version'=> $this->generator_version,
			'created_at'       => $this->created_at,
			'expires_at'       => $this->expires_at,
			'payload_json'     => $this->payload_json,
			'payload_mac'      => $this->payload_mac,
		);
	}

	/** @param array<string, mixed> $row */
	public static function from_row( array $row ): self {
		return new self(
			is_string( $row['reference_hash'] ?? null ) ? $row['reference_hash'] : '',
			is_string( $row['owner_type'] ?? null ) ? $row['owner_type'] : '',
			is_string( $row['owner_hash'] ?? null ) ? $row['owner_hash'] : '',
			is_string( $row['generator_id'] ?? null ) ? $row['generator_id'] : '',
			is_numeric( $row['schema_version'] ?? null ) ? (int) $row['schema_version'] : 0,
			is_numeric( $row['generator_version'] ?? null ) ? (int) $row['generator_version'] : 0,
			is_string( $row['created_at'] ?? null ) ? $row['created_at'] : '',
			is_string( $row['expires_at'] ?? null ) ? $row['expires_at'] : '',
			is_string( $row['payload_json'] ?? null ) ? $row['payload_json'] : '',
			is_string( $row['payload_mac'] ?? null ) ? $row['payload_mac'] : ''
		);
	}
}
