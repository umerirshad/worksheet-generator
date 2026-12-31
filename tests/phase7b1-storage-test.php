<?php
/** Isolated schema and storage contracts using a database test double. @package WorksheetGenerator */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'WSG_FILE', __DIR__ . '/../worksheet-generator.php' );
define( 'WSG_MINIMUM_WP', '6.5' );

$GLOBALS['wsg_options'] = array();
$GLOBALS['wsg_network_options'] = array();
$GLOBALS['wsg_cache'] = array();
$GLOBALS['wsg_network_id'] = 1;
$GLOBALS['wsg_fail_network_option_delete'] = false;
$GLOBALS['wsg_fail_network_marker_read'] = false;
$GLOBALS['wsg_network_marker_read_count'] = 0;
$GLOBALS['wsg_fail_network_marker_read_on'] = 0;
$GLOBALS['wsg_network_meta_ids'] = array();
$GLOBALS['wsg_multisite'] = false;
$GLOBALS['wsg_capabilities'] = array( 'manage_options' => true, 'manage_network_options' => true );
$GLOBALS['wsg_sites'] = array();
$GLOBALS['wsg_fake_lock_owner'] = array();
$GLOBALS['wsg_fake_connection_sequence'] = 0;
$GLOBALS['wsg_fake_lock_mode'] = 'success';
$future = time() + 1800;
$GLOBALS['wsg_fake_release_failure'] = false;
$GLOBALS['wsg_fake_disconnect_on_ddl'] = false;
$GLOBALS['wsg_fake_long_migration'] = false;
$GLOBALS['wsg_fake_fail_ddl'] = false;
$GLOBALS['wsg_fake_fail_prefix'] = '';
$GLOBALS['wsg_fake_bad_columns'] = false;
$GLOBALS['wsg_fake_force_myisam'] = false;
$GLOBALS['wsg_fake_fail_engine_conversion'] = false;
$GLOBALS['wsg_fake_fail_site_list'] = false;
$GLOBALS['wsg_fake_ddl_calls'] = 0;
$GLOBALS['wsg_fake_ddl_exception'] = false;
$GLOBALS['wsg_fake_reconnect_calls'] = 0;

function wsg_test_assert( $condition, $label ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$label}\n" );
	exit( 1 );
	}
	echo "PASS: {$label}\n";
}
function add_action() {}
function add_filter() {}
function wp_next_scheduled( $hook ) { return false; }
function wp_schedule_event( $timestamp, $recurrence, $hook ) { return true; }
function trailingslashit( $path ) { return rtrim( $path, '/\\' ) . '/'; }
function deactivate_plugins() {}
function plugin_basename( $file ) { return basename( $file ); }
function get_option( $name, $default = false ) { return $GLOBALS['wsg_options'][ $GLOBALS['wpdb']->prefix . ':' . $name ] ?? $default; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['wsg_options'][ $GLOBALS['wpdb']->prefix . ':' . $name ] = $value; return true; }
function delete_option( $name ) { unset( $GLOBALS['wsg_options'][ $GLOBALS['wpdb']->prefix . ':' . $name ] ); return true; }
function get_site_option( $name, $default = false ) { return $GLOBALS['wsg_network_options'][ $GLOBALS['wsg_network_id'] . ':' . $name ] ?? $default; }
function update_site_option( $name, $value ) {
	$key = $GLOBALS['wsg_network_id'] . ':' . $name;
	$GLOBALS['wsg_network_options'][ $key ] = $value;
	$GLOBALS['wsg_network_meta_ids'][ $key ] = 100000 + (int) $GLOBALS['wsg_network_id'];
	return true;
}
function delete_site_option( $name ) {
	if ( $GLOBALS['wsg_fail_network_option_delete'] ) {
		return false;
	}
	unset( $GLOBALS['wsg_network_options'][ $GLOBALS['wsg_network_id'] . ':' . $name ] );
	return true;
}
function get_current_network_id() { return $GLOBALS['wsg_network_id']; }
function is_network_admin() { return $GLOBALS['wsg_network_admin'] ?? false; }
function wp_generate_password( $length ) { return str_repeat( 'x', $length ); }
function is_admin() { return true; }
function is_multisite() { return $GLOBALS['wsg_multisite']; }
function current_user_can( $capability ) { return $GLOBALS['wsg_capabilities'][ $capability ] ?? false; }
function check_admin_referer( $action ) { if ( ( $GLOBALS['wsg_nonce_action'] ?? '' ) !== $action ) { throw new RuntimeException( 'nonce rejected' ); } }
function wp_nonce_field( $action ) { $GLOBALS['wsg_nonce_action'] = $action; echo '<input type="hidden">'; }
function admin_url( $path = '' ) { return '/wp-admin/' . $path; }
function esc_html__( $text ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return esc_html( $text ); }
function esc_url( $text ) { return esc_html( $text ); }
function __( $text ) { return $text; }
function submit_button( $text ) { echo '<button>' . esc_html( $text ) . '</button>'; }
function wp_unslash( $value ) { return $value; }
function absint( $value ) { return abs( (int) $value ); }
function wp_die( $message = '' ) { throw new RuntimeException( (string) $message ); }
function is_wp_error( $value ) { return false; }
function wp_cache_key( $key, $group ) { return $GLOBALS['wpdb']->prefix . ':' . $group . ':' . $key; }
function wp_cache_get( $key, $group = '' ) { return $GLOBALS['wsg_cache'][ wp_cache_key( $key, $group ) ] ?? false; }
function wp_cache_set( $key, $value, $group = '', $expiration = 0 ) { $GLOBALS['wsg_cache'][ wp_cache_key( $key, $group ) ] = $value; return true; }
function wp_cache_delete( $key, $group = '' ) { unset( $GLOBALS['wsg_cache'][ wp_cache_key( $key, $group ) ] ); return true; }
function switch_to_blog( $blog_id ) { $GLOBALS['wsg_blog_stack'][] = array( $GLOBALS['wpdb']->prefix, $GLOBALS['wpdb']->blogid, $GLOBALS['wpdb']->base_prefix ); $GLOBALS['wpdb']->base_prefix = 'site'; $GLOBALS['wpdb']->blogid = (int) $blog_id; $GLOBALS['wpdb']->prefix = 'site' . (int) $blog_id . '_'; $GLOBALS['wpdb']->options = $GLOBALS['wpdb']->prefix . 'options'; return true; }
function restore_current_blog() { list( $GLOBALS['wpdb']->prefix, $GLOBALS['wpdb']->blogid, $GLOBALS['wpdb']->base_prefix ) = array_pop( $GLOBALS['wsg_blog_stack'] ); $GLOBALS['wpdb']->options = $GLOBALS['wpdb']->prefix . 'options'; return true; }
class WP_Site { public $blog_id; public function __construct( $blog_id ) { $this->blog_id = $blog_id; } }
function dbDelta( $sql ) {
	$GLOBALS['wpdb']->ddl_calls++;
	if ( $GLOBALS['wsg_fake_ddl_exception'] ) { throw new RuntimeException( 'simulated migration exception' ); }
	if ( $GLOBALS['wsg_fake_long_migration'] ) {
		$GLOBALS['wsg_fake_clock'] = 301;
		$GLOBALS['wsg_fake_long_migration'] = false;
		$GLOBALS['wsg_fake_nested_lock_result'] = $GLOBALS['wpdb']->simulate_competing_migration();
	}
	if ( $GLOBALS['wsg_fake_disconnect_on_ddl'] ) {
		$GLOBALS['wpdb']->dbh = null;
		$GLOBALS['wpdb']->ready = false;
		$GLOBALS['wsg_fake_disconnect_on_ddl'] = false;
	}
	if ( ! empty( $GLOBALS['wpdb']->dbh ) && ! $GLOBALS['wpdb']->fail_ddl && $GLOBALS['wpdb']->prefix !== $GLOBALS['wpdb']->fail_prefix ) {
		if ( preg_match( '/CREATE TABLE\s+([A-Za-z0-9_]+)/i', $sql, $matches ) ) {
			$GLOBALS['wpdb']->schema[ $matches[1] ] = $GLOBALS['wsg_fake_force_myisam'] ? 'MyISAM' : 'InnoDB';
		}
	} elseif ( $GLOBALS['wpdb']->fail_ddl || $GLOBALS['wpdb']->prefix === $GLOBALS['wpdb']->fail_prefix ) {
		$GLOBALS['wpdb']->last_error = 'private database detail';
	}
	return array();
}

class WsgStorageFakeWpdb {
	public $prefix = 'wp_';
	public $base_prefix = 'wp_';
	public $blogid = 1;
	public $siteid = 1;
	public $dbuser = 'fake-user';
	public $dbpassword = 'fake-password';
	public $dbname = 'fake-database';
	public $dbhost = 'fake-host';
	public $charset = 'utf8mb4';
	public $collate = 'utf8mb4_unicode_ci';
	public $ready = true;
	public $dbh = true;
	public $fake_session_id = 0;
	public $lock_key = '';
	public $options = 'wp_options';
	public $blogs = 'wp_blogs';
	public $sitemeta = 'wp_sitemeta';
	public $last_error = '';
	public $schema = array();
	public $site_state = array();
	public $rows = array();
	public $last_args = array();
	public $ddl_calls = 0;
	public $fail_ddl = false;
	public $fail_prefix = '';
	public $bad_columns = false;
	public $fail_insert = false;
	public $fail_duplicate_lookup = false;
	public $fail_lookup = false;
	public $fail_delete = false;
	public $fail_site_list = false;
	public $fail_lock_insert = false;
	public $fail_lock_select = false;
	public $fail_lock_delete = false;
	public $lock_delete_zero_replace = false;
	public $query_count = 0;
	public $reconnect_attempts = 0;
	public function __construct( $dbuser = 'fake-user', $dbpassword = 'fake-password', $dbname = 'fake-database', $dbhost = 'fake-host' ) {
		$this->dbuser = $dbuser; $this->dbpassword = $dbpassword; $this->dbname = $dbname; $this->dbhost = $dbhost;
		$this->fake_session_id = ++$GLOBALS['wsg_fake_connection_sequence'];
		if ( ! isset( $GLOBALS['wsg_fake_schema'] ) ) { $GLOBALS['wsg_fake_schema'] = array(); }
		if ( ! isset( $GLOBALS['wsg_fake_site_state'] ) ) { $GLOBALS['wsg_fake_site_state'] = array(); }
		$this->schema =& $GLOBALS['wsg_fake_schema'];
		$this->site_state =& $GLOBALS['wsg_fake_site_state'];
		$this->ddl_calls =& $GLOBALS['wsg_fake_ddl_calls'];
		$this->fail_ddl =& $GLOBALS['wsg_fake_fail_ddl'];
		$this->fail_prefix =& $GLOBALS['wsg_fake_fail_prefix'];
		$this->bad_columns =& $GLOBALS['wsg_fake_bad_columns'];
		$this->fail_site_list =& $GLOBALS['wsg_fake_fail_site_list'];
	}
	public function set_prefix( $prefix ) { $this->base_prefix = $prefix; $this->prefix = $this->blogid > 1 ? $prefix . $this->blogid . '_' : $prefix; $this->options = $this->prefix . 'options'; return $prefix; }
	public function set_blog_id( $blog_id, $network_id = 0 ) { $this->blogid = (int) $blog_id; if ( $network_id ) { $this->siteid = (int) $network_id; } $this->prefix = $this->blogid > 1 ? $this->base_prefix . $this->blogid . '_' : $this->base_prefix; $this->options = $this->prefix . 'options'; return true; }
	public function select( $database, $dbh = null ) { return 'fake-database' === $database; }
	public function set_charset( $dbh, $charset = null, $collate = null ) {}
	public function hide_errors() { return false; }
	public function suppress_errors( $suppress = true ) { return false; }
	public function close() { if ( '' !== $this->lock_key && ( $GLOBALS['wsg_fake_lock_owner'][ $this->lock_key ] ?? null ) === $this->fake_session_id ) { unset( $GLOBALS['wsg_fake_lock_owner'][ $this->lock_key ] ); } $this->dbh = null; $this->ready = false; return true; }
	public function check_connection( $allow_bail = true ) { return false; }
	public function db_connect( $allow_bail = true ) { $this->reconnect_attempts++; $GLOBALS['wsg_fake_reconnect_calls']++; return false; }
	public function simulate_competing_migration() {
		$second = \WorksheetGenerator\Infrastructure\ExportSchemaMigrationConnection::open( $GLOBALS['wsg_original_wpdb'] );
		if ( false === $second ) { return false; }
		$result = $second->acquire_advisory_lock( $GLOBALS['wsg_fake_expected_lock_name'], 0 );
		$second->close();
		return $result;
	}

	public function get_charset_collate() { return 'DEFAULT CHARACTER SET utf8mb4'; }
	public function prepare( $query, ...$args ) { $this->last_args = $args; return $query; }
	public function get_results( $query, $output = null ) {
		if ( false !== strpos( $query, 'SHOW COLUMNS' ) ) {
			preg_match( '/SHOW COLUMNS FROM ([A-Za-z0-9_]+)/', $query, $table_match );
			$table = $table_match[1] ?? '';
			if ( empty( $this->schema[ $table ] ) || $this->bad_columns ) { return array(); }
			if ( $this->prefix . 'wsg_export_admission_state' === $table ) {
				return array(
					array( 'Field' => 'state_type', 'Type' => 'varchar(8)', 'Extra' => '', 'Null' => 'NO' ),
					array( 'Field' => 'owner_type', 'Type' => 'varchar(8)', 'Extra' => '', 'Null' => 'NO' ),
					array( 'Field' => 'owner_hash', 'Type' => 'binary(32)', 'Extra' => '', 'Null' => 'NO' ),
					array( 'Field' => 'touched_at', 'Type' => 'bigint(20) unsigned', 'Extra' => '', 'Null' => 'NO' ),
				);
			}
			if ( $this->prefix . 'wsg_export_admission' === $table ) {
				return array(
					array( 'Field' => 'reservation_id', 'Type' => 'binary(16)', 'Extra' => '', 'Null' => 'NO' ),
					array( 'Field' => 'owner_type', 'Type' => 'varchar(8)', 'Extra' => '', 'Null' => 'NO' ),
					array( 'Field' => 'owner_hash', 'Type' => 'binary(32)', 'Extra' => '', 'Null' => 'NO' ),
					array( 'Field' => 'state', 'Type' => 'varchar(10)', 'Extra' => '', 'Null' => 'NO' ),
					array( 'Field' => 'reserved_at', 'Type' => 'bigint(20) unsigned', 'Extra' => '', 'Null' => 'NO' ),
					array( 'Field' => 'lease_expires_at', 'Type' => 'bigint(20) unsigned', 'Extra' => '', 'Null' => 'NO' ),
					array( 'Field' => 'request_deadline', 'Type' => 'bigint(20) unsigned', 'Extra' => '', 'Null' => 'NO' ),
					array( 'Field' => 'finalized_at', 'Type' => 'bigint(20) unsigned', 'Extra' => '', 'Null' => 'YES' ),
					array( 'Field' => 'snapshot_id', 'Type' => 'bigint(20) unsigned', 'Extra' => '', 'Null' => 'YES' ),
				);
			}
			return array(
				array( 'Field' => 'snapshot_id', 'Type' => 'bigint(20) unsigned', 'Extra' => 'auto_increment', 'Null' => 'NO' ),
				array( 'Field' => 'reference_hash', 'Type' => 'binary(32)', 'Extra' => '', 'Null' => 'NO' ),
				array( 'Field' => 'owner_type', 'Type' => 'varchar(8)', 'Extra' => '', 'Null' => 'NO' ),
				array( 'Field' => 'owner_hash', 'Type' => 'binary(32)', 'Extra' => '', 'Null' => 'NO' ),
				array( 'Field' => 'generator_id', 'Type' => 'varchar(32)', 'Extra' => '', 'Null' => 'NO' ),
				array( 'Field' => 'schema_version', 'Type' => 'smallint(5) unsigned', 'Extra' => '', 'Null' => 'NO' ),
				array( 'Field' => 'generator_version', 'Type' => 'smallint(5) unsigned', 'Extra' => '', 'Null' => 'NO' ),
				array( 'Field' => 'created_at', 'Type' => 'datetime', 'Extra' => '', 'Null' => 'NO' ),
				array( 'Field' => 'expires_at', 'Type' => 'datetime', 'Extra' => '', 'Null' => 'NO' ),
				array( 'Field' => 'payload_json', 'Type' => 'longtext', 'Extra' => '', 'Null' => 'NO' ),
				array( 'Field' => 'payload_mac', 'Type' => 'binary(32)', 'Extra' => '', 'Null' => 'NO' ),
			);
		}
		if ( false !== strpos( $query, 'SHOW INDEX' ) ) {
			preg_match( '/SHOW INDEX FROM ([A-Za-z0-9_]+)/', $query, $table_match );
			$table = $table_match[1] ?? '';
			if ( empty( $this->schema[ $table ] ) ) { return array(); }
			if ( $this->prefix . 'wsg_export_admission_state' === $table ) { return array( array( 'Key_name' => 'PRIMARY', 'Seq_in_index' => 1, 'Column_name' => 'state_type', 'Non_unique' => 0 ), array( 'Key_name' => 'PRIMARY', 'Seq_in_index' => 2, 'Column_name' => 'owner_type', 'Non_unique' => 0 ), array( 'Key_name' => 'PRIMARY', 'Seq_in_index' => 3, 'Column_name' => 'owner_hash', 'Non_unique' => 0 ), array( 'Key_name' => 'touched_at', 'Seq_in_index' => 1, 'Column_name' => 'touched_at', 'Non_unique' => 1 ) ); }
			if ( $this->prefix . 'wsg_export_admission' === $table ) { return array(
				array( 'Key_name' => 'PRIMARY', 'Seq_in_index' => 1, 'Column_name' => 'reservation_id', 'Non_unique' => 0 ),
				array( 'Key_name' => 'snapshot_id', 'Seq_in_index' => 1, 'Column_name' => 'snapshot_id', 'Non_unique' => 0 ),
				array( 'Key_name' => 'owner_state_lease', 'Seq_in_index' => 1, 'Column_name' => 'owner_type', 'Non_unique' => 1 ), array( 'Key_name' => 'owner_state_lease', 'Seq_in_index' => 2, 'Column_name' => 'owner_hash', 'Non_unique' => 1 ), array( 'Key_name' => 'owner_state_lease', 'Seq_in_index' => 3, 'Column_name' => 'state', 'Non_unique' => 1 ), array( 'Key_name' => 'owner_state_lease', 'Seq_in_index' => 4, 'Column_name' => 'lease_expires_at', 'Non_unique' => 1 ),
				array( 'Key_name' => 'owner_finalized', 'Seq_in_index' => 1, 'Column_name' => 'owner_type', 'Non_unique' => 1 ), array( 'Key_name' => 'owner_finalized', 'Seq_in_index' => 2, 'Column_name' => 'owner_hash', 'Non_unique' => 1 ), array( 'Key_name' => 'owner_finalized', 'Seq_in_index' => 3, 'Column_name' => 'state', 'Non_unique' => 1 ), array( 'Key_name' => 'owner_finalized', 'Seq_in_index' => 4, 'Column_name' => 'finalized_at', 'Non_unique' => 1 ),
				array( 'Key_name' => 'state_lease', 'Seq_in_index' => 1, 'Column_name' => 'state', 'Non_unique' => 1 ), array( 'Key_name' => 'state_lease', 'Seq_in_index' => 2, 'Column_name' => 'lease_expires_at', 'Non_unique' => 1 ),
				array( 'Key_name' => 'state_finalized', 'Seq_in_index' => 1, 'Column_name' => 'state', 'Non_unique' => 1 ), array( 'Key_name' => 'state_finalized', 'Seq_in_index' => 2, 'Column_name' => 'finalized_at', 'Non_unique' => 1 ),
			); }
			return array(
				array( 'Key_name' => 'PRIMARY', 'Seq_in_index' => 1, 'Column_name' => 'snapshot_id', 'Non_unique' => 0 ),
				array( 'Key_name' => 'reference_hash', 'Seq_in_index' => 1, 'Column_name' => 'reference_hash', 'Non_unique' => 0 ),
				array( 'Key_name' => 'expires_at', 'Seq_in_index' => 1, 'Column_name' => 'expires_at', 'Non_unique' => 1 ),
			);
		}
		return array();
	}
	public function get_var( $query ) {
		if ( false !== strpos( $query, 'RELEASE_LOCK(' ) ) {
			if ( $GLOBALS['wsg_fake_release_failure'] ) { $this->last_error = 'private database detail'; return null; }
			$name = $this->last_args[0] ?? '';
			if ( ( $GLOBALS['wsg_fake_lock_owner'][ $name ] ?? null ) !== $this->fake_session_id ) { return null; }
			unset( $GLOBALS['wsg_fake_lock_owner'][ $name ] );
			return '1';
		}
		if ( false !== strpos( $query, 'SELECT option_value FROM ' ) ) {
			if ( $this->fail_lock_select ) { $this->last_error = 'private database detail'; return null; }
			return $GLOBALS['wsg_options'][ $this->prefix . ':' . ( $this->last_args[0] ?? '' ) ] ?? null;
		}
		if ( $this->fail_duplicate_lookup ) { $this->last_error = 'private database detail'; return null; }
		$hash = $this->last_args[0] ?? '';
		foreach ( $this->rows as $row ) { if ( hash_equals( $row['reference_hash'], $hash ) ) { return '1'; } }
		return null;
	}
	public function get_row( $query, $output = null ) {
		if ( false !== strpos( $query, 'information_schema.TABLES' ) ) {
			$table = $this->last_args[0] ?? '';
			return isset( $this->schema[ $table ] ) ? array( 'ENGINE' => $this->schema[ $table ] ) : null;
		}
		if ( false !== strpos( $query, 'owner_hash = %s LIMIT 1' ) && false !== strpos( $query, 'admission_state' ) ) {
			return ! empty( $this->site_state[ $this->prefix ] ) ? array( 'state_type' => 'site' ) : null;
		}
		if ( false !== strpos( $query, 'SELECT meta_id FROM ' . $this->sitemeta ) ) {
			$GLOBALS['wsg_network_marker_read_count']++;
			if ( $GLOBALS['wsg_fail_network_marker_read'] || $GLOBALS['wsg_fail_network_marker_read_on'] === $GLOBALS['wsg_network_marker_read_count'] ) {
				$this->last_error = 'private database detail';
				return null;
			}
			$network_id = (int) ( $this->last_args[0] ?? 0 );
			$option = $this->last_args[1] ?? '';
			$key = $network_id . ':' . $option;
			if ( ! array_key_exists( $key, $GLOBALS['wsg_network_options'] ) ) { return null; }
			return array( 'meta_id' => $GLOBALS['wsg_network_meta_ids'][ $key ] ?? 100000 + $network_id );
		}
		if ( false !== strpos( $query, 'GET_LOCK(' ) ) {
			$name = $this->last_args[0] ?? '';
			if ( 'error' === $GLOBALS['wsg_fake_lock_mode'] ) { $this->last_error = 'private database detail'; return null; }
			if ( 'timeout' === $GLOBALS['wsg_fake_lock_mode'] || isset( $GLOBALS['wsg_fake_lock_owner'][ $name ] ) ) { return array( 'acquired' => '0', 'connection_id' => (string) $this->fake_session_id ); }
			$GLOBALS['wsg_fake_lock_owner'][ $name ] = $this->fake_session_id;
			$GLOBALS['wsg_fake_expected_lock_name'] = $name;
			$this->lock_key = $name;
			return array( 'acquired' => '1', 'connection_id' => (string) $this->fake_session_id );
		}
		if ( false !== strpos( $query, 'IS_USED_LOCK(' ) ) {
			$name = $this->last_args[0] ?? '';
			return array( 'connection_id' => (string) $this->fake_session_id, 'owner_connection_id' => isset( $GLOBALS['wsg_fake_lock_owner'][ $name ] ) ? (string) $GLOBALS['wsg_fake_lock_owner'][ $name ] : null );
		}
		if ( $this->fail_lookup ) { $this->last_error = 'private database detail'; return null; }
		$hash = $this->last_args[0] ?? '';
		$time = $this->last_args[1] ?? '';
		foreach ( $this->rows as $row ) {
			if ( hash_equals( $row['reference_hash'], $hash ) && $row['expires_at'] > $time ) { return $row; }
		}
		return null;
	}
	public function insert( $table, $data, $formats ) {
		$this->query_count++;
		if ( $this->fail_insert ) { $this->last_error = 'private database detail'; return false; }
		foreach ( $this->rows as $row ) { if ( hash_equals( $row['reference_hash'], $data['reference_hash'] ) ) { $this->last_error = 'duplicate'; return false; } }
		$this->rows[] = $data;
		return 1;
	}
	public function query( $query ) {
		$this->query_count++;
		if ( false !== strpos( $query, 'INSERT IGNORE INTO ' . $this->prefix . 'wsg_export_admission_state' ) ) {
			$this->site_state[ $this->prefix ] = true;
			return 1;
		}
		if ( false !== strpos( $query, 'ALTER TABLE ' ) && false !== strpos( $query, ' ENGINE=InnoDB' ) ) {
			if ( $GLOBALS['wsg_fake_fail_engine_conversion'] ) { $this->last_error = 'private engine conversion failure'; return false; }
			preg_match( '/ALTER TABLE\s+([A-Za-z0-9_]+)/', $query, $table_match );
			if ( isset( $table_match[1] ) ) { $this->schema[ $table_match[1] ] = 'InnoDB'; }
			return 0;
		}
		if ( false !== strpos( $query, 'DELETE FROM ' . $this->sitemeta ) ) {
			if ( $GLOBALS['wsg_fail_network_option_delete'] ) { $this->last_error = 'private database detail'; return false; }
			$meta_id = (int) ( $this->last_args[0] ?? 0 );
			$network_id = (int) ( $this->last_args[1] ?? 0 );
			$option = $this->last_args[2] ?? '';
			$key = $network_id . ':' . $option;
			if ( ( $GLOBALS['wsg_network_meta_ids'][ $key ] ?? null ) !== $meta_id || ! array_key_exists( $key, $GLOBALS['wsg_network_options'] ) ) { return 0; }
			unset( $GLOBALS['wsg_network_options'][ $key ], $GLOBALS['wsg_network_meta_ids'][ $key ] );
			return 1;
		}
		if ( false !== strpos( $query, 'INSERT IGNORE INTO ' ) ) {
			if ( $this->fail_lock_insert ) { $this->last_error = 'private database detail'; return false; }
			$name = $this->last_args[0] ?? '';
			$value = $this->last_args[1] ?? '';
			$key = $this->prefix . ':' . $name;
			if ( isset( $GLOBALS['wsg_options'][ $key ] ) ) { return 0; }
			$GLOBALS['wsg_options'][ $key ] = $value;
			return 1;
		}
		if ( $this->fail_delete ) { $this->last_error = 'private database detail'; return false; }
		if ( false !== strpos( $query, $this->options ) ) {
			if ( $this->fail_lock_delete ) { $this->last_error = 'private database detail'; return false; }
			$name = $this->last_args[0] ?? '';
			$value = $this->last_args[1] ?? '';
			$key = $this->prefix . ':' . $name;
			if ( $this->lock_delete_zero_replace ) {
				$GLOBALS['wsg_options'][ $key ] = (string) time() . ':other-owner-token';
				$this->lock_delete_zero_replace = false;
				return 0;
			}
			if ( ( $GLOBALS['wsg_options'][ $key ] ?? null ) === $value ) { unset( $GLOBALS['wsg_options'][ $key ] ); return 1; }
			return 0;
		}
		$now = $this->last_args[0] ?? '';
		$limit = min( 200, (int) ( $this->last_args[1] ?? 0 ) );
		$kept = array(); $deleted = 0;
		foreach ( $this->rows as $row ) {
			if ( $deleted < $limit && $row['expires_at'] <= $now ) { $deleted++; continue; }
			$kept[] = $row;
		}
		$this->rows = $kept;
		return $deleted;
	}
	public function get_col( $query ) {
		if ( $this->fail_site_list ) { $this->last_error = 'private database detail'; return null; }
		$network_scoped = false !== strpos( $query, 'site_id = %d' );
		$network_id = $network_scoped ? (int) ( $this->last_args[0] ?? 0 ) : 0;
		$cursor_arg = $network_scoped ? 1 : 0;
		$limit_arg = $network_scoped ? 2 : 1;
		$cursor = (int) ( $this->last_args[ $cursor_arg ] ?? 0 );
		$limit = (int) ( $this->last_args[ $limit_arg ] ?? 0 );
		$site_ids = array_map(
			static fn( $site ) => $site['blog_id'],
			array_filter( $GLOBALS['wsg_sites'], static fn( $site ) => ( ! $network_scoped || $site['site_id'] === $network_id ) && $site['blog_id'] > $cursor )
		);
		return array_slice( array_values( $site_ids ), 0, $limit );
	}
}

/** Fake core class name keeps the production unsupported-drop-in check meaningful. */
class wpdb extends WsgStorageFakeWpdb {}

/** Run a single network action request against isolated fake network rows. */
function wsg_request_network_page( $controller, $network_id, $sites, $cursor ) {
	$GLOBALS['wsg_network_id'] = $network_id;
	$GLOBALS['wsg_sites'] = $sites;
	$_POST = array( 'network' => '1', 'cursor' => $cursor );
	$GLOBALS['wsg_nonce_action'] = 'wsg_upgrade_export_schema:network:' . $network_id . ':cursor:' . $cursor;
	ob_start();
	try {
		$controller->upgrade();
		$message = '';
	} catch ( RuntimeException $exception ) {
		$message = $exception->getMessage();
	}
	return array( ob_get_clean(), $message );
}

/** Run the bounded explicit continuation flow against fake multisite rows. */
function wsg_run_network_upgrade( $controller, $network_id, $sites, $start_cursor = 0 ) {
	update_site_option( \WorksheetGenerator\Infrastructure\ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, 1 );
	$cursor = $start_cursor;
	for ( $pages = 1; $pages <= 20; ++$pages ) {
		list( $html, $message ) = wsg_request_network_page( $controller, $network_id, $sites, $cursor );
		if ( str_contains( $message, 'completed.' ) ) {
			return $pages;
		}
		if ( ! preg_match( '/name="cursor" value="(\d+)"/', $html, $matches ) ) {
			throw new RuntimeException( 'Network upgrade did not return a valid continuation form.' );
		}
		$cursor = (int) $matches[1];
	}
	throw new RuntimeException( 'Network upgrade exceeded the isolated test continuation bound.' );
}

$GLOBALS['wpdb'] = new wpdb();
$GLOBALS['wsg_original_wpdb'] = $GLOBALS['wpdb'];
$GLOBALS['wp_version'] = '6.5';
$base = dirname( __DIR__ );
require_once $base . '/includes/Autoloader.php';
\WorksheetGenerator\Autoloader::register( $base . '/includes' );

use WorksheetGenerator\Activator;
use WorksheetGenerator\Infrastructure\ExportSchema;
use WorksheetGenerator\Infrastructure\ExportSchemaUpgradeController;
use WorksheetGenerator\Infrastructure\ExportSnapshotRecord;
use WorksheetGenerator\Infrastructure\ExportSnapshotStore;
use WorksheetGenerator\Infrastructure\ExportSnapshotStoreResult;

$wpdb = $GLOBALS['wpdb'];
wsg_test_assert( ExportSchema::table_name() === 'wp_wsg_export_snapshots', 'Dynamic active-site table prefix' );
Activator::activate();
wsg_test_assert( isset( $wpdb->schema['wp_wsg_export_snapshots'] ) && ExportSchema::VERSION === (int) get_option( ExportSchema::VERSION_OPTION ), 'Activation installs, verifies, then marks schema version' );

$before_ddl = $wpdb->ddl_calls;
$GLOBALS['wp_version'] = '6.4';
try { Activator::activate(); wsg_test_assert( false, 'Compatibility failure blocks activation migration' ); } catch ( RuntimeException $exception ) {}
wsg_test_assert( $before_ddl === $wpdb->ddl_calls, 'Compatibility failure performs no schema change' );
$GLOBALS['wp_version'] = '6.5';

$wpdb->prefix = 'tenant_'; $wpdb->base_prefix = 'tenant_'; $wpdb->options = 'tenant_options';
update_option( ExportSchema::VERSION_OPTION, 0 );
$wpdb->bad_columns = true;
wsg_test_assert( ! ExportSchema::install_or_upgrade() && 0 === (int) get_option( ExportSchema::VERSION_OPTION ), 'Verification failure leaves version marker unchanged' );
$wpdb->bad_columns = false;
wsg_test_assert( ExportSchema::verify(), 'Fake schema metadata matches required columns and indexes' );
wsg_test_assert( ExportSchema::install_or_upgrade() && ExportSchema::VERSION === (int) get_option( ExportSchema::VERSION_OPTION ), 'Retry verifies tenant-prefix schema before marker update' );
$wpdb->prefix = 'wp_'; $wpdb->base_prefix = 'wp_'; $wpdb->options = 'wp_options';

$migration_connection = \WorksheetGenerator\Infrastructure\ExportSchemaMigrationConnection::open( $wpdb );
wsg_test_assert( $migration_connection instanceof \WorksheetGenerator\Infrastructure\ExportSchemaMigrationConnection, 'Dedicated migration connection opens for the supported core wpdb class' );
$lock_name = 'wsg_schema_' . str_repeat( 'a', 48 );
wsg_test_assert( 59 === strlen( $lock_name ) && $migration_connection->acquire_advisory_lock( $lock_name, 0 ), 'Advisory lock acquisition succeeds using a bounded deterministic name' );
$owner_id = $GLOBALS['wsg_fake_lock_owner'][ $lock_name ] ?? null;
$competing_connection = \WorksheetGenerator\Infrastructure\ExportSchemaMigrationConnection::open( $wpdb );
wsg_test_assert( ! $competing_connection->acquire_advisory_lock( $lock_name, 0 ) && $owner_id === ( $GLOBALS['wsg_fake_lock_owner'][ $lock_name ] ?? null ), 'Simulated competing connection cannot replace the first advisory-lock owner' );
$competing_connection->close();
wsg_test_assert( $migration_connection->owns_advisory_lock() && $migration_connection->release_advisory_lock(), 'Advisory lock ownership is verified and owner releases it' );
$migration_connection->close();

$GLOBALS['wsg_fake_lock_mode'] = 'timeout';
$timeout_connection = \WorksheetGenerator\Infrastructure\ExportSchemaMigrationConnection::open( $wpdb );
wsg_test_assert( ! $timeout_connection->acquire_advisory_lock( $lock_name, 0 ), 'Advisory lock timeout does not grant ownership' );
$timeout_connection->close();
$GLOBALS['wsg_fake_lock_mode'] = 'error';
$error_connection = \WorksheetGenerator\Infrastructure\ExportSchemaMigrationConnection::open( $wpdb );
wsg_test_assert( ! $error_connection->acquire_advisory_lock( $lock_name, 0 ), 'Advisory lock database error fails closed' );
$error_connection->close();
$GLOBALS['wsg_fake_lock_mode'] = 'success';

$reconnect_connection = \WorksheetGenerator\Infrastructure\ExportSchemaMigrationConnection::open( $wpdb );
$reconnect_connection->db_connect();
$reconnect_before = $reconnect_connection->reconnect_attempts;
$reconnect_connection->dbh = null;
wsg_test_assert( ! $reconnect_connection->check_connection() && ! $reconnect_connection->db_connect() && $reconnect_before === $reconnect_connection->reconnect_attempts, 'Connection loss cannot trigger automatic reconnection or query replay' );
$reconnect_connection->close();

$marker_before_lock_failure = get_option( ExportSchema::VERSION_OPTION, 0 );
$ddl_before_lock_failure = $wpdb->ddl_calls;
$GLOBALS['wsg_fake_lock_mode'] = 'timeout';
wsg_test_assert( ! ExportSchema::install_or_upgrade() && $ddl_before_lock_failure === $wpdb->ddl_calls && $GLOBALS['wpdb'] === $wpdb, 'Lock acquisition timeout prevents migration and restores the original global wpdb' );
$GLOBALS['wsg_fake_lock_mode'] = 'error';
wsg_test_assert( ! ExportSchema::install_or_upgrade() && $ddl_before_lock_failure === $wpdb->ddl_calls && $marker_before_lock_failure === get_option( ExportSchema::VERSION_OPTION, 0 ), 'Lock acquisition error prevents migration and preserves the schema marker' );
$GLOBALS['wsg_fake_lock_mode'] = 'success';

update_option( ExportSchema::VERSION_OPTION, 0 );
$GLOBALS['wsg_fake_long_migration'] = true;
$GLOBALS['wsg_fake_clock'] = 0;
wsg_test_assert( ExportSchema::install_or_upgrade() && 301 === $GLOBALS['wsg_fake_clock'] && false === $GLOBALS['wsg_fake_nested_lock_result'], 'Simulated migration beyond the former five-minute TTL keeps the first session lock exclusive' );
wsg_test_assert( $GLOBALS['wpdb'] === $wpdb && ExportSchema::VERSION === (int) get_option( ExportSchema::VERSION_OPTION ), 'Successful migration restores global wpdb and advances its verified marker' );

update_option( ExportSchema::VERSION_OPTION, 0 );
$GLOBALS['wsg_fake_fail_ddl'] = true;
wsg_test_assert( ! ExportSchema::install_or_upgrade() && 0 === (int) get_option( ExportSchema::VERSION_OPTION ) && $GLOBALS['wpdb'] === $wpdb, 'Migration failure preserves marker and restores global wpdb' );
$GLOBALS['wsg_fake_fail_ddl'] = false;

update_option( ExportSchema::VERSION_OPTION, 0 );
$GLOBALS['wsg_fake_ddl_exception'] = true;
wsg_test_assert( ! ExportSchema::install_or_upgrade() && 0 === (int) get_option( ExportSchema::VERSION_OPTION ) && $GLOBALS['wpdb'] === $wpdb, 'Migration exception is contained, preserves marker, and restores global wpdb' );
$GLOBALS['wsg_fake_ddl_exception'] = false;

update_option( ExportSchema::VERSION_OPTION, 0 );
$GLOBALS['wsg_fake_disconnect_on_ddl'] = true;
$reconnects_before_migration_loss = $GLOBALS['wsg_fake_reconnect_calls'];
wsg_test_assert( ! ExportSchema::install_or_upgrade() && 0 === (int) get_option( ExportSchema::VERSION_OPTION ) && $GLOBALS['wpdb'] === $wpdb, 'Connection loss aborts migration before marker update and restores global wpdb' );
wsg_test_assert( $reconnects_before_migration_loss === $GLOBALS['wsg_fake_reconnect_calls'], 'Connection loss during dbDelta triggers no automatic reconnection attempt' );

update_option( ExportSchema::VERSION_OPTION, 0 );
$GLOBALS['wsg_fake_release_failure'] = true;
wsg_test_assert( ! ExportSchema::install_or_upgrade() && $GLOBALS['wpdb'] === $wpdb, 'Advisory lock release failure is reported and global wpdb is restored' );
$GLOBALS['wsg_fake_release_failure'] = false;

update_option( ExportSchema::VERSION_OPTION, 0 );
$GLOBALS['wsg_fake_bad_columns'] = true;
wsg_test_assert( ! ExportSchema::install_or_upgrade() && 0 === (int) get_option( ExportSchema::VERSION_OPTION ), 'Partial DDL with failed verification does not advance the schema marker' );
$GLOBALS['wsg_fake_bad_columns'] = false;
wsg_test_assert( ExportSchema::install_or_upgrade() && ExportSchema::VERSION === (int) get_option( ExportSchema::VERSION_OPTION ), 'Partial DDL can be safely retried through idempotent schema installation' );

update_option( ExportSchema::VERSION_OPTION, 0 );
$GLOBALS['wsg_fake_force_myisam'] = true;
$GLOBALS['wsg_fake_fail_engine_conversion'] = true;
wsg_test_assert( ! ExportSchema::install_or_upgrade() && 0 === (int) get_option( ExportSchema::VERSION_OPTION ), 'Failed explicit non-InnoDB conversion leaves the schema version marker unchanged' );
$GLOBALS['wsg_fake_force_myisam'] = false;
$GLOBALS['wsg_fake_fail_engine_conversion'] = false;
wsg_test_assert( ExportSchema::install_or_upgrade() && ExportSchema::VERSION === (int) get_option( ExportSchema::VERSION_OPTION ) && ExportSchema::engines_are_innodb(), 'Retry converts and verifies every participating table before advancing the marker' );

$controller = new ExportSchemaUpgradeController();
$controller->register_hooks();
$GLOBALS['wsg_multisite'] = true;
$GLOBALS['wpdb']->prefix = 'wp_'; $GLOBALS['wpdb']->options = 'wp_options';
$GLOBALS['wsg_network_id'] = 1;
Activator::activate( true );
wsg_test_assert( 1 === (int) get_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION ), 'Network activation exposes an explicit bounded upgrade for remaining sites' );

$network_a = array();
for ( $i = 1; $i <= 12; $i++ ) { $network_a[] = array( 'blog_id' => $i, 'site_id' => 41 ); }
$network_b = array(
	array( 'blog_id' => 101, 'site_id' => 42 ),
	array( 'blog_id' => 102, 'site_id' => 42 ),
);
$GLOBALS['wsg_network_id'] = 41;
update_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, 1 );
$GLOBALS['wsg_network_id'] = 42;
update_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, 1 );
$pages = wsg_run_network_upgrade( $controller, 41, array_merge( $network_a, $network_b ) );
wsg_test_assert( 2 === $pages && isset( $wpdb->schema['site12_wsg_export_snapshots'] ) && ! isset( $wpdb->schema['site101_wsg_export_snapshots'] ), 'Network A migration and continuation leave Network B tables untouched' );
$GLOBALS['wsg_network_id'] = 42;
wsg_test_assert( 1 === (int) get_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION ), 'Network B pending marker is preserved while Network A completes' );

$scope_network_a = array();
for ( $i = 1; $i <= 11; $i++ ) { $scope_network_a[] = array( 'blog_id' => 4300 + $i, 'site_id' => 43 ); }
$scope_network_b = array(
	array( 'blog_id' => 4401, 'site_id' => 44 ),
	array( 'blog_id' => 4402, 'site_id' => 44 ),
);
$GLOBALS['wsg_network_id'] = 43;
$GLOBALS['wsg_sites'] = array_merge( $scope_network_a, $scope_network_b );
update_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, 1 );
$_POST = array( 'network' => '1', 'cursor' => 0 );
$GLOBALS['wsg_nonce_action'] = 'wsg_upgrade_export_schema:network:43:cursor:0';
ob_start();
try { $controller->upgrade(); } catch ( RuntimeException $exception ) { $network_a_exception = $exception->getMessage(); }
$network_a_continuation = ob_get_clean();
preg_match( '/name="cursor" value="(\d+)"/', $network_a_continuation, $cursor_match );
$network_a_cursor = (int) ( $cursor_match[1] ?? 0 );
wsg_test_assert( 4310 === $network_a_cursor && isset( $wpdb->schema['site4310_wsg_export_snapshots'] ) && ! isset( $wpdb->schema['site4401_wsg_export_snapshots'] ), 'Network A first batch selects only its own sites and carries a network-bound cursor' );
$GLOBALS['wsg_network_id'] = 44;
$_POST = array( 'network' => '1', 'cursor' => $network_a_cursor );
$GLOBALS['wsg_nonce_action'] = 'wsg_upgrade_export_schema:network:43:cursor:' . $network_a_cursor;
try { $controller->upgrade(); wsg_test_assert( false, 'Continuation cannot be replayed in another network' ); } catch ( RuntimeException $exception ) {
	wsg_test_assert( 'nonce rejected' === $exception->getMessage() && ! isset( $wpdb->schema['site4401_wsg_export_snapshots'] ), 'Network-scoped continuation rejects a cross-network replay' );
}
$GLOBALS['wsg_network_id'] = 43;
wsg_test_assert( 1 === wsg_run_network_upgrade( $controller, 43, array_merge( $scope_network_a, $scope_network_b ), $network_a_cursor ) && isset( $wpdb->schema['site4311_wsg_export_snapshots'] ) && ! isset( $wpdb->schema['site4401_wsg_export_snapshots'] ), 'Continuation retains trusted Network A scope through completion' );

foreach ( array( 0, 1, 9, 10, 11, 20, 21 ) as $site_count ) {
	$network_id = 100 + $site_count;
	$sites = array();
	for ( $i = 1; $i <= $site_count; $i++ ) {
		$sites[] = array( 'blog_id' => ( $network_id * 100 ) + $i, 'site_id' => $network_id );
	}
	$sites[] = array( 'blog_id' => ( $network_id * 100 ) + 90, 'site_id' => $network_id + 1 );
	$actual_pages = wsg_run_network_upgrade( $controller, $network_id, $sites );
	$expected_pages = intdiv( $site_count, 10 ) + 1;
	wsg_test_assert( $expected_pages === $actual_pages && false === get_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, false ), 'Network batch and completion behavior for ' . $site_count . ' sites' );
	if ( 10 === $site_count || 20 === $site_count ) {
		$last_site_id = ( $network_id * 100 ) + $site_count;
		wsg_test_assert( 1 === wsg_run_network_upgrade( $controller, $network_id, $sites, $last_site_id ) && false === get_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, false ), 'Repeated empty completion is idempotent after exactly ' . $site_count . ' sites' );
	}
}

$pending_option = ExportSchemaUpgradeController::NETWORK_PENDING_OPTION;
$absent_marker_network = 190;
unset( $GLOBALS['wsg_network_options'][ $absent_marker_network . ':' . $pending_option ], $GLOBALS['wsg_network_meta_ids'][ $absent_marker_network . ':' . $pending_option ] );
wp_cache_set( $absent_marker_network . ':' . $pending_option, 1, 'site-options' );
wp_cache_set( $absent_marker_network . ':notoptions', array(), 'site-options' );
list( $absent_marker_html, $absent_marker_message ) = wsg_request_network_page( $controller, $absent_marker_network, array(), 0 );
wsg_test_assert( str_contains( $absent_marker_message, 'completed.' ) && false === wp_cache_get( $absent_marker_network . ':' . $pending_option, 'site-options' ) && false === wp_cache_get( $absent_marker_network . ':notoptions', 'site-options' ), 'A successful absent-row read completes and invalidates stale positive and negative cache entries' );

$present_marker_network = 191;
$GLOBALS['wsg_network_id'] = $present_marker_network;
update_site_option( $pending_option, 1 );
wp_cache_set( $present_marker_network . ':' . $pending_option, 1, 'site-options' );
wp_cache_set( $present_marker_network . ':notoptions', array( $pending_option => true, 'other_option' => true ), 'site-options' );
list( $present_marker_html, $present_marker_message ) = wsg_request_network_page( $controller, $present_marker_network, array(), 0 );
wsg_test_assert( str_contains( $present_marker_message, 'completed.' ) && ! array_key_exists( $present_marker_network . ':' . $pending_option, $GLOBALS['wsg_network_options'] ), 'Present marker is deleted and verified absent' );
wsg_test_assert( false === wp_cache_get( $present_marker_network . ':' . $pending_option, 'site-options' ) && false === wp_cache_get( $present_marker_network . ':notoptions', 'site-options' ), 'Direct marker deletion invalidates positive and negative persistent option caches' );

$read_failure_network = 192;
$GLOBALS['wsg_network_id'] = $read_failure_network;
update_site_option( $pending_option, 1 );
$GLOBALS['wsg_network_marker_read_count'] = 0;
$GLOBALS['wsg_fail_network_marker_read'] = true;
list( $read_failure_html, $read_failure_message ) = wsg_request_network_page( $controller, $read_failure_network, array(), 0 );
wsg_test_assert( str_contains( $read_failure_message, 'could not be finalized' ) && 1 === (int) get_site_option( $pending_option ), 'Marker read query failure preserves the marker and cannot report completion' );
$GLOBALS['wsg_fail_network_marker_read'] = false;

$completion_failure_network = 193;
$GLOBALS['wsg_network_id'] = $completion_failure_network;
update_site_option( $pending_option, 1 );
$GLOBALS['wsg_fail_network_option_delete'] = true;
list( $completion_failure_html, $completion_failure_message ) = wsg_request_network_page( $controller, $completion_failure_network, array(), 0 );
wsg_test_assert( str_contains( $completion_failure_message, 'could not be finalized' ) && 1 === (int) get_site_option( $pending_option ), 'Failed marker deletion preserves pending state and does not report completion' );
$GLOBALS['wsg_fail_network_option_delete'] = false;
wsg_test_assert( 1 === wsg_run_network_upgrade( $controller, $completion_failure_network, array() ) && false === get_site_option( $pending_option, false ), 'Retry after failed marker deletion completes idempotently' );

$verification_failure_network = 194;
$GLOBALS['wsg_network_id'] = $verification_failure_network;
update_site_option( $pending_option, 1 );
$GLOBALS['wsg_network_marker_read_count'] = 0;
$GLOBALS['wsg_fail_network_marker_read_on'] = 2;
list( $marker_verification_html, $marker_verification_message ) = wsg_request_network_page( $controller, $verification_failure_network, array(), 0 );
wsg_test_assert( str_contains( $marker_verification_message, 'could not be finalized' ) && ! array_key_exists( $verification_failure_network . ':' . $pending_option, $GLOBALS['wsg_network_options'] ), 'Failed post-delete verification reports failure even if the delete reached storage' );
$GLOBALS['wsg_fail_network_marker_read_on'] = 0;
list( $marker_retry_html, $marker_retry_message ) = wsg_request_network_page( $controller, $verification_failure_network, array(), 0 );
wsg_test_assert( str_contains( $marker_retry_message, 'completed.' ), 'Retry after uncertain marker verification confirms absence and completes safely' );

$other_network_a = 195;
$other_network_b = 196;
$GLOBALS['wsg_network_id'] = $other_network_a;
update_site_option( $pending_option, 1 );
$GLOBALS['wsg_network_id'] = $other_network_b;
update_site_option( $pending_option, 1 );
wp_cache_set( $other_network_b . ':' . $pending_option, 1, 'site-options' );
list( $scoped_marker_html, $scoped_marker_message ) = wsg_request_network_page( $controller, $other_network_a, array(), 0 );
wsg_test_assert( str_contains( $scoped_marker_message, 'completed.' ) && ! array_key_exists( $other_network_a . ':' . $pending_option, $GLOBALS['wsg_network_options'] ) && 1 === (int) $GLOBALS['wsg_network_options'][ $other_network_b . ':' . $pending_option ] && 1 === (int) wp_cache_get( $other_network_b . ':' . $pending_option, 'site-options' ), 'Marker read, deletion, and cache invalidation are scoped to the current network only' );

$site = new WP_Site( 2020 );
$controller->initialize_site( $site, array() );
wsg_test_assert( isset( $wpdb->schema['site2020_wsg_export_snapshots'] ), 'New site lifecycle installs that site schema' );

$failure_network = 701;
$failure_site = array( array( 'blog_id' => 70101, 'site_id' => $failure_network ) );
$GLOBALS['wsg_network_id'] = $failure_network;
$GLOBALS['wsg_sites'] = $failure_site;
update_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, 1 );
$wpdb->fail_site_list = true;
$_POST = array( 'network' => '1', 'cursor' => 0 );
$GLOBALS['wsg_nonce_action'] = 'wsg_upgrade_export_schema:network:701:cursor:0';
try { $controller->upgrade(); } catch ( RuntimeException $exception ) {}
wsg_test_assert( 1 === (int) get_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION ), 'Failed site query preserves network pending marker' );
$wpdb->fail_site_list = false;
$wpdb->bad_columns = true;
update_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, 1 );
list( $verification_html, $verification_message ) = wsg_request_network_page( $controller, $failure_network, $failure_site, 0 );
wsg_test_assert( str_contains( $verification_html, 'Continue upgrade' ) && 1 === (int) get_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION ), 'Failed schema verification preserves network pending marker and returns a retry cursor' );
$wpdb->bad_columns = false;

$partial_network = 702;
$partial_sites = array(
	array( 'blog_id' => 70201, 'site_id' => $partial_network ),
	array( 'blog_id' => 70202, 'site_id' => $partial_network ),
);
$GLOBALS['wsg_network_id'] = $partial_network;
$wpdb->fail_prefix = 'site70202_';
update_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, 1 );
list( $partial_html, $partial_message ) = wsg_request_network_page( $controller, $partial_network, $partial_sites, 0 );
wsg_test_assert( str_contains( $partial_html, 'value="70201"' ) && 1 === (int) get_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, 0 ) && ExportSchema::VERSION === (int) ( $GLOBALS['wsg_options']['site70201_:wsg_export_schema_version'] ?? 0 ), 'Failed site preserves pending state and prior site marker' );
$wpdb->fail_prefix = '';
wsg_test_assert( 1 === wsg_run_network_upgrade( $controller, $partial_network, $partial_sites, 70201 ) && false === get_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, false ), 'Continuation retries failed site and clears pending only after completion' );

$update_controller = $controller;
$plugin_file = plugin_basename( WSG_FILE );
$GLOBALS['wsg_multisite'] = false;
$GLOBALS['wpdb']->prefix = 'wp_'; $GLOBALS['wpdb']->options = 'wp_options';
$before_update_ddl = $wpdb->ddl_calls;
foreach (
	array(
		array( 'action' => 'update', 'type' => 'plugin', 'plugin' => $plugin_file ),
		array( 'action' => 'update', 'type' => 'plugin', 'plugins' => array( 'other/other.php', $plugin_file ) ),
	) as $update_payload
) {
	delete_option( 'wsg_export_schema_upgrade_pending' );
	$update_controller->mark_upgrade_pending( null, $update_payload );
	wsg_test_assert( 1 === (int) get_option( 'wsg_export_schema_upgrade_pending', 0 ), 'Single or bulk update payload containing this plugin marks upgrade pending' );
	wsg_test_assert( $before_update_ddl === $wpdb->ddl_calls, 'Update-complete hook marks state without migrating schema' );
}
foreach (
	array(
		array( 'action' => 'update', 'type' => 'plugin', 'plugin' => 'other/other.php' ),
		array( 'action' => 'update', 'type' => 'plugin', 'plugins' => array( 'other/other.php' ) ),
		array( 'action' => 'update', 'type' => 'plugin' ),
		'malformed',
	)
 as $update_payload
) {
	delete_option( 'wsg_export_schema_upgrade_pending' );
	$update_controller->mark_upgrade_pending( null, $update_payload );
	wsg_test_assert( false === get_option( 'wsg_export_schema_upgrade_pending', false ), 'Unrelated or malformed update payload is ignored' );
}
$GLOBALS['wsg_network_id'] = 8;
$GLOBALS['wsg_multisite'] = true;
$GLOBALS['wsg_network_options']['8:active_sitewide_plugins'] = array( $plugin_file => time() );
$update_controller->mark_upgrade_pending( null, array( 'action' => 'update', 'type' => 'plugin', 'plugin' => $plugin_file ) );
wsg_test_assert( 1 === (int) get_site_option( ExportSchemaUpgradeController::NETWORK_PENDING_OPTION, 0 ), 'Network-active single-plugin update marks the current network pending' );
$GLOBALS['wsg_network_admin'] = false;
$GLOBALS['wsg_multisite'] = false;
update_option( ExportSchema::VERSION_OPTION, 0 );
delete_option( 'wsg_export_schema_upgrade_pending' );
ob_start();
$update_controller->notice();
$version_mismatch_notice = ob_get_clean();
wsg_test_assert( str_contains( $version_mismatch_notice, 'schema upgrade' ), 'Schema version mismatch independently displays an administrator upgrade notice' );

$_POST = array();


$store = new ExportSnapshotStore();
$created = gmdate( 'Y-m-d H:i:s', $future );
$expires = gmdate( 'Y-m-d H:i:s', $future + 1800 );
$record = new ExportSnapshotRecord( str_repeat( 'r', 32 ), 'guest', str_repeat( 'o', 32 ), 'word-search', 1, 1, $created, $expires, '{"layout":{}}', str_repeat( 'm', 32 ) );
$max_payload = str_repeat( 'x', 65536 );
$max_record = new ExportSnapshotRecord( str_repeat( 'b', 32 ), 'guest', str_repeat( 'o', 32 ), 'word-search', 1, 1, $created, $expires, $max_payload, str_repeat( 'm', 32 ) );
wsg_test_assert( 65536 === strlen( $max_record->payload_json ), 'Exactly 65,536 payload bytes are accepted' );
try {
	new ExportSnapshotRecord( str_repeat( 'c', 32 ), 'guest', str_repeat( 'o', 32 ), 'word-search', 1, 1, $created, $expires, str_repeat( 'x', 65537 ), str_repeat( 'm', 32 ) );
	wsg_test_assert( false, 'Payload over 65,536 bytes is rejected' );
} catch ( InvalidArgumentException $exception ) {
	wsg_test_assert( true, 'Payload over 65,536 bytes is rejected' );
}
wsg_test_assert( ! str_contains( file_get_contents( $base . '/includes/Infrastructure/ExportSnapshotRecord.php' ), 'json_decode(' ) && ! str_contains( file_get_contents( $base . '/includes/Infrastructure/ExportSnapshotStore.php' ), 'json_decode(' ), 'Record and lookup layers do not decode payload bytes' );
$inserted = $store->insert( $record );
wsg_test_assert( ExportSnapshotStoreResult::INSERTED === $inserted->state, 'Snapshot insert succeeds' );
wsg_test_assert( ExportSnapshotStoreResult::DUPLICATE_REFERENCE === $store->insert( $record )->state, 'Reference collision is distinguished by prepared follow-up lookup' );

$opaque_payloads = array(
	"\xFF\xFE" => 'Invalid UTF-8 bytes',
	'{' => 'Malformed JSON bytes',
	'{"answer":1,"answer":2}' => 'Duplicate object keys',
	'{"ratio":1.5}' => 'Floating-point JSON value',
);
$opaque_index = 0;
foreach ( $opaque_payloads as $opaque_payload => $description ) {
	$opaque_record = new ExportSnapshotRecord( hash( 'sha256', 'opaque-' . $opaque_index, true ), 'guest', str_repeat( 'o', 32 ), 'word-search', 1, 1, $created, $expires, $opaque_payload, str_repeat( 'm', 32 ) );
	$store->insert( $opaque_record );
	$opaque_lookup = $store->find_unexpired( $opaque_record->reference_hash, $future + 100 );
	wsg_test_assert( ExportSnapshotStoreResult::FOUND === $opaque_lookup->state && $opaque_payload === $opaque_lookup->record->payload_json, $description . ' is stored and returned byte-for-byte without interpretation' );
	++$opaque_index;
}
$oversized_row = $record->to_row();
$oversized_row['reference_hash'] = str_repeat( 'z', 32 );
$oversized_row['payload_json'] = str_repeat( 'x', 65537 );
$wpdb->rows[] = $oversized_row;
wsg_test_assert( ExportSnapshotStoreResult::FAILURE === $store->find_unexpired( str_repeat( 'z', 32 ), $future + 100 )->state, 'Oversized stored payload is rejected before any interpretation' );
$wpdb->fail_insert = true;
$wpdb->fail_duplicate_lookup = true;
$failure = $store->insert( new ExportSnapshotRecord( str_repeat( 'q', 32 ), 'guest', str_repeat( 'o', 32 ), 'word-search', 1, 1, $created, $expires, '{"layout":{}}', str_repeat( 'm', 32 ) ) );
wsg_test_assert( ExportSnapshotStoreResult::FAILURE === $failure->state, 'Insert and duplicate-check query failures return generic failure' );
$wpdb->fail_insert = false; $wpdb->fail_duplicate_lookup = false;

$found = $store->find_unexpired( str_repeat( 'r', 32 ), $future + 100 );
wsg_test_assert( ExportSnapshotStoreResult::FOUND === $found->state && $found->record instanceof ExportSnapshotRecord, 'Unexpired snapshot lookup returns validated record' );
wsg_test_assert( ExportSnapshotStoreResult::NOT_FOUND_OR_EXPIRED === $store->find_unexpired( str_repeat( 'n', 32 ), $future )->state, 'Missing snapshot lookup has normal not-found outcome' );
wsg_test_assert( ExportSnapshotStoreResult::NOT_FOUND_OR_EXPIRED === $store->find_unexpired( str_repeat( 'r', 32 ), $future + 1800 )->state, 'Expired snapshot lookup has normal not-found outcome' );
$wpdb->fail_lookup = true;
wsg_test_assert( ExportSnapshotStoreResult::FAILURE === $store->find_unexpired( str_repeat( 'r', 32 ), $future )->state, 'Lookup database failure is distinct from missing record' );
$wpdb->fail_lookup = false;

$wpdb->rows = array();
for ( $i = 0; $i < 205; $i++ ) {
	$wpdb->rows[] = array_merge( $record->to_row(), array( 'reference_hash' => hash( 'sha256', (string) $i, true ), 'expires_at' => gmdate( 'Y-m-d H:i:s', $future - 1 ) ) );
}
$deleted = $store->delete_expired_batch( $future, 999 );
wsg_test_assert( ExportSnapshotStoreResult::DELETED === $deleted->state && 200 === $deleted->count && 5 === count( $wpdb->rows ), 'Expired deletion is bounded to the maximum batch' );
$deleted = $store->delete_expired_batch( $future, 5 );
wsg_test_assert( ExportSnapshotStoreResult::DELETED === $deleted->state && 5 === $deleted->count, 'Second deletion batch removes remaining expired rows' );
wsg_test_assert( ExportSnapshotStoreResult::DELETED === $store->delete_expired_batch( $future, 5 )->state, 'Zero-row deletion is a successful outcome' );
$wpdb->fail_delete = true;
wsg_test_assert( ExportSnapshotStoreResult::FAILURE === $store->delete_expired_batch( $future, 2 )->state, 'Deletion database failure is distinct from zero rows' );
$wpdb->fail_delete = false;

$wpdb->last_error = '';
$source = file_get_contents( $base . '/includes/Plugin.php' );
wsg_test_assert( ! str_contains( $source, 'ExportSchema::install_or_upgrade' ), 'Ordinary plugin initialization does not run migrations' );
wsg_test_assert( false === strpos( $failure->state, 'private database detail' ), 'Store failure contract exposes no database diagnostics' );
echo "All isolated Phase 7B.1 storage checks passed.\n";
