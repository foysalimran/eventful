<?php
/**
 * 2026-12-15 audit (BUG-025, BUG-026).
 *
 * BUG-025: the "Eventful Layout" block names the block category "eventful",
 * but the category was never registered (Free had no code for it; Pro added
 * its filter from inside plugins_loaded, which was already running), so the
 * editor dropped the category and listed the block under Uncategorized.
 *
 * BUG-026: front-end and preview scripts added jQuery `load` handlers that
 * never run when the page has already loaded (scripts deferred or delayed,
 * carousels started later). They now go through a helper that runs at once
 * in that case.
 */
require __DIR__ . '/_lib.php';

$pro    = 'pro' === getenv( 'EVF_EDITION' );
$cats   = get_block_categories( new WP_Block_Editor_Context( array( 'name' => 'core/edit-post' ) ) );
$slugs  = wp_list_pluck( $cats, 'slug' );
$block  = WP_Block_Type_Registry::get_instance()->get_registered( 'the-events-calendar/shortcode-block' );
$count  = count( array_keys( $slugs, 'eventful', true ) );
evft_ok( 'the "Eventful" block category is registered, once', 1 === $count, implode( ',', $slugs ) );
evft_ok( 'the Eventful Layout block is registered in it', $block && 'eventful' === $block->category );

// Static guard: no bare `$(window).on("load"` left in the scripts (the helper is the only caller).
$dir   = $pro ? EVENTFUL_PRO_DIR_PATH : EVENTFUL_DIR_PATH;
$files = array( 'src/Frontend/assets/js/scripts.js', 'src/Admin/assets/js/preview.js' );
foreach ( $files as $f ) {
	$src  = (string) file_get_contents( $dir . $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- test.
	$bare = preg_match_all( '/\$\(window\)\.on\(\s*["\']load/', $src );
	$min  = (string) file_get_contents( $dir . str_replace( '.js', '.min.js', $f ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- test.
	evft_ok( "$f: load handlers go through the on-window-load helper", 0 === $bare && false !== strpos( $src, '"complete" === document.readyState' ) );
	evft_ok( "$f: the .min.js is rebuilt with it", false !== strpos( $min, 'document.readyState' ) );
}

evft_done( 'block category and window-load handlers' );
