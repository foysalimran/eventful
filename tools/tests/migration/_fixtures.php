<?php
/**
 * Migration fixtures: The Events Calendar's data, written through its own API
 * (so meta, custom-table rows and derived fields are what a real site has),
 * plus the awkward cases: hierarchy with a child created before its parent,
 * term meta, drafts/pending/private/future/trash, a link to a trashed venue,
 * a slug already taken in Eventful, comments with replies and meta, custom
 * and SEO meta, multi-value meta, a taxonomy Eventful does not have.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;

global $wpdb;
if ( ! function_exists( 'tribe_create_event' ) ) {
	WP_CLI::error( 'The Events Calendar must be active for the migration fixtures.' );
}
$fx = array( 'cats' => array(), 'tags' => array(), 'venues' => array(), 'orgs' => array(), 'events' => array(), 'comments' => array() );

// Featured image.
$upload = wp_upload_dir();
$file   = trailingslashit( $upload['basedir'] ) . 'evfm-fixture.png';
$img    = imagecreatetruecolor( 40, 30 );
imagefill( $img, 0, 0, imagecolorallocate( $img, 10, 20, 200 ) );
imagepng( $img, $file );
imagedestroy( $img );
$fx['thumb'] = (int) wp_insert_attachment( array( 'post_title' => 'EVFM image', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), $file );

// Event categories (tribe_events_cat), with a child created before its parent.
$cat = static function ( $name, $slug, $parent = 0 ) {
	$t = wp_insert_term( $name, Ids::tec( 'CATEGORY' ), array( 'slug' => $slug, 'parent' => $parent, 'description' => $name . ' description' ) );
	if ( is_wp_error( $t ) ) {
		WP_CLI::error( $t->get_error_message() );
	}
	return (int) $t['term_id'];
};
$fx['cats']['music']      = $cat( 'Music', 'music' );
$fx['cats']['jazz']       = $cat( 'Jazz', 'jazz', $fx['cats']['music'] );
$fx['cats']['bebop']      = $cat( 'Bebop', 'bebop', $fx['cats']['jazz'] );
$fx['cats']['talks']      = $cat( 'Talks', 'talks' );
$fx['cats']['latechild']  = $cat( 'Late Child', 'late-child' );
$fx['cats']['lateparent'] = $cat( 'Late Parent', 'late-parent' );
wp_update_term( $fx['cats']['latechild'], Ids::tec( 'CATEGORY' ), array( 'parent' => $fx['cats']['lateparent'] ) );
$fx['cats']['empty']      = $cat( 'Empty Category', 'empty-category' );
add_term_meta( $fx['cats']['music'], 'color', 'red' );
add_term_meta( $fx['cats']['music'], 'icon', array( 'name' => 'note', 'size' => 2 ) );

foreach ( array( 'live', 'free' ) as $tag ) {
	$fx['tags'][ $tag ] = (int) wp_insert_term( ucfirst( $tag ), 'post_tag', array( 'slug' => 'evfm-' . $tag ) )['term_id'];
}
// A blog post sharing a tag (tags are core terms, shared).
$blog = wp_insert_post( array( 'post_title' => 'EVFM blog post', 'post_status' => 'publish' ) );
wp_set_object_terms( $blog, array( $fx['tags']['live'] ), 'post_tag' );

// Venues and organizers.
$fx['venues']['hall'] = (int) tribe_create_venue( array( 'Venue' => 'EVFM Hall', 'Address' => '1 Main St', 'City' => 'Chicago', 'StateProvince' => 'IL', 'State' => 'IL', 'Zip' => '60601', 'Country' => 'United States', 'Phone' => '555-0100', 'URL' => 'https://example.com/hall', 'ShowMap' => true, 'ShowMapLink' => true, 'post_status' => 'publish', 'post_content' => 'Venue <b>body</b>' ) );
$fx['venues']['park'] = (int) tribe_create_venue( array( 'Venue' => 'EVFM Park', 'City' => 'Boston', 'post_status' => 'publish' ) );
$fx['venues']['gone'] = (int) tribe_create_venue( array( 'Venue' => 'EVFM Gone Venue', 'post_status' => 'publish' ) );
set_post_thumbnail( $fx['venues']['hall'], $fx['thumb'] );
add_post_meta( $fx['venues']['hall'], 'venue_custom', 'v-custom' );
$fx['orgs']['a']     = (int) tribe_create_organizer( array( 'Organizer' => 'EVFM Org A', 'Email' => 'a@example.invalid', 'Phone' => '555-0200', 'Website' => 'https://example.com/a', 'post_status' => 'publish' ) );
$fx['orgs']['b']     = (int) tribe_create_organizer( array( 'Organizer' => 'EVFM Org B', 'Email' => 'b@example.invalid', 'post_status' => 'publish' ) );
$fx['orgs']['draft'] = (int) tribe_create_organizer( array( 'Organizer' => 'EVFM Draft Org', 'post_status' => 'draft' ) );

// Events.
$ev = static function ( $key, $title, $start, $end, array $extra = array() ) use ( &$fx ) {
	list( $sd, $st ) = explode( ' ', $start );
	list( $ed, $et ) = explode( ' ', $end );
	$args = array_merge(
		array(
			'post_title'       => $title,
			'post_status'      => 'publish',
			'post_content'     => "Body of {$title}.\n\n<!-- wp:paragraph --><p>Block <em>content</em> &amp; more.</p><!-- /wp:paragraph -->",
			'post_excerpt'     => "Excerpt of {$title}.",
			'post_date'        => '2026-01-02 03:04:05',
			'EventStartDate'   => $sd,
			'EventEndDate'     => $ed,
			'EventStartHour'   => substr( $st, 0, 2 ),
			'EventStartMinute' => substr( $st, 3, 2 ),
			'EventEndHour'     => substr( $et, 0, 2 ),
			'EventEndMinute'   => substr( $et, 3, 2 ),
			'EventTimezone'    => 'America/Chicago',
		),
		$extra
	);
	$id = tribe_create_event( $args );
	if ( ! $id || is_wp_error( $id ) ) {
		WP_CLI::error( "Could not create {$key}." );
	}
	$fx['events'][ $key ] = (int) $id;
	return (int) $id;
};

$e1 = $ev( 'full', 'EVFM Full Event', '2030-03-10 19:00', '2030-03-10 22:00', array(
	'Venue'            => array( 'VenueID' => $fx['venues']['hall'] ),
	'Organizer'        => array( 'OrganizerID' => array( $fx['orgs']['a'], $fx['orgs']['b'] ) ),
	'EventCost'        => '25',
	'EventURL'         => 'https://example.com/full',
	'EventShowMap'     => true,
	'EventShowMapLink' => true,
	'FeaturedImage'    => $fx['thumb'],
) );
wp_set_object_terms( $e1, array( $fx['cats']['bebop'], $fx['cats']['talks'] ), Ids::tec( 'CATEGORY' ) );
wp_set_object_terms( $e1, array( $fx['tags']['live'], $fx['tags']['free'] ), 'post_tag' );
update_post_meta( $e1, Ids::tec( 'META_FEATURED' ), '1' );
set_post_thumbnail( $e1, $fx['thumb'] );
add_post_meta( $e1, 'my_custom_field', 'custom value' );
add_post_meta( $e1, '_yoast_wpseo_title', 'SEO title' );
add_post_meta( $e1, '_some_plugin_private', 'not copied' );
add_post_meta( $e1, 'multi', 'one' );
add_post_meta( $e1, 'multi', 'two' );
add_post_meta( $e1, 'serialized', array( 'a' => 1, 'b' => array( 'c' ) ) );
add_post_meta( $e1, '_wp_old_slug', 'evfm-older-slug' );

$c1 = wp_insert_comment( array( 'comment_post_ID' => $e1, 'comment_author' => 'Ann', 'comment_author_email' => 'ann@example.invalid', 'comment_content' => 'Great event!', 'comment_approved' => 1, 'comment_date' => '2026-02-01 10:00:00', 'comment_date_gmt' => '2026-02-01 16:00:00' ) );
add_comment_meta( $c1, 'rating', '5' );
$c2 = wp_insert_comment( array( 'comment_post_ID' => $e1, 'comment_author' => 'Bob', 'comment_content' => 'Agreed.', 'comment_approved' => 1, 'comment_parent' => $c1 ) );
$c3 = wp_insert_comment( array( 'comment_post_ID' => $e1, 'comment_author' => 'Spammer', 'comment_content' => 'Buy now', 'comment_approved' => 'spam' ) );
$c4 = wp_insert_comment( array( 'comment_post_ID' => $e1, 'comment_author' => 'Cy', 'comment_content' => 'Waiting for approval', 'comment_approved' => 0 ) );
$fx['comments'] = array( 'top' => $c1, 'reply' => $c2, 'spam' => $c3, 'pending' => $c4 );

$e2 = $ev( 'allday', 'EVFM All Day', '2030-04-01 00:00', '2030-04-02 23:59', array( 'EventAllDay' => true, 'Venue' => array( 'VenueID' => $fx['venues']['park'] ), 'Organizer' => array( 'OrganizerID' => array( $fx['orgs']['draft'] ) ) ) );
wp_set_object_terms( $e2, array( $fx['cats']['latechild'] ), Ids::tec( 'CATEGORY' ) );

$ev( 'draft', 'EVFM Draft', '2030-05-01 10:00', '2030-05-01 11:00', array( 'post_status' => 'draft' ) );
$ev( 'pending', 'EVFM Pending', '2030-05-02 10:00', '2030-05-02 11:00', array( 'post_status' => 'pending' ) );
$ev( 'private', 'EVFM Private', '2030-05-03 10:00', '2030-05-03 11:00', array( 'post_status' => 'private' ) );
$fut = $ev( 'future', 'EVFM Scheduled', '2031-05-04 10:00', '2031-05-04 11:00', array( 'post_status' => 'future', 'post_date' => '2030-12-31 09:00:00', 'post_date_gmt' => '2030-12-31 15:00:00' ) );
$trash = $ev( 'trash', 'EVFM Trashed', '2030-05-05 10:00', '2030-05-05 11:00' );
wp_trash_post( $trash );

$e8 = $ev( 'orphan', 'EVFM Orphan Link', '2030-06-01 10:00', '2030-06-01 11:00', array( 'Venue' => array( 'VenueID' => $fx['venues']['gone'] ) ) );
wp_trash_post( $fx['venues']['gone'] );

// A slug already used by one of Eventful's own events.
$own = wp_insert_post( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_title' => 'Own Conflict Event', 'post_name' => 'evfm-conflict', 'post_status' => 'publish' ) );
$fx['own_conflict'] = (int) $own;
$ev( 'conflict', 'EVFM Conflict', '2030-07-01 10:00', '2030-07-01 11:00', array( 'post_name' => 'evfm-conflict' ) );

$e10 = $ev( 'misc', 'EVFM Misc Fields', '2030-08-01 10:00', '2030-08-01 11:00' );
$wpdb->update( $wpdb->posts, array( 'menu_order' => 3, 'post_password' => 'secret', 'comment_status' => 'closed', 'ping_status' => 'closed' ), array( 'ID' => $e10 ) );
clean_post_cache( $e10 );

$e11 = $ev( 'money', 'EVFM Money', '2030-09-01 18:00', '2030-09-01 20:00', array( 'EventCost' => '10-20', 'EventCurrencySymbol' => '€', 'EventCurrencyPosition' => 'suffix', 'EventCurrencyCode' => 'EUR', 'EventTimezone' => 'America/New_York', 'EventURL' => 'https://example.com/money', 'EventHideFromUpcoming' => true ) );
update_post_meta( $e11, Ids::tec( 'META_STATUS' ), 'canceled' );
update_post_meta( $e11, Ids::tec( 'META_STATUS_REASON' ), 'Rain' );
update_post_meta( $e11, Ids::tec( 'META_IS_VIRTUAL' ), 'yes' );

// A taxonomy Eventful does not have.
register_taxonomy( 'evfm_extra', Ids::tec( 'EVENT' ) );
$extra = wp_insert_term( 'Extra', 'evfm_extra' );
wp_set_object_terms( $e11, array( (int) $extra['term_id'] ), 'evfm_extra' );

update_option( 'evfm_fixtures', $fx, false );
WP_CLI::success( sprintf( 'Migration fixtures (%s): %d events, %d venues, %d organizers, %d categories.', getenv( 'EVF_FIXTURE' ), count( $fx['events'] ), count( $fx['venues'] ), count( $fx['orgs'] ), count( $fx['cats'] ) ) );
