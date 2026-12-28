<?php
/**
 * D-38, before 45-redirects-without-tec.php: record The Events Calendar's
 * public addresses (TEC active), then run a full migration. migration.sh
 * then deactivates The Events Calendar and runs 45.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

$fx = evfm_fx();
evfm_reset();
$urls = array();
foreach ( $fx['events'] as $key => $id ) {
	if ( 'publish' === get_post_status( $id ) ) {
		$urls[ "event {$key}" ] = array( get_permalink( $id ), $id );
	}
}
foreach ( array( 'music', 'jazz', 'bebop', 'talks', 'latechild', 'empty' ) as $key ) {
	$urls[ "category {$key}" ] = array( get_term_link( (int) $fx['cats'][ $key ], Ids::tec( 'CATEGORY' ) ), 0 );
}
foreach ( array( 'hall', 'park' ) as $key ) {
	$urls[ "venue {$key}" ] = array( get_permalink( $fx['venues'][ $key ] ), 0 );
}
$urls['organizer a'] = array( get_permalink( $fx['orgs']['a'] ), 0 );
$urls['events archive'] = array( get_post_type_archive_link( Ids::tec( 'EVENT' ) ), 0 );

$s = evfm_migrate();
$fx['old_urls'] = $urls;
$fx['copies']   = array();
foreach ( $fx['events'] as $key => $id ) {
	$fx['copies'][ $key ] = Map::new_id( 'event', (int) $id );
}
update_option( 'evfm_fixtures', $fx, false );
evft_ok( 'recorded ' . count( $urls ) . ' addresses and migrated', 'done' === $s['status'] && count( $urls ) > 12 && false !== strpos( $urls['event full'][0], '/event/' ), wp_json_encode( $urls['event full'] ) );
evft_done( 'redirects prepare (' . getenv( 'EVF_FIXTURE' ) . ')' );
