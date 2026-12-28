<?php
/** Step 1 (TEC active): three control events created through TEC's public API. */
require __DIR__ . '/lib.php';
evflab_guard();
$ids = array();
foreach ( array( 'c1' => '2035-03-10', 'c2' => '2035-03-11', 'c3' => '2035-03-12' ) as $k => $d ) {
	$ids[ $k ] = (int) tribe_create_event( array( 'post_title' => "Control {$k}", 'post_status' => 'publish', 'EventStartDate' => $d, 'EventEndDate' => $d, 'EventStartHour' => '10', 'EventStartMinute' => '00', 'EventEndHour' => '11', 'EventEndMinute' => '00', 'EventTimezone' => 'America/Chicago' ) );
}
update_option( 'evflab_ids', $ids, false );
WP_CLI::success( 'Control events: ' . wp_json_encode( $ids ) );
