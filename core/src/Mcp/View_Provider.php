<?php
/**
 * What an Eventful edition gives the MCP tools about its views (layouts) and
 * settings. Views and settings live in each edition's own code (Eventful and
 * Eventful Pro), so each returns an object implementing this interface on
 * the `eventful_mcp_view_provider` filter.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface View_Provider {

	/**
	 * Edition name: free or pro.
	 *
	 * @return string
	 */
	public function edition();

	/**
	 * Whether the current user may read views and settings (the same rule as
	 * the Eventful admin screens).
	 *
	 * @return bool
	 */
	public function can_manage();

	/**
	 * A page of views.
	 *
	 * @param array $args search, status, page, per_page.
	 * @return array items (id, title, status, layout, layout_label, style, shortcode, modified) and total.
	 */
	public function list_views( array $args );

	/**
	 * One view: post fields, saved values, defaults.
	 *
	 * @param int $id View id.
	 * @return array|null post, layouts, options, layouts_defaults, options_defaults, shortcode; null when not a view.
	 */
	public function get_view( $id );

	/**
	 * The fields a view takes, as normalized tabs.
	 *
	 * @param string $part layouts|options.
	 * @return array Tabs: id, title, fields (id, type, title, default, options, pro, dependency, children).
	 */
	public function view_fields( $part );

	/**
	 * Settings values (defaults merged with saved values). Secrets are hidden
	 * by the caller.
	 *
	 * @return array
	 */
	public function settings();
}
