<?php
/** Real MariaDB concurrency tests, restricted to the named disposable database. @package WorksheetGenerator */
if ( 'cli' !== PHP_SAPI || PHP_VERSION_ID < 80100 ) { exit( 2 ); }
$database = getenv( 'WSG_TEST_DB_NAME' ) ?: '';
$socket = getenv( 'WSG_TEST_DB_SOCKET' ) ?: '';
if ( 'wsg_admission_test' !== $database || '' === $socket ) { fwrite( STDERR, "Set WSG_TEST_DB_NAME=wsg_admission_test and WSG_TEST_DB_SOCKET to an isolated socket.\n" ); exit( 2 ); }
define( 'ABSPATH', dirname( __DIR__, 4 ) . '/' );
define( 'WP_CONTENT_DIR', '/tmp/wsg-admission-empty-content' );
define( 'WP_DEBUG', false );
require_once ABSPATH . 'wp-includes/class-wpdb.php';
require_once __DIR__ . '/../includes/Autoloader.php';
function is_wp_error( $value ): bool { return false; }
function get_current_blog_id(): int { return 1; }
function wp_salt( string $scheme = 'auth' ): string { return 'disposable-phase-7b2b-integration-salt-material-0123456789'; }
function apply_filters( string $tag, $value, ...$args ) { foreach ( $GLOBALS['wsg_test_filters'][ $tag ] ?? array() as $callback ) { $value = $callback( $value, ...$args ); } return $value; }
function add_filter( string $tag, $callback, int $priority = 10 ): bool { $GLOBALS['wsg_test_filters'][ $tag ][] = $callback; return true; }
function has_filter( string $tag, $callback = false ) { foreach ( $GLOBALS['wsg_test_filters'][ $tag ] ?? array() as $existing ) { if ( $existing === $callback ) { return 1; } } return false; }
function trailingslashit( string $path ): string { return rtrim( $path, '/\\' ) . '/'; }
function absint( $value ): int { return abs( (int) $value ); }
function is_multisite(): bool { return false; }
function wp_load_translations_early(): void { throw new RuntimeException( 'Unexpected WordPress database connection failure.' ); }
function mbstring_binary_safe_encoding( bool $reset = false ): void {}
function reset_mbstring_encoding(): void {}
function wp_is_numeric_array( $data ): bool { if ( ! is_array( $data ) ) { return false; } return array_values( $data ) === $data; }
function wp_debug_backtrace_summary( string $ignore_class = '', int $skip_frames = 0, bool $pretty = true ): string { return ''; }
function wsg_test_db(): wpdb {
 global $database, $socket;
 $db = new wpdb( 'root', '', $database, 'localhost:' . $socket );
 $db->hide_errors(); $db->suppress_errors(); $db->set_prefix( 'wsg_' ); $db->set_blog_id( 1, 1 ); $db->prefix = 'wsg_'; $db->options = 'wsg_options';
 return $db;
}
function wsg_seed_successes( wpdb $db, string $owner_hash, int $created_at, int $count, string $tag ): void {
	for ( $i = 0; $i < $count; ++$i ) {
		$db->insert( 'wsg_wsg_export_snapshots', array(
			'reference_hash' => hash( 'sha256', $tag . $i, true ), 'owner_type' => 'guest', 'owner_hash' => $owner_hash,
			'generator_id' => 'word-scramble', 'schema_version' => 1, 'generator_version' => 1,
			'created_at' => gmdate( 'Y-m-d H:i:s', $created_at ), 'expires_at' => gmdate( 'Y-m-d H:i:s', $created_at + 1800 ), 'payload_json' => '{}', 'payload_mac' => str_repeat( 'e', 32 ),
		), array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s' ) );
		$snapshot_id = (int) $db->insert_id;
		$db->insert( 'wsg_wsg_export_admission', array(
			'reservation_id' => random_bytes( 16 ), 'owner_type' => 'guest', 'owner_hash' => $owner_hash, 'state' => 'finalized',
			'reserved_at' => $created_at, 'lease_expires_at' => $created_at + 120, 'request_deadline' => $created_at + 300,
			'finalized_at' => $created_at, 'snapshot_id' => $snapshot_id,
		), array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d' ) );
	}
}
$GLOBALS['wpdb'] = wsg_test_db();
\WorksheetGenerator\Autoloader::register( dirname( __DIR__ ) . '/includes' );
$assertions = 0;
function wsg_it( bool $ok, string $label ): void { global $assertions; ++$assertions; if ( ! $ok ) { fwrite( STDERR, "FAIL {$assertions}: {$label}\n" ); exit( 1 ); } echo "PASS {$assertions}: {$label}\n"; }
$schema = array(
 "CREATE TABLE IF NOT EXISTS wsg_wsg_export_snapshots (snapshot_id bigint unsigned NOT NULL AUTO_INCREMENT,reference_hash binary(32) NOT NULL,owner_type varchar(8) NOT NULL,owner_hash binary(32) NOT NULL,generator_id varchar(32) NOT NULL,schema_version smallint unsigned NOT NULL,generator_version smallint unsigned NOT NULL,created_at datetime NOT NULL,expires_at datetime NOT NULL,payload_json longtext NOT NULL,payload_mac binary(32) NOT NULL,PRIMARY KEY(snapshot_id),UNIQUE KEY reference_hash(reference_hash),KEY expires_at(expires_at)) ENGINE=InnoDB",
 "CREATE TABLE IF NOT EXISTS wsg_wsg_export_admission_state (state_type varchar(8) NOT NULL,owner_type varchar(8) NOT NULL,owner_hash binary(32) NOT NULL,touched_at bigint unsigned NOT NULL,PRIMARY KEY(state_type,owner_type,owner_hash),KEY touched_at(touched_at)) ENGINE=InnoDB",
 "CREATE TABLE IF NOT EXISTS wsg_wsg_export_admission (reservation_id binary(16) NOT NULL,owner_type varchar(8) NOT NULL,owner_hash binary(32) NOT NULL,state varchar(10) NOT NULL,reserved_at bigint unsigned NOT NULL,lease_expires_at bigint unsigned NOT NULL,request_deadline bigint unsigned NOT NULL,finalized_at bigint unsigned DEFAULT NULL,snapshot_id bigint unsigned DEFAULT NULL,PRIMARY KEY(reservation_id),UNIQUE KEY snapshot_id(snapshot_id),KEY owner_state_lease(owner_type,owner_hash,state,lease_expires_at),KEY owner_finalized(owner_type,owner_hash,state,finalized_at),KEY state_lease(state,lease_expires_at),KEY state_finalized(state,finalized_at)) ENGINE=InnoDB"
);
foreach ( $schema as $sql ) { wsg_it( false !== $GLOBALS['wpdb']->query( $sql ), 'Disposable table created with production schema shape' ); }
$db = $GLOBALS['wpdb'];
$db->query( 'TRUNCATE TABLE wsg_wsg_export_snapshots' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission_state' );
$db->query( $db->prepare( "INSERT INTO wsg_wsg_export_admission_state (state_type,owner_type,owner_hash,touched_at) VALUES ('site','site',%s,%d)", str_repeat( "\0", 32 ), time() ) );
wsg_it( \WorksheetGenerator\Infrastructure\ExportSchema::engines_are_innodb(), 'All transactional participants verify as InnoDB' );
$db->query( 'ALTER TABLE wsg_wsg_export_admission ENGINE=MyISAM' );
wsg_it( ! \WorksheetGenerator\Infrastructure\ExportSchema::engines_are_innodb(), 'A non-InnoDB participant fails closed' );
$db->query( 'ALTER TABLE wsg_wsg_export_admission ENGINE=InnoDB' );
wsg_it( \WorksheetGenerator\Infrastructure\ExportSchema::engines_are_innodb(), 'InnoDB verification recovers after engine restoration' );

use WorksheetGenerator\Export\OwnerContext;
use WorksheetGenerator\Export\KeyDerivation;
use WorksheetGenerator\Export\SnapshotIntegrity;
use WorksheetGenerator\Infrastructure\ExportSnapshotAdmission;
use WorksheetGenerator\Infrastructure\ExportSnapshotAdmissionResult as Result;
use WorksheetGenerator\Infrastructure\ExportSnapshotRecord;
$now = time();
$owner = OwnerContext::from_digest( 'guest', hash( 'sha256', 'one-owner', true ), 1 );
$pids = array();
for ( $i = 0; $i < 24; ++$i ) {
 $pid = pcntl_fork();
 if ( 0 === $pid ) { $GLOBALS['wpdb'] = wsg_test_db(); $r = ( new ExportSnapshotAdmission() )->reserve( $owner, $now, $now ); exit( Result::RESERVED === $r->state ? 0 : ( Result::RATE_LIMITED === $r->state ? 3 : 4 ) ); }
 if ( $pid < 0 ) { wsg_it( false, 'Fork independent owner contender' ); }
 $pids[] = $pid;
}
$passed = 0; $denied = 0;
foreach ( $pids as $pid ) { pcntl_waitpid( $pid, $status ); $code = pcntl_wexitstatus( $status ); $passed += 0 === $code ? 1 : 0; $denied += 3 === $code ? 1 : 0; }
wsg_it( 20 === $passed && 4 === $denied, 'Same-owner concurrency admits exactly 20 across independent processes and connections' );

$db->query( 'TRUNCATE TABLE wsg_wsg_export_snapshots' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission_state' );
$db->query( $db->prepare( "INSERT INTO wsg_wsg_export_admission_state (state_type,owner_type,owner_hash,touched_at) VALUES ('site','site',%s,%d)", str_repeat( "\0", 32 ), time() ) );
$boundary_hash = hash( 'sha256', 'window-boundary', true );
wsg_seed_successes( $db, $boundary_hash, $now - 600, 20, 'short-boundary-' );
$boundary_owner = OwnerContext::from_digest( 'guest', $boundary_hash, 1 );
wsg_it( Result::RESERVED === ( new ExportSnapshotAdmission() )->reserve( $boundary_owner, $now, $now )->state, '600-second rolling window excludes events exactly at its lower boundary' );
$db->query( 'TRUNCATE TABLE wsg_wsg_export_snapshots' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission_state' );
$db->query( $db->prepare( "INSERT INTO wsg_wsg_export_admission_state (state_type,owner_type,owner_hash,touched_at) VALUES ('site','site',%s,%d)", str_repeat( "\0", 32 ), time() ) );
wsg_seed_successes( $db, $boundary_hash, $now - 599, 20, 'short-inside-' );
$short_denial = ( new ExportSnapshotAdmission() )->reserve( $boundary_owner, $now, $now );
wsg_it( Result::RATE_LIMITED === $short_denial->state && 1 === $short_denial->retry_after, '600-second window includes events just inside its boundary and returns a one-second retry' );
$db->query( 'TRUNCATE TABLE wsg_wsg_export_snapshots' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission_state' );
$db->query( $db->prepare( "INSERT INTO wsg_wsg_export_admission_state (state_type,owner_type,owner_hash,touched_at) VALUES ('site','site',%s,%d)", str_repeat( "\0", 32 ), time() ) );
wsg_seed_successes( $db, $boundary_hash, $now - 3600, 60, 'long-boundary-' );
wsg_it( Result::RESERVED === ( new ExportSnapshotAdmission() )->reserve( $boundary_owner, $now, $now )->state, '3,600-second rolling window excludes events exactly at its lower boundary' );
$db->query( 'TRUNCATE TABLE wsg_wsg_export_snapshots' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission_state' );
$db->query( $db->prepare( "INSERT INTO wsg_wsg_export_admission_state (state_type,owner_type,owner_hash,touched_at) VALUES ('site','site',%s,%d)", str_repeat( "\0", 32 ), time() ) );
wsg_seed_successes( $db, $boundary_hash, $now - 3599, 60, 'long-inside-' );
$long_denial = ( new ExportSnapshotAdmission() )->reserve( $boundary_owner, $now, $now );
wsg_it( Result::RATE_LIMITED === $long_denial->state && 1 === $long_denial->retry_after, '3,600-second window includes events just inside its boundary and returns a one-second retry' );

$db->query( 'TRUNCATE TABLE wsg_wsg_export_snapshots' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission_state' );
$db->query( $db->prepare( "INSERT INTO wsg_wsg_export_admission_state (state_type,owner_type,owner_hash,touched_at) VALUES ('site','site',%s,%d)", str_repeat( "\0", 32 ), time() ) );
$expires = gmdate( 'Y-m-d H:i:s', $now + 1800 ); $seed_hash = hash( 'sha256', 'seed', true );
for ( $i = 0; $i < 1995; ++$i ) { $db->insert( 'wsg_wsg_export_snapshots', array( 'reference_hash'=>hash( 'sha256', 'seed-'.$i, true ), 'owner_type'=>'guest', 'owner_hash'=>$seed_hash, 'generator_id'=>'word-scramble', 'schema_version'=>1, 'generator_version'=>1, 'created_at'=>gmdate('Y-m-d H:i:s',$now), 'expires_at'=>$expires, 'payload_json'=>'{}', 'payload_mac'=>str_repeat('x',32) ), array('%s','%s','%s','%s','%d','%d','%s','%s','%s','%s') ); }
$pids = array();
for ( $i = 0; $i < 10; ++$i ) { $pid = pcntl_fork(); if ( 0 === $pid ) { $GLOBALS['wpdb'] = wsg_test_db(); $o = OwnerContext::from_digest('guest',hash('sha256','owner-'.$i,true),1); $r=(new ExportSnapshotAdmission())->reserve($o,$now,$now); exit(Result::RESERVED===$r->state?0:3); } $pids[]=$pid; }
$passed=0; foreach($pids as $pid){pcntl_waitpid($pid,$status);$passed+=0===pcntl_wexitstatus($status)?1:0;}
wsg_it( 5 === $passed, 'Distinct-owner concurrency admits exactly five remaining site slots' );

$db->query( 'TRUNCATE TABLE wsg_wsg_export_snapshots' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission_state' );
$db->query( $db->prepare( "INSERT INTO wsg_wsg_export_admission_state (state_type,owner_type,owner_hash,touched_at) VALUES ('site','site',%s,%d)", str_repeat( "\0", 32 ), time() ) );
$db->query( 'CREATE TABLE IF NOT EXISTS wsg_retry_counter (attempts int unsigned NOT NULL) ENGINE=MyISAM' );
$db->query( 'TRUNCATE TABLE wsg_retry_counter' ); $db->query( 'INSERT INTO wsg_retry_counter (attempts) VALUES (0)' );
$db->query( 'DROP TRIGGER IF EXISTS wsg_admission_force_retry' );
$trigger_sql = "CREATE TRIGGER wsg_admission_force_retry BEFORE INSERT ON wsg_wsg_export_admission FOR EACH ROW BEGIN UPDATE wsg_retry_counter SET attempts = attempts + 1; SIGNAL SQLSTATE '40001' SET MESSAGE_TEXT = 'forced transaction retry'; END";
wsg_it( false !== $db->query( $trigger_sql ), 'Disposable trigger installs a repeatable serialization failure for retry testing' );
$retry_owner = OwnerContext::from_digest( 'guest', hash( 'sha256', 'retry-exhaustion', true ), 1 );
$retry_result = ( new ExportSnapshotAdmission() )->reserve( $retry_owner, $now, $now );
$retry_count = (int) $db->get_var( 'SELECT attempts FROM wsg_retry_counter' );
$db->query( 'DROP TRIGGER IF EXISTS wsg_admission_force_retry' );
wsg_it( Result::UNAVAILABLE === $retry_result->state && 3 === $retry_count, 'Deadlock-like SQLSTATE is retried three times and then fails closed' );

$db->query( 'TRUNCATE TABLE wsg_wsg_export_snapshots' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission' ); $db->query( 'TRUNCATE TABLE wsg_wsg_export_admission_state' );
$db->query( $db->prepare( "INSERT INTO wsg_wsg_export_admission_state (state_type,owner_type,owner_hash,touched_at) VALUES ('site','site',%s,%d)", str_repeat( "\0", 32 ), time() ) );
$admission = new ExportSnapshotAdmission(); $owner_hash = hash('sha256','finalizer',true); $owner = OwnerContext::from_digest('guest',$owner_hash,1); $reserved = $admission->reserve($owner,$now,$now);
wsg_it( Result::RESERVED === $reserved->state && 16 === strlen((string)$reserved->reservation_id), 'Reservation uses a 128-bit private identifier' );
$integrity = new SnapshotIntegrity( new KeyDerivation() );
$record_factory = static function ( int $created ) use ( $owner_hash, $integrity ): ExportSnapshotRecord {
	$record = new ExportSnapshotRecord(hash('sha256','ref',true),'guest',$owner_hash,'word-scramble',1,1,gmdate('Y-m-d H:i:s',$created),gmdate('Y-m-d H:i:s',$created+1800),'{}',str_repeat("\0",32));
	return new ExportSnapshotRecord($record->reference_hash,$record->owner_type,$record->owner_hash,$record->generator_id,$record->schema_version,$record->generator_version,$record->created_at,$record->expires_at,$record->payload_json,$integrity->mac($record,1));
};
$record = $record_factory( $now );
$final = $admission->finalize((string)$reserved->reservation_id,$record_factory,$now);
wsg_it( Result::FINALIZED === $final->state && $final->snapshot_id > 0, 'Snapshot insert and successful admission finalization are atomic' );
wsg_it( Result::FINALIZED === $admission->reconcile((string)$reserved->reservation_id)->state, 'Internal ID reconciles persisted finalization' );
$stored_row = $db->get_row( $db->prepare( 'SELECT reference_hash, owner_type, owner_hash, generator_id, schema_version, generator_version, created_at, expires_at, payload_json, payload_mac FROM wsg_wsg_export_snapshots WHERE snapshot_id = %d', $final->snapshot_id ), ARRAY_A );
$stored_record = is_array( $stored_row ) ? ExportSnapshotRecord::from_row( $stored_row ) : null;
$stored_created = $stored_record instanceof ExportSnapshotRecord ? ( new DateTimeImmutable( $stored_record->created_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp() : 0;
$stored_expires = $stored_record instanceof ExportSnapshotRecord ? ( new DateTimeImmutable( $stored_record->expires_at, new DateTimeZone( 'UTC' ) ) )->getTimestamp() : 0;
$finalized_at = (int) $db->get_var( $db->prepare( 'SELECT finalized_at FROM wsg_wsg_export_admission WHERE reservation_id = %s', $reserved->reservation_id ) );
wsg_it( $stored_record instanceof ExportSnapshotRecord && $integrity->verify( $stored_record, 1 ) && 1800 === $stored_expires - $stored_created && $stored_created === $finalized_at, 'Persisted snapshot MAC verifies and UTC expiry is 1,800 seconds from atomic finalization time' );
$race_owner_hash=hash('sha256','release-finalize-race',true);$race_owner=OwnerContext::from_digest('guest',$race_owner_hash,1);$race_res=$admission->reserve($race_owner,$now,$now);
$race_factory=static function ( int $created ) use ( $race_owner_hash, $integrity ): ExportSnapshotRecord { $record=new ExportSnapshotRecord(hash('sha256','race-ref',true),'guest',$race_owner_hash,'word-scramble',1,1,gmdate('Y-m-d H:i:s',$created),gmdate('Y-m-d H:i:s',$created+1800),'{}',str_repeat("\0",32));return new ExportSnapshotRecord($record->reference_hash,$record->owner_type,$record->owner_hash,$record->generator_id,$record->schema_version,$record->generator_version,$record->created_at,$record->expires_at,$record->payload_json,$integrity->mac($record,1)); };
$race_pids=array();
foreach(array('finalize','release') as $race_action){$pid=pcntl_fork();if(0===$pid){$GLOBALS['wpdb']=wsg_test_db();$svc=new ExportSnapshotAdmission();$out='finalize'===$race_action?$svc->finalize((string)$race_res->reservation_id,$race_factory,$now):$svc->release((string)$race_res->reservation_id,$now);exit('finalize'===$race_action&&Result::FINALIZED===$out->state?0:('release'===$race_action&&in_array($out->state,array(Result::RELEASED,Result::FINALIZED),true)?0:3));}$race_pids[]=$pid;}
foreach($race_pids as $pid){pcntl_waitpid($pid,$status);}
$race_state=$db->get_var($db->prepare('SELECT state FROM wsg_wsg_export_admission WHERE reservation_id = %s',$race_res->reservation_id));
$race_snapshot_count=(int)$db->get_var($db->prepare('SELECT COUNT(*) FROM wsg_wsg_export_snapshots WHERE reference_hash = %s',hash('sha256','race-ref',true)));
wsg_it( ('finalized'===$race_state&&1===$race_snapshot_count)||('released'===$race_state&&0===$race_snapshot_count), 'Release and finalization race has one terminal winner and an atomic snapshot outcome' );
$failed_owner_hash=hash('sha256','failed-insert',true);$failed_owner=OwnerContext::from_digest('guest',$failed_owner_hash,1);$failed_reservation=$admission->reserve($failed_owner,$now,$now);
$duplicate_factory=static function ( int $created ) use ( $record, $failed_owner_hash, $integrity ): ExportSnapshotRecord { $duplicate=new ExportSnapshotRecord($record->reference_hash,'guest',$failed_owner_hash,'word-scramble',1,1,gmdate('Y-m-d H:i:s',$created),gmdate('Y-m-d H:i:s',$created+1800),'{}',str_repeat("\0",32));return new ExportSnapshotRecord($duplicate->reference_hash,$duplicate->owner_type,$duplicate->owner_hash,$duplicate->generator_id,$duplicate->schema_version,$duplicate->generator_version,$duplicate->created_at,$duplicate->expires_at,$duplicate->payload_json,$integrity->mac($duplicate,1)); };
$failed_final=$admission->finalize((string)$failed_reservation->reservation_id,$duplicate_factory,$now);
$failed_state=$db->get_var($db->prepare('SELECT state FROM wsg_wsg_export_admission WHERE reservation_id = %s',$failed_reservation->reservation_id));
wsg_it( Result::UNAVAILABLE === $failed_final->state && 'released' === $failed_state, 'Snapshot insert failure rolls back and releases its reservation without counting success' );
$release_owner=OwnerContext::from_digest('guest',hash('sha256','release',true),1);$to_release=$admission->reserve($release_owner,$now,$now);$released=$admission->release((string)$to_release->reservation_id,$now+1);
wsg_it( Result::RELEASED === $released->state, 'Known failure releases its live reservation' );
wsg_it( Result::EXPIRED === $admission->release((string)$to_release->reservation_id,$now+2)->state, 'Second terminal transition cannot succeed' );
$stale_owner=OwnerContext::from_digest('guest',hash('sha256','stale',true),1);$stale=$admission->reserve($stale_owner,$now,$now);
wsg_it( Result::RESERVED === $admission->renew((string)$stale->reservation_id,$now+119)->state, 'Live lease renews before its 120-second expiry' );
wsg_it( Result::EXPIRED === $admission->renew((string)$stale->reservation_id,$now+241)->state, 'Expired lease cannot renew' );
$bounded_owner=OwnerContext::from_digest('guest',hash('sha256','bounded-lease',true),1);$bounded=$admission->reserve($bounded_owner,$now,$now);
$renew_a=$admission->renew((string)$bounded->reservation_id,$now+100);$renew_b=$admission->renew((string)$bounded->reservation_id,$now+200);$renew_c=$admission->renew((string)$bounded->reservation_id,$now+299);
wsg_it( Result::RESERVED === $renew_a->state, 'First bounded lease renewal succeeds' );
wsg_it( Result::RESERVED === $renew_b->state, 'Second bounded lease renewal succeeds' );
wsg_it( Result::RESERVED === $renew_c->state, 'Last bounded lease renewal succeeds before deadline' );
wsg_it( Result::EXPIRED === $admission->renew((string)$bounded->reservation_id,$now+300)->state, 'Lease cannot renew at the absolute 300-second request deadline' );
$cleanup=$admission->cleanup_batch($now+241);wsg_it( in_array($cleanup->state,array(Result::RESERVED,Result::RELEASED),true), 'Bounded cleanup recovers stale reservation state' );
$db->query('TRUNCATE TABLE wsg_wsg_export_snapshots');$db->query('TRUNCATE TABLE wsg_wsg_export_admission');$db->query('TRUNCATE TABLE wsg_wsg_export_admission_state');$db->query($db->prepare("INSERT INTO wsg_wsg_export_admission_state (state_type,owner_type,owner_hash,touched_at) VALUES ('site','site',%s,%d)",str_repeat("\0",32),time()));
for($i=0;$i<2000;++$i){$db->insert('wsg_wsg_export_snapshots',array('reference_hash'=>hash('sha256','old-'.$i,true),'owner_type'=>'guest','owner_hash'=>$seed_hash,'generator_id'=>'word-scramble','schema_version'=>1,'generator_version'=>1,'created_at'=>gmdate('Y-m-d H:i:s',$now-2000),'expires_at'=>gmdate('Y-m-d H:i:s',$now-1),'payload_json'=>'{}','payload_mac'=>str_repeat('x',32)),array('%s','%s','%s','%s','%d','%d','%s','%s','%s','%s'));}
$expired_owner=OwnerContext::from_digest('guest',hash('sha256','expired',true),1);
wsg_it( Result::RESERVED === $admission->reserve($expired_owner,$now,$now)->state, 'Expired snapshots release logical site capacity before physical cleanup' );
echo "MariaDB integration assertions: {$assertions}\n";
