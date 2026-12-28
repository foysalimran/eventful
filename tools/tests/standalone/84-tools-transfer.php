<?php
/**
 * Tools → Export / Import of everything (D-62), end to end: build a site's
 * worth of data, export it, delete it, import the file, and compare.
 *
 * - Settings: every value back as it was (Custom CSS/JS, HTML, multi-line,
 *   arrays), Replace Layout included; this site's licence key kept.
 * - Events with their venue, organizers, categories (and parent), tags,
 *   meta, featured image, comments (and replies), status, author, dates,
 *   sticky order.
 * - Layouts: ids inside their settings (included/excluded events, category,
 *   tag, venue and organizer filters) point to the imported items; Replace
 *   Layout points to the imported layout.
 * - Re-import: skip creates nothing; update restores changed items.
 * - Events only: what they use comes along.
 * - Older layouts and settings files still import; featured image download.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Transfer;

$pro   = 'pro' === getenv( 'EVF_EDITION' );
$ns    = $pro ? 'eventful-pro/v1' : 'eventful/v1';
$tools = $pro ? '\\ThemeAtelier\\EventfulPro\\Admin\\Rest\\ToolsRest' : '\\ThemeAtelier\\Eventful\\Admin\\Rest\\ToolsRest';
$admin = get_user_by( 'login', 'evfsnap' )->ID;
wp_set_current_user( $admin );

$EV  = Ids::eventful( 'EVENT' );
$VEN = Ids::eventful( 'VENUE' );
$ORG = Ids::eventful( 'ORGANIZER' );
$CAT = Ids::eventful( 'CATEGORY' );
$TAG = Ids::eventful( 'TAG' );

evft_ok( 'records can be exported here (Standalone)', Transfer::available() );

$import = static function ( array $payload, array $params = array() ) use ( $ns, $admin ) {
	wp_set_current_user( $admin );
	$req = new WP_REST_Request( 'POST', '/' . $ns . '/tools/import' );
	$req->set_param( 'payload', wp_json_encode( $payload ) );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
};
$export = static function ( array $parts ) use ( $tools ) {
	wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
	// Through JSON, as the file is.
	return json_decode( wp_json_encode( ( new $tools() )->export_everything( $parts ) ), true );
};
$by_slug = static function ( $type, $slug ) {
	global $wpdb;
	$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s AND post_status <> 'trash' LIMIT 1", $type, $slug ) );
	return $id ? get_post( $id ) : null;
};

/* ── A site's worth of data ─────────────────────────────────────────── */

// Ids straight from the table: the calendar's query filters hide drafts
// without dates from get_posts().
$ids_of = static function ( $type, $statuses = null ) {
	global $wpdb;
	$sql = $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", $type );
	if ( $statuses ) {
		$sql .= " AND post_status IN ('" . implode( "','", array_map( 'esc_sql', $statuses ) ) . "')";
	}
	return array_map( 'intval', $wpdb->get_col( $sql . ' ORDER BY ID' ) );
};

$clean = static function () use ( $EV, $VEN, $ORG, $CAT, $TAG, $ids_of ) {
	foreach ( array( $EV, $VEN, $ORG, 'eventful', 'attachment' ) as $t ) {
		foreach ( $ids_of( $t ) as $id ) {
			wp_delete_post( $id, true );
		}
	}
	foreach ( array( $CAT, $TAG ) as $tax ) {
		foreach ( get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'ids' ) ) as $id ) {
			wp_delete_term( $id, $tax );
		}
	}
};
$clean();

$parent = wp_insert_term( 'Xfer Parent', $CAT, array( 'slug' => 'xfer-parent', 'description' => 'Top level' ) );
$child  = wp_insert_term( 'Xfer Child', $CAT, array( 'slug' => 'xfer-child', 'parent' => $parent['term_id'] ) );
add_term_meta( $child['term_id'], 'xfer_color', 'teal' );
$tag    = wp_insert_term( 'Xfer Tag', $TAG, array( 'slug' => 'xfer-tag' ) );
$tag2   = wp_insert_term( 'Lonely Tag', $TAG, array( 'slug' => 'lonely-tag' ) );

$att = wp_insert_attachment( array( 'post_title' => 'Xfer image', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), '2031/05/xfer.png' );
update_post_meta( $att, '_wp_attached_file', '2031/05/xfer.png' );

$venue = wp_insert_post( array( 'post_type' => $VEN, 'post_title' => 'Xfer Hall', 'post_name' => 'xfer-hall', 'post_status' => 'publish', 'post_content' => 'Hall <strong>text</strong>' ) );
update_post_meta( $venue, Ids::eventful( 'VENUE_CITY' ), 'Dhaka' );
update_post_meta( $venue, Ids::eventful( 'VENUE_COUNTRY' ), 'Bangladesh' );
set_post_thumbnail( $venue, $att );
$org1 = wp_insert_post( array( 'post_type' => $ORG, 'post_title' => 'Xfer Org One', 'post_name' => 'xfer-org-one', 'post_status' => 'publish' ) );
update_post_meta( $org1, Ids::eventful( 'ORGANIZER_EMAIL' ), 'one@example.invalid' );
$org2 = wp_insert_post( array( 'post_type' => $ORG, 'post_title' => 'Xfer Org Two', 'post_name' => 'xfer-org-two', 'post_status' => 'draft' ) );
$spare = wp_insert_post( array( 'post_type' => $VEN, 'post_title' => 'Unused Venue', 'post_name' => 'unused-venue', 'post_status' => 'publish' ) );

$ev1 = wp_insert_post( array( 'post_type' => $EV, 'post_title' => 'Xfer Gala & "Quotes"', 'post_name' => 'xfer-gala', 'post_status' => 'publish', 'post_content' => "<!-- wp:paragraph -->\n<p>Line one \\ backslash</p>\n<!-- /wp:paragraph -->", 'post_excerpt' => 'Short', 'menu_order' => -1, 'comment_status' => 'open', 'post_date' => '2030-01-02 03:04:05' ) );
foreach ( array( 'META_START' => '2031-05-01 09:00:00', 'META_END' => '2031-05-01 17:00:00', 'META_START_UTC' => '2031-05-01 03:00:00', 'META_END_UTC' => '2031-05-01 11:00:00', 'META_TIMEZONE' => 'Asia/Dhaka', 'META_COST' => '10', 'META_FEATURED' => '1', 'META_STATUS' => 'postponed', 'META_STATUS_REASON' => 'Rain' ) as $k => $v ) {
	update_post_meta( $ev1, Ids::eventful( $k ), $v );
}
update_post_meta( $ev1, Ids::eventful( 'META_VENUE_ID' ), $venue );
add_post_meta( $ev1, Ids::eventful( 'META_ORGANIZER_ID' ), $org1 );
add_post_meta( $ev1, Ids::eventful( 'META_ORGANIZER_ID' ), $org2 );
update_post_meta( $ev1, 'xfer_custom', array( 'a' => 1, 'b' => array( 'x', 'y' ) ) );
update_post_meta( $ev1, '_edit_lock', '123:1' );
wp_set_object_terms( $ev1, array( $child['term_id'] ), $CAT );
wp_set_object_terms( $ev1, array( $tag['term_id'] ), $TAG );
set_post_thumbnail( $ev1, $att );
$c1 = wp_insert_comment( array( 'comment_post_ID' => $ev1, 'comment_content' => 'First!', 'comment_author' => 'Ann', 'comment_approved' => 1 ) );
wp_insert_comment( array( 'comment_post_ID' => $ev1, 'comment_content' => 'Reply', 'comment_author' => 'Bob', 'comment_parent' => $c1, 'comment_approved' => 0 ) );
$ev2 = wp_insert_post( array( 'post_type' => $EV, 'post_title' => 'Xfer Draft', 'post_name' => 'xfer-draft', 'post_status' => 'draft' ) );
update_post_meta( $ev2, Ids::eventful( 'META_START' ), '2031-06-01 10:00:00' );
update_post_meta( $ev2, Ids::eventful( 'META_ALL_DAY' ), 'yes' );

$layout = wp_insert_post( array( 'post_type' => 'eventful', 'post_title' => 'Xfer Layout', 'post_status' => 'publish' ) );
update_post_meta( $layout, 'eventful_layouts', array( 'eventful_layout_preset' => 'grid_layout' ) );
update_post_meta(
	$layout,
	'eventful_view_options',
	array(
		'eventful_include_only_posts' => array( (string) $ev1 ),
		'eventful_exclude_post_set'   => array( 'eventful_exclude_posts' => (string) $ev2 . ',' . $ev1 ),
		'eventful_filter_options'     => array( 'filter_options_group' => array( array( 'eventful_select_categories' => array( (string) $child['term_id'] ), 'eventful_select_tags' => array( (string) $tag['term_id'] ), 'eventful_select_venue' => array( (string) $venue ), 'eventful_select_organizer' => array( (string) $org1 ) ) ) ),
		'title_text'                  => 'Say "hi" <b>bold</b>',
	)
);

$original = get_option( 'eventful_settings', array() );
$settings = is_array( $original ) ? $original : array();
$settings['eventful_custom_css'] = "a > b { color: red; }\n.x::before { content: \"<\"; }";
$settings['eventful_custom_js']  = "if (a < b && c > d) { console.log('<tag>'); }";
$settings['ev_before_html']      = '<div class="before"><a href="https://example.invalid">Link</a></div>';
$settings['ev_enabled_views']    = array( 'list', 'month' );
$settings['ev_events_per_page']  = '7';
$settings['event_meta_separator'] = ' ';
$settings['license_key']         = 'SOURCE-KEY';
update_option( 'eventful_settings', $settings );
update_option( 'eventful_replace_layout', array( 'efp_post_type-x' => array( 'which_shortcode' => (string) $layout, 'replace_way' => 'change_full' ), 'post_type-x' => '1' ) );

/** Everything that must survive, without this site's ids. */
$fingerprint = static function () use ( $EV, $VEN, $ORG, $CAT, $TAG, $ids_of ) {
	$out  = array();
	$post = static function ( $p ) {
		$meta = array();
		foreach ( get_post_meta( $p->ID ) as $k => $v ) {
			if ( in_array( $k, array( '_edit_lock', '_edit_last', '_thumbnail_id', Ids::eventful( 'META_VENUE_ID' ), Ids::eventful( 'META_ORGANIZER_ID' ) ), true ) ) {
				continue;
			}
			$meta[ $k ] = array_map( 'maybe_unserialize', $v );
		}
		ksort( $meta );
		$thumb = get_post_thumbnail_id( $p->ID );
		return array( $p->post_title, $p->post_status, $p->post_content, $p->post_excerpt, $p->menu_order, $p->comment_status, $p->post_date, get_userdata( $p->post_author )->user_login, $meta, $thumb ? get_post_meta( $thumb, '_wp_attached_file', true ) : '' );
	};
	foreach ( array( $VEN, $ORG ) as $t ) {
		foreach ( array_map( 'get_post', $ids_of( $t, array( 'publish', 'draft' ) ) ) as $p ) {
			$out[ $t ][ $p->post_name ] = $post( $p );
		}
	}
	foreach ( array_map( 'get_post', $ids_of( $EV, array( 'publish', 'draft' ) ) ) as $p ) {
		$row   = $post( $p );
		$venue = get_post( (int) get_post_meta( $p->ID, Ids::eventful( 'META_VENUE_ID' ), true ) );
		$row[] = $venue ? $venue->post_name : '';
		$orgs  = array_map(
			static function ( $id ) {
				return get_post_field( 'post_name', (int) $id );
			},
			get_post_meta( $p->ID, Ids::eventful( 'META_ORGANIZER_ID' ) )
		);
		sort( $orgs );
		$row[] = $orgs;
		$row[] = wp_get_object_terms( $p->ID, $CAT, array( 'fields' => 'slugs' ) );
		$row[] = wp_get_object_terms( $p->ID, $TAG, array( 'fields' => 'slugs' ) );
		$row[] = array_map(
			static function ( $c ) {
				$parent = $c->comment_parent ? get_comment( $c->comment_parent )->comment_content : '';
				return array( $c->comment_content, $c->comment_author, $c->comment_approved, $parent );
			},
			get_comments( array( 'post_id' => $p->ID, 'status' => 'all', 'orderby' => 'comment_ID', 'order' => 'ASC' ) )
		);
		$out[ $EV ][ $p->post_name ] = $row;
	}
	foreach ( array( $CAT, $TAG ) as $tax ) {
		foreach ( get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false ) ) as $t ) {
			$parent                  = $t->parent ? get_term( $t->parent )->slug : '';
			$out[ $tax ][ $t->slug ] = array( $t->name, $t->description, $parent, get_term_meta( $t->term_id ) );
		}
	}
	ksort( $out );
	return $out;
};
$before          = $fingerprint();
$settings_before = get_option( 'eventful_settings' );
$replace_before  = get_option( 'eventful_replace_layout' );

/* ── Export ─────────────────────────────────────────────────────────── */

$file = $export( array( 'layouts', 'settings', 'events', 'venues', 'organizers', 'categories', 'tags' ) );
evft_ok( 'export: says what it holds', array( 'layouts', 'settings', 'categories', 'tags', 'venues', 'organizers', 'events' ) === $file['metadata']['contains'], wp_json_encode( $file['metadata']['contains'] ) );
evft_ok( 'export: layouts under "shortcode" (older releases read it)', 1 === count( $file['shortcode'] ) && 'Xfer Layout' === $file['shortcode'][0]['title'] );
evft_ok( 'export: counts', 2 === count( $file['records']['events'] ) && 2 === count( $file['records']['venues'] ) && 2 === count( $file['records']['organizers'] ) && 2 === count( $file['records']['categories'] ) && 2 === count( $file['records']['tags'] ), wp_json_encode( Transfer::contents( $file['records'] ) ) );
evft_ok( 'export: no licence key in the file', ! isset( $file['options']['eventful_settings']['license_key'] ) );
evft_ok( 'export: Replace Layout is in the settings', isset( $file['options']['eventful_replace_layout'] ) );
$ev_row = current( wp_list_filter( $file['records']['events'], array( 'slug' => 'xfer-gala' ) ) );
evft_ok( 'export: editing bookkeeping left out, custom meta kept as data', ! isset( $ev_row['meta']['_edit_lock'] ) && array( 'a' => 1, 'b' => array( 'x', 'y' ) ) === $ev_row['meta']['xfer_custom'][0] );
evft_ok( 'export: featured image by its file', '2031/05/xfer.png' === $ev_row['thumbnail']['file'] );
evft_ok( 'export: comments with the reply', 2 === count( $ev_row['comments'] ) && $ev_row['comments'][1]['parent'] === $ev_row['comments'][0]['id'] );

/* ── Delete everything, change the settings, then import ────────────── */

$clean();
// The image is in the Media Library of the site we import into.
$att2 = wp_insert_attachment( array( 'post_title' => 'Xfer image', 'post_mime_type' => 'image/png', 'post_status' => 'inherit' ), '2031/05/xfer.png' );
update_post_meta( $att2, '_wp_attached_file', '2031/05/xfer.png' );
update_option( 'eventful_settings', array( 'license_key' => 'TARGET-KEY', 'eventful_custom_css' => 'body{}', 'stray_key' => 'gone' ) );
delete_option( 'eventful_replace_layout' );
// A different numbering than the source, so a kept old id would show.
for ( $i = 0; $i < 3; $i++ ) {
	wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'filler ' . $i, 'post_status' => 'draft' ) );
	wp_insert_term( 'Filler ' . $i, $CAT );
}

list( $st, $r ) = $import( $file );
evft_ok( 'import: 200', 200 === $st, $st . ' ' . wp_json_encode( $r ) );
$rep = isset( $r['report'] ) ? $r['report'] : array();
evft_ok( 'import: report per kind', isset( $rep['events'], $rep['venues'], $rep['organizers'], $rep['categories'], $rep['tags'], $rep['layouts'], $rep['settings'] ) && 2 === $rep['events']['created'] && 1 === $rep['layouts']['created'], wp_json_encode( $rep ) );
evft_ok( 'import: no problems', array() === $r['problems'], wp_json_encode( $r['problems'] ) );

// The fillers are not in the source.
foreach ( get_terms( array( 'taxonomy' => $CAT, 'hide_empty' => false, 'fields' => 'ids', 'search' => 'Filler' ) ) as $id ) {
	wp_delete_term( $id, $CAT );
}
$after = $fingerprint();
evft_ok( 'events, venues, organizers, categories, tags: identical after the round trip', $before === $after, wp_json_encode( array_diff_key( $before, $after ) ) . ' ' . md5( wp_json_encode( $before ) ) . ' vs ' . md5( wp_json_encode( $after ) ) );
if ( $before !== $after ) {
	foreach ( $before as $k => $rows ) {
		foreach ( $rows as $slug => $row ) {
			if ( ! isset( $after[ $k ][ $slug ] ) || $after[ $k ][ $slug ] !== $row ) {
				echo "  diff $k/$slug\n    before " . wp_json_encode( $row ) . "\n    after  " . wp_json_encode( isset( $after[ $k ][ $slug ] ) ? $after[ $k ][ $slug ] : null ) . "\n";
			}
		}
	}
}

$s_after = get_option( 'eventful_settings' );
$expect  = $settings_before;
$expect['license_key'] = 'TARGET-KEY';
ksort( $expect );
ksort( $s_after );
evft_ok( 'settings: identical (CSS, JS, HTML, arrays, a single space), licence key of this site kept, nothing left over', $expect === $s_after, wp_json_encode( array_diff_assoc( array_map( 'wp_json_encode', $expect ), array_map( 'wp_json_encode', $s_after ) ) ) . ' | ' . wp_json_encode( array_diff_key( $s_after, $expect ) ) );

$new_layout = get_posts( array( 'post_type' => 'eventful', 'numberposts' => 1, 'fields' => 'ids' ) );
$new_layout = $new_layout ? (int) $new_layout[0] : 0;
$opts       = get_post_meta( $new_layout, 'eventful_view_options', true );
$gala       = $by_slug( $EV, 'xfer-gala' );
$draft      = $by_slug( $EV, 'xfer-draft' );
$group      = $opts['eventful_filter_options']['filter_options_group'][0];
evft_ok( 'layout: included event is the imported one', array( (string) $gala->ID ) === $opts['eventful_include_only_posts'], wp_json_encode( $opts['eventful_include_only_posts'] ) );
evft_ok( 'layout: excluded events (comma list) remapped', $draft->ID . ',' . $gala->ID === $opts['eventful_exclude_post_set']['eventful_exclude_posts'] );
evft_ok( 'layout: category, tag, venue, organizer filters remapped', array( (string) get_term_by( 'slug', 'xfer-child', $CAT )->term_id ) === $group['eventful_select_categories'] && array( (string) get_term_by( 'slug', 'xfer-tag', $TAG )->term_id ) === $group['eventful_select_tags'] && array( (string) $by_slug( $VEN, 'xfer-hall' )->ID ) === $group['eventful_select_venue'] && array( (string) $by_slug( $ORG, 'xfer-org-one' )->ID ) === $group['eventful_select_organizer'], wp_json_encode( $group ) );
evft_ok( 'layout: text with quotes and HTML unchanged', 'Say "hi" <b>bold</b>' === $opts['title_text'] );
evft_ok( 'layout: preset meta', array( 'eventful_layout_preset' => 'grid_layout' ) === get_post_meta( $new_layout, 'eventful_layouts', true ) );
$rl = get_option( 'eventful_replace_layout' );
evft_ok( 'Replace Layout points to the imported layout', (string) $new_layout === $rl['efp_post_type-x']['which_shortcode'] && 'change_full' === $rl['efp_post_type-x']['replace_way'], wp_json_encode( $rl ) );

/* ── Again: skip, then update ───────────────────────────────────────── */

$count = static function ( $type ) use ( $ids_of ) {
	return count( $ids_of( $type, array( 'publish', 'draft', 'pending', 'private', 'future' ) ) );
};
$n_events = $count( $EV );
$n_cats   = wp_count_terms( array( 'taxonomy' => $CAT, 'hide_empty' => false ) );
wp_update_post( array( 'ID' => $gala->ID, 'post_title' => 'Changed here' ) );
list( $st, $r ) = $import( $file, array( 'types' => array( 'events', 'venues', 'organizers', 'categories', 'tags' ) ) );
evft_ok( 'skip: nothing created, all skipped', 200 === $st && 0 === $r['report']['events']['created'] && 2 === $r['report']['events']['skipped'] && $n_events === $count( $EV ) && (int) $n_cats === (int) wp_count_terms( array( 'taxonomy' => $CAT, 'hide_empty' => false ) ), wp_json_encode( $r['report'] ) );
evft_ok( 'skip: a changed event is left as it is', 'Changed here' === get_post_field( 'post_title', $gala->ID ) );
evft_ok( 'skip: the comments are not added twice', 2 === (int) get_comments( array( 'post_id' => $gala->ID, 'status' => 'all', 'count' => true ) ) );
list( $st, $r ) = $import( $file, array( 'types' => array( 'events' ), 'existing' => 'update' ) );
evft_ok( 'update: the same post, restored from the file', 200 === $st && 2 === $r['report']['events']['updated'] && 'Xfer Gala & "Quotes"' === get_post_field( 'post_title', $gala->ID ) && $n_events === $count( $EV ), wp_json_encode( $r['report'] ) );
evft_ok( 'update: links still right', (int) get_post_meta( $gala->ID, Ids::eventful( 'META_VENUE_ID' ), true ) === $by_slug( $VEN, 'xfer-hall' )->ID && 2 === count( get_post_meta( $gala->ID, Ids::eventful( 'META_ORGANIZER_ID' ) ) ) );

/* ── Events only, into an empty site ───────────────────────────────── */

$only = $export( array( 'events' ) );
evft_ok( 'events only: carries the venue, organizers, categories (with parent) and tags they use', array( 'categories', 'tags', 'venues', 'organizers', 'events' ) === $only['metadata']['contains'] && 1 === count( $only['records']['venues'] ) && 2 === count( $only['records']['categories'] ) && 1 === count( $only['records']['tags'] ), wp_json_encode( Transfer::contents( $only['records'] ) ) );
$clean();
list( $st, $r ) = $import( $only, array( 'types' => array( 'events' ) ) );
$gala = $by_slug( $EV, 'xfer-gala' );
evft_ok( 'events only: imported with everything they use', 200 === $st && $gala && $by_slug( $VEN, 'xfer-hall' ) && 2 === count( get_post_meta( $gala->ID, Ids::eventful( 'META_ORGANIZER_ID' ) ) ) && array( 'xfer-child' ) === wp_get_object_terms( $gala->ID, $CAT, array( 'fields' => 'slugs' ) ) && get_term_by( 'slug', 'xfer-parent', $CAT )->term_id === get_term_by( 'slug', 'xfer-child', $CAT )->parent, wp_json_encode( $r ) );
evft_ok( 'events only: the unused venue was not exported', ! $by_slug( $VEN, 'unused-venue' ) );
evft_ok( 'missing image: reported, not fatal', (bool) preg_grep( '/xfer\.png/', $r['problems'] ), wp_json_encode( $r['problems'] ) );

/* ── Featured image download (the source site answered by a stub) ──── */

$clean();
$png  = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- 1x1 PNG.
$stub = static function ( $pre, $args, $url ) use ( $png ) {
	if ( false === strpos( $url, 'xfer.png' ) ) {
		return $pre;
	}
	if ( ! empty( $args['filename'] ) ) {
		file_put_contents( $args['filename'], $png ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test.
	}
	return array( 'headers' => array( 'content-type' => 'image/png' ), 'body' => '', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => $args['filename'] );
};
add_filter( 'pre_http_request', $stub, 10, 3 );
$only['records']['events'][0]['thumbnail']['url'] = 'https://source.example/wp-content/uploads/2031/05/xfer.png';
$only['records']['events'][1]['thumbnail']        = $only['records']['events'][0]['thumbnail'];
list( $st, $r ) = $import( $only, array( 'types' => array( 'events' ), 'images' => true ) );
remove_filter( 'pre_http_request', $stub, 10 );
$withimg = array_filter(
	$ids_of( $EV ),
	static function ( $id ) {
		return (bool) get_post_thumbnail_id( $id );
	}
);
evft_ok( 'download images: both events got the image, downloaded once per event', 200 === $st && 2 === count( $withimg ) && array() === $r['problems'], wp_json_encode( $r['problems'] ) );

/* ── Older files ────────────────────────────────────────────────────── */

$clean();
$old_layouts = array( 'shortcode' => array( array( 'title' => 'Old Layout', 'original_id' => 5, 'meta' => array( 'eventful_view_options' => serialize( array( 'title_text' => 'Old {#ID#}' ) ) ) ) ), 'metadata' => array( 'version' => '2.0.0' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- an older file's format.
list( $st, $r ) = $import( $old_layouts );
$ol = get_posts( array( 'post_type' => 'eventful', 'numberposts' => 1 ) );
evft_ok( 'older layouts file: imported, {#ID#} filled in', 200 === $st && $ol && array( 'title_text' => 'Old ' . $ol[0]->ID ) === get_post_meta( $ol[0]->ID, 'eventful_view_options', true ), wp_json_encode( $r ) );
$evil = 'O:8:"stdClass":1:{s:1:"a";s:1:"b";}';
list( $st, $r ) = $import( array( 'shortcode' => array( array( 'title' => 'Obj', 'meta' => array( 'eventful_layouts' => $evil ) ) ) ) );
$ob = get_posts( array( 'post_type' => 'eventful', 'title' => 'Obj', 'numberposts' => 1 ) );
evft_ok( 'layout meta: a serialized object is not turned into an object', $ob && ! is_object( get_post_meta( $ob[0]->ID, 'eventful_layouts', true ) ) );
update_option( 'eventful_settings', array( 'license_key' => 'KEEP' ) );
list( $st, $r ) = $import( array( 'eventful_custom_css' => 'a > b {}', 'ev_events_per_page' => '9' ) );
$s = get_option( 'eventful_settings' );
evft_ok( 'older settings file (no wrapper): imported, licence key kept', 200 === $st && 'a > b {}' === $s['eventful_custom_css'] && '9' === $s['ev_events_per_page'] && 'KEEP' === $s['license_key'], wp_json_encode( $s ) );

// The older Settings backup endpoint now keeps HTML and code too.
wp_set_current_user( $admin );
$req = new WP_REST_Request( 'POST', '/' . $ns . '/tools/import-settings' );
$req->set_param( 'payload', wp_json_encode( array( 'options' => array( 'eventful_settings' => array( 'eventful_custom_js' => 'if (a<b) {}', 'ev_before_html' => '<p>Hi</p>' ) ) ) ) );
$res = rest_do_request( $req );
$s   = get_option( 'eventful_settings' );
evft_ok( 'Import settings (older button): code and HTML kept', 200 === $res->get_status() && 'if (a<b) {}' === $s['eventful_custom_js'] && '<p>Hi</p>' === $s['ev_before_html'] && 'KEEP' === $s['license_key'], wp_json_encode( $s ) );

// Not allowed for someone without the Eventful dashboard capability.
$editor = wp_insert_user( array( 'user_login' => 'evft_editor84', 'user_pass' => wp_generate_password(), 'role' => 'editor', 'user_email' => 'evft84@example.invalid' ) );
wp_set_current_user( $editor );
$req = new WP_REST_Request( 'POST', '/' . $ns . '/tools/import' );
$req->set_param( 'payload', wp_json_encode( $file ) );
$res = rest_do_request( $req );
evft_ok( 'an editor cannot import', in_array( $res->get_status(), array( 401, 403 ), true ), (string) $res->get_status() );
wp_set_current_user( $admin );

$clean();
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $editor );
delete_option( 'eventful_replace_layout' );
update_option( 'eventful_settings', $original );

evft_done( 'tools export and import' );
