<?php
/**
 * Every Eventful MCP ability in one place: name, description, input schema,
 * permission check and annotations.
 *
 * Descriptions are read by AI agents, not people in the admin, so they are
 * plain English strings (not translated) and state each behaviour once.
 * Eventful Pro adds its abilities through the `eventful_mcp_abilities` filter.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp;

use ThemeAtelier\EventfulCore\Mcp\Tools\Context_Tools;
use ThemeAtelier\EventfulCore\Mcp\Tools\Event_Tools;
use ThemeAtelier\EventfulCore\Mcp\Tools\Event_Write_Tools;
use ThemeAtelier\EventfulCore\Mcp\Tools\Linked_Tools;
use ThemeAtelier\EventfulCore\Mcp\Tools\Linked_Write_Tools;
use ThemeAtelier\EventfulCore\Mcp\Tools\Site_Tools;
use ThemeAtelier\EventfulCore\Mcp\Tools\Trash_Tools;
use ThemeAtelier\EventfulCore\Mcp\Tools\View_Tools;
use ThemeAtelier\EventfulCore\Mcp\Tools\View_Write_Tools;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Registry {

	/**
	 * Ability category.
	 */
	const CATEGORY = 'eventful';

	/**
	 * Annotations of a tool that only reads.
	 */
	const READ_ONLY = array(
		'readonly'      => true,
		'destructive'   => false,
		'idempotent'    => true,
		'openWorldHint' => false,
	);

	/**
	 * Annotations of a tool that creates or changes, but never removes.
	 */
	const WRITE = array(
		'readonly'      => false,
		'destructive'   => false,
		'idempotent'    => false,
		'openWorldHint' => false,
	);

	/**
	 * Annotations of a tool that removes (to the trash) or changes many items.
	 */
	const DESTRUCTIVE = array(
		'readonly'      => false,
		'destructive'   => true,
		'idempotent'    => false,
		'openWorldHint' => false,
	);

	/**
	 * Tools to confirm with the user before a real (not dry) run.
	 */
	const CONFIRM_FIRST = array( 'eventful/trash-items', 'eventful/bulk-update-events' );

	/**
	 * Longest ability name. MCP clients name a tool mcp__{server}__{tool}
	 * and several cap that at 64 characters; the adapter turns
	 * "eventful/list-events" into "eventful-list-events".
	 */
	const MAX_NAME = 40;

	/**
	 * Ability definitions, keyed by name.
	 *
	 * @return array
	 */
	public static function definitions() {
		$paging = array(
			'page'     => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Page number, from 1.' ),
			'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Items per page, at most 100.' ),
		);
		$events = static function () {
			return Helper::can_read_events();
		};
		$views  = static function () {
			return Helper::can_manage_views();
		};

		$defs = array(
			'eventful/get-context'      => array(
				'label'       => 'Get Eventful context',
				'description' => 'Call this first. Returns who you are and what you may do, the site (timezone_name, current_time), the calendar mode (tec: events come from The Events Calendar; standalone: Eventful\'s own calendar), the Eventful versions, counts, the tools you can call and the rules to follow.',
				'properties'  => array(),
				'execute'     => array( Context_Tools::class, 'get_context' ),
				'permission'  => static function () {
					return Helper::can_read_events() || Helper::can_manage_views() || Helper::can_diagnose();
				},
			),
			'eventful/list-events'      => array(
				'label'       => 'List events',
				'description' => 'Events with dates, venue, organizers, categories and status, soonest first. Default: upcoming published events. from/to (site-local days) return events on any day of the range and imply when=all. venue/organizer take an id or exact title; category/tag an id, slug or name. Unknown values are rejected. For one event\'s description and full venue/organizer details use get-event.',
				'properties'  => array_merge(
					array(
						'when'      => array( 'type' => 'string', 'enum' => array( 'upcoming', 'past', 'all' ), 'description' => 'upcoming = not yet ended (default without from/to); past = already ended (newest first).' ),
						'from'      => array( 'type' => 'string', 'description' => 'YYYY-MM-DD, first day.' ),
						'to'        => array( 'type' => 'string', 'description' => 'YYYY-MM-DD, last day.' ),
						'status'    => array( 'type' => 'string', 'enum' => Event_Tools::STATUSES, 'description' => 'Post status. Default publish. Without permission to edit others\' events, other statuses list only your own events.' ),
						'category'  => array( 'type' => array( 'integer', 'string' ), 'description' => 'Event category id, slug or name.' ),
						'tag'       => array( 'type' => array( 'integer', 'string' ), 'description' => 'Event tag id, slug or name.' ),
						'venue'     => array( 'type' => array( 'integer', 'string' ), 'description' => 'Venue id or exact title.' ),
						'organizer' => array( 'type' => array( 'integer', 'string' ), 'description' => 'Organizer id or exact title.' ),
						'featured'  => array( 'type' => 'boolean', 'description' => 'Only featured events.' ),
						'search'    => array( 'type' => 'string', 'description' => 'Words in the title or description.' ),
						'order'     => array( 'type' => 'string', 'enum' => array( 'asc', 'desc' ), 'description' => 'By start date. Default asc (desc for past).' ),
					),
					$paging
				),
				'execute'     => array( Event_Tools::class, 'list_events' ),
				'permission'  => $events,
			),
			'eventful/get-event'        => array(
				'label'       => 'Get one event',
				'description' => 'One event in full: dates with time zone, cost, the venue with its address, organizers with contact details, categories, tags, description as text (cut at 4000 characters), image, URLs. Unpublished events need permission to edit them.',
				'properties'  => array(
					'event_id'     => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'Event id (from list-events).' ),
					'include_html' => array( 'type' => 'boolean', 'description' => 'Also return the description as stored HTML.' ),
				),
				'required'    => array( 'event_id' ),
				'execute'     => array( Event_Tools::class, 'get_event' ),
				'permission'  => $events,
			),
			'eventful/list-venues'      => array(
				'label'       => 'List venues',
				'description' => 'Venues with address, phone, website, how many published events use each (event_count) and how many of those are upcoming (upcoming_count). Sorted by title.',
				'properties'  => array_merge(
					array(
						'search' => array( 'type' => 'string', 'description' => 'Words in the title.' ),
						'status' => array( 'type' => 'string', 'enum' => Linked_Tools::STATUSES, 'description' => 'Default any (not trashed).' ),
					),
					$paging
				),
				'execute'     => array( Linked_Tools::class, 'list_venues' ),
				'permission'  => $events,
			),
			'eventful/list-organizers'  => array(
				'label'       => 'List organizers',
				'description' => 'Organizers with email, phone, website, event_count and upcoming_count (published events). Sorted by title. Contact details are the organizer\'s public ones; do not use them for anything the user did not ask for.',
				'properties'  => array_merge(
					array(
						'search' => array( 'type' => 'string', 'description' => 'Words in the title.' ),
						'status' => array( 'type' => 'string', 'enum' => Linked_Tools::STATUSES, 'description' => 'Default any (not trashed).' ),
					),
					$paging
				),
				'execute'     => array( Linked_Tools::class, 'list_organizers' ),
				'permission'  => $events,
			),
			'eventful/list-event-terms' => array(
				'label'       => 'List event categories or tags',
				'description' => 'Event categories (default) or tags with id, slug, parent and the number of published events (event_count). Sorted by name. Tags are shared with blog posts; event_count counts events only.',
				'properties'  => array_merge(
					array(
						'taxonomy' => array( 'type' => 'string', 'enum' => array( 'category', 'tag' ), 'description' => 'Default category.' ),
						'search'   => array( 'type' => 'string', 'description' => 'Words in the name or slug.' ),
					),
					$paging
				),
				'execute'     => array( Linked_Tools::class, 'list_terms' ),
				'permission'  => $events,
			),
			'eventful/audit-events'     => array(
				'label'       => 'Audit events',
				'description' => 'Finds events that will look wrong or be skipped by layouts: no venue (and not virtual), a missing or trashed venue or organizer, no featured image, no category, no description, end before start. Returns a count and examples per check. Default: upcoming published events, 10 examples per check, at most 2000 events looked at.',
				'properties'  => array(
					'scope'    => array( 'type' => 'string', 'enum' => array( 'upcoming', 'all' ), 'description' => 'Default upcoming.' ),
					'status'   => array( 'type' => 'string', 'enum' => array( 'publish', 'any' ), 'description' => 'Default publish.' ),
					'checks'   => array( 'type' => 'array', 'items' => array( 'type' => 'string', 'enum' => array_keys( Site_Tools::CHECKS ) ), 'description' => 'Run only these checks. Default all.' ),
					'examples' => array( 'type' => 'integer', 'minimum' => 0, 'maximum' => 50, 'description' => 'Examples per check. Default 10.' ),
				),
				'execute'     => array( Site_Tools::class, 'audit_events' ),
				'permission'  => $events,
			),
			'eventful/list-views'       => array(
				'label'       => 'List views (layouts)',
				'description' => 'Saved Eventful views, also called layouts: each is an [eventful id="…"] shortcode with its layout type (grid, carousel, list, calendar, …). Newest first. Use get-view for one view\'s settings.',
				'properties'  => array_merge(
					array(
						'search' => array( 'type' => 'string', 'description' => 'Words in the title.' ),
						'status' => array( 'type' => 'string', 'enum' => View_Tools::STATUSES, 'description' => 'Default any (not trashed).' ),
					),
					$paging
				),
				'execute'     => array( View_Tools::class, 'list_views' ),
				'permission'  => $views,
			),
			'eventful/get-view'         => array(
				'label'       => 'Get one view (layout)',
				'description' => 'One view: title, status, shortcode, and its values in two parts: layouts (layout type and style) and options (which events, display, controls, typography). By default only the values that differ from the defaults; include_defaults returns every value. get-view-schema explains the fields.',
				'properties'  => array(
					'view_id'          => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'View id (from list-views or the shortcode).' ),
					'include_defaults' => array( 'type' => 'boolean', 'description' => 'Return every value, not only the changed ones.' ),
				),
				'required'    => array( 'view_id' ),
				'execute'     => array( View_Tools::class, 'get_view' ),
				'permission'  => $views,
			),
			'eventful/get-view-schema'  => array(
				'label'       => 'Get view fields',
				'description' => 'The fields a view takes: id, type, title, default, choices, whether Pro is needed (pro) and when the editor shows the field (depends_on). part=layouts is small and returned whole. part=options (default) is large: without tab or search it returns the tab list; then ask for one tab or search for a word.',
				'properties'  => array(
					'part'   => array( 'type' => 'string', 'enum' => array( 'layouts', 'options' ), 'description' => 'Default options.' ),
					'tab'    => array( 'type' => 'string', 'description' => 'A tab id from the tab list.' ),
					'search' => array( 'type' => 'string', 'description' => 'Words in a field id or title, across tabs.' ),
				),
				'execute'     => array( View_Tools::class, 'get_view_schema' ),
				'permission'  => $views,
			),
			'eventful/get-settings'     => array(
				'label'       => 'Get Eventful settings',
				'description' => 'Eventful\'s settings (defaults merged with saved values): layout settings and the calendar settings (keys starting with ev_). Secrets such as the licence key and API keys are never returned; when set they read "(hidden)". Narrow with keys (exact) or search (part of a key).',
				'properties'  => array(
					'keys'   => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => 'Exact setting keys. Unknown keys are rejected.' ),
					'search' => array( 'type' => 'string', 'description' => 'Part of a key, for example "color" or "ev_".' ),
				),
				'execute'     => array( Site_Tools::class, 'get_settings' ),
				'permission'  => $views,
			),
			'eventful/run-diagnostics'  => array(
				'label'       => 'Run Eventful diagnostics',
				'description' => 'The support report: WordPress, PHP, theme and active plugins with versions, the calendar mode, The Events Calendar status, event counts in each data set, migration state and checks, and calendar settings. Personal data and secrets are removed. Administrators only. Slower than other tools.',
				'properties'  => array(),
				'execute'     => array( Site_Tools::class, 'run_diagnostics' ),
				'permission'  => static function () {
					return Helper::can_diagnose();
				},
			),
			'eventful/upsert-event'     => array(
				'label'       => 'Create or update an event',
				'description' => 'Creates an event (no event_id) or changes one (event_id; only the fields you send change). A new event needs title and start, and is a draft unless you send status publish. start/end are YYYY-MM-DD HH:MM in the event\'s time zone (timezone; default the site\'s); without end a new event lasts one hour, and moving start keeps the length. all_day: true takes dates only. venue/organizers take ids or exact titles of existing ones (create them with upsert-venue/upsert-organizer); categories/tags take ids, slugs or names of existing terms (upsert-event-term). venue null removes it; image_id 0 removes the image. dry_run: true checks everything and saves nothing. Publishing makes the event public: confirm with the user first. An event with recurrence in get-event is a date of a recurring event: changing it needs recurrence_scope, so ask the user which dates they mean.',
				'properties'  => array(
					'event_id'           => array( 'type' => 'integer', 'minimum' => 1, 'description' => 'The event to change. Leave out to create one.' ),
					'title'              => array( 'type' => 'string' ),
					'description'        => array( 'type' => 'string', 'description' => 'The event description (HTML allowed; unsafe HTML is removed).' ),
					'excerpt'            => array( 'type' => 'string', 'description' => 'Short summary (plain text).' ),
					'status'             => array( 'type' => 'string', 'enum' => Event_Write_Tools::STATUSES, 'description' => 'Default for a new event: draft. Scheduling a later publish date is not possible here.' ),
					'start'              => array( 'type' => 'string', 'description' => 'YYYY-MM-DD HH:MM (YYYY-MM-DD when all_day).' ),
					'end'                => array( 'type' => 'string', 'description' => 'YYYY-MM-DD HH:MM (YYYY-MM-DD when all_day).' ),
					'all_day'            => array( 'type' => 'boolean' ),
					'timezone'           => array( 'type' => 'string', 'description' => 'Time zone name such as Europe/London; empty = the site\'s.' ),
					'cost'               => array( 'type' => 'string', 'description' => 'As shown, e.g. "25", "10-20", "Free". Empty removes it.' ),
					'currency_symbol'    => array( 'type' => 'string' ),
					'website'            => array( 'type' => 'string', 'description' => 'The event\'s own web address (tickets, more information).' ),
					'venue'              => array( 'type' => array( 'integer', 'string', 'null' ), 'description' => 'Venue id or exact title; null removes it.' ),
					'organizers'         => array( 'type' => 'array', 'items' => array( 'type' => array( 'integer', 'string' ) ), 'description' => 'Organizer ids or exact titles; the whole list ([] removes all).' ),
					'categories'         => array( 'type' => 'array', 'items' => array( 'type' => array( 'integer', 'string' ) ), 'description' => 'The whole list of event categories ([] removes all).' ),
					'tags'               => array( 'type' => 'array', 'items' => array( 'type' => array( 'integer', 'string' ) ), 'description' => 'The whole list of tags ([] removes all).' ),
					'featured'           => array( 'type' => 'boolean' ),
					'hide_from_listings' => array( 'type' => 'boolean', 'description' => 'Keep it out of event lists (its own page still works).' ),
					'image_id'           => array( 'type' => 'integer', 'minimum' => 0, 'description' => 'A media library image id; 0 removes the image.' ),
					'recurrence_scope'   => array( 'type' => 'string', 'enum' => Series::SCOPES, 'description' => 'Only for a date of a recurring event, and needed there: this = only this date (it becomes an event on its own; sent alone, it only does that), upcoming = this date and the following ones, all = every date.' ),
					'dry_run'            => array( 'type' => 'boolean', 'description' => 'Check and show the changes; save nothing.' ),
				),
				'execute'     => array( Event_Write_Tools::class, 'upsert_event' ),
				'permission'  => static function () {
					return Helper::calendar_ready() && Helper::can( 'event', 'edit_posts' );
				},
				'annotations' => self::WRITE,
			),
			'eventful/bulk-update-events' => array(
				'label'       => 'Change many events at once',
				'description' => 'Applies the same change to up to 100 events: set status, venue, featured, hide_from_listings or cost, and/or add or remove categories and tags. dry_run is ON by default: the first call shows, per event, what would change (before → after) and saves nothing. Show that to the user, get a yes, then call again with dry_run false. Events you cannot edit are skipped, and so are dates of a recurring event without recurrence_scope. counts.dates_affected includes the other dates of recurring events.',
				'properties'  => array(
					'event_ids'         => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ), 'minItems' => 1, 'maxItems' => Event_Write_Tools::BULK_MAX, 'description' => 'Event ids (from list-events).' ),
					'set'               => array(
						'type'                 => 'object',
						'additionalProperties' => false,
						'properties'           => array(
							'status'             => array( 'type' => 'string', 'enum' => Event_Write_Tools::STATUSES ),
							'venue'              => array( 'type' => array( 'integer', 'string', 'null' ), 'description' => 'Venue id or exact title; null removes it.' ),
							'featured'           => array( 'type' => 'boolean' ),
							'hide_from_listings' => array( 'type' => 'boolean' ),
							'cost'               => array( 'type' => 'string' ),
						),
						'description'          => 'Fields to set on every event.',
					),
					'add_categories'    => array( 'type' => 'array', 'items' => array( 'type' => array( 'integer', 'string' ) ) ),
					'remove_categories' => array( 'type' => 'array', 'items' => array( 'type' => array( 'integer', 'string' ) ) ),
					'add_tags'          => array( 'type' => 'array', 'items' => array( 'type' => array( 'integer', 'string' ) ) ),
					'remove_tags'       => array( 'type' => 'array', 'items' => array( 'type' => array( 'integer', 'string' ) ) ),
					'recurrence_scope'  => array( 'type' => 'string', 'enum' => Event_Write_Tools::BULK_SCOPES, 'description' => 'For dates of a recurring event in event_ids: this = only the dates listed (they become events on their own), all = every date of their recurring events.' ),
					'dry_run'           => array( 'type' => 'boolean', 'description' => 'Default true. Send false to save.' ),
				),
				'required'    => array( 'event_ids' ),
				'execute'     => array( Event_Write_Tools::class, 'bulk_update_events' ),
				'permission'  => static function () {
					return Helper::calendar_ready() && Helper::can( 'event', 'edit_posts' );
				},
				'annotations' => self::DESTRUCTIVE,
			),
			'eventful/upsert-venue'     => array(
				'label'       => 'Create or update a venue',
				'description' => 'Creates a venue (no venue_id; title needed; a title that already exists is refused) or changes one (only the fields you send; an empty string clears a field). New venues are published. dry_run: true saves nothing.',
				'properties'  => array(
					'venue_id'       => array( 'type' => 'integer', 'minimum' => 1 ),
					'title'          => array( 'type' => 'string', 'description' => 'Venue name.' ),
					'description'    => array( 'type' => 'string' ),
					'address'        => array( 'type' => 'string' ),
					'city'           => array( 'type' => 'string' ),
					'state_province' => array( 'type' => 'string' ),
					'zip'            => array( 'type' => 'string' ),
					'country'        => array( 'type' => 'string' ),
					'phone'          => array( 'type' => 'string' ),
					'website'        => array( 'type' => 'string' ),
					'status'         => array( 'type' => 'string', 'enum' => Linked_Write_Tools::STATUSES ),
					'dry_run'        => array( 'type' => 'boolean' ),
				),
				'execute'     => array( Linked_Write_Tools::class, 'upsert_venue' ),
				'permission'  => static function () {
					return Helper::calendar_ready() && Helper::can( 'venue', 'edit_posts' );
				},
				'annotations' => self::WRITE,
			),
			'eventful/upsert-organizer' => array(
				'label'       => 'Create or update an organizer',
				'description' => 'Creates an organizer (no organizer_id; title needed; a title that already exists is refused) or changes one (only the fields you send; an empty string clears a field). New organizers are published. dry_run: true saves nothing.',
				'properties'  => array(
					'organizer_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'title'        => array( 'type' => 'string', 'description' => 'Organizer name.' ),
					'description'  => array( 'type' => 'string' ),
					'email'        => array( 'type' => 'string' ),
					'phone'        => array( 'type' => 'string' ),
					'website'      => array( 'type' => 'string' ),
					'status'       => array( 'type' => 'string', 'enum' => Linked_Write_Tools::STATUSES ),
					'dry_run'      => array( 'type' => 'boolean' ),
				),
				'execute'     => array( Linked_Write_Tools::class, 'upsert_organizer' ),
				'permission'  => static function () {
					return Helper::calendar_ready() && Helper::can( 'organizer', 'edit_posts' );
				},
				'annotations' => self::WRITE,
			),
			'eventful/upsert-event-term' => array(
				'label'       => 'Create or update an event category or tag',
				'description' => 'Creates an event category or tag (no term_id; name needed; an existing name is refused) or changes one (name, slug, description, parent for categories). Tags are shared with blog posts. dry_run: true saves nothing.',
				'properties'  => array(
					'taxonomy'    => array( 'type' => 'string', 'enum' => array( 'category', 'tag' ), 'description' => 'Default category.' ),
					'term_id'     => array( 'type' => 'integer', 'minimum' => 1 ),
					'name'        => array( 'type' => 'string' ),
					'slug'        => array( 'type' => 'string' ),
					'description' => array( 'type' => 'string' ),
					'parent'      => array( 'type' => array( 'integer', 'string' ), 'description' => 'Parent category id, slug or name; 0 for none.' ),
					'dry_run'     => array( 'type' => 'boolean' ),
				),
				'execute'     => array( Linked_Write_Tools::class, 'upsert_event_term' ),
				'permission'  => static function () {
					if ( ! Helper::calendar_ready() ) {
						return false;
					}
					$tax = get_taxonomy( Helper::name( 'category' ) );
					return $tax && current_user_can( $tax->cap->edit_terms );
				},
				'annotations' => self::WRITE,
			),
			'eventful/upsert-view'      => array(
				'label'       => 'Create or update a view (layout)',
				'description' => 'Creates a view (no view_id; title needed; published unless status draft) or changes one. layout is the layout type (a choice of eventful_layout_preset in get-view-schema part layouts). layouts and options are field id => value, as in get-view and get-view-schema; only the keys you send change (a key with child fields takes its whole value). Unknown keys and choices are refused, and on Eventful Free so are Pro-only fields and choices. Returns the [eventful id="…"] shortcode. dry_run: true checks and saves nothing.',
				'properties'  => array(
					'view_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'title'   => array( 'type' => 'string', 'description' => 'Name in the admin list (visitors do not see it).' ),
					'status'  => array( 'type' => 'string', 'enum' => View_Write_Tools::STATUSES ),
					'layout'  => array( 'type' => 'string', 'description' => 'Shortcut for layouts.eventful_layout_preset, e.g. grid_layout.' ),
					'layouts' => array( 'type' => 'object', 'description' => 'Layout fields: field id => value.' ),
					'options' => array( 'type' => 'object', 'description' => 'Option fields: field id => value.' ),
					'dry_run' => array( 'type' => 'boolean' ),
				),
				'execute'     => array( View_Write_Tools::class, 'upsert_view' ),
				'permission'  => $views,
				'annotations' => self::WRITE,
			),
			'eventful/duplicate-view'   => array(
				'label'       => 'Duplicate a view (layout)',
				'description' => 'Copies a view with every value, as a draft; title renames the copy. Use it to try changes without touching a view that is already on a page.',
				'properties'  => array(
					'view_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					'title'   => array( 'type' => 'string', 'description' => 'Title of the copy (default: "<title> (copy)").' ),
					'dry_run' => array( 'type' => 'boolean' ),
				),
				'required'    => array( 'view_id' ),
				'execute'     => array( View_Write_Tools::class, 'duplicate_view' ),
				'permission'  => $views,
				'annotations' => self::WRITE,
			),
			'eventful/trash-items'      => array(
				'label'       => 'Move items to the trash',
				'description' => 'Moves up to 100 events, venues, organizers or views to the trash. Nothing is deleted permanently; the user can restore from the trash in the admin. dry_run is ON by default: the first call lists what would go (and how many events use a venue or organizer) and moves nothing. The first event of a recurring event takes all its other dates with it: also_trashes says how many, and the counts include them; tell the user. Show the list to the user, get a yes, then call again with dry_run false. Items you may not delete are skipped.',
				'properties'  => array(
					'items'   => array(
						'type'     => 'array',
						'minItems' => 1,
						'maxItems' => Trash_Tools::MAX,
						'items'    => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'required'             => array( 'type', 'id' ),
							'properties'           => array(
								'type' => array( 'type' => 'string', 'enum' => Trash_Tools::TYPES ),
								'id'   => array( 'type' => 'integer', 'minimum' => 1 ),
							),
						),
					),
					'dry_run' => array( 'type' => 'boolean', 'description' => 'Default true. Send false to move them.' ),
				),
				'required'    => array( 'items' ),
				'execute'     => array( Trash_Tools::class, 'trash_items' ),
				'permission'  => static function () {
					return Helper::can_manage_views() || ( Helper::calendar_ready() && Helper::can( 'event', 'delete_posts' ) );
				},
				'annotations' => self::DESTRUCTIVE,
			),
		);

		/**
		 * Eventful MCP ability definitions. Eventful Pro adds its own here.
		 * Each: label, description, properties (JSON schema properties),
		 * required, execute (callable), permission (callable), annotations.
		 *
		 * @param array $defs Definitions keyed by ability name.
		 */
		return (array) apply_filters( 'eventful_mcp_abilities', $defs );
	}

	/**
	 * Register the category (on wp_abilities_api_categories_init).
	 *
	 * @return void
	 */
	public static function register_category() {
		// Abilities API: WordPress 6.9+ (Server::boot() checks it too).
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => 'Eventful',
				'description' => 'Events, venues, organizers, views (layouts) and settings of the Eventful calendar.',
			)
		);
	}

	/**
	 * Register every ability (on wp_abilities_api_init).
	 *
	 * @return void
	 */
	public static function register() {
		// Abilities API: WordPress 6.9+ (Server::boot() checks it too).
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		foreach ( self::definitions() as $name => $def ) {
			if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) {
				continue;
			}
			wp_register_ability( $name, self::ability_args( $name, $def ) );
		}
		Prompts::register();
	}

	/**
	 * Names of every registered Eventful ability (for the MCP server).
	 *
	 * @return string[]
	 */
	public static function names() {
		return array_keys( self::definitions() );
	}

	/**
	 * The tools the current user can call, with one line each.
	 *
	 * @return array
	 */
	public static function available_tools() {
		$out = array();
		foreach ( self::definitions() as $name => $def ) {
			if ( call_user_func( $def['permission'] ) ) {
				$out[] = array(
					'name'  => $name,
					'label' => $def['label'],
				);
			}
		}
		return $out;
	}

	/**
	 * Arguments for wp_register_ability().
	 *
	 * @param string $name Ability name.
	 * @param array  $def  Definition.
	 * @return array
	 */
	public static function ability_args( $name, array $def ) {
		$schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			// A call without arguments arrives as null; this makes it {}.
			'default'              => array(),
		);
		if ( ! empty( $def['properties'] ) ) {
			$schema['properties'] = $def['properties'];
		}
		if ( ! empty( $def['required'] ) ) {
			$schema['required'] = $def['required'];
		}
		return array(
			'label'               => $def['label'],
			'description'         => $def['description'],
			'category'            => self::CATEGORY,
			'input_schema'        => $schema,
			'execute_callback'    => self::wrap( $name, $def['execute'] ),
			'permission_callback' => $def['permission'],
			'meta'                => array(
				'show_in_rest' => true,
				'annotations'  => isset( $def['annotations'] ) ? $def['annotations'] : self::READ_ONLY,
				// Also reachable through the MCP Adapter's default server.
				'mcp'          => array( 'public' => true ),
			),
		);
	}

	/**
	 * Run a tool with the shared meta added and exceptions caught.
	 *
	 * @param string   $name     Ability name.
	 * @param callable $callback Tool.
	 * @return \Closure
	 */
	private static function wrap( $name, $callback ) {
		return static function ( $input = null ) use ( $name, $callback ) {
			Helper::reset();
			try {
				$result = call_user_func( $callback, $input );
			} catch ( \Throwable $e ) {
				$id = substr( md5( uniqid( 'eventful_mcp_', true ) ), 0, 12 );
				/**
				 * An Eventful MCP tool threw. For logging.
				 *
				 * @param \Throwable $e     Exception.
				 * @param string     $name  Ability name.
				 * @param mixed      $input Input.
				 * @param string     $id    Id returned to the client.
				 */
				do_action( 'eventful_mcp_tool_exception', $e, $name, $input, $id );
				return Helper::error( 'internal', 'The tool failed on the site. Try again; if it keeps failing, report error_id to the site owner.', array( 'error_id' => $id ) );
			}
			if ( is_wp_error( $result ) ) {
				Helper::reset();
				return $result;
			}
			return is_array( $result ) ? Helper::finish( $result ) : $result;
		};
	}
}
