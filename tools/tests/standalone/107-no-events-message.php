<?php
/**
 * A live search or filter without a match answers with the "no events found"
 * message. It used to answer with nothing, so the results area went blank.
 * The handler ends with die(), so the answer is checked at shutdown.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;

$pro   = class_exists( '\ThemeAtelier\EventfulPro\Frontend\Frontend' );
$front = $pro ? '\ThemeAtelier\EventfulPro\Frontend\Frontend' : '\ThemeAtelier\Eventful\Frontend\Frontend';

$event  = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => 'Evft garden party', 'post_status' => 'publish' ) );
$layout = wp_insert_post( array( 'post_type' => 'eventful', 'post_title' => 'No events message', 'post_status' => 'publish' ) );
update_post_meta( $layout, 'eventful_layouts', array( 'eventful_layout_preset' => 'grid_layout' ) );
update_post_meta( $layout, 'eventful_view_options', array( 'event_content_sorter' => array() ) );

$nonce    = wp_create_nonce( $pro ? 'eventful_pro_nonce' : 'eventful_nonce' );
$_POST    = array( 'id' => $layout, 'keyword' => 'zzqqxx', 'nonce' => $nonce );
$_REQUEST = $_POST;

$answer = '';
register_shutdown_function( static function () use ( &$answer, $event, $layout ) {
	// Later tests check what a new install looks like: leave nothing behind.
	wp_delete_post( $event, true );
	wp_delete_post( $layout, true );
	evft_ok( 'no match: the answer has the message', false !== strpos( $answer, 'No events found based on your criteria.' ), substr( $answer, 0, 200 ) );
	evft_ok( 'no match: marked for scripts.js, once', 1 === substr_count( $answer, 'class="eventful-no-events"' ) );
	evft_ok( 'no match: no event in the answer', false === strpos( $answer, 'Evft garden party' ) );
	evft_done( 'no events message' );
} );

// WordPress flushes the buffers at shutdown, before the check: keep a copy, print nothing.
ob_start( static function ( $chunk ) use ( &$answer ) {
	$answer .= $chunk;
	return '';
} );
$front::event_order();
