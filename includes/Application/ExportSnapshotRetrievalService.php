<?php
/** Internal owner-, site-, expiry-, and MAC-verified snapshot retrieval for PDF exports. @package WorksheetGenerator */

namespace WorksheetGenerator\Application;

use WorksheetGenerator\Export\CurrentOwnerContextResolver;
use WorksheetGenerator\Export\SnapshotReference;
use WorksheetGenerator\Infrastructure\ExportSnapshotLookup;
use WorksheetGenerator\Infrastructure\ExportSnapshotStoreResult;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportSnapshotRetrievalService {
	public function __construct(
		private ExportSnapshotService $verifier,
		private ExportSnapshotLookup $store,
		private SnapshotReference $references,
		private CurrentOwnerContextResolver $owners
	) {}

	public function retrieve( string $reference, ?int $now = null ): ?VerifiedExportSnapshot {
		$now = null === $now ? time() : $now;
		if ( $now < 0 || ! function_exists( 'get_current_blog_id' ) ) {
			throw new \RuntimeException( 'Snapshot retrieval is unavailable.' );
		}

		$owner = $this->owners->resolve();
		$site_id = (int) get_current_blog_id();
		if ( null === $owner || $site_id < 1 || $owner->site_id() !== $site_id ) {
			return null;
		}

		$reference_hash = $this->references->digest( $reference );
		$result = $this->store->find_unexpired( $reference_hash, $now );
		if ( ExportSnapshotStoreResult::NOT_FOUND_OR_EXPIRED === $result->state ) {
			return null;
		}
		if ( ExportSnapshotStoreResult::FOUND !== $result->state || ! $result->record ) {
			throw new \RuntimeException( 'Snapshot retrieval is unavailable.' );
		}
		if ( ! hash_equals( $reference_hash, $result->record->reference_hash ) ) {
			return null;
		}

		$payload = $this->verifier->verify_record( $result->record, $owner, $now );
		if ( null === $payload ) {
			return null;
		}
		try {
			return new VerifiedExportSnapshot( $payload );
		} catch ( \Throwable $exception ) {
			throw new \RuntimeException( 'Verified snapshot data is inconsistent.', 0, $exception );
		}
	}
}
