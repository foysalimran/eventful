<?php
/** Observe (TEC active): rows, dates and visibility per lab event. Prints JSON. */
require __DIR__ . '/lib.php';
evflab_guard();
global $wpdb;
$ids  = get_option( 'evflab_ids' );
$ev   = $wpdb->prefix . 'tec_events';
$oc   = $wpdb->prefix . 'tec_occurrences';
$tgev = array_map( 'intval', wp_list_pluck( tribe_get_events( array( 'posts_per_page' => -1, 'post_status' => 'publish' ) ), 'ID' ) );
$upc  = array_map( 'intval', wp_list_pluck( tribe_get_events( array( 'posts_per_page' => -1, 'start_date' => '2035-01-01' ) ), 'ID' ) );
$rep  = array();
foreach ( $ids as $k => $id ) {
	$occ = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$oc} WHERE post_id = %d", $id ), ARRAY_A );
	$rep[ $k ] = array(
		'id'            => $id,
		'status'        => get_post_status( $id ) ?: 'deleted',
		'meta_start'    => get_post_meta( $id, '_EventStartDate', true ),
		'meta_end'      => get_post_meta( $id, '_EventEndDate', true ),
		'tec_events'    => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$ev} WHERE post_id = %d", $id ) ),
		'occurrences'   => count( $occ ),
		'occ_start'     => $occ ? $occ[0]['start_date'] : null,
		'occ_end'       => $occ ? $occ[0]['end_date'] : null,
		'dates_match'   => $occ ? ( $occ[0]['start_date'] === get_post_meta( $id, '_EventStartDate', true ) && $occ[0]['end_date'] === get_post_meta( $id, '_EventEndDate', true ) ) : false,
		'in_tribe_get_events' => in_array( (int) $id, $tgev, true ),
		'in_upcoming_query'   => in_array( (int) $id, $upc, true ),
		'meta'          => array_diff_key( array_map( static function ( $v ) {
			return count( $v ) > 1 ? $v : $v[0];
		}, (array) get_post_meta( $id ) ), array_flip( array( '_edit_lock', '_edit_last' ) ) ),
		'rows'          => array(
			'event' => $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ev} WHERE post_id = %d", $id ), ARRAY_A ),
			'occ'   => $occ,
		),
	);
}
$health = null;
if ( class_exists( 'TEC\\Events\\Custom_Tables\\V1\\Migration\\Health_Check' ) ) {
	$h      = tribe( 'TEC\\Events\\Custom_Tables\\V1\\Migration\\Health_Check' );
	$health = array( 'events_healthy' => $h->is_event_data_healthy(), 'occurrences_healthy' => $h->is_occurrence_data_healthy() );
}
echo wp_json_encode( array(
	'label'     => getenv( 'EVF_LABEL' ),
	'events'    => $rep,
	'checksum'  => md5( wp_json_encode( $wpdb->get_results( "SELECT * FROM {$oc} ORDER BY post_id", ARRAY_A ) ) . wp_json_encode( $wpdb->get_results( "SELECT * FROM {$ev} ORDER BY post_id", ARRAY_A ) ) ),
	'orphans'   => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$oc} o LEFT JOIN {$wpdb->posts} p ON p.ID = o.post_id WHERE p.ID IS NULL" ),
	'health'    => $health,
), JSON_PRETTY_PRINT ) . "\n";
