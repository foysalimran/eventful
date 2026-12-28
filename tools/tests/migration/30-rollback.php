<?php
/**
 * D-38: rollback works from every state a migration can be in, deletes only
 * the copies listed in the mapping table that still carry the marker, puts
 * the provider back to The Events Calendar, and never changes TEC data.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration as Migration_Screen;
use ThemeAtelier\EventfulCore\Standalone\Migration\Copier;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

$fx     = evfm_fx();
$before = evfm_tec_checksum();
$own    = (int) $fx['own_conflict'];
$small  = static function () {
	return 3;
};

/** Cron entries that would publish a post that no longer exists. */
$dangling_cron = static function () {
	$n = 0;
	foreach ( (array) _get_cron_array() as $hooks ) {
		if ( isset( $hooks['publish_future_post'] ) ) {
			foreach ( $hooks['publish_future_post'] as $e ) {
				if ( ! get_post( (int) $e['args'][0] ) ) {
					$n++;
				}
			}
		}
	}
	return $n;
};

$clean = static function ( $label, $extra_ok = true, $extra = '' ) use ( $before, $own, $dangling_cron ) {
	$s  = Engine::state();
	$ok = 'rolled_back' === $s['status']
		&& 0 === evfm_copy_count()
		&& 0 === evfm_eventful_terms()
		&& 0 === Map::total()
		&& Mode::TEC === Mode::provider()
		&& get_post( $own ) && Ids::eventful( 'EVENT' ) === get_post_type( $own ) && 'evfm-conflict' === get_post_field( 'post_name', $own )
		&& 0 === $dangling_cron()
		&& evfm_tec_checksum() === $before
		&& $extra_ok;
	evft_ok( $label, $ok, wp_json_encode( array( $s['status'], $s['step'], evfm_copy_count(), evfm_eventful_terms(), Map::total(), Mode::provider(), $dangling_cron(), $extra ) ) );
};

/** Start a run and stop it when $until( state ) is true. */
$stop_when = static function ( callable $until, array $opts = array() ) use ( $small ) {
	evfm_reset();
	add_filter( 'eventful_migration_batch_size', $small );
	Engine::start( array( 'backup' ), $opts );
	for ( $i = 0; $i < 200; $i++ ) {
		$s = Engine::state();
		if ( $until( $s ) || 'running' !== $s['status'] ) {
			break;
		}
		Engine::step();
	}
	return Engine::state();
};

// Nothing to roll back.
evfm_reset();
$r = Engine::start_rollback();
evft_ok( 'no run and no mapping rows: rollback refused', is_wp_error( $r ) && 'eventful_nothing' === $r->get_error_code() );

// Mid categories.
$s = $stop_when( static function ( $s ) {
	return 'categories' === $s['step'] && ! empty( $s['counts']['category'] );
} );
evft_ok( 'stopped in categories', 'categories' === $s['step'] && 'running' === $s['status'] );
Engine::rollback();
$clean( 'rolled back from the middle of categories' );

// Mid events (venues and organizers done, some events copied).
$s = $stop_when( static function ( $s ) {
	return 'events' === $s['step'] && ! empty( $s['counts']['event'] );
} );
evft_ok( 'stopped in events', 'events' === $s['step'] && evfm_copy_count() > 0 );
Engine::rollback();
$clean( 'rolled back from the middle of events (comments included)' );

// Verified, not switched (--no-switch).
evfm_reset();
add_filter( 'eventful_migration_batch_size', $small );
$s = evfm_migrate( array( 'switch' => false ) );
evft_ok( 'verified without the switch', 'verified' === $s['status'] && Mode::TEC === Mode::provider() );
// Paused now: the message no longer says nothing was changed.
update_option( Migration_Screen::SWITCH_OPTION, 'no' );
$msg = Migration_Screen::paused_message();
evft_ok( 'paused after a run: message mentions the copies', false !== strpos( $msg, 'left copies' ) && false === strpos( $msg, 'nothing on your site was changed' ), $msg );
delete_option( Migration_Screen::SWITCH_OPTION );
// A copy changed after the verify: finishing the switch verifies again (security review).
$copy = Map::new_id( 'event', (int) $fx['events']['full'] );
$orig = get_post_meta( $copy, Ids::eventful( 'META_START' ), true );
update_post_meta( $copy, Ids::eventful( 'META_START' ), '1999-01-01 00:00:00' );
Engine::finish_switch();
Engine::run();
evft_ok( 'finish switch re-verifies: a changed copy stops it, no switch', 'verify_failed' === Engine::state()['status'] && Mode::TEC === Mode::provider(), Engine::state()['status'] );
update_post_meta( $copy, Ids::eventful( 'META_START' ), $orig );
Engine::rollback();
$clean( 'rolled back from verified (no switch)' );

// Verify failed: a copy changed before the verify step.
$s = $stop_when( static function ( $s ) {
	return 'verify' === $s['step'];
} );
$copy = Map::new_id( 'event', (int) $fx['events']['full'] );
update_post_meta( $copy, Ids::eventful( 'META_START' ), '1999-01-01 00:00:00' );
Engine::run();
$s = Engine::state();
evft_ok( 'changed copy: verify failed, provider not switched', 'verify_failed' === $s['status'] && Mode::TEC === Mode::provider(), $s['status'] );
Engine::retry_verify();
Engine::run();
evft_ok( 'retry verify still fails (copy still wrong)', 'verify_failed' === Engine::state()['status'] );
Engine::rollback();
$clean( 'rolled back from verify_failed' );

// Done (Standalone), then the site added its own event and edited a copy.
evfm_reset();
add_filter( 'eventful_migration_batch_size', $small );
$s = evfm_migrate();
evft_ok( 'migration done, Standalone', 'done' === $s['status'] && Mode::STANDALONE === Mode::provider() );
$new_own = wp_insert_post( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_title' => 'Added after migration', 'post_status' => 'publish' ) );
// A copy whose marker was removed is no longer treated as ours.
$adopted = Map::new_id( 'venue', (int) $fx['venues']['hall'] );
delete_post_meta( $adopted, Copier::MARKER );
Engine::rollback();
$kept = Engine::state()['report']['kept'];
$clean(
	'rolled back from done; own events kept',
	get_post( $new_own ) && get_post( $adopted ) && array( array( 'kind' => 'venue', 'id' => $adopted ) ) === $kept,
	wp_json_encode( $kept )
);
wp_delete_post( $new_own, true );
wp_delete_post( $adopted, true );

// Rollback interrupted, then resumed (and a new run refused meanwhile).
evfm_reset();
add_filter( 'eventful_migration_batch_size', $small );
evfm_migrate();
Engine::start_rollback();
Engine::run( 0, null, 3 );
$mid = Engine::state();
$r   = Engine::start( array( 'backup' ) );
evft_ok( 'rollback interrupted: still rolling back, new run refused', 'rolling_back' === $mid['status'] && is_wp_error( $r ) && 'eventful_rolling_back' === $r->get_error_code() && evfm_copy_count() > 0 );
Engine::rollback();
$clean( 'interrupted rollback resumed and finished' );

// Rollback while another request holds the lock.
evfm_reset();
evfm_migrate();
update_option( Engine::LOCK, time() );
$r = Engine::start_rollback();
evft_ok( 'locked: rollback waits', is_wp_error( $r ) && 'eventful_locked' === $r->get_error_code() && 'done' === Engine::state()['status'] );
delete_option( Engine::LOCK );
Engine::rollback();
$clean( 'rolled back after the lock was released' );

// Migrate again after a rollback: same result as the first time.
evfm_reset();
$first = evfm_migrate();
$want  = array( evfm_copy_count(), evfm_eventful_terms() );
Engine::rollback();
$again = evfm_migrate();
evft_ok( 'migrate, roll back, migrate again: same copies', 'done' === $again['status'] && array( evfm_copy_count(), evfm_eventful_terms() ) === $want && 'done' === $first['status'] );
Engine::rollback();
$clean( 'final rollback' );

evft_done( 'rollback (' . getenv( 'EVF_FIXTURE' ) . ')' );
