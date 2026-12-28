<?php
/**
 * Snapshot harness — the variant matrix.
 *
 * "One dimension at a time": every layout preset renders once with its
 * defaults, then once per value of each style dimension that applies to it,
 * with every other setting at its default. Query variants then exercise the
 * TEC-backed filtering paths on a grid.
 *
 * A variant whose keys the running edition's schema does not declare is
 * skipped and listed in `_run.json`, so one matrix serves Free and Pro.
 *
 * Each variant: [ name, layouts overrides, options overrides, GET params ].
 * In GET params, `{ID}` becomes the layout ID and `{term:key}` / `{event:key}`
 * become fixture IDs.
 *
 * @package Eventful\Tools\Snapshots
 */

return static function ( array $fx ) {
	$v = array();

	// Style dimensions per preset: field => values. `pre` = needs template_style=pre-made.
	$presets = array(
		'carousel_layout' => array(
			'layouts' => array( 'carousel_style' => array( 'standard', 'ticker', 'center', 'multi_row' ) ),
			'custom'  => array( 'content_template_style' => array( 'default', 'on_right', 'on_left', 'overlay' ) ),
			'pre'     => array( 'theme_style' => array( 'theme-one', 'theme-two', 'theme-three', 'theme-four' ) ),
		),
		'slider'          => array(
			'custom' => array(
				'slider_style'           => array( 'slide', 'fade', 'coverflow', 'cube', 'flip' ),
				'content_template_style' => array( 'default', 'on_right', 'on_left', 'overlay' ),
			),
			'pre'    => array( 'theme_style' => array( 'theme-one', 'theme-two', 'theme-three', 'theme-four' ) ),
		),
		'grid_layout'     => array(
			'custom' => array( 'content_template_style' => array( 'default', 'on_right', 'on_left', 'overlay' ) ),
			'pre'    => array( 'theme_style' => array( 'theme-one', 'theme-two', 'theme-three', 'theme-four' ) ),
		),
		'masonry_layout'  => array(
			'custom' => array( 'content_template_style' => array( 'default', 'on_right', 'on_left', 'overlay' ) ),
			'pre'    => array( 'theme_style' => array( 'theme-one', 'theme-two', 'theme-three', 'theme-four' ) ),
		),
		'minimal_list'    => array(
			'custom' => array( 'list_template' => array( 'left_thumb', 'right_thumb' ) ),
			'pre'    => array( 'theme_style_minimal_list' => array( 'theme-one', 'theme-two', 'theme-three', 'theme-four', 'theme-five' ) ),
		),
		'list_layout'     => array(
			'custom' => array( 'list_template' => array( 'left_thumb', 'right_thumb' ) ),
			'pre'    => array( 'theme_style_list' => array( 'theme-one', 'theme-two', 'theme-three', 'theme-four', 'theme-five' ) ),
		),
		'table_layout'    => array(
			'custom' => array(
				'eventful_table_border_style' => array( 'none', 'horizontal', 'full_grid', 'outer_only' ),
				'table_responsive_mode'       => array( 'scroll', 'stack' ),
			),
			'pre'    => array( 'theme_style_table' => array( 'theme-one', 'theme-two', 'theme-three', 'theme-four' ) ),
		),
		'accordion'       => array(
			'custom' => array( 'accordion_mode' => array( 'first-open', 'all-open', 'all-folded' ) ),
			'pre'    => array( 'theme_style_accordion' => array( 'theme-one', 'theme-two', 'theme-three', 'theme-four' ) ),
		),
		'calendar'        => array(
			'custom' => array( 'calendar_default_view' => array( 'month', 'week', 'agenda' ) ),
			'pre'    => array( 'theme_style_calendar' => array( 'theme-one', 'theme-two', 'theme-three' ) ),
		),
	);

	foreach ( $presets as $preset => $dims ) {
		$base_layouts = array( 'eventful_layout_preset' => $preset );
		$v[]          = array( "{$preset}__default", $base_layouts, array(), array() );

		foreach ( isset( $dims['layouts'] ) ? $dims['layouts'] : array() as $field => $values ) {
			foreach ( $values as $value ) {
				$v[] = array( "{$preset}__{$field}-{$value}", $base_layouts + array( $field => $value ), array(), array() );
			}
		}
		foreach ( isset( $dims['custom'] ) ? $dims['custom'] : array() as $field => $values ) {
			foreach ( $values as $value ) {
				$v[] = array( "{$preset}__{$field}-{$value}", $base_layouts, array( 'template_style' => 'custom', $field => $value ), array() );
			}
		}
		foreach ( isset( $dims['pre'] ) ? $dims['pre'] : array() as $field => $values ) {
			foreach ( $values as $value ) {
				$v[] = array( "{$preset}__pre-{$field}-{$value}", $base_layouts, array( 'template_style' => 'pre-made', $field => $value ), array() );
			}
		}
	}

	// Timeline: orientation × style.
	foreach ( array( 'style_01', 'style_02', 'style_03', 'style_04', 'style_05' ) as $style ) {
		$v[] = array( "timeline__vertical-{$style}", array( 'eventful_layout_preset' => 'timeline', 'timeline_style' => 'vertical' ), array( 'vertical_timeline_style' => $style ), array() );
	}
	foreach ( array( 'style_01', 'style_04', 'style_05' ) as $style ) {
		$v[] = array( "timeline__horizontal-{$style}", array( 'eventful_layout_preset' => 'timeline', 'timeline_style' => 'horizontal' ), array( 'horizontal_timeline_style' => $style ), array() );
	}

	// Query paths (TEC-backed) on a paginated grid.
	$grid  = array( 'eventful_layout_preset' => 'grid_layout' );
	$paged = array( 'show_post_pagination' => true, 'post_per_page' => 4 );

	$v[] = array( 'query__featured', $grid, array( 'event_filter' => 'feature' ), array() );
	$v[] = array( 'query__specific', $grid, array( 'event_filter' => 'specific', 'eventful_include_only_posts' => array( $fx['events']['summit'], $fx['events']['jazz'], $fx['events']['nytalk'] ) ), array() );
	$v[] = array( 'query__hide-free', $grid, array( 'hide_free_events' => true ), array() );
	$v[] = array( 'query__hide-no-thumb', $grid, array( 'hide_event_without_thumbnail' => true ), array() );
	$v[] = array( 'query__order-title-desc', $grid, array( 'filter_order_by' => 'title', 'filter_order' => 'DESC' ), array() );
	$v[] = array( 'query__upcoming-by-start', $grid, array( 'upcoming_by_start_date' => true ), array() );
	$v[] = array( 'query__view-past', $grid, array( 'eventful_event_type' => 'past' ), array() );
	$v[] = array( 'query__view-all', $grid, array( 'eventful_event_type' => 'all' ), array() );
	$v[] = array( 'query__limit-3', $grid, array( 'eventful_event_limit' => 3 ), array() );

	foreach ( array( 'ajax_load_more', 'ajax_pagination', 'infinite_scroll', 'no_ajax' ) as $type ) {
		$v[] = array( "query__pagination-{$type}", $grid, $paged + array( 'event_pagination_type' => $type ), array() );
	}
	$v[] = array( 'url__page-2', $grid, $paged + array( 'event_pagination_type' => 'no_ajax' ), array( 'efp' => '{ID}', 'eventful_page' => '2' ) );
	$v[] = array( 'url__category-music', $grid, array(), array( 'efp' => '{ID}', 'tx_tribe_events_cat' => '{term:music}' ) );
	$v[] = array( 'url__tag-live', $grid, array(), array( 'efp' => '{ID}', 'tx_post_tag' => '{term:tag_live}' ) );
	$v[] = array( 'url__keyword-jazz', $grid, array(), array( 'efp' => '{ID}', 'eventful_keyword' => 'Jazz' ) );

	// Live filter bar and fixed filters (settings that drive the filter-bar
	// template and the query builder's advanced-filter branches).
	$fgroup = static function ( $option, $style = 'fl_btn', array $extra = array() ) {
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
	$bar = static function ( array $groups, array $kinds = array( 'filter_option' ), array $more = array() ) {
		return array_merge(
			array(
				'eventful_advanced_filter' => $kinds,
				'eventful_filter_options'  => array( 'filter_options_group' => $groups ),
			),
			$more
		);
	};

	$v[] = array( 'filterbar__keyword-search', $grid, array(
		'eventful_advanced_filter'   => array( 'keyword' ),
		'eventful_filter_by_keyword' => array( 'eventful_set_event_keyword' => '', 'add_search_filter_post' => true ),
	), array() );
	foreach ( array( 'fl_btn', 'fl_dropdown', 'fl_radio', 'fl_checkbox' ) as $style ) {
		$v[] = array( "filterbar__category-{$style}", $grid, $bar( array( $fgroup( 'category', $style ) ) ), array() );
	}
	$v[] = array( 'filterbar__tag', $grid, $bar( array( $fgroup( 'event_tag' ) ) ), array() );
	foreach ( array( 'venue', 'organizer', 'event_type_time', 'event_timeframe', 'event_month', 'event_year' ) as $option ) {
		$v[] = array( "filterbar__{$option}", $grid, $bar( array( $fgroup( $option ) ) ), array() );
	}
	$v[] = array( 'filterbar__combo', $grid, $bar(
		array( $fgroup( 'category', 'fl_dropdown' ), $fgroup( 'event_tag', 'fl_checkbox' ) ),
		array( 'keyword', 'filter_option' ),
		array( 'eventful_filter_by_keyword' => array( 'eventful_set_event_keyword' => '', 'add_search_filter_post' => true ) )
	), array() );
	$v[] = array( 'filterbar__preselected-category', $grid, $bar( array( $fgroup( 'category', 'fl_btn', array( 'eventful_select_categories' => array( '{term:music}', '{term:workshop}' ) ) ) ) ), array() );
	$v[] = array( 'query__fixed-category-no-bar', $grid, $bar( array( $fgroup( 'category', 'fl_btn', array( 'eventful_select_categories' => array( '{term:conference}' ), 'add_filter_option_event' => false ) ) ) ), array() );
	$v[] = array( 'query__fixed-tag-not-in', $grid, $bar( array( $fgroup( 'event_tag', 'fl_btn', array( 'eventful_select_tags' => array( '{term:tag_series}' ), 'filter_option_operator' => 'NOT IN', 'add_filter_option_event' => false ) ) ) ), array() );
	$v[] = array( 'query__fixed-keyword', $grid, array(
		'eventful_advanced_filter'   => array( 'keyword' ),
		'eventful_filter_by_keyword' => array( 'eventful_set_event_keyword' => 'Summit', 'add_search_filter_post' => false ),
	), array() );

	// Specific date / year / period (Pro).
	$dates = array(
		'specific-date'   => array( 'eventful_select_start_end_date_type' => 'specific_date', 'eventful_select_start_end_specific_date' => '2035-03-10' ),
		'specific-year'   => array( 'eventful_select_start_end_date_type' => 'specific_year', 'eventful_select_start_end_specific_year' => array( 'all' => '2035' ) ),
		'specific-period' => array( 'eventful_select_start_end_date_type' => 'specific_period', 'eventful_select_start_end_date_from_to' => array( 'from' => '2035-04-01', 'to' => '2035-06-30' ) ),
	);
	foreach ( $dates as $name => $cfg ) {
		$v[] = array( "query__date-{$name}", $grid, array(
			'eventful_advanced_filter'                 => array( 'event_start_end' ),
			'eventful_filter_by_event_start_end_date' => $cfg,
		), array() );
	}

	// Event meta with the Series field FIRST while The Events Calendar Pro is
	// not active (the harness never has it): the field must render nothing and
	// the next field must not start with a separator (BUG-005). All four group
	// entries are given because overrides merge into the defaults by index.
	$v[] = array( 'meta__series-first-tec-pro-inactive', $grid, array(
		'template_style'       => 'custom',
		'event_content_sorter' => array(
			'eventful_event_meta' => array(
				'show_event_fildes'           => true,
				'event_meta_separator'        => ' | ',
				'eventful_event_fildes_group' => array(
					array( 'select_event_fildes' => 'series_archive', 'series_title' => true, 'select_event_fildes_icon' => 'icofont-listing-box' ),
					array( 'select_event_fildes' => 'venue', 'select_event_fildes_icon' => 'icofont-google-map', 'meta_venue_settings' => array( 'venue_name', 'address' ) ),
					array( 'select_event_fildes' => 'price', 'select_event_fildes_icon' => 'icofont-ticket' ),
					array( 'select_event_fildes' => 'event_time', 'select_event_fildes_icon' => 'icofont-clock-time', 'event_meta_fildes_date_type' => 'start_date_time_with_end_date_time', 'event_meta_fildes_date_format' => 'j F, Y g:i A' ),
				),
			),
		),
	), array() );

	// Popup link type (Pro); the popup body itself is covered by ajax__popup.
	$v[] = array( 'grid__link-popup', $grid, array( 'eventful_page_link_type' => 'popup' ), array() );

	return $v;
};
