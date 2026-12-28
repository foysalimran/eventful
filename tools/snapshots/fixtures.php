<?php
/**
 * Snapshot harness — fixture builder.
 *
 * Runs inside the isolated `evfsnap_` install only (see isolate.php), through
 * The Events Calendar's public API, so venues, organizers, CT1 occurrence rows
 * and derived meta are written exactly as a real site would have them.
 *
 * Runs in its own process, before render.php: TEC commits its custom-table rows
 * on `shutdown`, so events created in the rendering request would be missing
 * from its own queries.
 *
 * Every date is fixed and far from "now" (2035 upcoming, 2020-21 past), so the
 * upcoming/past split is stable until 2035.
 *
 * @package Eventful\Tools\Snapshots
 */

if ( ! defined( 'ABSPATH' ) || 'evfsnap_' !== $GLOBALS['wpdb']->prefix ) {
	WP_CLI::error( 'fixtures.php must run against the isolated evfsnap_ install.' );
}
// TEC mode: fixtures go through The Events Calendar's public API.
// Standalone mode (no TEC): the same data through Eventful's own writer, in
// the same insert order, so post and term IDs match across modes.
$evf_standalone = ! function_exists( 'tribe_create_event' );
if ( $evf_standalone && ! class_exists( 'ThemeAtelier\\EventfulCore\\Standalone\\Event_Writer' ) ) {
	WP_CLI::error( 'Neither The Events Calendar nor Eventful Standalone is loaded.' );
}
// Identifier names of the mode under test: The Events Calendar's in TEC mode,
// Eventful's own in Standalone (D-38).
$evf_id = static function ( $name ) use ( $evf_standalone ) {
	return $evf_standalone ? \ThemeAtelier\EventfulCore\Ids::eventful( $name ) : \ThemeAtelier\EventfulCore\Ids::tec( $name );
};
if ( $evf_standalone && ! post_type_exists( $evf_id( 'EVENT' ) ) ) {
	WP_CLI::error( 'Standalone mode is not active (event post type not registered).' );
}

$evf_linked = static function ( $type, $title, array $meta ) {
	$id = wp_insert_post( array( 'post_type' => $type, 'post_title' => $title, 'post_status' => 'publish', 'post_date' => '2025-01-01 10:00:00' ) );
	foreach ( $meta as $k => $v ) {
		if ( '' !== $v ) {
			update_post_meta( $id, $k, $v );
		}
	}
	return (int) $id;
};

// Start fixture IDs at distinctive values, so render.php can swap them for
// tokens without ever matching an ordinary number such as a day or an hour.
// (Harness-owned evfsnap_ tables only; guarded above.)
global $wpdb;
$wpdb->query( "ALTER TABLE {$wpdb->posts} AUTO_INCREMENT = 900000" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "ALTER TABLE {$wpdb->terms} AUTO_INCREMENT = 800000" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "ALTER TABLE {$wpdb->term_taxonomy} AUTO_INCREMENT = 800000" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

$fx = array(
	'terms'      => array(),
	'venues'     => array(),
	'organizers' => array(),
	'events'     => array(),
	'thumb'      => 0,
);

// ── Featured image ──────────────────────────────────────────────────────────
$upload = wp_upload_dir();
$file   = trailingslashit( $upload['basedir'] ) . 'evfsnap-fixture.png';
if ( function_exists( 'imagecreatetruecolor' ) ) {
	$img = imagecreatetruecolor( 1200, 800 );
	imagefill( $img, 0, 0, imagecolorallocate( $img, 38, 58, 208 ) );
	imagefilledrectangle( $img, 100, 100, 1100, 700, imagecolorallocate( $img, 53, 183, 71 ) );
	imagepng( $img, $file );
	imagedestroy( $img );
} else {
	copy( dirname( __DIR__, 2 ) . '/.wordpress-org/screenshot-8.png', $file );
}
require_once ABSPATH . 'wp-admin/includes/image.php';
$thumb = wp_insert_attachment(
	array(
		'post_title'     => 'Snapshot fixture image',
		'post_mime_type' => 'image/png',
		'post_status'    => 'inherit',
		'post_date'      => '2025-01-01 10:00:00',
	),
	$file
);
wp_update_attachment_metadata( $thumb, wp_generate_attachment_metadata( $thumb, $file ) );
$fx['thumb'] = (int) $thumb;

// ── Terms ───────────────────────────────────────────────────────────────────
$cat = static function ( $name, $slug, $parent = 0 ) use ( $evf_id ) {
	$t = wp_insert_term( $name, $evf_id( 'CATEGORY' ), array( 'slug' => $slug, 'parent' => $parent ) );
	return is_wp_error( $t ) ? 0 : (int) $t['term_id'];
};
$fx['terms']['music']      = $cat( 'Music', 'snap-music' );
$fx['terms']['workshop']   = $cat( 'Workshop', 'snap-workshop' );
$fx['terms']['business']   = $cat( 'Business', 'snap-business' );
$fx['terms']['conference'] = $cat( 'Conference', 'snap-conference', $fx['terms']['business'] );
$fx['terms']['community']  = $cat( 'Community', 'snap-community' );
foreach ( array( 'live', 'free', 'series' ) as $tag ) {
	$t                          = wp_insert_term( ucfirst( $tag ), 'post_tag', array( 'slug' => 'snap-' . $tag ) );
	$fx['terms'][ 'tag_' . $tag ] = is_wp_error( $t ) ? 0 : (int) $t['term_id'];
}

// ── Venues & organizers ─────────────────────────────────────────────────────
$venues = array(
	'hall'   => array( 'Snapshot Hall', '100 Main St', 'Chicago', 'IL', '60601', 'United States', '555-0100', 'https://example.com/hall' ),
	'park'   => array( 'Snapshot Park', '1 Lakeshore Dr', 'Chicago', 'IL', '60611', 'United States', '555-0101', '' ),
	'center' => array( 'Snapshot Conference Center', '22 Broadway', 'New York', 'NY', '10004', 'United States', '555-0102', 'https://example.com/center' ),
);
foreach ( $venues as $key => $v ) {
	if ( $evf_standalone ) {
		$fx['venues'][ $key ] = $evf_linked( $evf_id( 'VENUE' ), $v[0], array( $evf_id( 'VENUE_ADDRESS' ) => $v[1], $evf_id( 'VENUE_CITY' ) => $v[2], $evf_id( 'VENUE_STATE_PROVINCE' ) => $v[3], $evf_id( 'VENUE_STATE' ) => $v[3], $evf_id( 'VENUE_ZIP' ) => $v[4], $evf_id( 'VENUE_COUNTRY' ) => $v[5], $evf_id( 'VENUE_PHONE' ) => $v[6], $evf_id( 'VENUE_URL' ) => $v[7] ) );
		continue;
	}
	$fx['venues'][ $key ] = (int) tribe_create_venue(
		array(
			'Venue'         => $v[0],
			'Address'       => $v[1],
			'City'          => $v[2],
			'StateProvince' => $v[3],
			'State'         => $v[3],
			'Zip'           => $v[4],
			'Country'       => $v[5],
			'Phone'         => $v[6],
			'URL'           => $v[7],
			'post_status'   => 'publish',
			'post_date'     => '2025-01-01 10:00:00',
		)
	);
}
$orgs = array(
	'a' => array( 'Snapshot Org A', 'a@example.com', '555-0200', 'https://example.com/a' ),
	'b' => array( 'Snapshot Org B', 'b@example.com', '555-0201', 'https://example.com/b' ),
	'c' => array( 'Snapshot Org C', '', '', '' ),
);
foreach ( $orgs as $key => $o ) {
	if ( $evf_standalone ) {
		$fx['organizers'][ $key ] = $evf_linked( $evf_id( 'ORGANIZER' ), $o[0], array( $evf_id( 'ORGANIZER_EMAIL' ) => $o[1], $evf_id( 'ORGANIZER_PHONE' ) => $o[2], $evf_id( 'ORGANIZER_WEBSITE' ) => $o[3] ) );
		continue;
	}
	$fx['organizers'][ $key ] = (int) tribe_create_organizer(
		array(
			'Organizer'   => $o[0],
			'Email'       => $o[1],
			'Phone'       => $o[2],
			'Website'     => $o[3],
			'post_status' => 'publish',
			'post_date'   => '2025-01-01 10:00:00',
		)
	);
}

// ── Events ──────────────────────────────────────────────────────────────────
$lorem = "Snapshot fixture body text for the regression harness.\n\nSecond paragraph with a <strong>bold</strong> word and a <a href=\"https://example.com/more\">link</a>.";

/**
 * [key, title, start (Y-m-d H:i), end, all_day, cost, venue, organizers[], cats[], tags[], extra]
 */
$events = array(
	array( 'jazz', 'Snapshot Jazz Night', '2035-03-10 19:00', '2035-03-10 22:00', false, '25', 'hall', array( 'a' ), array( 'music' ), array( 'live' ), array( 'thumb' => true, 'featured' => true, 'url' => 'https://example.com/jazz', 'excerpt' => 'An evening of jazz.' ) ),
	array( 'fair', 'Snapshot All Day Fair', '2035-03-15 00:00', '2035-03-15 23:59', true, '', 'park', array( 'b' ), array( 'community' ), array(), array( 'thumb' => true ) ),
	array( 'summit', 'Snapshot Three Day Summit', '2035-04-01 09:00', '2035-04-03 17:00', false, '10-20', 'center', array( 'a', 'b' ), array( 'conference' ), array(), array( 'thumb' => true ) ),
	array( 'workshop', 'Snapshot Free Workshop', '2035-04-12 10:00', '2035-04-12 12:00', false, '0', 'hall', array( 'c' ), array( 'workshop' ), array( 'free' ), array( 'thumb' => true ) ),
	array( 'nytalk', 'Snapshot New York Talk', '2035-05-05 18:00', '2035-05-05 19:30', false, '15', 'center', array( 'c' ), array( 'business' ), array(), array( 'thumb' => true, 'tz' => 'America/New_York' ) ),
	array( 'hidden', 'Snapshot Hidden Event', '2035-05-20 10:00', '2035-05-20 11:00', false, '5', 'hall', array( 'a' ), array( 'music' ), array(), array( 'hide' => true ) ),
	array( 'novenue', 'Snapshot No Venue Meetup', '2035-06-01 12:00', '2035-06-01 13:00', false, '', '', array(), array( 'community' ), array(), array() ),
	array( 'featnoimg', 'Snapshot Featured No Image', '2035-06-15 17:00', '2035-06-15 18:00', false, '30', 'center', array( 'b' ), array( 'music' ), array( 'live' ), array( 'featured' => true ) ),
	array( 'past1', 'Snapshot Past Concert', '2020-02-10 20:00', '2020-02-10 23:00', false, '40', 'hall', array( 'a' ), array( 'music' ), array(), array( 'thumb' => true ) ),
	array( 'past2', 'Snapshot Past Workshop', '2020-08-08 00:00', '2020-08-08 23:59', true, '', 'park', array( 'c' ), array( 'workshop' ), array(), array() ),
	array( 'past3', 'Snapshot Past Summit', '2021-11-11 09:00', '2021-11-13 17:00', false, '99', 'center', array( 'a', 'b' ), array( 'conference' ), array(), array( 'thumb' => true ) ),
	array( 'draft', 'Snapshot Draft Event', '2035-03-20 10:00', '2035-03-20 11:00', false, '', 'hall', array(), array( 'music' ), array(), array( 'status' => 'draft' ) ),
);
$venue_keys = array_keys( $venues );
$cat_keys   = array( 'music', 'workshop', 'business', 'community' );
for ( $i = 1; $i <= 6; $i++ ) {
	$day      = sprintf( '2035-07-%02d', $i * 4 );
	$events[] = array( 'series' . $i, 'Snapshot Series Session ' . $i, $day . ' 18:00', $day . ' 20:00', false, (string) ( 5 * $i ), $venue_keys[ $i % 3 ], array( 'abc'[ $i % 3 ] ), array( $cat_keys[ $i % 4 ] ), array( 'series' ), array( 'thumb' => 1 === $i % 2, 'excerpt' => 'Series session ' . $i . '.' ) );
}

foreach ( $events as $e ) {
	list( $key, $title, $start, $end, $all_day, $cost, $venue, $org_keys, $cats, $tags, $extra ) = $e;
	list( $sd, $st ) = explode( ' ', $start );
	list( $ed, $et ) = explode( ' ', $end );

	$args = array(
		'post_title'       => $title,
		'post_name'        => sanitize_title( $title ),
		'post_status'      => isset( $extra['status'] ) ? $extra['status'] : 'publish',
		'post_content'     => $lorem,
		'post_excerpt'     => isset( $extra['excerpt'] ) ? $extra['excerpt'] : '',
		'post_date'        => '2025-01-01 10:00:00',
		'EventStartDate'   => $sd,
		'EventEndDate'     => $ed,
		'EventAllDay'      => $all_day,
		'EventStartHour'   => substr( $st, 0, 2 ),
		'EventStartMinute' => substr( $st, 3, 2 ),
		'EventEndHour'     => substr( $et, 0, 2 ),
		'EventEndMinute'   => substr( $et, 3, 2 ),
		'EventCost'        => $cost,
		'EventURL'         => isset( $extra['url'] ) ? $extra['url'] : '',
		'EventTimezone'    => isset( $extra['tz'] ) ? $extra['tz'] : 'America/Chicago',
		'EventShowMapLink' => true,
	);
	if ( $venue ) {
		$args['Venue'] = array( 'VenueID' => $fx['venues'][ $venue ] );
	}
	if ( $org_keys ) {
		$args['Organizer'] = array( 'OrganizerID' => array_map( static function ( $k ) use ( $fx ) {
			return $fx['organizers'][ $k ];
		}, $org_keys ) );
	}
	if ( ! empty( $extra['hide'] ) ) {
		$args['EventHideFromUpcoming'] = true;
	}
	if ( ! empty( $extra['thumb'] ) ) {
		$args['FeaturedImage'] = $fx['thumb'];
	}

	if ( $evf_standalone ) {
		$id = wp_insert_post( array(
			'post_type'    => $evf_id( 'EVENT' ),
			'post_title'   => $args['post_title'],
			'post_name'    => $args['post_name'],
			'post_status'  => $args['post_status'],
			'post_content' => $args['post_content'],
			'post_excerpt' => $args['post_excerpt'],
			'post_date'    => $args['post_date'],
		) );
		$saved = \ThemeAtelier\EventfulCore\Standalone\Event_Writer::save( $id, array(
			'start'              => $start,
			'end'                => $end,
			'all_day'            => $all_day,
			'timezone'           => $args['EventTimezone'],
			'cost'               => $cost,
			'url'                => $args['EventURL'],
			'venue_id'           => $venue ? $fx['venues'][ $venue ] : 0,
			'organizer_ids'      => array_map( static function ( $k ) use ( $fx ) {
				return $fx['organizers'][ $k ];
			}, $org_keys ),
			'hide_from_listings' => ! empty( $extra['hide'] ),
			'show_map_link'      => true,
		) );
		if ( is_wp_error( $saved ) ) {
			WP_CLI::error( $saved->get_error_message() );
		}
	} else {
		$id = tribe_create_event( $args );
	}
	if ( ! $id || is_wp_error( $id ) ) {
		WP_CLI::error( "Could not create fixture event {$key}." );
	}
	$id = (int) $id;

	wp_set_object_terms( $id, array_map( static function ( $c ) use ( $fx ) {
		return $fx['terms'][ $c ];
	}, $cats ), $evf_id( 'CATEGORY' ) );
	if ( $tags ) {
		wp_set_object_terms( $id, array_map( static function ( $t ) use ( $fx ) {
			return $fx['terms'][ 'tag_' . $t ];
		}, $tags ), 'post_tag' );
	}
	if ( ! empty( $extra['featured'] ) ) {
		update_post_meta( $id, $evf_id( 'META_FEATURED' ), '1' );
	}
	if ( ! empty( $extra['thumb'] ) ) {
		set_post_thumbnail( $id, $fx['thumb'] );
	}
	$fx['events'][ $key ] = $id;
}

update_option( 'evfsnap_fixtures', $fx, false );

// Rewrite rules for /events/, /event/… (TEC adds its own on generation).
flush_rewrite_rules( false );
WP_CLI::success( sprintf( 'Fixtures: %d events, %d venues, %d organizers, %d terms.', count( $fx['events'] ), count( $fx['venues'] ), count( $fx['organizers'] ), count( $fx['terms'] ) ) );
