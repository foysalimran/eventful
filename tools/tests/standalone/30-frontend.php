<?php
/**
 * 5.6: Standalone front end — routes (same URLs as TEC), list / past /
 * month / day views, search, category, tag, featured, virtual page, single
 * event page, comments, JSON-LD, settings effects, Replace Layout hook.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Settings;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Router;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Single;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Schema;

$set = static function ( array $values ) {
	$opt = get_option( 'eventful_settings', array() );
	$opt = is_array( $opt ) ? $opt : array();
	foreach ( $values as $k => $v ) {
		$opt[ Settings::PREFIX . $k ] = $v;
	}
	update_option( 'eventful_settings', $opt );
};
$reset = static function () {
	$opt = get_option( 'eventful_settings', array() );
	foreach ( array_keys( (array) $opt ) as $k ) {
		if ( 0 === strpos( $k, Settings::PREFIX ) ) {
			unset( $opt[ $k ] );
		}
	}
	update_option( 'eventful_settings', $opt );
};

// Fixtures.
$music = term_exists( 'music', Ids::CATEGORY() );
$music = (int) ( $music ? $music['term_id'] : wp_insert_term( 'Music', Ids::CATEGORY(), array( 'slug' => 'music' ) )['term_id'] );
wp_update_term( $music, Ids::CATEGORY(), array( 'name' => 'Music' ) );
// Earlier test files leave events behind; start from a clean calendar.
foreach ( get_posts( array( 'post_type' => Ids::EVENT(), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $old ) {
	wp_delete_post( $old, true );
}
$venue = wp_insert_post( array( 'post_type' => Ids::VENUE(), 'post_title' => 'Town Hall', 'post_status' => 'publish' ) );
update_post_meta( $venue, Ids::VENUE_ADDRESS(), '1 Main St' );
update_post_meta( $venue, Ids::VENUE_CITY(), 'Boston' );
$org = wp_insert_post( array( 'post_type' => Ids::ORGANIZER(), 'post_title' => 'Org Co', 'post_status' => 'publish' ) );
update_post_meta( $org, Ids::ORGANIZER_EMAIL(), 'org@example.invalid' );
$mk = static function ( $title, $start, $end, array $extra = array(), $content = 'About it.' ) {
	$id = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => $title, 'post_status' => 'publish', 'post_content' => $content ) );
	Event_Writer::save( $id, array_merge( array( 'start' => $start, 'end' => $end, 'timezone' => 'UTC' ), $extra ) );
	return $id;
};
$jazz   = $mk( 'Jazz Night', '2030-05-01 19:00:00', '2030-05-01 22:00:00', array( 'venue_id' => $venue, 'organizer_ids' => array( $org ), 'cost' => '15', 'url' => 'https://jazz.example' ) );
$fest   = $mk( 'Spring Fest', '2030-05-02 10:00:00', '2030-05-04 18:00:00', array( 'featured' => true ) );
$allday = $mk( 'Clean-up Day', '2030-05-02 00:00:00', '2030-05-02 23:59:59', array( 'all_day' => true ) );
$talk   = $mk( 'Morning Talk', '2030-05-02 09:00:00', '2030-05-02 10:00:00' );
$late   = $mk( 'Later Gig', '2030-06-10 20:00:00', '2030-06-10 23:00:00' );
$hidden = $mk( 'Secret Show', '2030-05-01 12:00:00', '2030-05-01 13:00:00', array( 'hide_from_listings' => true ) );
$past   = $mk( 'Old Expo', '2020-03-03 10:00:00', '2020-03-03 12:00:00' );
wp_set_object_terms( $jazz, array( $music ), Ids::CATEGORY() );
wp_set_object_terms( $jazz, array( 'live' ), Ids::TAG() );

flush_rewrite_rules( false );

$public_vars = $GLOBALS['wp']->public_query_vars; // Post types/taxonomies add theirs to the global WP.
$get = static function ( $path ) use ( $public_vars ) {
	global $wp, $wp_query, $wp_the_query;
	Router::set_view( null );
	$parts                   = explode( '?', $path, 2 );
	$_SERVER['REQUEST_URI']  = $path;
	$_SERVER['QUERY_STRING'] = isset( $parts[1] ) ? $parts[1] : '';
	$_GET                    = array();
	if ( isset( $parts[1] ) ) {
		parse_str( $parts[1], $_GET );
	}
	$wp_query     = new WP_Query();
	$wp_the_query = $wp_query;
	$wp                    = new WP();
	$wp->public_query_vars = $public_vars;
	$wp->parse_request();
	$wp->query_posts();
	return array( 'vars' => $wp->query_vars, 'q' => $wp_query, 'html' => Router::view() ? Router::view_html() : '' );
};
$pos = static function ( $html, array $titles ) {
	$last = -1;
	foreach ( $titles as $t ) {
		$p = strpos( $html, $t );
		if ( false === $p || $p < $last ) {
			return false;
		}
		$last = $p;
	}
	return true;
};

// Routes: same URLs as The Events Calendar.
$routes = array(
	'/events/'                          => array( 'eventDisplay' => 'default' ),
	'/events/list/'                     => array( 'eventDisplay' => 'list' ),
	'/events/list/page/2/'              => array( 'eventDisplay' => 'list', 'paged' => '2' ),
	'/events/page/3/'                   => array( 'eventDisplay' => 'list', 'paged' => '3' ),
	'/events/month/'                    => array( 'eventDisplay' => 'month' ),
	'/events/month/2030-05/'            => array( 'eventDisplay' => 'month', 'eventDate' => '2030-05' ),
	'/events/2030-05/'                  => array( 'eventDisplay' => 'month', 'eventDate' => '2030-05' ),
	'/events/today/'                    => array( 'eventDisplay' => 'day' ),
	'/events/2030-05-02/'               => array( 'eventDisplay' => 'day', 'eventDate' => '2030-05-02' ),
	'/events/featured/'                 => array( 'eventDisplay' => 'default', 'featured' => '1' ),
	'/events/list/featured/'            => array( 'eventDisplay' => 'list', 'featured' => '1' ),
	'/events/ical/'                     => array( 'ical' => '1' ),
	'/events/category/music/'           => array( 'eventDisplay' => 'default', Ids::CATEGORY() => 'music' ),
	'/events/category/music/month/'     => array( 'eventDisplay' => 'month', Ids::CATEGORY() => 'music' ),
	'/events/category/music/list/page/2/' => array( 'eventDisplay' => 'list', 'paged' => '2', Ids::CATEGORY() => 'music' ),
	'/events/category/music/2030-05-01/' => array( 'eventDisplay' => 'day', 'eventDate' => '2030-05-01', Ids::CATEGORY() => 'music' ),
	'/events/tag/live/'                 => array( 'eventDisplay' => 'default', 'tag' => 'live' ),
	'/events/tag/live/list/'            => array( 'eventDisplay' => 'list', 'tag' => 'live' ),
	'/event/jazz-night/ical/'           => array( 'ical' => '1', 'name' => 'jazz-night' ),
);
foreach ( $routes as $path => $want ) {
	$r   = $get( $path );
	$got = array_intersect_key( $r['vars'], $want );
	ksort( $got );
	ksort( $want );
	evft_ok( "route {$path}", $got == $want, wp_json_encode( $r['vars'] ) ); // phpcs:ignore Universal.Operators.StrictComparisons
}

// List view.
$r = $get( '/events/' );
evft_ok( 'archive is a virtual page (theme page template)', $r['q']->is_page && Router::VIRTUAL_ID === get_queried_object_id() && 'Events' === get_queried_object()->post_title );
evft_ok( 'list: upcoming in date order', $pos( $r['html'], array( 'Jazz Night', 'Morning Talk', 'Spring Fest', 'Later Gig' ) ), substr( wp_strip_all_tags( $r['html'] ), 0, 300 ) );
evft_ok( 'list: no past, no hidden', false === strpos( $r['html'], 'Old Expo' ) && false === strpos( $r['html'], 'Secret Show' ) );
evft_ok( 'list: month separator + heading', false !== strpos( $r['html'], 'May 2030' ) && false !== strpos( $r['html'], 'Upcoming Events' ) );
evft_ok( 'list: "Previous Events" goes to past', false !== strpos( $r['html'], 'eventDisplay=past' ) );
evft_ok( 'events bar + view switcher', false !== strpos( $r['html'], 'name="tribe-bar-search"' ) && false !== strpos( $r['html'], '/events/month/' ) );
evft_ok( 'subscribe links', false !== strpos( $r['html'], 'webcal://' ) && false !== strpos( $r['html'], 'google.com/calendar/render?cid=' ) );
evft_ok( 'virtual page content filter inserts view', false !== strpos( apply_filters( 'the_content', Router::PLACEHOLDER ), 'eventful-events--list' ) );

$set( array( 'events_per_page' => 2 ) );
$r = $get( '/events/list/page/2/' );
evft_ok( 'pagination: page 2', false !== strpos( $r['html'], 'Spring Fest' ) && false === strpos( $r['html'], 'Jazz Night' ) && false !== strpos( $r['html'], '/events/list/' ), wp_strip_all_tags( $r['html'] ) );
$r = $get( '/events/list/' );
evft_ok( 'pagination: next link', false !== strpos( $r['html'], '/events/list/page/2/' ) );
$reset();

$r = $get( '/events/list/?eventDisplay=past' );
evft_ok( 'past list', false !== strpos( $r['html'], 'Old Expo' ) && false === strpos( $r['html'], 'Jazz Night' ) && false !== strpos( $r['html'], 'Past Events' ) );

// Month.
$r = $get( '/events/2030-05/' );
evft_ok( 'month: heading + grid', false !== strpos( $r['html'], 'May 2030' ) && false !== strpos( $r['html'], 'eventful-month' ) );
$cell = static function ( $html, $day ) {
	$p = strpos( $html, 'datetime="' . $day . '"' );
	if ( false === $p ) {
		return '';
	}
	$end = strpos( $html, '</td>', $p );
	return substr( $html, $p, $end - $p );
};
evft_ok( 'month: multi-day spans its days', false !== strpos( $cell( $r['html'], '2030-05-03' ), 'Spring Fest' ) && false !== strpos( $cell( $r['html'], '2030-05-04' ), 'Spring Fest' ) && false === strpos( $cell( $r['html'], '2030-05-05' ), 'Spring Fest' ) );
evft_ok( 'month: all-day/multi-day first, then by time', $pos( $cell( $r['html'], '2030-05-02' ), array( 'Spring Fest', 'Clean-up Day', 'Morning Talk' ) ), wp_strip_all_tags( $cell( $r['html'], '2030-05-02' ) ) );
evft_ok( 'month: prev/next month links', false !== strpos( $r['html'], '/events/month/2030-04/' ) && false !== strpos( $r['html'], '/events/month/2030-06/' ) );
$set( array( 'month_events_per_day' => 1 ) );
$r = $get( '/events/2030-05/' );
evft_ok( 'month: "+ more" link to the day', false !== strpos( $cell( $r['html'], '2030-05-02' ), '+ 2 More' ) && false !== strpos( $cell( $r['html'], '2030-05-02' ), '/events/2030-05-02/' ) );
$reset();

// Day.
$r = $get( '/events/2030-05-02/' );
evft_ok( 'day: all-day group then times', $pos( $r['html'], array( 'All Day', 'Clean-up Day', '9:00 am', 'Morning Talk', 'Spring Fest' ) ) && false === strpos( $r['html'], 'Jazz Night' ), wp_strip_all_tags( $r['html'] ) );
evft_ok( 'day: prev/next day', false !== strpos( $r['html'], '/events/2030-05-01/' ) && false !== strpos( $r['html'], '/events/2030-05-03/' ) );

// Search, date, category, tag, featured.
$r = $get( '/events/?tribe-bar-search=Jazz' );
evft_ok( 'search (tribe-bar-search)', false !== strpos( $r['html'], 'Jazz Night' ) && false === strpos( $r['html'], 'Spring Fest' ) && false !== strpos( $r['html'], 'Search results' ) );
$r = $get( '/events/list/?tribe-bar-date=2030-06-01' );
evft_ok( 'list from date (tribe-bar-date)', false !== strpos( $r['html'], 'Later Gig' ) && false === strpos( $r['html'], 'Jazz Night' ) );
$r = $get( '/events/category/music/' );
evft_ok( 'category view', false !== strpos( $r['html'], 'Jazz Night' ) && false === strpos( $r['html'], 'Spring Fest' ) && 'Music' === get_queried_object()->post_title );
$r = $get( '/events/tag/live/' );
evft_ok( 'tag view', false !== strpos( $r['html'], 'Jazz Night' ) && false === strpos( $r['html'], 'Later Gig' ) );
$r = $get( '/events/featured/' );
evft_ok( 'featured view', false !== strpos( $r['html'], 'Spring Fest' ) && false === strpos( $r['html'], 'Jazz Night' ) );

// Settings effects.
$set( array( 'enabled_views' => array( 'month', 'list' ), 'default_view' => 'month', 'disable_events_bar' => true, 'before_html' => '<p class="evft-before">Before</p>' ) );
$r = $get( '/events/' );
evft_ok( 'default view setting → month', false !== strpos( $r['html'], 'eventful-events--month' ) );
evft_ok( 'events bar can be disabled', false === strpos( $r['html'], 'tribe-bar-search' ) );
evft_ok( 'HTML before content', false !== strpos( $r['html'], 'evft-before' ) );
$r = $get( '/events/today/' );
evft_ok( 'disabled view falls back to default', false !== strpos( $r['html'], 'eventful-events--month' ) );
$reset();

// Replace Layout hook.
add_filter( 'eventful_standalone_pre_view_html', $rl = static function ( $html, $slug, $ctx ) {
	return 'tax-' . Ids::tec( 'CATEGORY' ) === $ctx->get( 'page_key' ) ? 'REPLACED:' . $ctx->get( 'term_id' ) : $html;
}, 10, 3 );
$r = $get( '/events/category/music/' );
evft_ok( 'Replace Layout hook (pre_view_html + context)', 'REPLACED:' . $music === $r['html'] );
remove_filter( 'eventful_standalone_pre_view_html', $rl, 10 );

// Single event.
$r = $get( '/event/jazz-night/' );
evft_ok( 'single resolves', $r['q']->is_singular( Ids::EVENT() ) && $jazz === get_queried_object_id() );
$html = Single::render( get_post( $jazz ), '<p>About it.</p>' );
evft_ok( 'single: schedule', false !== strpos( $html, 'May 1, 2030 @ 7:00 pm - 10:00 pm' ), wp_strip_all_tags( $html ) );
evft_ok( 'single: cost, website, category, tag', false !== strpos( $html, '$15' ) && false !== strpos( $html, 'https://jazz.example' ) && false !== strpos( $html, '/events/category/music/' ) && false !== strpos( $html, 'live' ) );
evft_ok( 'single: venue + map', false !== strpos( $html, 'Town Hall' ) && false !== strpos( $html, '1 Main St' ) && false !== strpos( $html, 'output=embed' ) );
evft_ok( 'single: organizer (email obfuscated)', false !== strpos( $html, 'Org Co' ) && false !== strpos( $html, 'mailto:' ) );
evft_ok( 'single: add-to-calendar links', false !== strpos( $html, 'google.com/calendar' ) && false !== strpos( $html, 'ical=1' ) && false !== strpos( $html, 'outlook.office.com' ) && false !== strpos( $html, 'outlook.live.com' ) );
evft_ok( 'single: prev/next events', false === strpos( $html, 'Secret Show' ) && false !== strpos( $html, 'Clean-up Day' ) && false !== strpos( $html, 'Old Expo' ) );
evft_ok( 'comments closed by default', ! comments_open( $jazz ) );
$set( array( 'show_comments' => true ) );
wp_update_post( array( 'ID' => $jazz, 'comment_status' => 'open' ) );
evft_ok( 'comments follow the setting', comments_open( $jazz ) );
$reset();
ob_start();
Schema::print_head();
$ld = ob_get_clean();
$json = json_decode( (string) preg_replace( '#^.*?>|</script>\s*$#s', '', $ld ), true );
evft_ok( 'JSON-LD Event on single', is_array( $json ) && 'Event' === $json['@type'] && '2030-05-01T19:00:00+00:00' === $json['startDate'] && 'Town Hall' === $json['location']['name'] && '15' === $json['offers']['price'], $ld );
$r = $get( '/events/' );
ob_start();
Schema::print_head();
$ld = json_decode( (string) preg_replace( '#^.*?>|</script>\s*$#s', '', ob_get_clean() ), true );
evft_ok( 'JSON-LD list on archive', is_array( $ld ) && 5 === count( $ld ) );

// BUG-012: the virtual calendar page has no post row; WordPress's shortlink
// (wp_head and the Link header) read ->post_type of null on it.
$r     = $get( '/events/' );
$warns = array();
set_error_handler( static function ( $no, $str, $file, $line ) use ( &$warns ) {
	$warns[] = $str . ' @ ' . basename( $file ) . ':' . $line;
	return true;
}, E_WARNING );
$short = wp_get_shortlink( 0, 'query' );
ob_start();
wp_shortlink_wp_head();
$head = ob_get_clean();
restore_error_handler();
evft_ok( 'calendar page: no shortlink and no PHP warning (BUG-012)', '' === $short && '' === $head && ! $warns, wp_json_encode( array( $short, $head, $warns ) ) );

// Plain front-end event queries behave as with The Events Calendar.
// BUG-015: get_posts() always asks for orderby=date DESC, which (as in The
// Events Calendar) comes before the start date; the start-date order is
// checked with a query that asks for no order. The post dates of the
// fixtures are only equal when they were created within the same second.
$plain = get_posts( array( 'post_type' => Ids::EVENT(), 'posts_per_page' => -1, 'suppress_filters' => false, 'fields' => 'ids' ) );
evft_ok( 'plain get_posts: upcoming only', ! in_array( $past, $plain, true ) && in_array( $jazz, $plain, true ) && in_array( $late, $plain, true ), wp_json_encode( array( 'got' => $plain, 'past' => $past ) ) );
$q     = new WP_Query( array( 'post_type' => Ids::EVENT(), 'posts_per_page' => -1, 'fields' => 'ids' ) );
$plain = array_map( 'intval', $q->posts );
evft_ok( 'plain WP_Query without an order: upcoming only, start-date order', ! in_array( $past, $plain, true ) && array_search( $jazz, $plain, true ) < array_search( $late, $plain, true ), wp_json_encode( array( 'got' => $plain, 'past' => $past, 'jazz' => $jazz, 'late' => $late ) ) );
$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_date' => '2099-01-02 00:00:00', 'post_date_gmt' => '2099-01-02 00:00:00' ), array( 'ID' => $jazz ) );
clean_post_cache( $jazz );
$plain = get_posts( array( 'post_type' => Ids::EVENT(), 'posts_per_page' => -1, 'suppress_filters' => false, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC' ) );
evft_ok( 'an order the query asks for comes first (as in The Events Calendar)', $jazz === $plain[0], wp_json_encode( $plain ) );
$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_date' => get_post_field( 'post_date', $late ), 'post_date_gmt' => get_post_field( 'post_date_gmt', $late ) ), array( 'ID' => $jazz ) );
clean_post_cache( $jazz );
$own = get_posts( array( 'post_type' => Ids::EVENT(), 'posts_per_page' => -1, 'suppress_filters' => false, 'fields' => 'ids', 'eventful_suppress_query_filters' => true ) );
evft_ok( 'opt-out keeps all events', in_array( $past, $own, true ) );
$dated = get_posts( array( 'post_type' => Ids::EVENT(), 'posts_per_page' => -1, 'suppress_filters' => false, 'fields' => 'ids', 'meta_key' => Ids::META_START(), 'orderby' => 'meta_value' ) );
evft_ok( 'queries with their own date clauses are left alone', in_array( $past, $dated, true ) );
$r = $get( '/tag/live/' );
evft_ok( 'tag archive includes events', in_array( Ids::EVENT(), (array) $r['q']->get( 'post_type' ), true ) && in_array( $jazz, wp_list_pluck( $r['q']->posts, 'ID' ), true ) );

// Blog loop setting.
$set( array( 'show_in_main_loop' => true ) );
$q = new WP_Query();
add_action( 'pre_get_posts', $mq = static function ( $query ) use ( &$q ) {}, 1 );
$GLOBALS['wp_the_query'] = $q;
$q->query( array() );
evft_ok( 'include events in the blog loop', in_array( Ids::EVENT(), (array) $q->get( 'post_type' ), true ) );
$reset();

// Hidden events keep their single page.
$r = $get( '/event/secret-show/' );
evft_ok( 'hidden event still has a single page', $hidden === get_queried_object_id() );
evft_done( 'frontend' );
