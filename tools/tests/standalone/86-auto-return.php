<?php
/**
 * D-55 case 3b (2026-12-15 audit): an existing site that auto_standalone()
 * moved to Standalone because The Events Calendar's plugin was missing goes
 * back to TEC Compatibility Mode on its own when the plugin is installed
 * again, if nothing was made in Eventful meanwhile. Otherwise it stays (the
 * user decides in Calendar Mode).
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;

$orig      = get_option( Mode::OPTION );
$installed = false;
add_filter(
	'eventful_tec_installed',
	static function () use ( &$installed ) {
		return $installed;
	}
);
$existing_tec = static function () {
	update_option( Mode::OPTION, array( 'schema' => Mode::SCHEMA, 'status' => 'existing', 'provider' => Mode::TEC, 'history' => array(), 'migration' => array() ) );
};
$wipe = static function () {
	global $wpdb;
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN (%s,%s,%s)", Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ) ) ) as $id ) {
		wp_delete_post( (int) $id, true );
	}
	foreach ( get_terms( array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'hide_empty' => false, 'fields' => 'ids' ) ) as $t ) {
		wp_delete_term( $t, Ids::eventful( 'CATEGORY' ) );
	}
};
$wipe();

// TEC deleted → Standalone; reinstalled → back to TEC.
$existing_tec();
$installed = false;
evft_ok( 'TEC deleted: existing site moves to Standalone (D-55 case 3)', Mode::auto_standalone() && Mode::STANDALONE === Mode::provider() );
evft_ok( 'still missing: no way back yet', ! Mode::auto_return() && Mode::STANDALONE === Mode::provider() );
$installed = true;
evft_ok( 'TEC installed again, nothing made in Eventful: back to TEC Compatibility Mode', Mode::auto_return() && Mode::TEC === Mode::provider() );
$state = Mode::state();
$last  = end( $state['history'] );
evft_ok( 'recorded (reason tec-back, set automatically)', 'tec-back' === $last['reason'] && 'auto' === $state['provider_set_by'] );
evft_ok( 'and it stays there (auto_standalone does nothing while TEC is installed)', ! Mode::auto_standalone() && Mode::TEC === Mode::provider() );

// Something made in Eventful meanwhile: stays.
$existing_tec();
$installed = false;
Mode::auto_standalone();
$ev        = wp_insert_post( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_title' => 'Made meanwhile', 'post_status' => 'draft' ) );
$installed = true;
evft_ok( 'an Eventful event was made meanwhile: stays in Standalone', ! Mode::auto_return() && Mode::STANDALONE === Mode::provider() );
wp_delete_post( $ev, true );
$installed = false;
$existing_tec();
Mode::auto_standalone();
$cat       = wp_insert_term( 'Meanwhile', Ids::eventful( 'CATEGORY' ) );
$installed = true;
evft_ok( 'an Eventful category was made meanwhile: stays in Standalone', ! Mode::auto_return() && Mode::STANDALONE === Mode::provider() );
wp_delete_term( $cat['term_id'], Ids::eventful( 'CATEGORY' ) );

// The user's own choice of Standalone is never undone.
update_option( Mode::OPTION, array( 'schema' => Mode::SCHEMA, 'status' => 'existing', 'provider' => Mode::STANDALONE, 'provider_set_by' => 'user', 'history' => array( array( 'from' => 'tec', 'to' => 'standalone', 'at' => time(), 'user' => 1, 'reason' => 'start-fresh' ) ), 'migration' => array() ) );
$installed = true;
evft_ok( 'Standalone chosen by the user: kept', ! Mode::auto_return() && Mode::STANDALONE === Mode::provider() );

// A new site that started in Standalone (no TEC) and installs TEC later: kept (Calendar Mode offers the move).
update_option( Mode::OPTION, array( 'schema' => Mode::SCHEMA, 'status' => 'new', 'provider' => Mode::STANDALONE, 'history' => array(), 'migration' => array() ) );
evft_ok( 'new Standalone site installing TEC later: kept', ! Mode::auto_return() && Mode::STANDALONE === Mode::provider() );

// The filter turns it off.
$existing_tec();
$installed = false;
Mode::auto_standalone();
$installed = true;
add_filter( 'eventful_auto_standalone', '__return_false' );
evft_ok( 'filter eventful_auto_standalone=false: kept', ! Mode::auto_return() && Mode::STANDALONE === Mode::provider() );
remove_filter( 'eventful_auto_standalone', '__return_false' );

if ( false === $orig ) {
	delete_option( Mode::OPTION );
} else {
	update_option( Mode::OPTION, $orig );
}
evft_done( 'automatic return to TEC Compatibility Mode' );
