<?php
/** Atomic per-site snapshot admission and reservation lifecycle. @package WorksheetGenerator */

namespace WorksheetGenerator\Infrastructure;

use WorksheetGenerator\Export\OwnerContext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ExportSnapshotAdmission {
	public const OWNER_SHORT_WINDOW = 600;
	public const OWNER_SHORT_LIMIT = 20;
	public const OWNER_LONG_WINDOW = 3600;
	public const OWNER_LONG_LIMIT = 60;
	public const SITE_LIMIT = 2000;
	public const LEASE_SECONDS = 120;
	public const MAX_REQUEST_SECONDS = 300;
	public const MAX_RETRY_AFTER = 3600;
	public const MAX_DEADLOCK_ATTEMPTS = 3;
	public const CLEANUP_BATCH = 200;
	private const SITE_STATE_TYPE = 'site';
	private const OWNER_STATE_TYPE = 'owner';
	private const SITE_OWNER_TYPE = 'site';
	private const SITE_OWNER_HASH = "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0";

	/** Reserve an owner-window and site-capacity slot before generation starts. */
	public function reserve( OwnerContext $owner, int $request_started_at, ?int $now = null ): ExportSnapshotAdmissionResult {
		$now = $now ?? time();
		if ( $now < 1 || $request_started_at < 1 || $now < $request_started_at || $now > $request_started_at + self::MAX_REQUEST_SECONDS || 32 !== strlen( $owner->owner_hash() ) || ! in_array( $owner->owner_type(), array( 'user', 'guest' ), true ) || ! function_exists( 'get_current_blog_id' ) || $owner->site_id() !== (int) get_current_blog_id() ) {
			return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::INVALID );
		}
		try {
			$reservation_id = random_bytes( 16 );
		} catch ( \Throwable $exception ) {
			return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
		}
		return $this->transaction( function () use ( $owner, $request_started_at, $now, $reservation_id ) {
			if ( ! $this->lock_scope( $owner, $now ) || ! $this->recover_owner_stale( $owner, $now ) ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			$counts = $this->counts( $owner, $now );
			if ( false === $counts ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			$short = $counts['short'] >= self::OWNER_SHORT_LIMIT;
			$long = $counts['long'] >= self::OWNER_LONG_LIMIT;
			$capacity = $counts['site'] >= self::SITE_LIMIT;
			if ( $short || $long || $capacity ) {
				$retry = $this->retry_after( $owner, $now, $short, $long, $capacity );
				if ( false === $retry ) {
					return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
				}
				return ExportSnapshotAdmissionResult::state( $capacity && ! $short && ! $long ? ExportSnapshotAdmissionResult::SITE_CAPACITY : ExportSnapshotAdmissionResult::RATE_LIMITED, null, null, $retry );
			}
			$table = ExportSchema::admission_table_name();
			$lease = min( $now + self::LEASE_SECONDS, $request_started_at + self::MAX_REQUEST_SECONDS );
			$wpdb = $GLOBALS['wpdb'];
			$wpdb->last_error = '';
			$inserted = $wpdb->insert(
				$table,
				array(
					'reservation_id' => $reservation_id,
					'owner_type' => $owner->owner_type(),
					'owner_hash' => $owner->owner_hash(),
					'state' => 'reserved',
					'reserved_at' => $now,
					'lease_expires_at' => $lease,
					'request_deadline' => $request_started_at + self::MAX_REQUEST_SECONDS,
				),
				array( '%s', '%s', '%s', '%s', '%d', '%d', '%d' )
			);
			if ( false === $inserted || '' !== $wpdb->last_error ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::RESERVED, $reservation_id );
		} );
	}

	/** Renew a live reservation, never beyond the request's absolute deadline. */
	public function renew( string $reservation_id, int $now ): ExportSnapshotAdmissionResult {
		$identity = $this->reservation_identity( $reservation_id );
		if ( false === $identity || $now < 1 ) {
			return ExportSnapshotAdmissionResult::state( false === $identity ? ExportSnapshotAdmissionResult::UNAVAILABLE : ExportSnapshotAdmissionResult::INVALID );
		}
		$owner = $this->owner_from_identity( $identity );
		return $this->transaction( function () use ( $reservation_id, $identity, $owner, $now ) {
			if ( ! $this->lock_scope( $owner, $now ) ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			$row = $this->lock_reservation( $reservation_id );
			if ( false === $row ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			if ( ! $this->row_matches_owner( $row, $identity ) || 'reserved' !== $row['state'] || (int) $row['lease_expires_at'] <= $now || (int) $row['request_deadline'] <= $now ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::EXPIRED );
			}
			$lease = min( $now + self::LEASE_SECONDS, (int) $row['request_deadline'] );
			if ( $lease <= $now ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::EXPIRED );
			}
			$wpdb = $GLOBALS['wpdb'];
			$table = ExportSchema::admission_table_name();
			$wpdb->last_error = '';
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET lease_expires_at = %d WHERE reservation_id = %s AND state = 'reserved' AND lease_expires_at > %d AND request_deadline > %d", $lease, $reservation_id, $now, $now ) );
			return false !== $changed && '' === $wpdb->last_error && is_int( $changed ) && $changed <= 1
				? ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::RESERVED, $reservation_id )
				: ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
		} );
	}

	/** Release a known failed request. A conditional terminal transition makes this race-safe. */
	public function release( string $reservation_id, int $now ): ExportSnapshotAdmissionResult {
		return $this->transition_without_snapshot( $reservation_id, $now, 'released' );
	}

	/** Build, insert, and finalize one snapshot atomically on one InnoDB connection. */
	public function finalize( string $reservation_id, callable $record_factory, int $now ): ExportSnapshotAdmissionResult {
		$identity = $this->reservation_identity( $reservation_id );
		if ( false === $identity || $now < 1 ) {
			return ExportSnapshotAdmissionResult::state( false === $identity ? ExportSnapshotAdmissionResult::UNAVAILABLE : ExportSnapshotAdmissionResult::INVALID );
		}
		$owner = $this->owner_from_identity( $identity );
		$result = $this->transaction( function () use ( $reservation_id, $identity, $owner, $record_factory, $now ) {
			if ( ! $this->lock_scope( $owner, $now ) ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			$row = $this->lock_reservation( $reservation_id );
			if ( false === $row ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			$locked_at = time();
			if ( ! $this->row_matches_owner( $row, $identity ) || 'reserved' !== $row['state'] || (int) $row['lease_expires_at'] <= $locked_at || (int) $row['request_deadline'] <= $locked_at ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::EXPIRED );
			}
			$counts = $this->counts( $owner, $locked_at );
			if ( false === $counts || $counts['short'] > self::OWNER_SHORT_LIMIT || $counts['long'] > self::OWNER_LONG_LIMIT || $counts['site'] > self::SITE_LIMIT ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			$finalizing_at = time();
			if ( (int) $row['lease_expires_at'] <= $finalizing_at || (int) $row['request_deadline'] <= $finalizing_at ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::EXPIRED );
			}
			try {
				$record = $record_factory( $finalizing_at );
			} catch ( \Throwable $exception ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			if ( ! $record instanceof ExportSnapshotRecord || $identity['type'] !== $record->owner_type || ! hash_equals( $identity['hash'], $record->owner_hash ) || gmdate( 'Y-m-d H:i:s', $finalizing_at ) !== $record->created_at || gmdate( 'Y-m-d H:i:s', $finalizing_at + 1800 ) !== $record->expires_at ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::INVALID );
			}
			$store = ( new ExportSnapshotStore() )->insert( $record );
			if ( ExportSnapshotStoreResult::INSERTED !== $store->state ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			$snapshot_id = (int) $GLOBALS['wpdb']->insert_id;
			if ( $snapshot_id < 1 ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			$table = ExportSchema::admission_table_name();
			$wpdb = $GLOBALS['wpdb'];
			$wpdb->last_error = '';
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET state = 'finalized', finalized_at = %d, snapshot_id = %d WHERE reservation_id = %s AND state = 'reserved' AND lease_expires_at > %d AND request_deadline > %d", $finalizing_at, $snapshot_id, $reservation_id, $finalizing_at, $finalizing_at ) );
			if ( false === $changed || '' !== $wpdb->last_error || 1 !== $changed ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::FINALIZED, $reservation_id, $snapshot_id );
		} );
		if ( ExportSnapshotAdmissionResult::UNAVAILABLE === $result->state ) {
			$reconciled = $this->reconcile( $reservation_id, $now );
			if ( ExportSnapshotAdmissionResult::FINALIZED === $reconciled->state ) {
				return $reconciled;
			}
			if ( ExportSnapshotAdmissionResult::RESERVED === $reconciled->state ) {
				$this->release( $reservation_id, $now );
			}
		}
		return $result;
	}

	/** Reconcile a potentially unknown commit using durable reservation state only. */
	public function reconcile( string $reservation_id, ?int $now = null ): ExportSnapshotAdmissionResult {
		if ( 16 !== strlen( $reservation_id ) ) {
			return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::INVALID );
		}
		$now = $now ?? time();
		return $this->with_database( function () use ( $reservation_id, $now ) {
			$row = $this->get_reservation( $reservation_id );
			if ( false === $row || null === $row ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			if ( 'reserved' === $row['state'] && (int) $row['lease_expires_at'] > $now && (int) $row['request_deadline'] > $now ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::RESERVED, $reservation_id );
			}
			if ( in_array( $row['state'], array( 'released', 'expired' ), true ) ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::EXPIRED, $reservation_id );
			}
			if ( 'finalized' !== $row['state'] || ! is_numeric( $row['snapshot_id'] ?? null ) || (int) $row['snapshot_id'] < 1 ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			$wpdb = $GLOBALS['wpdb'];
			$table = ExportSchema::table_name();
			$wpdb->last_error = '';
			$snapshot = $wpdb->get_row( $wpdb->prepare( "SELECT snapshot_id, owner_type, owner_hash FROM {$table} WHERE snapshot_id = %d LIMIT 1", (int) $row['snapshot_id'] ), ARRAY_A );
			if ( '' !== $wpdb->last_error || ! is_array( $snapshot ) || (int) $snapshot['snapshot_id'] !== (int) $row['snapshot_id'] || $snapshot['owner_type'] !== $row['owner_type'] || ! hash_equals( (string) $row['owner_hash'], (string) $snapshot['owner_hash'] ) ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::FINALIZED, $reservation_id, (int) $row['snapshot_id'] );
		} );
	}

	/** Process bounded stale reservations and old terminal evidence; callers may continue on a full batch. */
	public function cleanup_batch( int $now ): ExportSnapshotAdmissionResult {
		if ( $now < 1 ) {
			return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::INVALID );
		}
		$stale_ids = $this->with_database( function () use ( $now ) {
			$table = ExportSchema::admission_table_name();
			$wpdb = $GLOBALS['wpdb'];
			$wpdb->last_error = '';
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT reservation_id FROM {$table} WHERE state = 'reserved' AND (lease_expires_at <= %d OR request_deadline <= %d) ORDER BY lease_expires_at ASC LIMIT %d", $now, $now, self::CLEANUP_BATCH ) );
			return '' !== $wpdb->last_error || ! is_array( $ids ) ? false : $ids;
		} );
		if ( false === $stale_ids ) {
			return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
		}
		foreach ( $stale_ids as $id ) {
			$result = $this->transition_without_snapshot( (string) $id, $now, 'expired' );
			if ( ExportSnapshotAdmissionResult::UNAVAILABLE === $result->state ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
		}
		$pruned = $this->with_database( function () use ( $now ) {
			$table = ExportSchema::admission_table_name();
			$wpdb = $GLOBALS['wpdb'];
			$cutoff = $now - self::OWNER_LONG_WINDOW;
			$wpdb->last_error = '';
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE ((state = 'finalized' AND finalized_at <= %d) OR state IN ('released','expired')) ORDER BY reserved_at ASC LIMIT %d", $cutoff, self::CLEANUP_BATCH ) );
			if ( false === $deleted || '' !== $wpdb->last_error || ! is_int( $deleted ) ) {
				return false;
			}
			return $deleted;
		} );
		if ( false === $pruned ) {
			return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
		}
		$state_pruned = $this->transaction( function () use ( $now ) {
			if ( ! $this->lock_site_only( $now ) ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			$table = ExportSchema::admission_state_table_name();
			$wpdb = $GLOBALS['wpdb'];
			$wpdb->last_error = '';
			$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE state_type = 'owner' AND touched_at <= %d AND NOT EXISTS (SELECT 1 FROM " . ExportSchema::admission_table_name() . " AS admission_row WHERE admission_row.owner_type = {$table}.owner_type AND admission_row.owner_hash = {$table}.owner_hash) ORDER BY touched_at ASC LIMIT %d", $now - self::OWNER_LONG_WINDOW, self::CLEANUP_BATCH ) );
			return false !== $deleted && '' === $wpdb->last_error && is_int( $deleted )
				? ExportSnapshotAdmissionResult::state( $deleted === self::CLEANUP_BATCH ? ExportSnapshotAdmissionResult::RESERVED : ExportSnapshotAdmissionResult::RELEASED )
				: ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
		} );
		if ( ExportSnapshotAdmissionResult::UNAVAILABLE === $state_pruned->state ) {
			return $state_pruned;
		}
		return ExportSnapshotAdmissionResult::state( count( $stale_ids ) === self::CLEANUP_BATCH || $pruned === self::CLEANUP_BATCH || ExportSnapshotAdmissionResult::RESERVED === $state_pruned->state ? ExportSnapshotAdmissionResult::RESERVED : ExportSnapshotAdmissionResult::RELEASED );
	}

	private function transition_without_snapshot( string $reservation_id, int $now, string $terminal ): ExportSnapshotAdmissionResult {
		$identity = $this->reservation_identity( $reservation_id );
		if ( false === $identity || $now < 1 || ! in_array( $terminal, array( 'released', 'expired' ), true ) ) {
			return ExportSnapshotAdmissionResult::state( false === $identity ? ExportSnapshotAdmissionResult::UNAVAILABLE : ExportSnapshotAdmissionResult::INVALID );
		}
		$owner = $this->owner_from_identity( $identity );
		return $this->transaction( function () use ( $reservation_id, $identity, $owner, $now, $terminal ) {
			if ( ! $this->lock_scope( $owner, $now ) ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			$row = $this->lock_reservation( $reservation_id );
			if ( false === $row ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			if ( ! $this->row_matches_owner( $row, $identity ) ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			if ( 'reserved' !== $row['state'] ) {
				return ExportSnapshotAdmissionResult::state( 'finalized' === $row['state'] ? ExportSnapshotAdmissionResult::FINALIZED : ExportSnapshotAdmissionResult::EXPIRED );
			}
			if ( 'expired' === $terminal && (int) $row['lease_expires_at'] > $now && (int) $row['request_deadline'] > $now ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::RESERVED, $reservation_id );
			}
			$table = ExportSchema::admission_table_name();
			$wpdb = $GLOBALS['wpdb'];
			$wpdb->last_error = '';
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET state = %s WHERE reservation_id = %s AND state = 'reserved' AND ( %s <> 'expired' OR lease_expires_at <= %d OR request_deadline <= %d )", $terminal, $reservation_id, $terminal, $now, $now ) );
			return false !== $changed && '' === $wpdb->last_error && 1 === $changed
				? ExportSnapshotAdmissionResult::state( 'expired' === $terminal ? ExportSnapshotAdmissionResult::EXPIRED : ExportSnapshotAdmissionResult::RELEASED )
				: ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
		} );
	}

	/** Own row locks are acquired in the approved site, then owner order. */
	private function lock_scope( OwnerContext $owner, int $now ): bool {
		$table = ExportSchema::admission_state_table_name();
		$wpdb = $GLOBALS['wpdb'];
		$wpdb->last_error = '';
		$site = $wpdb->get_row( $wpdb->prepare( "SELECT state_type FROM {$table} WHERE state_type = 'site' AND owner_type = 'site' AND owner_hash = %s FOR UPDATE", self::SITE_OWNER_HASH ), ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $site ) ) {
			return false;
		}
		$owner_insert = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (state_type,owner_type,owner_hash,touched_at) VALUES ('owner',%s,%s,%d)", $owner->owner_type(), $owner->owner_hash(), $now ) );
		if ( false === $owner_insert || '' !== $wpdb->last_error ) {
			return false;
		}
		$owner_row = $wpdb->get_row( $wpdb->prepare( "SELECT state_type FROM {$table} WHERE state_type = 'owner' AND owner_type = %s AND owner_hash = %s FOR UPDATE", $owner->owner_type(), $owner->owner_hash() ), ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $owner_row ) ) {
			return false;
		}
		$wpdb->last_error = '';
		$touch = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET touched_at = %d WHERE state_type = 'owner' AND owner_type = %s AND owner_hash = %s", $now, $owner->owner_type(), $owner->owner_hash() ) );
		return false !== $touch && '' === $wpdb->last_error;
	}

	private function lock_site_only( int $now ): bool {
		global $wpdb;
		$table = ExportSchema::admission_state_table_name();
		$wpdb->last_error = '';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT state_type FROM {$table} WHERE state_type = 'site' AND owner_type = 'site' AND owner_hash = %s FOR UPDATE", self::SITE_OWNER_HASH ), ARRAY_A );
		return '' === $wpdb->last_error && is_array( $row );
	}

	private function counts( OwnerContext $owner, int $now ) {
		global $wpdb;
		$table = ExportSchema::admission_table_name();
		$snapshots = ExportSchema::table_name();
		$short_cutoff = $now - self::OWNER_SHORT_WINDOW;
		$long_cutoff = $now - self::OWNER_LONG_WINDOW;
		$wpdb->last_error = '';
		$counts = $wpdb->get_row( $wpdb->prepare(
			"SELECT
			SUM(CASE WHEN state = 'finalized' AND finalized_at > %d THEN 1 WHEN state = 'reserved' AND lease_expires_at > %d AND request_deadline > %d THEN 1 ELSE 0 END) AS short_count,
			SUM(CASE WHEN state = 'finalized' AND finalized_at > %d THEN 1 WHEN state = 'reserved' AND lease_expires_at > %d AND request_deadline > %d THEN 1 ELSE 0 END) AS long_count
			FROM {$table} WHERE owner_type = %s AND owner_hash = %s AND (state = 'reserved' OR (state = 'finalized' AND finalized_at > %d))",
			$short_cutoff, $now, $now, $long_cutoff, $now, $now, $owner->owner_type(), $owner->owner_hash(), $long_cutoff
		), ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $counts ) ) {
			return false;
		}
		$wpdb->last_error = '';
		$site_counts = $wpdb->get_row( $wpdb->prepare(
			"SELECT
			(SELECT COUNT(*) FROM {$snapshots} WHERE expires_at > %s) +
			(SELECT COUNT(*) FROM {$table} WHERE state = 'reserved' AND lease_expires_at > %d AND request_deadline > %d) AS site_count",
			gmdate( 'Y-m-d H:i:s', $now ), $now, $now
		), ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $site_counts ) ) {
			return false;
		}
		return array( 'short' => (int) ( $counts['short_count'] ?? 0 ), 'long' => (int) ( $counts['long_count'] ?? 0 ), 'site' => (int) ( $site_counts['site_count'] ?? 0 ) );
	}

	private function retry_after( OwnerContext $owner, int $now, bool $short, bool $long, bool $capacity ) {
		$waits = array();
		if ( $short ) {
			$wait = $this->next_owner_opening( $owner, $now, self::OWNER_SHORT_WINDOW, self::OWNER_SHORT_LIMIT );
			if ( false === $wait ) { return false; }
			$waits[] = $wait;
		}
		if ( $long ) {
			$wait = $this->next_owner_opening( $owner, $now, self::OWNER_LONG_WINDOW, self::OWNER_LONG_LIMIT );
			if ( false === $wait ) { return false; }
			$waits[] = $wait;
		}
		if ( $capacity ) {
			$wait = $this->next_site_opening( $now );
			if ( false === $wait ) { return false; }
			$waits[] = $wait;
		}
		$delay = empty( $waits ) ? 1 : max( $waits );
		return max( 1, min( self::MAX_RETRY_AFTER, $delay ) );
	}

	private function next_owner_opening( OwnerContext $owner, int $now, int $window, int $limit ) {
		global $wpdb;
		$table = ExportSchema::admission_table_name();
		$cutoff = $now - $window;
		$wpdb->last_error = '';
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT CASE WHEN state = 'finalized' THEN finalized_at + %d ELSE LEAST(lease_expires_at,request_deadline) END AS opens_at FROM {$table} WHERE owner_type = %s AND owner_hash = %s AND ((state = 'finalized' AND finalized_at > %d) OR (state = 'reserved' AND lease_expires_at > %d AND request_deadline > %d)) ORDER BY opens_at ASC LIMIT %d",
			$window, $owner->owner_type(), $owner->owner_hash(), $cutoff, $now, $now, self::OWNER_LONG_LIMIT + 1
		), ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			return false;
		}
		$index = max( 0, count( $rows ) - $limit );
		return min( self::MAX_RETRY_AFTER, max( 1, (int) ( $rows[ $index ]['opens_at'] ?? $now + 1 ) - $now ) );
	}

	private function next_site_opening( int $now ) {
		global $wpdb;
		$table = ExportSchema::admission_table_name();
		$snapshots = ExportSchema::table_name();
		$wpdb->last_error = '';
		$site_total = $wpdb->get_var( $wpdb->prepare( "SELECT (SELECT COUNT(*) FROM {$snapshots} WHERE expires_at > %s) + (SELECT COUNT(*) FROM {$table} WHERE state = 'reserved' AND lease_expires_at > %d AND request_deadline > %d)", gmdate( 'Y-m-d H:i:s', $now ), $now, $now ) );
		if ( '' !== $wpdb->last_error || ! is_numeric( $site_total ) || (int) $site_total < self::SITE_LIMIT ) {
			return false;
		}
		$offset = (int) $site_total - self::SITE_LIMIT;
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT expires_at AS opens_at FROM {$snapshots} WHERE expires_at > %s UNION ALL SELECT FROM_UNIXTIME(LEAST(lease_expires_at,request_deadline)) AS opens_at FROM {$table} WHERE state = 'reserved' AND lease_expires_at > %d AND request_deadline > %d ORDER BY opens_at ASC LIMIT 1 OFFSET %d",
			gmdate( 'Y-m-d H:i:s', $now ), $now, $now, $offset
		), ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $rows ) ) {
			return false;
		}
		$index = max( 0, count( $rows ) - self::SITE_LIMIT );
		$value = $rows[ $index ]['opens_at'] ?? null;
		$timestamp = is_string( $value ) ? strtotime( $value . ' UTC' ) : ( is_numeric( $value ) ? (int) $value : false );
		return false === $timestamp ? false : min( self::MAX_RETRY_AFTER, max( 1, $timestamp - $now ) );
	}

	private function recover_owner_stale( OwnerContext $owner, int $now ): bool {
		global $wpdb;
		$table = ExportSchema::admission_table_name();
		$wpdb->last_error = '';
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT reservation_id FROM {$table} WHERE owner_type = %s AND owner_hash = %s AND state = 'reserved' AND (lease_expires_at <= %d OR request_deadline <= %d) ORDER BY lease_expires_at ASC LIMIT %d", $owner->owner_type(), $owner->owner_hash(), $now, $now, self::CLEANUP_BATCH ) );
		if ( '' !== $wpdb->last_error || ! is_array( $ids ) ) {
			return false;
		}
		foreach ( $ids as $id ) {
			$table = ExportSchema::admission_table_name();
			$wpdb->last_error = '';
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET state = 'expired' WHERE reservation_id = %s AND owner_type = %s AND owner_hash = %s AND state = 'reserved' AND (lease_expires_at <= %d OR request_deadline <= %d)", $id, $owner->owner_type(), $owner->owner_hash(), $now, $now ) );
			if ( false === $changed || '' !== $wpdb->last_error ) {
				return false;
			}
		}
		return true;
	}

	private function reservation_identity( string $reservation_id ) {
		if ( 16 !== strlen( $reservation_id ) ) {
			return false;
		}
		return $this->with_database( function () use ( $reservation_id ) {
			$row = $this->get_reservation( $reservation_id );
			if ( ! is_array( $row ) || ! in_array( $row['owner_type'] ?? '', array( 'user', 'guest' ), true ) || ! is_string( $row['owner_hash'] ?? null ) || 32 !== strlen( $row['owner_hash'] ) ) {
				return false;
			}
			return array( 'type' => $row['owner_type'], 'hash' => $row['owner_hash'] );
		} );
	}

	private function owner_from_identity( array $identity ): OwnerContext {
		$site_id = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		return OwnerContext::from_digest( $identity['type'], $identity['hash'], $site_id );
	}

	private function get_reservation( string $reservation_id ) {
		global $wpdb;
		$table = ExportSchema::admission_table_name();
		$wpdb->last_error = '';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT reservation_id, owner_type, owner_hash, state, reserved_at, lease_expires_at, request_deadline, finalized_at, snapshot_id FROM {$table} WHERE reservation_id = %s LIMIT 1", $reservation_id ), ARRAY_A );
		return '' !== $wpdb->last_error ? false : $row;
	}

	private function lock_reservation( string $reservation_id ) {
		global $wpdb;
		$table = ExportSchema::admission_table_name();
		$wpdb->last_error = '';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT reservation_id, owner_type, owner_hash, state, reserved_at, lease_expires_at, request_deadline, finalized_at, snapshot_id FROM {$table} WHERE reservation_id = %s FOR UPDATE", $reservation_id ), ARRAY_A );
		return '' !== $wpdb->last_error || ! is_array( $row ) ? false : $row;
	}

	private function row_matches_owner( array $row, array $identity ): bool {
		return ( $row['owner_type'] ?? null ) === $identity['type'] && is_string( $row['owner_hash'] ?? null ) && hash_equals( $identity['hash'], $row['owner_hash'] );
	}

	/** Run a bounded transaction. Commit uncertainty is never replayed; caller reconciles by reservation ID. */
	private function transaction( callable $operation ): ExportSnapshotAdmissionResult {
		for ( $attempt = 1; $attempt <= self::MAX_DEADLOCK_ATTEMPTS; ++$attempt ) {
			$outcome = $this->with_database( function () use ( $operation ) {
				global $wpdb;
				if ( false === $wpdb->query( 'START TRANSACTION' ) || '' !== $wpdb->last_error ) {
					return array( 'result' => ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE ), 'retry' => false, 'commit_unknown' => false );
				}
				try {
					$result = $operation();
					if ( ExportSnapshotAdmissionResult::UNAVAILABLE === $result->state ) {
						$error = $this->is_retryable_deadlock( $wpdb );
						$wpdb->query( 'ROLLBACK' );
						return array( 'result' => $result, 'retry' => $error, 'commit_unknown' => false );
					}
					$wpdb->last_error = '';
					$committed = $wpdb->query( 'COMMIT' );
					if ( false === $committed || '' !== $wpdb->last_error ) {
						return array( 'result' => ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE ), 'retry' => false, 'commit_unknown' => true );
					}
					return array( 'result' => $result, 'retry' => false, 'commit_unknown' => false );
				} catch ( \Throwable $exception ) {
					$error = $this->is_retryable_deadlock( $wpdb );
					$wpdb->query( 'ROLLBACK' );
					return array( 'result' => ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE ), 'retry' => $error, 'commit_unknown' => false );
				}
			} );
			if ( false === $outcome ) {
				return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
			}
			if ( $outcome['retry'] && $attempt < self::MAX_DEADLOCK_ATTEMPTS ) {
				usleep( 10000 * $attempt );
				continue;
			}
			return $outcome['result'];
		}
		return ExportSnapshotAdmissionResult::state( ExportSnapshotAdmissionResult::UNAVAILABLE );
	}

	private function is_retryable_deadlock( $wpdb ): bool {
		$error = (string) ( $wpdb->last_error ?? '' );
		$errno = is_object( $wpdb->dbh ?? null ) && isset( $wpdb->dbh->errno ) ? (int) $wpdb->dbh->errno : 0;
		$sqlstate = is_object( $wpdb->dbh ?? null ) && isset( $wpdb->dbh->sqlstate ) ? (string) $wpdb->dbh->sqlstate : '';
		return in_array( $errno, array( 1205, 1213 ), true ) || '40001' === $sqlstate || false !== strpos( $error, '1205' ) || false !== strpos( $error, '1213' ) || false !== strpos( $error, '40001' );
	}

	/** Execute on a dedicated non-reconnecting connection and restore global wpdb on every path. */
	private function with_database( callable $callback ) {
		global $wpdb;
		$original = $wpdb;
		$connection = ExportSchemaMigrationConnection::open( $original );
		if ( false === $connection ) {
			return false;
		}
		$wpdb = $connection;
		try {
			$wpdb->last_error = '';
			if ( false === $wpdb->query( "SET time_zone = '+00:00'" ) || '' !== $wpdb->last_error ) {
				return false;
			}
			if ( ! ExportSchema::verify() ) {
				return false;
			}
			return $callback();
		} catch ( \Throwable $exception ) {
			return false;
		} finally {
			$wpdb = $original;
			$connection->close();
		}
	}
}
