<?php
/**
 * V1 lab only: stands in for the planned Standalone provider while TEC is
 * inactive. Registers the TEC-compatible post types/taxonomy (Approach B) so
 * events can be created and edited the way Eventful Standalone would.
 * NOT product code.
 */
if ( class_exists( 'WP_CLI' ) ) {
	WP_CLI::add_wp_hook( 'init', static function () {
		if ( function_exists( 'tribe_get_events' ) ) {
			return; // TEC loaded: never co-register (ADR-2).
		}
		register_post_type( 'tribe_events', array( 'public' => true, 'has_archive' => 'events', 'rewrite' => array( 'slug' => 'event', 'with_front' => false ), 'supports' => array( 'title', 'editor', 'excerpt', 'thumbnail', 'custom-fields' ), 'taxonomies' => array( 'post_tag' ) ) );
		register_post_type( 'tribe_venue', array( 'public' => false, 'show_ui' => true ) );
		register_post_type( 'tribe_organizer', array( 'public' => false, 'show_ui' => true ) );
		register_taxonomy( 'tribe_events_cat', 'tribe_events', array( 'hierarchical' => true, 'rewrite' => array( 'slug' => 'events/category' ) ) );
	}, 0 );
}
