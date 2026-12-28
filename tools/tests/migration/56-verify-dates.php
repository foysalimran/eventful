<?php
/**
 * BUG-020: the verification's sample check expects the start date as the
 * single event page writes it. Like The Events Calendar, the page leaves the
 * year out for events in the current year ("December 9"), and writes it for
 * other years ("May 28, 2027"). The check used to expect the year always,
 * so a site whose first events fell in the current year never switched.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Single;
use ThemeAtelier\EventfulCore\Standalone\Migration\Verifier;

evfm_reset();
$s = evfm_migrate();
evft_ok( 'migration finished (fixture events)', ! is_wp_error( $s ) && 'done' === $s['status'] && ! empty( $s['verify']['ok'] ), is_wp_error( $s ) ? $s->get_error_message() : wp_json_encode( $s['verify'] ) );

$m = new ReflectionMethod( Verifier::class, 'sample_dates' );
$m->setAccessible( true );
$page = static function ( $start ) {
	$id = wp_insert_post( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_status' => 'publish', 'post_title' => 'Date check ' . $start ) );
	Event_Writer::save( $id, array( 'start' => $start, 'end' => substr( $start, 0, 10 ) . ' 17:00:00', 'timezone' => 'UTC' ) );
	$post = get_post( $id );
	$html = Events::with_source( new Standalone_Event_Source(), static function () use ( $post ) {
		return Single::render( $post, (string) $post->post_content );
	} );
	wp_delete_post( $id, true );
	return $html;
};
$found = static function ( $html, array $forms ) {
	foreach ( $forms as $f ) {
		if ( false !== strpos( $html, $f ) ) {
			return true;
		}
	}
	return false;
};

$year  = current_time( 'Y' );
$this_ = $year . '-' . current_time( 'm' ) . '-09 14:00:00';
$other = ( (int) $year + 1 ) . '-05-28 09:00:00';

$forms = $m->invoke( null, $this_ );
$html  = $page( $this_ );
evft_ok( 'current year: the page leaves the year out', false === strpos( $html, date_i18n( 'F j, Y', strtotime( $this_ . ' UTC' ) ) ) && false !== strpos( $html, date_i18n( 'F j', strtotime( $this_ . ' UTC' ) ) ), '' );
evft_ok( 'current year: the check finds the date on the page', $found( $html, $forms ), wp_json_encode( $forms ) );

$forms = $m->invoke( null, $other );
$html  = $page( $other );
evft_ok( 'other year: the page writes the year and the check finds it', false !== strpos( $html, date_i18n( 'F j, Y', strtotime( $other . ' UTC' ) ) ) && $found( $html, $forms ), wp_json_encode( $forms ) );

// Negative control: a date that isn't on the page is still reported missing.
$wrong = ( (int) $year + 3 ) . '-02-11 09:00:00';
evft_ok( 'negative control: another date is not found on the page', ! $found( $html, $m->invoke( null, $wrong ) ) );

evfm_reset();
evft_done( 'migration/56-verify-dates (' . getenv( 'EVF_FIXTURE' ) . ')' );
