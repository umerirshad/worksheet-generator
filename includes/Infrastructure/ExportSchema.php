<?php
/** Per-site export snapshot schema lifecycle. @package WorksheetGenerator */

namespace WorksheetGenerator\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ExportSchema {
	public const VERSION       = 1;
	public const VERSION_OPTION = 'wsg_export_schema_version';
	private const LOCK_PREFIX  = 'wsg_schema_';

	/** @return string */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsg_export_snapshots';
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
			) {$collate};";
						$wpdb->last_error = '';
						dbDelta( $sql );
						$ddl_error = (string) $wpdb->last_error;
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
			true === ( $unique['reference_hash'] ?? false );
	}

}
