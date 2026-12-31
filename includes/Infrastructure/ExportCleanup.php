<?php
/** Per-site cleanup scheduling for expired export snapshots. @package WorksheetGenerator */

namespace WorksheetGenerator\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportCleanup {
	public const EVENT              = 'wsg_export_snapshot_cleanup';
	public const CONTINUATION_EVENT = 'wsg_export_snapshot_cleanup_continue';
	public const RECURRENCE         = 'wsg_export_snapshot_five_minutes';
	public const INTERVAL           = 300;
	public const BATCH_SIZE         = 200;

	/** Register per-site cron hooks and defer schedule repair until init. */
	public function register_hooks(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_schedule' ), 10, 1 );
		add_action( self::EVENT, array( $this, 'run' ) );
		add_action( self::CONTINUATION_EVENT, array( $this, 'run' ) );
		add_action( 'init', array( self::class, 'schedule' ) );
	}

	/** Add the plugin's five-minute recurrence without replacing other schedules. */
	public static function add_schedule( array $schedules ): array {
		if ( ! isset( $schedules[ self::RECURRENCE ] ) ) {
			$schedules[ self::RECURRENCE ] = array(
				'interval' => self::INTERVAL,
				'display'  => __( 'Every five minutes (Worksheet Generator)', 'worksheet-generator' ),
			);
		}

		return $schedules;
	}

	/** Ensure the current site's recurring cleanup event exists. */
	public static function schedule(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_schedule' ), 10, 1 );

		if ( false === wp_next_scheduled( self::EVENT ) ) {
			wp_schedule_event( time() + self::INTERVAL, self::RECURRENCE, self::EVENT );
		}
	}

	/** Clear recurring and pending continuation events for the current site. */
	public static function unschedule_current_site(): void {
		wp_clear_scheduled_hook( self::EVENT );
		wp_clear_scheduled_hook( self::CONTINUATION_EVENT );
	}

	/** Delete one bounded batch and queue a single continuation after a full batch. */
	public function run(): void {
		try {
			$admission = ( new ExportSnapshotAdmission() )->cleanup_batch( time() );
			$result = ( new ExportSnapshotStore() )->delete_expired_batch( time(), self::BATCH_SIZE );
		} catch ( \Throwable $exception ) {
			return;
		}

		$snapshots_full = ExportSnapshotStoreResult::DELETED === $result->state && self::BATCH_SIZE === $result->count;
		$admission_full = ExportSnapshotAdmissionResult::RESERVED === $admission->state;
		if ( ! $snapshots_full && ! $admission_full ) {
			return;
		}

		if ( false === wp_next_scheduled( self::CONTINUATION_EVENT ) ) {
			wp_schedule_single_event( time() + 1, self::CONTINUATION_EVENT );
		}
	}
}
