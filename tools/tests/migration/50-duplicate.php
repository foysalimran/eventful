<?php
/**
 * D-38: running the migration again never creates a second copy.
 *  - Standalone already selected: a new run is refused (preflight "already").
 *  - Returned to TEC (copies kept), run again: nothing created or updated.
 *  - A TEC event changed meanwhile: that copy is updated in place.
 *  - A TEC event added meanwhile: one copy created.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

$fx = evfm_fx();
evfm_reset();
$sum = static function ( $state, $what ) {
	$n = 0;
	foreach ( (array) $state['counts'] as $c ) {
		$n += isset( $c[ $what ] ) ? (int) $c[ $what ] : 0;
	}
	return $n;
};

$first = evfm_migrate();
$posts = evfm_eventful_posts();
$terms = evfm_eventful_terms();
$map   = Map::total();
evft_ok( 'first run created copies', 'done' === $first['status'] && $sum( $first, 'created' ) > 0 );

$r = Engine::start( array( 'backup' ) );
evft_ok( 'Standalone selected: a second run is refused', is_wp_error( $r ) && 'eventful_blocked' === $r->get_error_code() );

Migration::return_now();
evft_ok( 'returned to TEC, copies kept', Mode::TEC === Mode::provider() && evfm_eventful_posts() === $posts );

$second = evfm_migrate();
evft_ok(
	'second run: nothing created, nothing updated',
	'done' === $second['status'] && 0 === $sum( $second, 'created' ) && 0 === $sum( $second, 'updated' ) && $sum( $second, 'unchanged' ) > 0
		&& evfm_eventful_posts() === $posts && evfm_eventful_terms() === $terms && Map::total() === $map,
	wp_json_encode( $second['counts'] )
);

// A change and an addition on the TEC side.
Migration::return_now();
$money = (int) $fx['events']['money'];
$title = get_post_field( 'post_title', $money );
wp_update_post( array( 'ID' => $money, 'post_title' => 'EVFM Money (changed)' ) );
update_post_meta( $money, Ids::tec( 'META_COST' ), '30' );
$added = (int) tribe_create_event( array( 'post_title' => 'EVFM Added Later', 'post_status' => 'publish', 'EventStartDate' => '2030-10-01', 'EventEndDate' => '2030-10-01', 'EventStartHour' => '10', 'EventStartMinute' => '00', 'EventEndHour' => '11', 'EventEndMinute' => '00' ) );

$third = evfm_migrate();
$copy  = Map::new_id( 'event', $money );
evft_ok(
	'third run: the changed event updated in place, the new one created',
	'done' === $third['status'] && 1 === $third['counts']['event']['updated'] && 1 === $third['counts']['event']['created']
		&& evfm_eventful_posts() === $posts + 1
		&& 'EVFM Money (changed)' === get_post_field( 'post_title', $copy ) && '30' === get_post_meta( $copy, Ids::eventful( 'META_COST' ), true )
		&& Map::new_id( 'event', $added ) > 0,
	wp_json_encode( $third['counts']['event'] )
);

// Put the fixtures back.
Engine::rollback();
wp_delete_post( $added, true );
wp_update_post( array( 'ID' => $money, 'post_title' => $title ) );
update_post_meta( $money, Ids::tec( 'META_COST' ), '10-20' );
evfm_reset();
evft_done( 'duplicate runs (' . getenv( 'EVF_FIXTURE' ) . ')' );
