<?php
/**
 * Pro filters on any taxonomy registered on events, in Standalone (merged
 * from the 2.5.5 work on branch shakib): "Match Current Page's Terms" and
 * "Filter by URL Parameter" with a custom taxonomy. Pro edition only.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;

if ( ! class_exists( '\ThemeAtelier\EventfulPro\Frontend\Helpers\EventfulQueryInside' ) ) {
	echo "-- pro term filters: skipped (Free edition)\n";
	exit( 0 );
}
use ThemeAtelier\EventfulPro\Frontend\Helpers\EventfulQueryInside as Q;

evft_ok( 'Standalone ids in use', 'eventful_events' === Ids::EVENT() );

// A custom taxonomy on events and on posts (like resource_state).
register_taxonomy( 'evft_state', array( Ids::EVENT(), 'post' ), array( 'public' => true, 'show_ui' => true, 'label' => 'State' ) );
$hi  = wp_insert_term( 'Hawaii', 'evft_state' )['term_id'];
$tx  = wp_insert_term( 'Texas', 'evft_state' )['term_id'];
$cat = wp_insert_term( 'Workshops ' . wp_rand(), Ids::CATEGORY() )['term_id'];

$ev = static function ( $title, $states, $cats = array() ) {
	$id = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => $title, 'post_status' => 'publish' ) );
	wp_set_object_terms( $id, $states, 'evft_state' );
	wp_set_object_terms( $id, $cats, Ids::CATEGORY() );
	return $id;
};
$e_hi     = $ev( 'Hawaii event', array( $hi ), array( $cat ) );
$e_tx     = $ev( 'Texas event', array( $tx ) );
$e_hi_nc  = $ev( 'Hawaii, no category', array( $hi ) );
$page     = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'Hawaii page', 'post_status' => 'publish' ) );
wp_set_object_terms( $page, array( $hi ), 'evft_state' );

// Match Current Page's Terms.
$GLOBALS['post'] = get_post( $page ); // The shortcode sits on this post.
setup_postdata( $GLOBALS['post'] );
$opts = static function ( $taxes, $relation = 'AND', $fallback = 'ignore' ) {
	return array( 'eventful_filter_by_current_terms' => array( 'current_terms_taxonomies' => $taxes, 'current_terms_relation' => $relation, 'current_terms_fallback' => $fallback ) );
};
$r = Q::apply_current_terms_filter( array(), $opts( array( 'evft_state' ) ) );
// post__in may also hold other post types with the term; the layout query is limited to events.
$events = array_values( array_filter( $r['post__in'], static function ( $id ) {
	return Ids::EVENT() === get_post_type( $id );
} ) );
sort( $events );
$want = array( $e_hi, $e_hi_nc );
sort( $want );
evft_ok( 'current terms: the page\'s state only', $want === $events, wp_json_encode( $r ) );

$r = Q::apply_current_terms_filter( array(), $opts( array( 'evft_state', Ids::CATEGORY() ) ) );
evft_ok( 'current terms: page without a category → that taxonomy skipped', isset( $r['post__in'] ) && in_array( $e_hi, $r['post__in'], true ) && ! in_array( $e_tx, $r['post__in'], true ) );

$r = Q::apply_current_terms_filter( array(), $opts( array( 'evft_state', Ids::CATEGORY() ), 'AND', 'none' ) );
evft_ok( 'current terms: fallback "none" → no events', array( 0 ) === $r['post__in'] );

$r = Q::apply_current_terms_filter( array(), $opts( array( 'tribe_events_cat_not_registered' ) ) );
evft_ok( 'current terms: a taxonomy not on events is ignored', ! isset( $r['post__in'] ) );

$r = Q::apply_current_terms_filter( array( 'post__in' => array( $e_hi_nc ) ), $opts( array( 'evft_state' ) ) );
evft_ok( 'current terms: combined (AND) with an existing include list', array( $e_hi_nc ) === $r['post__in'] );
wp_reset_postdata();

// Filter by URL Parameter with the custom taxonomy.
$_GET['state'] = 'hawaii';
$url = array( 'eventful_filter_by_url_parameter' => array( 'url_param_name' => 'state', 'url_param_taxonomy' => 'evft_state', 'url_param_match' => 'slug', 'url_param_fallback' => 'all' ) );
$r = Q::apply_url_parameter_filter( array(), $url );
$hit = wp_json_encode( $r );
evft_ok( 'URL parameter: custom taxonomy accepted (not reset to tags)', false !== strpos( $hit, (string) $hi ) || ( isset( $r['post__in'] ) && in_array( $e_hi, $r['post__in'], true ) ), $hit );
$url['eventful_filter_by_url_parameter']['url_param_taxonomy'] = 'not_a_taxonomy';
$r = Q::apply_url_parameter_filter( array(), $url );
evft_ok( 'URL parameter: unknown taxonomy falls back to event tags', false === strpos( wp_json_encode( $r ), 'not_a_taxonomy' ) );
unset( $_GET['state'] );

// Settings screen: the taxonomy list comes from the events post type in use.
$ctl = new ReflectionClass( '\ThemeAtelier\EventfulPro\Admin\Rest\AbstractRestController' );
$src = file_get_contents( $ctl->getFileName() );
evft_ok( 'settings list built from Ids::EVENT()', false !== strpos( $src, "get_object_taxonomies(Ids::EVENT(), 'objects')" ) && false === strpos( $src, "get_object_taxonomies('tribe_events'" ) );

foreach ( array( $e_hi, $e_tx, $e_hi_nc, $page ) as $id ) {
	wp_delete_post( $id, true );
}
foreach ( array( $hi, $tx ) as $t ) {
	wp_delete_term( $t, 'evft_state' );
}
wp_delete_term( $cat, Ids::CATEGORY() );
evft_done( 'pro term filters' );
