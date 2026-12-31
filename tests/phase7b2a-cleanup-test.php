<?php
/** Isolated cron cleanup lifecycle tests; no WordPress or database connection. @package WorksheetGenerator */

namespace {
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}
}

namespace WorksheetGenerator\Infrastructure {
	final class ExportSnapshotAdmissionResult {
		public const RESERVED = 'reserved';
		public const RELEASED = 'released';
		public const UNAVAILABLE = 'unavailable';
		public function __construct( public string $state ) {}
		public static function state( string $state ): self { return new self( $state ); }
	}

	final class ExportSnapshotAdmission {
		public static string $cleanup_state = ExportSnapshotAdmissionResult::RELEASED;
		public function cleanup_batch( int $now ): ExportSnapshotAdmissionResult { return ExportSnapshotAdmissionResult::state( self::$cleanup_state ); }
	}

	final class ExportSchema {
		public static int $install_calls = 0;
		public static bool $install_result = true;

		public static function install_or_upgrade(): bool {
			++self::$install_calls;
			return self::$install_result;
		}

		public static function table_name(): string {
			global $wpdb;
			return $wpdb->prefix . 'wsg_export_snapshots';
		}
	}

	final class ExportSchemaUpgradeController {
		public const NETWORK_PENDING_OPTION = 'wsg_export_schema_network_pending';
	}
}

namespace {
	use WorksheetGenerator\Activator;
	use WorksheetGenerator\Deactivator;
	use WorksheetGenerator\Infrastructure\ExportCleanup;
	use WorksheetGenerator\Infrastructure\ExportSnapshotAdmission;
	use WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult;
	use WorksheetGenerator\Infrastructure\ExportSchema;

	define( 'ABSPATH', __DIR__ . '/' );
	define( 'ARRAY_A', 'ARRAY_A' );
	define( 'WSG_FILE', __DIR__ . '/../worksheet-generator.php' );
	define( 'WSG_MINIMUM_WP', '6.5' );

	$GLOBALS['wsg_cleanup_blog_id'] = 1;
	$GLOBALS['wsg_cleanup_blog_stack'] = array();
	$GLOBALS['wsg_cleanup_events'] = array();
	$GLOBALS['wsg_cleanup_filters'] = array();
	$GLOBALS['wsg_cleanup_actions'] = array();
	$GLOBALS['wsg_cleanup_translations'] = 0;
	$GLOBALS['wsg_cleanup_sites'] = array(
		1 => array( 'network_id' => 7 ),
		2 => array( 'network_id' => 7 ),
		3 => array( 'network_id' => 7 ),
		9 => array( 'network_id' => 8 ),
	);
	$GLOBALS['wsg_cleanup_multisite'] = false;
	$GLOBALS['wsg_cleanup_network_id'] = 7;
	$GLOBALS['wsg_cleanup_site_option_updates'] = array();
	$GLOBALS['wp_version'] = '7.2';

	function wsg_cleanup_assert( bool $condition, string $label ): void {
		if ( ! $condition ) {
			fwrite( STDERR, "FAIL: {$label}\n" );
			exit( 1 );
		}
		echo "PASS: {$label}\n";
	}

	function add_filter( string $tag, $callback ): void {
		$GLOBALS['wsg_cleanup_filters'][ $tag ][] = $callback;
	}

	function add_action( string $tag, $callback ): void {
		$GLOBALS['wsg_cleanup_actions'][ $tag ][] = $callback;
	}

	function do_action( string $tag ): void {
		foreach ( $GLOBALS['wsg_cleanup_actions'][ $tag ] ?? array() as $callback ) {
			call_user_func( $callback );
		}
	}

	function wp_next_scheduled( string $hook ) {
		$events = $GLOBALS['wsg_cleanup_events'][ $GLOBALS['wsg_cleanup_blog_id'] ] ?? array();
		return isset( $events[ $hook ] ) ? $events[ $hook ]['timestamp'] : false;
	}

	function wp_schedule_event( int $timestamp, string $recurrence, string $hook ): bool {
		$schedules = array();
		foreach ( $GLOBALS['wsg_cleanup_filters']['cron_schedules'] ?? array() as $callback ) {
			$schedules = $callback( $schedules );
		}
		if ( ! isset( $schedules[ $recurrence ] ) || false !== wp_next_scheduled( $hook ) ) {
			return false;
		}
		$GLOBALS['wsg_cleanup_events'][ $GLOBALS['wsg_cleanup_blog_id'] ][ $hook ] = array(
			'timestamp' => $timestamp,
			'recurrence' => $recurrence,
		);
		return true;
	}

	function wp_schedule_single_event( int $timestamp, string $hook ): bool {
		if ( false !== wp_next_scheduled( $hook ) ) {
			return false;
		}
		$GLOBALS['wsg_cleanup_events'][ $GLOBALS['wsg_cleanup_blog_id'] ][ $hook ] = array(
			'timestamp' => $timestamp,
			'recurrence' => false,
		);
		return true;
	}

	function wp_clear_scheduled_hook( string $hook ): int {
		if ( ! isset( $GLOBALS['wsg_cleanup_events'][ $GLOBALS['wsg_cleanup_blog_id'] ][ $hook ] ) ) {
			return 0;
		}
		unset( $GLOBALS['wsg_cleanup_events'][ $GLOBALS['wsg_cleanup_blog_id'] ][ $hook ] );
		return 1;
	}

	function __( string $text, string $domain = '' ): string {
		++$GLOBALS['wsg_cleanup_translations'];
		return $text;
	}

	function esc_html__( string $text, string $domain = '' ): string {
		return $text;
	}

	function deactivate_plugins( string $plugin ): void {}

	function plugin_basename( string $file ): string {
		return basename( $file );
	}

	function wp_die( string $message = '' ): void {
		throw new RuntimeException( $message );
	}

	function is_multisite(): bool {
		return $GLOBALS['wsg_cleanup_multisite'];
	}

	function get_current_network_id(): int {
		return $GLOBALS['wsg_cleanup_network_id'];
	}

	function update_site_option( string $name, $value ): bool {
		$GLOBALS['wsg_cleanup_site_option_updates'][] = array( $name, $value );
		return true;
	}

	function get_sites( array $args ): array {
		$ids = array();
		foreach ( $GLOBALS['wsg_cleanup_sites'] as $id => $site ) {
			if ( (int) $args['network_id'] === $site['network_id'] ) {
				$ids[] = (int) $id;
			}
		}
		sort( $ids );
		return array_slice( $ids, (int) $args['offset'], (int) $args['number'] );
	}

	function switch_to_blog( int $blog_id ): bool {
		$GLOBALS['wsg_cleanup_blog_stack'][] = $GLOBALS['wsg_cleanup_blog_id'];
		$GLOBALS['wsg_cleanup_blog_id'] = $blog_id;
		$GLOBALS['wpdb']->prefix = 1 === $blog_id ? 'wp_' : 'wp_' . $blog_id . '_';
		return true;
	}

	function restore_current_blog(): bool {
		$GLOBALS['wsg_cleanup_blog_id'] = array_pop( $GLOBALS['wsg_cleanup_blog_stack'] );
		$GLOBALS['wpdb']->prefix = 1 === $GLOBALS['wsg_cleanup_blog_id'] ? 'wp_' : 'wp_' . $GLOBALS['wsg_cleanup_blog_id'] . '_';
		return true;
	}

	final class WsgCleanupFakeWpdb {
		public string $prefix = 'wp_';
		public string $last_error = '';
		public bool $table_exists = true;
		public bool $fail_delete = false;
		public bool $throw_delete = false;
		public bool $insert_boundary_row = false;
		public array $rows = array();
		public array $last_args = array();
		public int $delete_calls = 0;

		public function prepare( string $query, ...$args ): string {
			$this->last_args = $args;
			return $query;
		}

		public function query( string $query ) {
			++$this->delete_calls;
			$this->last_error = '';
			if ( $this->throw_delete ) {
				throw new RuntimeException( 'private database detail' );
			}
			if ( ! $this->table_exists || $this->fail_delete ) {
				$this->last_error = 'private database detail';
				return false;
			}
			if ( false !== strpos( $query, 'DELETE FROM ' . $this->prefix . 'wsg_export_snapshots' ) && false !== strpos( $query, 'expires_at <=' ) && $this->insert_boundary_row ) {
				$this->rows[] = array( 'expires_at' => $this->last_args[0] );
				$this->insert_boundary_row = false;
			}
			$now = (string) ( $this->last_args[0] ?? '' );
			$limit = min( 200, max( 1, (int) ( $this->last_args[1] ?? 200 ) ) );
			$deleted = 0;
			$kept = array();
			foreach ( $this->rows as $row ) {
				if ( false !== strpos( $query, 'expires_at <=' ) && $deleted < $limit && $row['expires_at'] <= $now ) {
					++$deleted;
					continue;
				}
				$kept[] = $row;
			}
			$this->rows = $kept;
			return $deleted;
		}
	}

	$GLOBALS['wpdb'] = new WsgCleanupFakeWpdb();

	require __DIR__ . '/../includes/Infrastructure/ExportSnapshotLookup.php';
	require __DIR__ . '/../includes/Infrastructure/ExportSnapshotStoreResult.php';
	require __DIR__ . '/../includes/Infrastructure/ExportSnapshotRecord.php';
	require __DIR__ . '/../includes/Infrastructure/ExportSnapshotStore.php';
	require __DIR__ . '/../includes/Infrastructure/ExportCleanup.php';
	require __DIR__ . '/../includes/Activator.php';
	require __DIR__ . '/../includes/Deactivator.php';

	$wpdb = $GLOBALS['wpdb'];
	$wpdb->rows = array(
		array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 10 ) ),
		array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 600 ) ),
	);

	$existing = array( 'hourly' => array( 'interval' => 3600, 'display' => 'Hourly' ) );
	$schedules = ExportCleanup::add_schedule( $existing );
	wsg_cleanup_assert( 300 === $schedules[ ExportCleanup::RECURRENCE ]['interval'] && isset( $schedules['hourly'] ), 'Adds a five-minute recurrence without replacing schedules' );

	Activator::activate();
	wsg_cleanup_assert( 1 === ExportSchema::$install_calls && false !== wp_next_scheduled( ExportCleanup::EVENT ), 'Activation schedules cleanup after schema setup' );
	$first_schedule = wp_next_scheduled( ExportCleanup::EVENT );
	ExportCleanup::schedule();
	wsg_cleanup_assert( $first_schedule === wp_next_scheduled( ExportCleanup::EVENT ), 'Repeated activation repair does not duplicate the recurring event' );

	$cleanup = new ExportCleanup();
	unset( $GLOBALS['wsg_cleanup_events'][1][ ExportCleanup::EVENT ] );
	$GLOBALS['wsg_cleanup_filters']['cron_schedules'] = array();
	$GLOBALS['wsg_cleanup_translations'] = 0;
	$cleanup->register_hooks();
	wsg_cleanup_assert( 1 === count( $GLOBALS['wsg_cleanup_actions'][ ExportCleanup::EVENT ] ) && 1 === count( $GLOBALS['wsg_cleanup_actions'][ ExportCleanup::CONTINUATION_EVENT ] ), 'Registers recurring and continuation callbacks once' );
	wsg_cleanup_assert( false === wp_next_scheduled( ExportCleanup::EVENT ) && 0 === $GLOBALS['wsg_cleanup_translations'], 'Registration neither schedules nor translates before init' );
	do_action( 'init' );
	wsg_cleanup_assert( false !== wp_next_scheduled( ExportCleanup::EVENT ) && 1 === $GLOBALS['wsg_cleanup_translations'], 'Init restores a missing event and loads its translated schedule label' );
	wsg_cleanup_assert( 1 === ExportSchema::$install_calls, 'Ordinary schedule self-heal does not run schema work' );

	$wpdb->rows = array_fill( 0, ExportCleanup::BATCH_SIZE, array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 5 ) ) );
	$wpdb->rows[] = array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 600 ) );
	$cleanup->run();
	wsg_cleanup_assert( 1 === $wpdb->delete_calls && 1 === count( $wpdb->rows ), 'Deletes no more than 200 expired rows and preserves the live row' );
	wsg_cleanup_assert( false !== wp_next_scheduled( ExportCleanup::CONTINUATION_EVENT ), 'A full batch schedules a continuation' );
	$continuation = wp_next_scheduled( ExportCleanup::CONTINUATION_EVENT );
	$cleanup->run();
	wsg_cleanup_assert( $continuation === wp_next_scheduled( ExportCleanup::CONTINUATION_EVENT ), 'A pending continuation is not duplicated' );

	unset( $GLOBALS['wsg_cleanup_events'][1][ ExportCleanup::CONTINUATION_EVENT ] );
	$wpdb->rows = array( array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() + 600 ) ) );
	$wpdb->insert_boundary_row = true;
	$cleanup->run();
	wsg_cleanup_assert( 1 === count( $wpdb->rows ) && $wpdb->rows[0]['expires_at'] > gmdate( 'Y-m-d H:i:s', time() ), 'The exact-expiry boundary row is deleted while the live row remains' );
	wsg_cleanup_assert( false === wp_next_scheduled( ExportCleanup::CONTINUATION_EVENT ), 'A short final batch does not schedule unnecessary continuation' );
	ExportSnapshotAdmission::$cleanup_state = ExportSnapshotAdmissionResult::RESERVED;
	$cleanup->run();
	wsg_cleanup_assert( false !== wp_next_scheduled( ExportCleanup::CONTINUATION_EVENT ), 'A full admission cleanup batch also schedules a bounded continuation' );
	ExportSnapshotAdmission::$cleanup_state = ExportSnapshotAdmissionResult::RELEASED;
	wp_clear_scheduled_hook( ExportCleanup::CONTINUATION_EVENT );

	$wpdb->rows = array_fill( 0, ExportCleanup::BATCH_SIZE, array( 'expires_at' => gmdate( 'Y-m-d H:i:s', time() - 5 ) ) );
	$wpdb->table_exists = false;
	ob_start();
	$cleanup->run();
	$output = ob_get_clean();
	wsg_cleanup_assert( '' === $output && false === wp_next_scheduled( ExportCleanup::CONTINUATION_EVENT ), 'Missing table fails quietly without leaking database details or queuing continuation' );
	$wpdb->table_exists = true;
	$wpdb->fail_delete = true;
	ob_start();
	$cleanup->run();
	$output = ob_get_clean();
	wsg_cleanup_assert( '' === $output, 'Database errors fail quietly without exposing details' );
	$wpdb->fail_delete = false;
	$wpdb->throw_delete = true;
	ob_start();
	$cleanup->run();
	$output = ob_get_clean();
	wsg_cleanup_assert( '' === $output, 'Thrown database failures are contained without exposing details' );
	$wpdb->throw_delete = false;

	ExportCleanup::schedule();
	wp_schedule_single_event( time() + 1, ExportCleanup::CONTINUATION_EVENT );
	Deactivator::deactivate();
	wsg_cleanup_assert( false === wp_next_scheduled( ExportCleanup::EVENT ) && false === wp_next_scheduled( ExportCleanup::CONTINUATION_EVENT ), 'Deactivation clears recurring and continuation events' );
	wsg_cleanup_assert( ExportSchema::$install_calls === 1 && ! empty( $wpdb->rows ), 'Deactivation preserves snapshot rows and does not run schema work' );

	$GLOBALS['wsg_cleanup_multisite'] = true;
	$GLOBALS['wsg_cleanup_blog_id'] = 1;
	$wpdb->prefix = 'wp_';
	foreach ( array( 1, 2, 3, 9 ) as $site_id ) {
		switch_to_blog( $site_id );
		ExportCleanup::schedule();
		restore_current_blog();
	}
	Deactivator::deactivate( true );
	wsg_cleanup_assert( empty( $GLOBALS['wsg_cleanup_events'][1] ) && empty( $GLOBALS['wsg_cleanup_events'][2] ) && empty( $GLOBALS['wsg_cleanup_events'][3] ), 'Network deactivation unschedules each site in the current network' );
	wsg_cleanup_assert( isset( $GLOBALS['wsg_cleanup_events'][9][ ExportCleanup::EVENT ] ), 'Network deactivation leaves another network untouched' );
	wsg_cleanup_assert( 1 === $GLOBALS['wsg_cleanup_blog_id'], 'Network deactivation restores the original site context' );

	echo "All Phase 7B.2 Milestone 1A cleanup checks passed.\n";
}
