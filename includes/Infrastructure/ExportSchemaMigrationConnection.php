<?php
/** Dedicated, non-reconnecting connection for schema migrations. @package WorksheetGenerator */

namespace WorksheetGenerator\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns a database session and advisory lock for one schema migration.
 *
 * The standard WordPress wpdb::query() path retries a query after reconnecting.
 * That behavior is unsafe for connection-scoped advisory locks, so this adapter
 * refuses all reconnection attempts after its initial connection is established.
 */
final class ExportSchemaMigrationConnection extends \wpdb {
	private bool $initial_connection_allowed = true;
	private bool $lock_acquired = false;
	private string $lock_name = '';
	private int $connection_id = 0;

	/**
	 * Open an independent connection only when the active DB object is core wpdb.
	 * Custom db.php drop-ins are rejected because their connection semantics are unknown.
	 *
	 * @param object $source Current global database object.
	 * @return self|false
	 */
	public static function open( $source ) {
		if ( ! is_object( $source ) || 'wpdb' !== get_class( $source ) ) {
			return false;
		}
		if ( defined( 'WP_CONTENT_DIR' ) && is_file( WP_CONTENT_DIR . '/db.php' ) ) {
			return false;
		}
		foreach ( array( 'dbuser', 'dbpassword', 'dbname', 'dbhost', 'base_prefix', 'blogid', 'siteid' ) as $property ) {
			if ( ! isset( $source->$property ) ) {
				return false;
			}
		}

		try {
			$connection = new self( $source->dbuser, $source->dbpassword, $source->dbname, $source->dbhost );
		} catch ( \Throwable $exception ) {
			return false;
		}
		$connection->hide_errors();
		$connection->suppress_errors();

		if ( empty( $connection->dbh ) || ! $connection->ready ) {
			$connection->close();
			return false;
		}

		$prefix_result = $connection->set_prefix( $source->base_prefix );
		if ( is_wp_error( $prefix_result ) ) {
			$connection->close();
			return false;
		}
		$connection->set_blog_id( (int) $source->blogid, (int) $source->siteid );
		if ( ! isset( $source->prefix, $source->options ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $source->prefix ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $source->options ) ) {
			$connection->close();
			return false;
		}
		// Keep the exact active site's trusted prefix and options table from core wpdb.
		$connection->prefix = $source->prefix;
		$connection->options = $source->options;

		// Ensure the session reflects the active connection's selected database and charset.
		if ( $connection->charset !== $source->charset || $connection->collate !== $source->collate ) {
			$connection->close();
			return false;
		}
		$connection->set_charset( $connection->dbh, $source->charset, $source->collate );
		return $connection;
	}

	/** Prevent wpdb::query() from reconnecting and replaying after connection loss. */
	public function check_connection( $allow_bail = true ) {
		return false;
	}

	/** Permit only the initial constructor connection; later calls must fail closed. */
	public function db_connect( $allow_bail = true ) {
		if ( ! $this->initial_connection_allowed ) {
			return false;
		}
		$result = parent::db_connect( false );
		$this->initial_connection_allowed = false;
		return $result;
	}

	/** Acquire a named lock and bind ownership to this exact database session. */
	public function acquire_advisory_lock( string $name, int $timeout_seconds = 5 ): bool {
		if ( $this->lock_acquired || '' === $name || strlen( $name ) > 64 || $timeout_seconds < 0 || $timeout_seconds > 10 || empty( $this->dbh ) ) {
			return false;
		}
		$this->last_error = '';
		$row = $this->get_row( $this->prepare( 'SELECT GET_LOCK(%s, %d) AS acquired, CONNECTION_ID() AS connection_id', $name, $timeout_seconds ), ARRAY_A );
		if ( '' !== $this->last_error || ! is_array( $row ) || ! isset( $row['acquired'], $row['connection_id'] ) || '1' !== (string) $row['acquired'] || ! ctype_digit( (string) $row['connection_id'] ) ) {
			return false;
		}
		$this->lock_name = $name;
		$this->connection_id = (int) $row['connection_id'];
		$this->lock_acquired = true;
		return $this->owns_advisory_lock();
	}

	/** Verify this live session still owns the named lock. */
	public function owns_advisory_lock(): bool {
		if ( ! $this->lock_acquired || empty( $this->dbh ) ) {
			return false;
		}
		$this->last_error = '';
		$row = $this->get_row( $this->prepare( 'SELECT CONNECTION_ID() AS connection_id, IS_USED_LOCK(%s) AS owner_connection_id', $this->lock_name ), ARRAY_A );
		return '' === $this->last_error && is_array( $row ) &&
			isset( $row['connection_id'], $row['owner_connection_id'] ) &&
			(string) $this->connection_id === (string) $row['connection_id'] &&
			(string) $this->connection_id === (string) $row['owner_connection_id'];
	}

	/** Release only this session's lock. A non-1 result is an explicit failure. */
	public function release_advisory_lock(): bool {
		if ( ! $this->lock_acquired || ! $this->owns_advisory_lock() ) {
			return false;
		}
		$this->last_error = '';
		$result = $this->get_var( $this->prepare( 'SELECT RELEASE_LOCK(%s)', $this->lock_name ) );
		if ( '' !== $this->last_error || '1' !== (string) $result ) {
			return false;
		}
		$this->lock_acquired = false;
		$this->lock_name = '';
		$this->connection_id = 0;
		return true;
	}
}
