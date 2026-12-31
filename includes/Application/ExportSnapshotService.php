<?php
/** Admission-controlled canonical snapshot creation. @package WorksheetGenerator */

namespace WorksheetGenerator\Application;

use WorksheetGenerator\Domain\Export\Paper;
use WorksheetGenerator\Domain\Export\Presentation;
use WorksheetGenerator\Domain\Export\Puzzle;
use WorksheetGenerator\Domain\Layout\LayoutModel;
use WorksheetGenerator\Domain\Input\WorksheetInput;
use WorksheetGenerator\Domain\Input\WorksheetInputNormalizer;
use WorksheetGenerator\Domain\Result\WorksheetResult;
use WorksheetGenerator\Domain\Theme\ThemeCatalog;
use WorksheetGenerator\Export\CanonicalJson;
use WorksheetGenerator\Export\KeyDerivation;
use WorksheetGenerator\Export\OwnerContext;
use WorksheetGenerator\Export\SnapshotIntegrity;
use WorksheetGenerator\Export\SnapshotReference;
use WorksheetGenerator\Export\ScrambleGenerationReceipt;
use WorksheetGenerator\Generators\WordSearch\PlacementFailure;
use WorksheetGenerator\GeneratorRegistry;
use WorksheetGenerator\Infrastructure\ExportSnapshotAdmission;
use WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult as AdmissionResult;
use WorksheetGenerator\Infrastructure\ExportSnapshotRecord;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportSnapshotService {
	public function __construct(
		private WorksheetInputNormalizer $normalizer,
		private GeneratorRegistry $registry,
		private GeneratorExecutionService $execution,
		private KeyDerivation $keys,
		private ExportSnapshotAdmission $admission = new ExportSnapshotAdmission()
	) {}

	/** Validate first, reserve before generation, and finalize every successful row through admission. */
	public function create( array $input, array $presentation_input, OwnerContext $owner, ?string $generation_receipt = null ): ExportSnapshotResult {
		try {
			if ( array_diff( array_keys( $presentation_input ), array( 'paper' ) ) || ( isset( $presentation_input['paper'] ) && ! is_string( $presentation_input['paper'] ) ) ) {
				return ExportSnapshotResult::state( ExportSnapshotResult::INVALID );
			}
			$paper = $presentation_input['paper'] ?? Paper::LETTER->value;
			if ( null === Paper::tryFrom( $paper ) ) {
				return ExportSnapshotResult::state( ExportSnapshotResult::INVALID );
			}
			$validation = $this->normalizer->normalize( $input );
			if ( ! $validation->is_valid() ) {
				return ExportSnapshotResult::state( ExportSnapshotResult::INVALID, array( 'errors' => $validation->to_array() ) );
			}
			$data = $validation->get_data();
			if ( ! in_array( $data['generator_id'], array( 'word-scramble', 'word-search' ), true ) ) {
				return ExportSnapshotResult::state( ExportSnapshotResult::INVALID );
			}
			$scrambled_tokens = null;
			if ( null !== $generation_receipt ) {
				if ( 'word-scramble' !== $data['generator_id'] ) {
					return ExportSnapshotResult::state( ExportSnapshotResult::INVALID );
				}
				$scrambled_tokens = ( new ScrambleGenerationReceipt( $this->keys ) )->verify(
					$generation_receipt,
					array_column( $data['entries'], 'token' ),
					$owner->site_id()
				);
				if ( null === $scrambled_tokens ) {
					return ExportSnapshotResult::state( ExportSnapshotResult::INVALID );
				}
			}
			$started = time();
			$reservation = $this->admission->reserve( $owner, $started, $started );
			if ( AdmissionResult::RATE_LIMITED === $reservation->state || AdmissionResult::SITE_CAPACITY === $reservation->state ) {
				return ExportSnapshotResult::state( ExportSnapshotResult::RATE_LIMITED, array( 'retry_after' => $reservation->retry_after ) );
			}
			if ( AdmissionResult::RESERVED !== $reservation->state || ! is_string( $reservation->reservation_id ) ) {
				return ExportSnapshotResult::state( ExportSnapshotResult::UNAVAILABLE );
			}
			$reservation_id = $reservation->reservation_id;
			try {
				$module = $this->registry->module( $data['generator_id'] );
				if ( ! $module ) {
					$this->admission->release( $reservation_id, time() );
					return ExportSnapshotResult::state( ExportSnapshotResult::UNAVAILABLE );
				}
				if ( null === $scrambled_tokens ) {
					$worksheet = $this->execution->execute( $module, new WorksheetInput( $data ) );
				} else {
					$rows = array();
					foreach ( $scrambled_tokens as $index => $token ) {
						$rows[] = array( 'number' => $index + 1, 'scrambled' => $token );
					}
					$worksheet = new WorksheetResult(
						array( 'generator_id' => 'word-scramble', 'schema_version' => 1 ),
						new LayoutModel( array( 'type' => 'word-scramble', 'rows' => $rows ) ),
						array( 'display_answers' => array_column( $data['entries'], 'display' ) )
					);
				}
				$puzzle = new Puzzle( new WorksheetInput( $data ), $worksheet );
				$presentation = new Presentation( $puzzle, array(
					'title' => $data['title'], 'theme_id' => $data['theme_id'], 'case_mode' => $data['case_mode'], 'paper' => $paper,
				) );
				if ( AdmissionResult::RESERVED !== $this->admission->renew( $reservation_id, time() )->state ) {
					$this->admission->release( $reservation_id, time() );
					return ExportSnapshotResult::state( ExportSnapshotResult::UNAVAILABLE );
				}
				$canonical = new CanonicalJson();
				$payload = $canonical->encode( array(
					'schema_version' => 1,
					'generator_id' => $puzzle->generator_id,
					'generator_version' => 1,
					'puzzle' => $puzzle->student(),
					'solutions' => $puzzle->solutions(),
					'presentation' => array(
						'title' => $presentation->title,
					'theme_id' => $presentation->theme_id,
					'case_mode' => $presentation->case_mode,
					'paper' => $presentation->paper->value,
					'branding' => $presentation->branding,
					),
				) );
				try {
					$reference = ( new SnapshotReference( $this->keys ) )->create();
				} catch ( \Throwable $exception ) {
					$this->admission->release( $reservation_id, time() );
					return ExportSnapshotResult::state( ExportSnapshotResult::UNAVAILABLE );
				}
				$integrity = new SnapshotIntegrity( $this->keys );
				if ( AdmissionResult::RESERVED !== $this->admission->renew( $reservation_id, time() )->state ) {
					$this->admission->release( $reservation_id, time() );
					return ExportSnapshotResult::state( ExportSnapshotResult::UNAVAILABLE );
				}
				$created = null;
				$expires = null;
				$finalized = $this->admission->finalize( $reservation_id, function ( int $created_at ) use ( &$created, &$expires, $reference, $owner, $puzzle, $payload, $integrity ): ExportSnapshotRecord {
					$created = $created_at;
					$expires = $created_at + 1800;
					$record = new ExportSnapshotRecord(
						$reference['hash'],
						$owner->owner_type(),
						$owner->owner_hash(),
						$puzzle->generator_id,
						1,
						1,
						gmdate( 'Y-m-d H:i:s', $created ),
						gmdate( 'Y-m-d H:i:s', $expires ),
						$payload,
						str_repeat( "\0", 32 )
					);
					$mac = $integrity->mac( $record, $owner->site_id() );
					return new ExportSnapshotRecord( $record->reference_hash, $record->owner_type, $record->owner_hash, $record->generator_id, $record->schema_version, $record->generator_version, $record->created_at, $record->expires_at, $record->payload_json, $mac );
				}, time() );
				if ( AdmissionResult::FINALIZED !== $finalized->state ) {
					$this->admission->release( $reservation_id, time() );
					return ExportSnapshotResult::state( ExportSnapshotResult::UNAVAILABLE );
				}
				if ( ! is_int( $created ) || ! is_int( $expires ) || 1800 !== $expires - $created ) {
					return ExportSnapshotResult::state( ExportSnapshotResult::FAILED );
				}
				return ExportSnapshotResult::state( ExportSnapshotResult::CREATED, array(
					'reference' => $reference['reference'],
					'expires_at' => gmdate( 'Y-m-d\TH:i:s\Z', $expires ),
					'generator_id' => $puzzle->generator_id,
					'schema_version' => 1,
				) );
			} catch ( PlacementFailure $failure ) {
				$this->admission->release( $reservation_id, time() );
				if ( PlacementFailure::NO_FIT === $failure->getMessage() ) {
					return ExportSnapshotResult::state( ExportSnapshotResult::SEARCH_NO_FIT );
				}
				if ( PlacementFailure::EXHAUSTED === $failure->getMessage() ) {
					return ExportSnapshotResult::state( ExportSnapshotResult::SEARCH_EXHAUSTED );
				}
				return ExportSnapshotResult::state( ExportSnapshotResult::INVALID );
			} catch ( \InvalidArgumentException $exception ) {
				$this->admission->release( $reservation_id, time() );
				return ExportSnapshotResult::state( ExportSnapshotResult::FAILED );
			} catch ( \Throwable $exception ) {
				$this->admission->release( $reservation_id, time() );
				return ExportSnapshotResult::state( ExportSnapshotResult::FAILED );
			}
		} catch ( \Throwable $exception ) {
			return ExportSnapshotResult::state( ExportSnapshotResult::INVALID );
		}
	}

	/** Verify the MAC before canonical decoding; intended for trusted internal snapshot consumers. */
	public function verify_record( ExportSnapshotRecord $record, OwnerContext $owner, int $now ): ?array {
		if ( $now < 0 || $owner->site_id() < 1 || $record->owner_type !== $owner->owner_type() || ! hash_equals( $record->owner_hash, $owner->owner_hash() ) ) {
			return null;
		}
		try {
			$created = ( new \DateTimeImmutable( $record->created_at, new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
			$expires = ( new \DateTimeImmutable( $record->expires_at, new \DateTimeZone( 'UTC' ) ) )->getTimestamp();
		} catch ( \Throwable $exception ) {
			return null;
		}
		if ( $created > $now || $now >= $expires ) {
			return null;
		}
		$integrity = new SnapshotIntegrity( $this->keys );
		if ( ! $integrity->verify( $record, $owner->site_id() ) ) {
			return null;
		}
		try {
			$payload = ( new CanonicalJson() )->decode( $record->payload_json );
		} catch ( \Throwable $exception ) {
			return null;
		}
		$expected_keys = array( 'generator_id', 'generator_version', 'presentation', 'puzzle', 'schema_version', 'solutions' );
		$actual_keys = array_keys( $payload );
		sort( $expected_keys, SORT_STRING );
		sort( $actual_keys, SORT_STRING );
		if ( $expected_keys !== $actual_keys || $payload['generator_id'] !== $record->generator_id || $payload['schema_version'] !== $record->schema_version || $payload['generator_version'] !== $record->generator_version || ! is_array( $payload['puzzle'] ) || $record->generator_id !== ( $payload['puzzle']['type'] ?? null ) || ! is_array( $payload['solutions'] ) || ! array_is_list( $payload['solutions'] ) || ! is_array( $payload['presentation'] ) ) {
			return null;
		}
		$puzzle = $payload['puzzle'];
		if ( 'word-search' === $record->generator_id ) {
			$puzzle_keys = array_keys( $puzzle );
			sort( $puzzle_keys, SORT_STRING );
			if ( array( 'diagonals', 'grid', 'height', 'type', 'width', 'word_bank' ) !== $puzzle_keys || ! is_int( $puzzle['height'] ) || ! is_int( $puzzle['width'] ) || ! is_bool( $puzzle['diagonals'] ) || ! is_array( $puzzle['grid'] ) || ! array_is_list( $puzzle['grid'] ) || ! is_array( $puzzle['word_bank'] ) || ! array_is_list( $puzzle['word_bank'] ) ) {
				return null;
			}
			$item_count = count( $puzzle['word_bank'] );
			if ( $puzzle['height'] < 5 || $puzzle['height'] > 20 || $puzzle['width'] < 5 || $puzzle['width'] > 20 || count( $puzzle['grid'] ) !== $puzzle['height'] ) {
				return null;
			}
			foreach ( $puzzle['grid'] as $row ) {
				if ( ! is_string( $row ) || strlen( $row ) !== $puzzle['width'] || ! preg_match( '/\A[A-Z]+\z/', $row ) ) {
					return null;
				}
			}
			foreach ( $puzzle['word_bank'] as $word ) {
				if ( ! is_string( $word ) || ! preg_match( '/\A[A-Za-z]+(?: [A-Za-z]+)*\z/', $word ) ) {
					return null;
				}
			}
			$solution_keys = array( 'column', 'dc', 'dr', 'length', 'line', 'row' );
			sort( $solution_keys, SORT_STRING );
			foreach ( $payload['solutions'] as $solution ) {
				$keys = is_array( $solution ) ? array_keys( $solution ) : array();
				sort( $keys, SORT_STRING );
				if ( $solution_keys !== $keys || ! is_int( $solution['line'] ) || $solution['line'] < 1 || ! is_int( $solution['row'] ) || ! is_int( $solution['column'] ) || ! is_int( $solution['dr'] ) || ! is_int( $solution['dc'] ) || ! is_int( $solution['length'] ) || $solution['length'] < 2 ) {
					return null;
				}
			}
		} else {
			$puzzle_keys = array_keys( $puzzle );
			sort( $puzzle_keys, SORT_STRING );
			if ( array( 'rows', 'type' ) !== $puzzle_keys || ! is_array( $puzzle['rows'] ) || ! array_is_list( $puzzle['rows'] ) ) {
				return null;
			}
			$item_count = count( $puzzle['rows'] );
			$row_keys = array( 'guides', 'number', 'scrambled' );
			$solution_keys = array( 'answer', 'line' );
			foreach ( $puzzle['rows'] as $index => $row ) {
				$keys = is_array( $row ) ? array_keys( $row ) : array();
				sort( $keys, SORT_STRING );
				$solution = $payload['solutions'][ $index ] ?? null;
				$answer_keys = is_array( $solution ) ? array_keys( $solution ) : array();
				sort( $answer_keys, SORT_STRING );
				if ( $row_keys !== $keys || $solution_keys !== $answer_keys || ( $index + 1 ) !== ( $row['number'] ?? null ) || ! is_int( $row['guides'] ) || ! in_array( $row['guides'], array( 1, 2 ), true ) || ! is_string( $row['scrambled'] ?? null ) || ! is_int( $solution['line'] ?? null ) || $solution['line'] < 1 || ! is_string( $solution['answer'] ?? null ) || strtoupper( str_replace( ' ', '', $solution['answer'] ) ) === $row['scrambled'] || count_chars( strtoupper( str_replace( ' ', '', $solution['answer'] ) ), 1 ) !== count_chars( $row['scrambled'], 1 ) ) {
					return null;
				}
			}
		}
		if ( $item_count < 1 || $item_count !== count( $payload['solutions'] ) ) {
			return null;
		}
		$presentation_keys = array_keys( $payload['presentation'] );
		sort( $presentation_keys, SORT_STRING );
		if ( array( 'branding', 'case_mode', 'paper', 'theme_id', 'title' ) !== $presentation_keys || ! is_string( $payload['presentation']['title'] ) || ! in_array( $payload['presentation']['case_mode'], array( 'upper', 'lower' ), true ) || ! is_string( $payload['presentation']['paper'] ) || ! Paper::tryFrom( $payload['presentation']['paper'] ) || ! ThemeCatalog::supports( $payload['presentation']['theme_id'] ) || ! is_array( $payload['presentation']['branding'] ) ) {
			return null;
		}
		$branding_keys = array_keys( $payload['presentation']['branding'] );
		sort( $branding_keys, SORT_STRING );
		if ( array( 'color', 'text' ) !== $branding_keys || ! is_string( $payload['presentation']['branding']['text'] ) || ! in_array( $payload['presentation']['branding']['color'], array( 'default', 'navy', 'forest', 'ink' ), true ) ) {
			return null;
		}
		if ( 'word-scramble' === $record->generator_id ) {
			foreach ( $payload['puzzle']['rows'] ?? array() as $index => $row ) {
				$row_keys = is_array( $row ) ? array_keys( $row ) : array();
				sort( $row_keys, SORT_STRING );
				if ( ! is_array( $row ) || array( 'guides', 'number', 'scrambled' ) !== $row_keys || ( $index + 1 ) !== ( $row['number'] ?? null ) || ! is_string( $row['scrambled'] ?? null ) || array_key_exists( 'answer', $row ) ) {
					return null;
				}
			}
		} elseif ( array_key_exists( 'placements', $payload['puzzle'] ) ) {
			return null;
		}
		return $payload;
	}
}
