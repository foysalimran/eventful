<?php
/**
 * D-38: a migration interrupted at any point continues where it stopped and
 * ends with exactly one copy of everything.
 *  - Stopped after every possible batch (every step boundary, including
 *    verify and switch), then resumed.
 *  - Crashed in the middle of an item (copy created, details not written) in
 *    every copy step, then resumed.
 *  - Crashed with the lock still held (stale lock is taken over; a fresh lock
 *    makes the next request wait).
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

$before = evfm_tec_checksum();
$small  = static function () {
	return 3;
};

// Reference run.
evfm_reset();
add_filter( 'eventful_migration_batch_size', $small );
$ref = evfm_migrate();
$want = array( 'posts' => evfm_copy_count(), 'terms' => evfm_eventful_terms(), 'map' => Map::counts() );
$batches = (int) $ref['batches'];
evft_ok( 'reference run done', 'done' === $ref['status'] && $batches > 8, $ref['status'] . ' / ' . $batches );

$same = static function ( $label ) use ( $want, $before ) {
	$s   = Engine::state();
	$now = array( 'posts' => evfm_copy_count(), 'terms' => evfm_eventful_terms(), 'map' => Map::counts() );
	evft_ok( $label, 'done' === $s['status'] && Mode::STANDALONE === Mode::provider() && $now === $want && ! empty( $s['verify']['ok'] ) && evfm_tec_checksum() === $before, wp_json_encode( array( $s['status'], $s['step'], $now ) ) );
};

// Stopped after each batch, then resumed (covers every step boundary).
$steps_seen = array();
for ( $n = 1; $n < $batches; $n++ ) {
	evfm_reset();
	add_filter( 'eventful_migration_batch_size', $small );
	Engine::start( array( 'backup' ) );
	Engine::run( 0, null, $n );
	$steps_seen[ Engine::state()['step'] ] = true;
	Engine::run();
	$ok = 'done' === Engine::state()['status'] && evfm_copy_count() === $want['posts'] && Map::counts() === $want['map'];
	if ( ! $ok ) {
		evft_ok( "stopped after batch {$n}, resumed", false, wp_json_encode( Map::counts() ) );
		break;
	}
}
evft_ok( "stopped after each of {$batches} batches and resumed: one copy of everything", $ok );
evft_ok( 'stops landed in every step', ! array_diff( array( 'categories', 'venues', 'organizers', 'events', 'verify', 'switch' ), array_keys( $steps_seen ) ), implode( ',', array_keys( $steps_seen ) ) );
$same( 'final state equals the uninterrupted run' );

// Crash in the middle of an item, in each copy step.
foreach ( array( 'category' => 'eventful_migration_item_copied', 'venue' => 'eventful_migration_item_partial', 'organizer' => 'eventful_migration_item_partial', 'event' => 'eventful_migration_item_partial' ) as $kind => $hook ) {
	foreach ( array( 1, 2 ) as $nth ) {
		evfm_reset();
		add_filter( 'eventful_migration_batch_size', $small );
		$seen = 0;
		add_action( $hook, $boom = static function ( $k ) use ( $kind, $nth, &$seen ) {
			if ( $k === $kind && ++$seen === $nth ) {
				throw new RuntimeException( 'simulated crash' );
			}
		} );
		Engine::start( array( 'backup' ) );
		$crashed = false;
		try {
			Engine::run();
		} catch ( RuntimeException $e ) {
			$crashed = true;
		}
		remove_action( $hook, $boom );
		$partial = Map::counts()[ $kind ]['partial'];
		Engine::run();
		evft_ok( "crash in {$kind} #{$nth} (" . ( 'eventful_migration_item_partial' === $hook ? 'copy half-written' : 'after the item' ) . '), resumed', $crashed && 'done' === Engine::state()['status'] && evfm_copy_count() === $want['posts'] && evfm_eventful_terms() === $want['terms'] && Map::counts() === $want['map'] && ( 'category' === $kind || 1 === $partial ), wp_json_encode( array( $crashed, $partial, Map::counts()[ $kind ] ) ) );
	}
}

// Crash with the lock held.
evfm_reset();
add_filter( 'eventful_migration_batch_size', $small );
Engine::start( array( 'backup' ) );
Engine::run( 0, null, 2 );
update_option( Engine::LOCK, time() );
$r = Engine::step();
evft_ok( 'fresh lock: the next request waits', is_wp_error( $r ) && 'eventful_locked' === $r->get_error_code() );
update_option( Engine::LOCK, time() - Engine::LOCK_TTL - 5 );
Engine::run();
$same( 'stale lock taken over, run finished' );

// A copy created but not recorded in the mapping table (crash between the
// insert and the table write) is found by its marker, not duplicated.
evfm_reset();
add_filter( 'eventful_migration_batch_size', $small );
add_action( 'eventful_migration_item_partial', $drop = static function ( $kind, $old ) {
	if ( 'venue' === $kind ) {
		Map::delete( 'venue', $old );
		throw new RuntimeException( 'crash before the table write' );
	}
}, 10, 2 );
Engine::start( array( 'backup' ) );
try {
	Engine::run();
} catch ( RuntimeException $e ) {
	unset( $e );
}
remove_action( 'eventful_migration_item_partial', $drop, 10 );
Engine::run();
$same( 'unrecorded copy found by its marker, not duplicated' );

evft_done( 'resume (' . getenv( 'EVF_FIXTURE' ) . ')' );
