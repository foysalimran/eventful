<?php
/** Mixed-version tests: one TEC event, venue and category (TEC active). */
$cat = wp_insert_term( 'Mixed', 'tribe_events_cat', array( 'slug' => 'mixed' ) );
$id  = tribe_create_event( array( 'post_title' => 'Mixed Versions Event', 'post_status' => 'publish', 'EventStartDate' => '2030-01-10', 'EventEndDate' => '2030-01-10', 'EventStartHour' => '10', 'EventStartMinute' => '00', 'EventEndHour' => '11', 'EventEndMinute' => '00', 'Venue' => array( 'Venue' => 'Mixed Hall' ) ) );
wp_set_object_terms( (int) $id, array( (int) $cat['term_id'] ), 'tribe_events_cat' );
WP_CLI::success( 'Fixture event ' . $id );
