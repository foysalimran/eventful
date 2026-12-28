<?php
/**
 * Event Tickets test: run with RSVP v1 (the legacy tribe_rsvp_tickets posts
 * that sites keep until Event Tickets' RSVP migration has run), through Event
 * Tickets' own `tec_tickets_rsvp_version` filter. Loaded with `wp --require`.
 */
if ( class_exists( 'WP_CLI' ) ) {
	WP_CLI::add_wp_hook( 'tec_tickets_rsvp_version', static function () {
		return 'v1';
	}, PHP_INT_MAX );
}
