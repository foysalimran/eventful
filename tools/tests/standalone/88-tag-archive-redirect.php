<?php
/**
 * BUG-027 (2026-12-15 audit), Pro only: with Replace Layout → Event Tag Page
 * on, `/tag/{slug}/` is sent to the events tag view. A tag no published event
 * uses (a blog-only tag) was sent there too and showed "No events found",
 * hiding the posts. It now stays on its own archive.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;

if ( ! class_exists( '\ThemeAtelier\EventfulPro\Includes\Eventful_Replace_Layout' ) ) {
	echo "-- tag archive redirect: skipped (Free edition)\n";
	exit( 0 );
}

$layout = wp_insert_post( array( 'post_type' => 'eventful', 'post_title' => 'Tag layout', 'post_status' => 'publish' ) );
$orig   = get_option( 'eventful_replace_layout' );
update_option(
	'eventful_replace_layout',
	array(
		Ids::TAG()             => '1',
		'efp_' . Ids::TAG()    => array( 'which_shortcode' => $layout, 'replace_way' => 'replace' ),
	)
);

$blog_tag  = wp_insert_term( 'Blog only tag', 'post_tag' );
$event_tag = wp_insert_term( 'Event tag', 'post_tag' );
$draft_tag = wp_insert_term( 'Draft event tag', 'post_tag' );
$post      = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'A blog post', 'post_status' => 'publish', 'tags_input' => array( 'blog-only-tag' ) ) );
$event     = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => 'Tagged event', 'post_status' => 'publish' ) );
$draft     = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => 'Draft tagged event', 'post_status' => 'draft' ) );
wp_set_post_terms( $event, array( 'event-tag' ), 'post_tag' );
wp_set_post_terms( $draft, array( 'draft-event-tag' ), 'post_tag' );

// WP-CLI warns on every redirect, and from 3.0 also cancels it (in a closure, so it can't be removed by name).
// The test catches the redirects itself.
remove_all_filters( 'wp_redirect' );

$redirect_for = static function ( $slug ) {
	$to = null;
	$f  = static function ( $location ) use ( &$to ) {
		$to = $location;
		return false; // wp_safe_redirect() returns false: no exit.
	};
	add_filter( 'wp_redirect', $f, 999 );
	$GLOBALS['wp_the_query'] = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test.
	$GLOBALS['wp_query']     = $GLOBALS['wp_the_query']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test.
	$GLOBALS['wp_query']->query( array( 'tag' => $slug ) );
	( new \ThemeAtelier\EventfulPro\Includes\Eventful_Replace_Layout() )->maybe_redirect_tag_archive();
	remove_filter( 'wp_redirect', $f, 999 );
	return $to;
};

$to = $redirect_for( 'event-tag' );
evft_ok( 'a tag events use: sent to the events tag view', is_string( $to ) && false !== strpos( $to, '/tag/event-tag/' ) && $to !== get_term_link( 'event-tag', 'post_tag' ), (string) $to );
evft_ok( 'a blog-only tag: stays on its own archive (its posts are shown)', null === $redirect_for( 'blog-only-tag' ) );
evft_ok( 'a tag only a draft event uses: stays', null === $redirect_for( 'draft-event-tag' ) );

wp_delete_post( $post, true );
wp_delete_post( $event, true );
wp_delete_post( $draft, true );
wp_delete_post( $layout, true );
foreach ( array( $blog_tag, $event_tag, $draft_tag ) as $t ) {
	wp_delete_term( $t['term_id'], 'post_tag' );
}
false === $orig ? delete_option( 'eventful_replace_layout' ) : update_option( 'eventful_replace_layout', $orig );
evft_done( 'tag archive redirect' );
