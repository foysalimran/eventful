<?php
/**
 * Performance fixture (G9): EVF_PERF_EVENTS events through The Events
 * Calendar's API, each with a venue (1 per 10 events), two organizers (from a
 * pool of 50), two categories and a tag, a featured image ID and a comment.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;

$n      = max( 1, (int) getenv( 'EVF_PERF_EVENTS' ) );
$t0     = microtime( true );
$cats   = array();
foreach ( array( 'Music', 'Talks', 'Sports', 'Family', 'Food' ) as $name ) {
	$cats[] = (int) wp_insert_term( $name, Ids::tec( 'CATEGORY' ) )['term_id'];
}
$orgs = array();
for ( $i = 0; $i < 50; $i++ ) {
	$orgs[] = (int) tribe_create_organizer( array( 'Organizer' => "Perf Org {$i}", 'Email' => "org{$i}@example.invalid", 'post_status' => 'publish' ) );
}
$venues = array();
wp_defer_term_counting( true );
wp_defer_comment_counting( true );
for ( $i = 0; $i < $n; $i++ ) {
	if ( 0 === $i % 10 ) {
		$venues[] = (int) tribe_create_venue( array( 'Venue' => 'Perf Venue ' . $i, 'City' => 'Lisbon', 'Address' => $i . ' Rua', 'post_status' => 'publish' ) );
	}
	$day = gmdate( 'Y-m-d', strtotime( '2030-01-01 +' . ( $i % 700 ) . ' days' ) );
	$id  = tribe_create_event(
		array(
			'post_title'       => 'Perf Event ' . $i,
			'post_content'     => str_repeat( 'Lorem ipsum dolor sit amet. ', 20 ),
			'post_status'      => 'publish',
			'EventStartDate'   => $day,
			'EventEndDate'     => $day,
			'EventStartHour'   => '18',
			'EventStartMinute' => '00',
			'EventEndHour'     => '21',
			'EventEndMinute'   => '00',
			'EventCost'        => (string) ( $i % 40 ),
			'Venue'            => array( 'VenueID' => end( $venues ) ),
			'Organizer'        => array( 'OrganizerID' => array( $orgs[ $i % 50 ], $orgs[ ( $i + 7 ) % 50 ] ) ),
		)
	);
	wp_set_object_terms( $id, array( $cats[ $i % 5 ], $cats[ ( $i + 2 ) % 5 ] ), Ids::tec( 'CATEGORY' ) );
	wp_set_object_terms( $id, array( 'perf-tag-' . ( $i % 20 ) ), 'post_tag' );
	wp_insert_comment( array( 'comment_post_ID' => $id, 'comment_content' => 'Nice', 'comment_approved' => 1 ) );
	if ( 0 === $i % 500 ) {
		wp_cache_flush();
	}
}
wp_defer_term_counting( false );
wp_defer_comment_counting( false );
WP_CLI::success( sprintf( 'Perf fixture: %d events, %d venues, 50 organizers in %.1fs.', $n, count( $venues ), microtime( true ) - $t0 ) );
