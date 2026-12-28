<?php
/** V1 lab helpers. */
function evflab_guard() {
	if ( 'evflab_' !== $GLOBALS['wpdb']->prefix ) {
		WP_CLI::error( 'Must run against the evflab_ install.' );
	}
}
/** Write event dates the way the planned Standalone writer would (TEC formats). */
function evflab_write_dates( $id, $start, $end, $tz = 'America/Chicago', $all_day = false ) {
	$zone = new DateTimeZone( $tz );
	$s    = new DateTimeImmutable( $start, $zone );
	$e    = new DateTimeImmutable( $end, $zone );
	$utc  = new DateTimeZone( 'UTC' );
	update_post_meta( $id, '_EventStartDate', $s->format( 'Y-m-d H:i:s' ) );
	update_post_meta( $id, '_EventEndDate', $e->format( 'Y-m-d H:i:s' ) );
	update_post_meta( $id, '_EventStartDateUTC', $s->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
	update_post_meta( $id, '_EventEndDateUTC', $e->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
	update_post_meta( $id, '_EventDuration', $e->getTimestamp() - $s->getTimestamp() );
	update_post_meta( $id, '_EventTimezone', $tz );
	update_post_meta( $id, '_EventTimezoneAbbr', $s->format( 'T' ) );
	if ( $all_day ) {
		update_post_meta( $id, '_EventAllDay', 'yes' );
	} else {
		delete_post_meta( $id, '_EventAllDay' );
	}
}
