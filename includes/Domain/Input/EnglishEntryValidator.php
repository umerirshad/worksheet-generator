<?php
/**
 * English worksheet entry policy. Source positions refer to the submitted textarea.
 *
 * @package WorksheetGenerator
 */

namespace WorksheetGenerator\Domain\Input;

use WorksheetGenerator\Domain\Validation\ValidationError;
use WorksheetGenerator\Domain\Validation\ValidationResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EnglishEntryValidator {
	const SOURCE_LIMIT = 800;

	/** Retain original lines only in request-local validated data. */
	public static function validate( $lines, array $policy, $grid_limit, ValidationResult $result ) {
		if ( ! is_array( $lines ) || ! array_is_list( $lines ) ) {
			$result->add_error( new ValidationError( 'invalid_entry', 'source_lines', __( 'Enter one word or phrase per line.', 'worksheet-generator' ) ) );
			return array();
		}

		$size    = max( 0, count( $lines ) - 1 );
		$entries = array();
		$seen    = array();
		$count   = 0;
		foreach ( $lines as $index => $raw ) {
			$line = $index + 1;
			$size += is_string( $raw ) ? strlen( $raw ) : 0;
			if ( $size > self::SOURCE_LIMIT ) {
				$result->add_error( new ValidationError( 'source_too_large', 'source_lines', __( 'The word list is too large. Shorten it and use English letters and spaces only.', 'worksheet-generator' ), array( 'maximum' => self::SOURCE_LIMIT ) ) );
				return array();
			}
			if ( is_string( $raw ) && '' === trim( $raw, ' ' ) ) {
				continue;
			}
			++$count;
			if ( $count > $policy['max_entries'] ) {
				continue;
			}
			$meta = array( 'line' => $line );
			if ( ! is_string( $raw ) || ! preg_match( '/\A[A-Za-z ]+\z/', $raw ) ) {
				/* translators: %d: original source line number. */
				$result->add_error( new ValidationError( 'unsupported_characters', 'source_lines', sprintf( __( 'Line %d: Use English letters and spaces only.', 'worksheet-generator' ), $line ), $meta ) );
				continue;
			}
			$display = preg_replace( '/ +/', ' ', trim( $raw, ' ' ) );
			$token   = strtoupper( str_replace( ' ', '', $display ) );
			$length  = strlen( $token );
			$maximum = $policy['max_entry_length'];
			if ( isset( $seen[ $token ] ) ) {
				/* translators: 1: current line, 2: first occurrence. */
				$result->add_error( new ValidationError( 'duplicate_entry', 'source_lines', sprintf( __( 'Line %1$d: This entry duplicates line %2$d.', 'worksheet-generator' ), $line, $seen[ $token ] ), $meta + array( 'duplicate_of' => $seen[ $token ] ) ) );
				continue;
			}
			$seen[ $token ] = $line;
			if ( strlen( $display ) > $maximum ) {
				/* translators: 1: source line, 2: display character limit. */
				$result->add_error( new ValidationError( 'entry_too_long', 'source_lines', sprintf( __( 'Line %1$d: Use at most %2$d characters, including spaces.', 'worksheet-generator' ), $line, $maximum ), $meta + array( 'maximum' => $maximum, 'actual' => strlen( $display ) ) ) );
			} elseif ( $length < $policy['min_letters'] ) {
				/* translators: 1: source line, 2: minimum letter count. */
				$result->add_error( new ValidationError( 'entry_too_short', 'source_lines', sprintf( __( 'Line %1$d: Enter at least %2$d letters.', 'worksheet-generator' ), $line, $policy['min_letters'] ), $meta + array( 'minimum' => $policy['min_letters'], 'actual' => $length ) ) );
			} elseif ( strlen( count_chars( $token, 3 ) ) < $policy['min_distinct'] ) {
				/* translators: 1: source line, 2: minimum distinct letters. */
				$result->add_error( new ValidationError( 'insufficient_distinct_letters', 'source_lines', sprintf( __( 'Line %1$d: Enter at least %2$d different letters.', 'worksheet-generator' ), $line, $policy['min_distinct'] ), $meta + array( 'minimum' => $policy['min_distinct'] ) ) );
			} elseif ( null !== $grid_limit && $length > $grid_limit ) {
				/* translators: 1: source line, 2: letters entered, 3: longest grid dimension. */
				$result->add_error( new ValidationError( 'word_exceeds_grid', 'source_lines', sprintf( __( 'Line %1$d: This word contains %2$d letters. The selected grid supports up to %3$d letters.', 'worksheet-generator' ), $line, $length, $grid_limit ), $meta + array( 'actual' => $length, 'maximum' => $grid_limit ) ) );
			} else {
				$entries[] = array( 'line' => $line, 'original' => $raw, 'display' => $display, 'token' => $token );
			}
		}
		if ( $count < $policy['min_entries'] || $count > $policy['max_entries'] ) {
			/* translators: 1: minimum entries, 2: maximum entries. */
			$result->add_error( new ValidationError( 'entry_count', 'source_lines', sprintf( __( 'Enter between %1$d and %2$d words or phrases.', 'worksheet-generator' ), $policy['min_entries'], $policy['max_entries'] ), array( 'minimum' => $policy['min_entries'], 'maximum' => $policy['max_entries'], 'actual' => $count ) ) );
		}
		return $entries;
	}
}
