<?php
/** Strict raw JSON object decoder for protected v2 requests. @package WorksheetGenerator */

namespace WorksheetGenerator\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StrictJsonDecoder {
	private string $json;
	private int $offset = 0;

	/** Decode a raw JSON object after rejecting duplicate keys at every depth. */
	public function decode_object( string $json ): array {
		if ( '' === $json || preg_match( '//u', $json ) !== 1 ) {
			throw new \InvalidArgumentException( 'Invalid JSON.' );
		}
		$this->json = $json;
		$this->offset = 0;
		$this->skip_whitespace();
		if ( '{' !== ( $this->json[ $this->offset ] ?? '' ) ) {
			throw new \InvalidArgumentException( 'Expected JSON object.' );
		}
		$this->scan_value( 0 );
		$this->skip_whitespace();
		if ( $this->offset !== strlen( $this->json ) ) {
			throw new \InvalidArgumentException( 'Trailing JSON data.' );
		}
		try {
			$value = json_decode( $this->json, false, 16, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $exception ) {
			throw new \InvalidArgumentException( 'Invalid JSON.', 0, $exception );
		}
		if ( ! $value instanceof \stdClass ) {
			throw new \InvalidArgumentException( 'Expected JSON object.' );
		}
		return get_object_vars( $value );
	}

	private function scan_value( int $depth ): void {
		if ( $depth > 16 ) {
			throw new \InvalidArgumentException( 'JSON nesting is too deep.' );
		}
		$this->skip_whitespace();
		$char = $this->json[ $this->offset ] ?? '';
		if ( '"' === $char ) {
			$this->scan_string();
			return;
		}
		if ( '{' === $char ) {
			$this->scan_object( $depth + 1 );
			return;
		}
		if ( '[' === $char ) {
			$this->scan_array( $depth + 1 );
			return;
		}
		$start = $this->offset;
		while ( $this->offset < strlen( $this->json ) && ! ctype_space( $this->json[ $this->offset ] ) && ! in_array( $this->json[ $this->offset ], array( ',', ']', '}' ), true ) ) {
			++$this->offset;
		}
		if ( $start === $this->offset ) {
			throw new \InvalidArgumentException( 'Invalid JSON value.' );
		}
	}

	private function scan_object( int $depth ): void {
		++$this->offset;
		$this->skip_whitespace();
		if ( '}' === ( $this->json[ $this->offset ] ?? '' ) ) {
			++$this->offset;
			return;
		}
		$seen = array();
		while ( true ) {
			$this->skip_whitespace();
			$start = $this->offset;
			if ( '"' !== ( $this->json[ $this->offset ] ?? '' ) ) {
				throw new \InvalidArgumentException( 'Invalid object key.' );
			}
			$this->scan_string();
			$key_json = substr( $this->json, $start, $this->offset - $start );
			try {
				$key = json_decode( $key_json, true, 2, JSON_THROW_ON_ERROR );
			} catch ( \JsonException $exception ) {
				throw new \InvalidArgumentException( 'Invalid object key.', 0, $exception );
			}
			if ( ! is_string( $key ) || array_key_exists( $key, $seen ) ) {
				throw new \InvalidArgumentException( 'Duplicate object key.' );
			}
			$seen[ $key ] = true;
			$this->skip_whitespace();
			if ( ':' !== ( $this->json[ $this->offset ] ?? '' ) ) {
				throw new \InvalidArgumentException( 'Invalid object separator.' );
			}
			++$this->offset;
			$this->scan_value( $depth );
			$this->skip_whitespace();
			$separator = $this->json[ $this->offset ] ?? '';
			if ( '}' === $separator ) {
				++$this->offset;
				return;
			}
			if ( ',' !== $separator ) {
				throw new \InvalidArgumentException( 'Invalid object ending.' );
			}
			++$this->offset;
		}
	}

	private function scan_array( int $depth ): void {
		++$this->offset;
		$this->skip_whitespace();
		if ( ']' === ( $this->json[ $this->offset ] ?? '' ) ) {
			++$this->offset;
			return;
		}
		while ( true ) {
			$this->scan_value( $depth );
			$this->skip_whitespace();
			$separator = $this->json[ $this->offset ] ?? '';
			if ( ']' === $separator ) {
				++$this->offset;
				return;
			}
			if ( ',' !== $separator ) {
				throw new \InvalidArgumentException( 'Invalid array ending.' );
			}
			++$this->offset;
		}
	}

	private function scan_string(): void {
		++$this->offset;
		$escaped = false;
		while ( $this->offset < strlen( $this->json ) ) {
			$char = $this->json[ $this->offset++ ];
			if ( $escaped ) {
				$escaped = false;
				continue;
			}
			if ( '\\' === $char ) {
				$escaped = true;
				continue;
			}
			if ( '"' === $char ) {
				return;
			}
		}
		throw new \InvalidArgumentException( 'Unterminated JSON string.' );
	}

	private function skip_whitespace(): void {
		while ( $this->offset < strlen( $this->json ) && in_array( $this->json[ $this->offset ], array( ' ', "\t", "\r", "\n" ), true ) ) {
			++$this->offset;
		}
	}

}
