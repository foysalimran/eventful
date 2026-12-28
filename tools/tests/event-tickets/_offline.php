<?php
/**
 * Event Tickets test: no email and no outbound HTTP. Event Tickets sends an
 * order email when the fixture creates an attendee; this stops it before
 * wp_mail() runs. Loaded with `wp --require` on every request of the test.
 */
if ( class_exists( 'WP_CLI' ) ) {
	WP_CLI::add_wp_hook( 'pre_wp_mail', static function () {
		return false;
	}, PHP_INT_MAX );
	WP_CLI::add_wp_hook( 'pre_http_request', static function () {
		return new WP_Error( 'evfet_offline', 'Event Tickets test: HTTP disabled.' );
	}, PHP_INT_MAX );
}
