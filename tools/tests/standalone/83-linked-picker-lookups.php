<?php
/**
 * The event editor's Venue and Organizers fields (2026-12-15): each choice in
 * GET /admin/lookups carries a one-line `detail` (city, region, country, or
 * the address, for a venue; email, or phone, for an organizer) and `can_edit`
 * (whether the Edit button, which opens the drawer, is offered). The drawer
 * saves through the same venues/organizers endpoints as their own screens.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Standalone\Admin\Rest\Records_Rest;

$admin = get_user_by( 'login', 'evfsnap' )->ID;
$call  = static function ( $method, $route, array $params = array(), $user = 0 ) use ( $admin ) {
	wp_set_current_user( $user ? $user : $admin );
	$req = new WP_REST_Request( $method, '/eventful/v1/admin' . $route );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
};
$find = static function ( array $list, $id ) {
	$hit = wp_list_filter( $list, array( 'id' => (int) $id ) );
	return $hit ? reset( $hit ) : null;
};

// linked_detail(), the line under the name.
evft_ok( 'venue: city, region, country', 'Dhaka, Dhaka Division, Bangladesh' === Records_Rest::linked_detail( 'venue', array( 'city' => 'Dhaka', 'state_province' => 'Dhaka Division', 'country' => 'Bangladesh', 'address' => '1 Road' ) ) );
evft_ok( 'venue: only the parts it has', 'Bangladesh' === Records_Rest::linked_detail( 'venue', array( 'city' => ' ', 'country' => 'Bangladesh' ) ) );
evft_ok( 'venue: the address when there is no place', '1 Road' === Records_Rest::linked_detail( 'venue', array( 'address' => '1 Road' ) ) );
evft_ok( 'organizer: email first', 'a@example.invalid' === Records_Rest::linked_detail( 'organizer', array( 'email' => 'a@example.invalid', 'phone' => '123' ) ) );
evft_ok( 'organizer: phone when no email', '123' === Records_Rest::linked_detail( 'organizer', array( 'phone' => '123' ) ) );
evft_ok( 'nothing: empty', '' === Records_Rest::linked_detail( 'organizer', array() ) && '' === Records_Rest::linked_detail( 'venue', array() ) );

// Created as the drawer does (published), then listed with detail and can_edit.
list( $st, $v ) = $call( 'POST', '/venues', array( 'title' => 'Picker Venue', 'status' => 'publish', 'fields' => array( 'city' => 'Sylhet', 'country' => 'Bangladesh' ) ) );
evft_ok( 'drawer Add Venue: created', 200 === $st && $v['id'] > 0, wp_json_encode( $v ) );
list( $st, $o ) = $call( 'POST', '/organizers', array( 'title' => 'Picker Org', 'status' => 'publish', 'fields' => array( 'email' => 'org@example.invalid' ) ) );
evft_ok( 'drawer Add Organizer: created', 200 === $st && $o['id'] > 0, wp_json_encode( $o ) );

list( $st, $l ) = $call( 'GET', '/lookups' );
$lv = $find( $l['venues'], $v['id'] );
$lo = $find( $l['organizers'], $o['id'] );
evft_ok( 'lookups: venue detail', $lv && 'Sylhet, Bangladesh' === $lv['detail'], wp_json_encode( $lv ) );
evft_ok( 'lookups: organizer detail', $lo && 'org@example.invalid' === $lo['detail'], wp_json_encode( $lo ) );
evft_ok( 'lookups: an administrator can edit both', $lv && true === $lv['can_edit'] && $lo && true === $lo['can_edit'] );

// Drawer Edit: a change shows in the next lookups.
list( $st ) = $call( 'POST', '/venues/' . $v['id'], array( 'fields' => array( 'city' => 'Chattogram', 'country' => 'Bangladesh' ) ) );
list( , $l ) = $call( 'GET', '/lookups' );
$lv          = $find( $l['venues'], $v['id'] );
evft_ok( 'drawer Edit: saved, the new city is listed', 200 === $st && $lv && 'Chattogram, Bangladesh' === $lv['detail'], wp_json_encode( $lv ) );

// An author may add events but not edit someone else's venue: no Edit button.
$author = wp_insert_user( array( 'user_login' => 'evft_author83', 'user_pass' => wp_generate_password(), 'role' => 'author', 'user_email' => 'evft83@example.invalid' ) );
list( $st, $l ) = $call( 'GET', '/lookups', array(), $author );
if ( 200 === $st ) {
	$lv = $find( $l['venues'], $v['id'] );
	evft_ok( 'author: the venue is listed but not editable', $lv && false === $lv['can_edit'], wp_json_encode( $lv ) );
} else {
	evft_ok( 'author: lookups refused (no event rights), so no Edit either', in_array( $st, array( 401, 403 ), true ), (string) $st );
}

wp_delete_post( $v['id'], true );
wp_delete_post( $o['id'], true );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $author );

evft_done( 'venue and organizer picker lookups' );
