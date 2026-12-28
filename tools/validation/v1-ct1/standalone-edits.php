<?php
/** Step 2 (TEC inactive, sim-standalone.php loaded): create and edit like Standalone would. */
require __DIR__ . '/lib.php';
evflab_guard();
if ( function_exists( 'tribe_get_events' ) ) {
	WP_CLI::error( 'TEC must be inactive for this step.' );
}
$ids = get_option( 'evflab_ids' );
$new = array(
	'n_timed'    => array( '2035-04-01 18:00', '2035-04-01 20:00', 'America/Chicago', false ),
	'n_allday'   => array( '2035-04-02 00:00', '2035-04-02 23:59:59', 'America/Chicago', true ),
	'n_multiday' => array( '2035-04-03 09:00', '2035-04-05 17:00', 'America/Chicago', false ),
	'n_othertz'  => array( '2035-04-06 18:00', '2035-04-06 19:00', 'America/New_York', false ),
	'n_featured' => array( '2035-04-07 12:00', '2035-04-07 13:00', 'America/Chicago', false ),
	'n_hidden'   => array( '2035-04-08 12:00', '2035-04-08 13:00', 'America/Chicago', false ),
);
foreach ( $new as $k => $d ) {
	$id = wp_insert_post( array( 'post_type' => 'tribe_events', 'post_title' => "Standalone {$k}", 'post_status' => 'publish' ) );
	evflab_write_dates( $id, $d[0], $d[1], $d[2], $d[3] );
	update_post_meta( $id, '_EventOrigin', 'eventful' );
	if ( 'n_featured' === $k ) {
		update_post_meta( $id, '_tribe_featured', '1' );
	}
	if ( 'n_hidden' === $k ) {
		update_post_meta( $id, '_EventHideFromUpcoming', 'yes' );
	}
	$ids[ $k ] = $id;
}
// Edit control c1's dates (moved a week later), trash c2, delete c3.
evflab_write_dates( $ids['c1'], '2035-03-17 10:00', '2035-03-17 11:00' );
wp_update_post( array( 'ID' => $ids['c1'], 'post_title' => 'Control c1 (edited in Standalone)' ) );
wp_trash_post( $ids['c2'] );
wp_delete_post( $ids['c3'], true );
update_option( 'evflab_ids', $ids, false );
update_option( 'evflab_switch_time', current_time( 'mysql', true ), false );
WP_CLI::success( 'Standalone-side changes applied: ' . wp_json_encode( $ids ) );
