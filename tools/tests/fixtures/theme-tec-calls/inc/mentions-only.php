<?php
// tribe_get_events( $args ) in a comment must not count.
$hook = 'tribe_events_single_event_after_the_meta';
add_action( 'tribe_events_before_html', 'fixture_cb' );
$obj->tribe_get_cost();
Fixture::tec_event_series( 1 );
function tribe_fixture_own() {}
