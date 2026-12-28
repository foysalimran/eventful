<?php
/** Two Standalone-style events and a category (TEC absent, sim-standalone.php loaded). */
if ( 'evflab2_' !== $GLOBALS['wpdb']->prefix || function_exists( 'tribe_get_events' ) ) {
	WP_CLI::error( 'Wrong environment.' );
}
$term = wp_insert_term( 'Lab Music', 'tribe_events_cat', array( 'slug' => 'lab-music' ) );
foreach ( array( 'Lab Standalone Event', 'Lab Second Event' ) as $i => $title ) {
	$id = wp_insert_post( array( 'post_type' => 'tribe_events', 'post_title' => $title, 'post_name' => sanitize_title( $title ), 'post_status' => 'publish', 'post_content' => 'Lab event body.' ) );
	update_post_meta( $id, '_EventStartDate', '2035-0' . ( $i + 3 ) . '-10 18:00:00' );
	update_post_meta( $id, '_EventEndDate', '2035-0' . ( $i + 3 ) . '-10 20:00:00' );
	update_post_meta( $id, '_EventOrigin', 'eventful' );
	wp_set_object_terms( $id, array( (int) $term['term_id'] ), 'tribe_events_cat' );
}
flush_rewrite_rules( false );
WP_CLI::success( 'Lab fixtures created.' );
