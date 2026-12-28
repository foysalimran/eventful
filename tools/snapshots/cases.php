<?php
/**
 * Snapshot harness — request cases: AJAX handlers and Replace Layout pages.
 *
 * Returns:
 *  - layouts: key => [ layouts overrides, options overrides ] created by render.php
 *  - options: site options to set (values may reference `{L:key}` layout IDs)
 *  - cases:   one request each, run in its own process by case.php
 *      type ajax:    action + POST fields (nonce added by case.php)
 *      type page:    front-end path; output = TEC's events view HTML (the region
 *                    Replace Layout swaps), or the redirect target
 *      type related: single event path; output = the Related Events slot
 *
 * Placeholders: {L:key} layout, {term:key}, {event:key}, {venue:key}, {organizer:key}.
 *
 * @package Eventful\Tools\Snapshots
 */

return static function ( array $fx, array $ed ) {
	$group = static function ( $option, $style = 'fl_btn', array $extra = array() ) {
		return array_merge(
			array(
				'filter_option'           => $option,
				'filter_option_operator'  => 'IN',
				'add_filter_option_event' => true,
				'ajax_filter_options'     => array(
					'ajax_filter_style'    => $style,
					'ajax_filter_label'    => ucfirst( str_replace( '_', ' ', $option ) ),
					'ajax_rename_all_text' => 'All',
				),
			),
			$extra
		);
	};

	$grid_paged = array(
		'show_post_pagination'         => true,
		'post_per_page'                => 4,
		'event_pagination_type'        => 'ajax_pagination',
		'event_pagination_type_mobile' => 'ajax_pagination',
	);

	$layouts = array(
		'ajax'     => array(
			array( 'eventful_layout_preset' => 'grid_layout' ),
			$grid_paged + array(
				'eventful_advanced_filter'   => array( 'keyword', 'filter_option' ),
				'eventful_filter_by_keyword' => array( 'eventful_set_event_keyword' => '', 'add_search_filter_post' => true ),
				'eventful_filter_options'    => array( 'filter_options_group' => array( $group( 'category' ), $group( 'event_tag' ) ) ),
			),
		),
	);
	if ( $ed['pro'] ) {
		$layouts['ajax_pro'] = array(
			array( 'eventful_layout_preset' => 'grid_layout' ),
			$grid_paged + array(
				'eventful_advanced_filter' => array( 'filter_option' ),
				'eventful_filter_options'  => array( 'filter_options_group' => array( $group( 'venue' ), $group( 'organizer' ), $group( 'event_type_time' ) ) ),
			),
		);
		$layouts['popup'] = array(
			array( 'eventful_layout_preset' => 'grid_layout' ),
			array( 'eventful_page_link_type' => 'popup' ),
		);
		foreach ( array( 'ra_archive', 'ra_cat', 'ra_tag', 'ra_search', 'ra_related' ) as $key ) {
			$layouts[ $key ] = array( array( 'eventful_layout_preset' => 'grid_layout' ), array() );
		}
	}

	$cat = array( array( 'taxonomy' => \ThemeAtelier\EventfulCore\Ids::CATEGORY(), 'term_id' => '{term:music}' ) );
	$tag    = array( array( 'taxonomy' => 'post_tag', 'term_id' => '{term:tag_live}' ) );
	$series = array( array( 'taxonomy' => 'post_tag', 'term_id' => '{term:tag_series}' ) );

	$ajax = static function ( $name, $action, array $post, $layout = 'ajax' ) {
		return array( 'name' => "ajax__{$name}", 'type' => 'ajax', 'action' => $action, 'post' => $post, 'needs' => array( $layout ) );
	};

	$cases = array(
		$ajax( 'grid-page-2', 'event_grid_ajax', array( 'id' => '{L:ajax}', 'page' => '2' ) ),
		$ajax( 'grid-keyword', 'event_grid_ajax', array( 'id' => '{L:ajax}', 'page' => '1', 'keyword' => 'Session' ) ),
		$ajax( 'grid-term-category', 'event_grid_ajax', array( 'id' => '{L:ajax}', 'page' => '1', 'term_list' => $cat ) ),
		$ajax( 'pagination-bar-page-1', 'event_pagination_bar', array( 'id' => '{L:ajax}', 'page' => '1' ) ),
		$ajax( 'pagination-bar-page-2', 'event_pagination_bar', array( 'id' => '{L:ajax}', 'page' => '2' ) ),
		$ajax( 'pagination-bar-tag-series', 'event_pagination_bar', array( 'id' => '{L:ajax}', 'page' => '1', 'term_list' => $series ) ),
		$ajax( 'pagination-bar-mobile', 'event_pagination_bar_mobile', array( 'id' => '{L:ajax}', 'page' => '2' ) ),
		$ajax( 'order-keyword', 'event_order', array( 'id' => '{L:ajax}', 'keyword' => 'Jazz' ) ),
		$ajax( 'order-term-tag', 'event_order', array( 'id' => '{L:ajax}', 'term_list' => $tag ) ),
		$ajax( 'live-filter-keyword', $ed['live_filter'], array( 'id' => '{L:ajax}', 'page' => '1', 'keyword' => 'Session' ) ),
		$ajax( 'live-filter-category', $ed['live_filter'], array( 'id' => '{L:ajax}', 'page' => '1', 'term_list' => $cat, 'last_filter' => \ThemeAtelier\EventfulCore\Ids::CATEGORY() ) ),
	);

	$options = array();

	if ( $ed['pro'] ) {
		$venue = array( 'taxonomy' => \ThemeAtelier\EventfulCore\Ids::META_VENUE_ID(), 'term_id' => '{venue:hall}' );
		$org   = array( 'taxonomy' => \ThemeAtelier\EventfulCore\Ids::META_ORGANIZER_ID(), 'term_id' => '{organizer:a}' );
		$cases = array_merge(
			$cases,
			array(
				$ajax( 'grid-term-venue', 'event_grid_ajax', array( 'id' => '{L:ajax_pro}', 'page' => '1', 'term_list' => array( $venue ) ), 'ajax_pro' ),
				$ajax( 'order-term-organizer', 'event_order', array( 'id' => '{L:ajax_pro}', 'term_list' => array( $org ) ), 'ajax_pro' ),
				$ajax( 'live-filter-venue-organizer', $ed['live_filter'], array( 'id' => '{L:ajax_pro}', 'page' => '1', 'term_list' => array( $venue, $org ), 'last_filter' => \ThemeAtelier\EventfulCore\Ids::META_ORGANIZER_ID() ), 'ajax_pro' ),
				$ajax( 'popup', 'event_popup', array( 'event_id' => '{event:jazz}', 'scode_id' => '{L:popup}' ), 'popup' ),
				$ajax( 'popup-next-prev', 'event_popup_next_prev', array( 'event_id' => '{event:summit}', 'scode_id' => '{L:popup}' ), 'popup' ),
				$ajax( 'popup-hidden-event', 'event_popup', array( 'event_id' => '{event:draft}', 'scode_id' => '{L:popup}' ), 'popup' ),
			)
		);

		$options['eventful_replace_layout'] = array(
			'post_type-tribe_events'      => true,
			'efp_post_type-tribe_events'  => array( 'which_shortcode' => '{L:ra_archive}', 'replace_way' => 'no_change' ),
			'tax-tribe_events_cat'        => true,
			'efp_tax-tribe_events_cat'    => array( 'which_shortcode' => '{L:ra_cat}', 'replace_way' => 'change_sort' ),
			'post_tag'                    => true,
			'efp_post_tag'                => array( 'which_shortcode' => '{L:ra_tag}', 'replace_way' => 'change_full' ),
			'tribe_events_search'         => true,
			'efp_tribe_events_search'     => array( 'which_shortcode' => '{L:ra_search}', 'replace_way' => 'no_change' ),
			'related_events'              => true,
			'efp_related_events'          => array( 'which_shortcode' => '{L:ra_related}' ),
		);

		$page = static function ( $name, $path, $type = 'page' ) {
			return array( 'name' => "page__{$name}", 'type' => $type, 'path' => $path, 'needs' => array( 'ra_archive' ) );
		};
		// Replace Layout pages render through The Events Calendar's view
		// bootstrap: TEC mode only. Standalone archive pages are covered by
		// the standalone_page cases below.
		$cases = $ed['standalone'] ? $cases : array_merge(
			$cases,
			array(
				$page( 'archive', '/events/' ),
				$page( 'archive-list', '/events/list/' ),
				$page( 'category', '/events/category/snap-music/' ),
				$page( 'event-tag', '/events/tag/snap-live/' ),
				$page( 'search', '/events/?tribe-bar-search=Jazz' ),
				$page( 'tag-archive-redirect', '/tag/snap-live/' ),
				$page( 'single-related', '/event/snapshot-jazz-night/', 'related' ),
			)
		);
	}

	// Standalone: Eventful's own calendar pages (same URLs), both editions.
	// In Pro the Replace Layout settings above apply, as they do in TEC mode.
	$sa = static function ( $name, $path, $type = 'standalone_page' ) use ( $ed ) {
		return array( 'name' => "sa__{$name}", 'type' => $type, 'path' => $path, 'needs' => $ed['pro'] ? array( 'ra_archive' ) : array() );
	};
	if ( $ed['standalone'] ) {
		$cases = array_merge(
			$cases,
			array(
				$sa( 'archive', '/events/' ),
				$sa( 'list-page-2', '/events/list/page/2/' ),
				$sa( 'past', '/events/list/?eventDisplay=past' ),
				$sa( 'month', '/events/2035-04/' ),
				$sa( 'day', '/events/2035-04-02/' ),
				$sa( 'featured', '/events/featured/' ),
				$sa( 'category', '/events/category/snap-music/' ),
				$sa( 'category-month', '/events/category/snap-music/month/2035-03/' ),
				$sa( 'event-tag', '/events/tag/snap-live/' ),
				$sa( 'search', '/events/?tribe-bar-search=Jazz' ),
				$sa( 'from-date', '/events/list/?tribe-bar-date=2035-06-01' ),
				$sa( 'single', '/event/snapshot-jazz-night/', 'standalone_single' ),
				$sa( 'single-related', '/event/snapshot-jazz-night/', 'standalone_related' ),
			)
		);
	}

	return array(
		'layouts' => $layouts,
		'options' => $options,
		'cases'   => $cases,
	);
};
