<?php
/** Deterministic JSON encoding for trusted snapshot data. @package WorksheetGenerator */

namespace WorksheetGenerator\Export;

use WorksheetGenerator\Infrastructure\ExportSnapshotRecord;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CanonicalJson {
	/** Sort object keys recursively, preserve list order, and enforce the byte limit. */
	public function encode( array $payload ): string {
		$canonical = $this->sort_value( $payload, 0 );
		try {
			$json = json_encode( $canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
		} catch ( \JsonException $exception ) {
			throw new \InvalidArgumentException( 'Snapshot payload cannot be encoded.', 0, $exception );
		}
		if ( preg_match( '/[^\x00-\x7F]/', $json ) || strlen( $json ) > ExportSnapshotRecord::MAX_PAYLOAD_BYTES ) {
			throw new \InvalidArgumentException( 'Snapshot payload is outside the canonical limits.' );
		}
		$decoded = json_decode( $json, true, 32, JSON_THROW_ON_ERROR );
		if ( ! is_array( $decoded ) || $this->encode_without_limit( $decoded ) !== $json ) {
			throw new \InvalidArgumentException( 'Snapshot payload is not canonical.' );
		}
		return $json;
	}

	/** Verify byte-exact canonical JSON before returning decoded data. */
	public function decode( string $json ): array {
		if ( strlen( $json ) > ExportSnapshotRecord::MAX_PAYLOAD_BYTES || preg_match( '/[^\x00-\x7F]/', $json ) ) {
			throw new \InvalidArgumentException( 'Snapshot payload is outside the canonical limits.' );
		}
		try {
			$value = json_decode( $json, true, 32, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $exception ) {
			throw new \InvalidArgumentException( 'Snapshot payload is malformed.', 0, $exception );
		}
		if ( ! is_array( $value ) || $this->encode_without_limit( $value ) !== $json ) {
			throw new \InvalidArgumentException( 'Snapshot payload is not canonical.' );
		}
		return $value;
	}

	private function sort_value( $value, int $depth ) {
		if ( $depth > 32 || is_float( $value ) || is_resource( $value ) || is_object( $value ) ) {
			throw new \InvalidArgumentException( 'Unsupported canonical JSON value.' );
		}
		if ( ! is_array( $value ) ) {
			if ( ! is_null( $value ) && ! is_bool( $value ) && ! is_int( $value ) && ! is_string( $value ) ) {
				throw new \InvalidArgumentException( 'Unsupported canonical JSON value.' );
			}
			return $value;
		}
		if ( array_is_list( $value ) ) {
			return array_map( fn( $item ) => $this->sort_value( $item, $depth + 1 ), $value );
		}
		foreach ( array_keys( $value ) as $key ) {
			if ( ! is_string( $key ) ) {
				throw new \InvalidArgumentException( 'Object keys must be strings.' );
			}
		}
		ksort( $value, SORT_STRING );
		foreach ( $value as $key => $item ) {
			$value[ $key ] = $this->sort_value( $item, $depth + 1 );
		}
		return $value;
	}

	private function encode_without_limit( array $value ): string {
		$canonical = $this->sort_value( $value, 0 );
		return json_encode( $canonical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
	}
}
