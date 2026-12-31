<?php
/** Per-site export snapshot schema lifecycle. @package WorksheetGenerator */

namespace WorksheetGenerator\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportSchema {
	public const VERSION       = 2;
	public const VERSION_OPTION = 'wsg_export_schema_version';
	private const LOCK_PREFIX  = 'wsg_schema_';
	private const SITE_HASH = "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0";

	/** @return string */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsg_export_snapshots';
	}

	public static function admission_state_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsg_export_admission_state';
	}

	public static function admission_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsg_export_admission';
	}

	/** Install or upgrade this site's table. */
	public static function install_or_upgrade(): bool {
		global $wpdb;
		$original_wpdb = $wpdb;
		$connection = ExportSchemaMigrationConnection::open( $original_wpdb );
		if ( false === $connection ) {
			return false;
		}
		$lock_name = self::migration_lock_name( (string) $connection->dbname, self::table_name() );
		if ( ! $connection->acquire_advisory_lock( $lock_name ) ) {
			$connection->close();
			return false;
		}

		$success = false;
		$released = false;
		$wpdb = $connection;
		try {
			if ( $connection->owns_advisory_lock() ) {
				$installed = (int) get_option( self::VERSION_OPTION, 0 );
				if ( $installed <= self::VERSION ) {
					if ( self::VERSION === $installed && self::verify() ) {
						$success = $connection->owns_advisory_lock();
					} else {
						if ( ! function_exists( 'dbDelta' ) ) {
							require_once ABSPATH . 'wp-admin/includes/upgrade.php';
						}
						$collate = $wpdb->get_charset_collate();
						$table   = self::table_name();
						$sql     = "CREATE TABLE {$table} (
				snapshot_id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				reference_hash binary(32) NOT NULL,
				owner_type varchar(8) NOT NULL,
				owner_hash binary(32) NOT NULL,
				generator_id varchar(32) NOT NULL,
				schema_version smallint(5) unsigned NOT NULL,
				generator_version smallint(5) unsigned NOT NULL,
				created_at datetime NOT NULL,
				expires_at datetime NOT NULL,
				payload_json longtext NOT NULL,
				payload_mac binary(32) NOT NULL,
				PRIMARY KEY  (snapshot_id),
				UNIQUE KEY reference_hash (reference_hash),
				KEY expires_at (expires_at)
				) ENGINE=InnoDB {$collate};";
						$wpdb->last_error = '';
						dbDelta( $sql );
						$ddl_error = (string) $wpdb->last_error;
						$state_table = self::admission_state_table_name();
						$admission_table = self::admission_table_name();
						$state_sql = "CREATE TABLE {$state_table} (
							state_type varchar(8) NOT NULL,
							owner_type varchar(8) NOT NULL,
							owner_hash binary(32) NOT NULL,
							touched_at bigint(20) unsigned NOT NULL,
							PRIMARY KEY  (state_type,owner_type,owner_hash),
							KEY touched_at (touched_at)
						) ENGINE=InnoDB {$collate};";
						$admission_sql = "CREATE TABLE {$admission_table} (
							reservation_id binary(16) NOT NULL,
							owner_type varchar(8) NOT NULL,
							owner_hash binary(32) NOT NULL,
							state varchar(10) NOT NULL,
							reserved_at bigint(20) unsigned NOT NULL,
							lease_expires_at bigint(20) unsigned NOT NULL,
							request_deadline bigint(20) unsigned NOT NULL,
							finalized_at bigint(20) unsigned DEFAULT NULL,
							snapshot_id bigint(20) unsigned DEFAULT NULL,
							PRIMARY KEY  (reservation_id),
							UNIQUE KEY snapshot_id (snapshot_id),
							KEY owner_state_lease (owner_type,owner_hash,state,lease_expires_at),
							KEY owner_finalized (owner_type,owner_hash,state,finalized_at),
							KEY state_lease (state,lease_expires_at),
							KEY state_finalized (state,finalized_at)
						) ENGINE=InnoDB {$collate};";
						if ( '' === $ddl_error ) {
							$wpdb->last_error = '';
							dbDelta( $state_sql );
							$ddl_error = (string) $wpdb->last_error;
						}
						if ( '' === $ddl_error ) {
							$wpdb->last_error = '';
							dbDelta( $admission_sql );
							$ddl_error = (string) $wpdb->last_error;
						}
						if ( '' === $ddl_error ) {
							// dbDelta does not promise to convert the engine of an existing table.
							foreach ( array( $table, $state_table, $admission_table ) as $engine_table ) {
								if ( ! self::table_is_innodb( $engine_table ) ) {
									$wpdb->last_error = '';
									$wpdb->query( "ALTER TABLE {$engine_table} ENGINE=InnoDB" );
									if ( '' !== $wpdb->last_error || ! self::table_is_innodb( $engine_table ) ) {
										$ddl_error = 'engine verification failed';
										break;
									}
								}
							}
						}
						if ( '' === $ddl_error ) {
							$wpdb->last_error = '';
							$seeded = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$state_table} (state_type,owner_type,owner_hash,touched_at) VALUES ('site','site',%s,%d)", self::SITE_HASH, time() ) );
							if ( false === $seeded || '' !== $wpdb->last_error ) {
								$ddl_error = 'site state initialization failed';
							}
						}
						$ddl_error .= (string) $wpdb->last_error;
						if ( '' === $ddl_error && $connection->owns_advisory_lock() && self::verify() && $connection->owns_advisory_lock() ) {
							if ( false === update_option( self::VERSION_OPTION, self::VERSION, false ) ) {
								$success = $connection->owns_advisory_lock() && self::VERSION === (int) get_option( self::VERSION_OPTION, 0 );
							} else {
								$success = $connection->owns_advisory_lock() && self::VERSION === (int) get_option( self::VERSION_OPTION, 0 );
							}
						}
					}
				}
			}
		} catch ( \Throwable $exception ) {
			$success = false;
		} finally {
			try {
				$released = $connection->release_advisory_lock();
			} catch ( \Throwable $exception ) {
				$released = false;
			} finally {
				try {
					$connection->close();
				} catch ( \Throwable $exception ) {
					$released = false;
				} finally {
					$wpdb = $original_wpdb;
				}
			}
		}
		return $success && $released;
	}

	/** Build a deterministic server-wide advisory name below MySQL's 64-byte limit. */
	private static function migration_lock_name( string $database, string $table ): string {
		return self::LOCK_PREFIX . substr( hash( 'sha256', $database . "\0" . $table ), 0, 48 );
	}

	/** Verify required columns and indexes before advancing the version marker. */
	public static function verify(): bool {
		global $wpdb;
		$table = self::table_name();
		$wpdb->last_error = '';
		$columns = $wpdb->get_results( "SHOW COLUMNS FROM {$table}", ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $columns ) ) {
			return false;
		}
		$expected = array(
			'snapshot_id'      => array( 'bigint unsigned', 'auto_increment' ),
			'reference_hash'   => array( 'binary(32)', '' ),
			'owner_type'       => array( 'varchar(8)', '' ),
			'owner_hash'       => array( 'binary(32)', '' ),
			'generator_id'     => array( 'varchar(32)', '' ),
			'schema_version'   => array( 'smallint unsigned', '' ),
			'generator_version'=> array( 'smallint unsigned', '' ),
			'created_at'       => array( 'datetime', '' ),
			'expires_at'       => array( 'datetime', '' ),
			'payload_json'     => array( 'longtext', '' ),
			'payload_mac'      => array( 'binary(32)', '' ),
		);
		$actual = array();
		foreach ( $columns as $column ) {
			$type = strtolower( $column['Type'] );
			$type = preg_replace( '/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', $type );
			$actual[ $column['Field'] ] = array( $type, strtolower( $column['Extra'] ?? '' ), strtolower( $column['Null'] ?? '' ) );
		}
		foreach ( $expected as $name => $definition ) {
			if ( ! isset( $actual[ $name ] ) || $actual[ $name ][0] !== $definition[0] || 'no' !== $actual[ $name ][2] || ( '' !== $definition[1] && false === strpos( $actual[ $name ][1], $definition[1] ) ) ) {
				return false;
			}
		}
		$wpdb->last_error = '';
		$indexes = $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A );
		if ( '' !== $wpdb->last_error || ! is_array( $indexes ) ) {
			return false;
		}
		$keys = array();
		$unique = array();
		foreach ( $indexes as $index ) {
			$keys[ $index['Key_name'] ][ (int) $index['Seq_in_index'] ] = $index['Column_name'];
			$unique[ $index['Key_name'] ] = 0 === (int) $index['Non_unique'];
		}
		return isset( $keys['PRIMARY'][1], $keys['reference_hash'][1], $keys['expires_at'][1] ) &&
			1 === count( $keys['PRIMARY'] ) && 1 === count( $keys['reference_hash'] ) &&
			'snapshot_id' === $keys['PRIMARY'][1] && 'reference_hash' === $keys['reference_hash'][1] && 'expires_at' === $keys['expires_at'][1] &&
			true === ( $unique['reference_hash'] ?? false ) && self::verify_admission_tables() && self::verify_site_state_row() && self::engines_are_innodb();
	}

	/** Verify storage engines explicitly for every table in the atomic admission unit. */
	public static function engines_are_innodb(): bool {
		global $wpdb;
		return self::table_is_innodb( self::table_name() ) && self::table_is_innodb( self::admission_state_table_name() ) && self::table_is_innodb( self::admission_table_name() );
	}

	private static function table_is_innodb( string $table ): bool {
		global $wpdb;
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $table ) ) {
			return false;
		}
		$wpdb->last_error = '';
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s LIMIT 1', $table ), ARRAY_A );
		return '' === $wpdb->last_error && is_array( $row ) && 'innodb' === strtolower( (string) ( $row['ENGINE'] ?? '' ) );
	}

	private static function verify_admission_tables(): bool {
		global $wpdb;
		$state_table = self::admission_state_table_name();
		$admission_table = self::admission_table_name();
		foreach ( array( $state_table, $admission_table ) as $table ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $table ) ) {
				return false;
			}
			$wpdb->last_error = '';
			$columns = $wpdb->get_results( "SHOW COLUMNS FROM {$table}", ARRAY_A );
			if ( '' !== $wpdb->last_error || ! is_array( $columns ) ) {
				return false;
			}
			$expected_columns = $state_table === $table
				? array( 'state_type' => array( 'varchar(8)', 'no' ), 'owner_type' => array( 'varchar(8)', 'no' ), 'owner_hash' => array( 'binary(32)', 'no' ), 'touched_at' => array( 'bigint unsigned', 'no' ) )
				: array(
					'reservation_id' => array( 'binary(16)', 'no' ), 'owner_type' => array( 'varchar(8)', 'no' ), 'owner_hash' => array( 'binary(32)', 'no' ),
					'state' => array( 'varchar(10)', 'no' ), 'reserved_at' => array( 'bigint unsigned', 'no' ), 'lease_expires_at' => array( 'bigint unsigned', 'no' ),
					'request_deadline' => array( 'bigint unsigned', 'no' ), 'finalized_at' => array( 'bigint unsigned', 'yes' ), 'snapshot_id' => array( 'bigint unsigned', 'yes' ),
				);
			$actual_columns = array();
			foreach ( $columns as $column ) {
				$type = strtolower( (string) ( $column['Type'] ?? '' ) );
				$type = preg_replace( '/^(tinyint|smallint|mediumint|int|bigint)\(\d+\)/', '$1', $type );
				$actual_columns[ $column['Field'] ?? '' ] = array( $type, strtolower( (string) ( $column['Null'] ?? '' ) ) );
			}
			foreach ( $expected_columns as $column_name => $definition ) {
				if ( ( $actual_columns[ $column_name ] ?? null ) !== $definition ) {
					return false;
				}
			}
			$wpdb->last_error = '';
			$indexes = $wpdb->get_results( "SHOW INDEX FROM {$table}", ARRAY_A );
			if ( '' !== $wpdb->last_error || ! is_array( $indexes ) ) {
				return false;
			}
			$keys = array();
			$unique = array();
			foreach ( $indexes as $index ) {
				$keys[ $index['Key_name'] ][ (int) $index['Seq_in_index'] ] = $index['Column_name'];
				$unique[ $index['Key_name'] ] = 0 === (int) $index['Non_unique'];
			}
			$expected_keys = $state_table === $table
				? array( 'PRIMARY' => array( 1 => 'state_type', 2 => 'owner_type', 3 => 'owner_hash' ), 'touched_at' => array( 1 => 'touched_at' ) )
				: array(
					'PRIMARY' => array( 1 => 'reservation_id' ),
					'snapshot_id' => array( 1 => 'snapshot_id' ),
					'owner_state_lease' => array( 1 => 'owner_type', 2 => 'owner_hash', 3 => 'state', 4 => 'lease_expires_at' ),
					'owner_finalized' => array( 1 => 'owner_type', 2 => 'owner_hash', 3 => 'state', 4 => 'finalized_at' ),
					'state_lease' => array( 1 => 'state', 2 => 'lease_expires_at' ),
					'state_finalized' => array( 1 => 'state', 2 => 'finalized_at' ),
				);
			foreach ( $expected_keys as $name => $columns_expected ) {
				if ( ( $keys[ $name ] ?? array() ) !== $columns_expected ) {
					return false;
				}
				if ( 'PRIMARY' === $name && false === ( $unique[ $name ] ?? false ) ) {
					return false;
				}
				if ( 'snapshot_id' === $name && false === ( $unique[ $name ] ?? false ) ) {
					return false;
				}
			}
		}
		return true;
	}

	private static function verify_site_state_row(): bool {
		global $wpdb;
		$table = self::admission_state_table_name();
		$wpdb->last_error = '';
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT state_type FROM {$table} WHERE state_type = 'site' AND owner_type = 'site' AND owner_hash = %s LIMIT 1", self::SITE_HASH ), ARRAY_A );
		return '' === $wpdb->last_error && is_array( $row ) && 'site' === ( $row['state_type'] ?? '' );
	}

}
