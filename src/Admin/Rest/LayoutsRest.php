<?php

/**
 * Layouts (Eventful views) REST controller for the React admin SPA.
 *
 * Serves the `eventful` post type — the saved views the `[eventful]` shortcode
 * renders — as list, read, create, update, trash, restore and duplicate
 * operations, plus the schema the editor draws its fields from.
 *
 * Every value read and written here lives in the meta keys the framework
 * metaboxes used: `eventful_layouts`, `eventful_view_options` and
 * `eventful_display_shortcode`. The React editor is a new way to edit the same
 * blobs; a view saved before the rewrite opens with its settings intact, and a
 * view saved after it renders identically on the front end.
 *
 * Saving, sanitizing, copying and reading a view is done by ViewStore, which
 * other callers share; this class handles the routes, permission and the
 * response shapes.
 *
 * @package eventful
 * @subpackage eventful/src/Admin/Rest
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin\Rest;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use ThemeAtelier\Eventful\Admin\Views\ViewStore;

if (! defined('ABSPATH')) {
    die;
}

class LayoutsRest extends AbstractRestController
{
    /**
     * How long an unsaved preview payload survives, in seconds.
     */
    const PREVIEW_TTL = 900;

    /**
     * Register the layout routes.
     *
     * @return void
     */
    public function register_routes(): void
    {
        $type = '(?P<type>[a-z_]+)';

        \register_rest_route(self::NS, "/schema/{$type}", [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_post_schema'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}", [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'list_posts'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_post'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}/bulk", [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'bulk_posts'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}/(?P<id>\d+)", [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_post_item'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_post'],
                'permission_callback' => [$this, 'can_manage'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_post'],
                'permission_callback' => [$this, 'can_manage'],
            ],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}/(?P<id>\d+)/restore", [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'restore_post'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}/(?P<id>\d+)/duplicate", [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'duplicate_post'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        \register_rest_route(self::NS, "/posts/{$type}/(?P<id>\d+)/preview", [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'preview_post'],
            'permission_callback' => [$this, 'can_manage'],
        ]);

        // Preview for a layout that has not been saved yet (id 0 in the
        // preview screen). A route of its own: it takes no post, so the guards
        // in preview_post() stay as they are.
        \register_rest_route(self::NS, "/preview/{$type}", [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'preview_unsaved'],
            'permission_callback' => [$this, 'can_manage'],
        ]);
    }

    // ─── Reads ──────────────────────────────────────────────────────────────

    /**
     * GET /schema/{type} — the editor schema for a type that has no post yet.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function get_post_schema(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => \__('Unknown type.', 'eventful')], 404);
        }

        return \rest_ensure_response($this->full_schema($cfg));
    }

    /**
     * GET /posts/{type} — a page of views, with search, status filter and sort.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function list_posts(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => \__('Unknown type.', 'eventful')], 404);
        }

        $page     = \max(1, (int) $request->get_param('page'));
        $per_page = (int) $request->get_param('per_page');
        $per_page = $per_page > 0 ? \min($per_page, 100) : 20;
        $search   = \sanitize_text_field((string) $request->get_param('search'));
        $status   = \sanitize_key((string) $request->get_param('status'));
        $orderby  = \sanitize_key((string) $request->get_param('orderby'));
        $order    = \strtoupper((string) $request->get_param('order')) === 'ASC' ? 'ASC' : 'DESC';

        $statuses = ['publish', 'draft', 'pending', 'private', 'future'];
        if ('trash' === $status) {
            $statuses = ['trash'];
        } elseif ($status && 'all' !== $status && \in_array($status, $statuses, true)) {
            $statuses = [$status];
        }

        $allowed_orderby = ['date', 'title', 'modified', 'ID'];
        if (! \in_array($orderby, $allowed_orderby, true)) {
            $orderby = 'date';
        }

        $query = new \WP_Query([
            'post_type'      => $cfg['post_type'],
            'post_status'    => $statuses,
            'posts_per_page' => $per_page,
            'paged'          => $page,
            's'              => $search,
            'orderby'        => $orderby,
            'order'          => $order,
        ]);

        $items = [];
        foreach ($query->posts as $post) {
            $items[] = $this->row($post, $cfg);
        }

        return \rest_ensure_response([
            'items'    => $items,
            'total'    => (int) $query->found_posts,
            'pages'    => (int) $query->max_num_pages,
            'page'     => $page,
            'per_page' => $per_page,
            'counts'   => $this->status_counts($cfg),
        ]);
    }

    /**
     * One row of the list screen.
     *
     * @param \WP_Post $post The post.
     * @param array    $cfg  Type config.
     * @return array
     */
    protected function row(\WP_Post $post, array $cfg): array
    {
        $layouts = \get_post_meta($post->ID, $cfg['layouts'], true);
        $layouts = \is_array($layouts) ? $layouts : [];
        $layouts = ViewStore::instance()->normalize_layouts($layouts);

        $preset = isset($layouts['eventful_layout_preset'])
            ? (string) $layouts['eventful_layout_preset']
            : '';

        // The variant of the chosen layout, where it has one. Carousel and
        // Timeline each keep theirs in their own key, so which one applies
        // follows from the preset rather than from whichever happens to be set
        // — a layout switched away from leaves its old style behind.
        $style = '';
        if ('carousel_layout' === $preset && ! empty($layouts['carousel_style'])) {
            $style = (string) $layouts['carousel_style'];
        } elseif ('timeline' === $preset && ! empty($layouts['timeline_style'])) {
            $style = (string) $layouts['timeline_style'];
        }

        return [
            'id'        => (int) $post->ID,
            'title'     => $post->post_title,
            'status'    => $post->post_status,
            'date'      => \get_the_date('c', $post),
            'modified'  => \get_post_modified_time('c', true, $post),
            'author'    => \get_the_author_meta('display_name', (int) $post->post_author),
            // The chosen preset and its variant, so the list can say what each
            // layout is without opening it. Read from the same keys the front
            // end reads.
            'preset'    => $preset,
            'style'     => $style,
            'shortcode' => ViewStore::instance()->shortcode((int) $post->ID),
            // Where the row's eye icon goes: the same preview screen the editor
            // frames and "open in a new tab" opens. Omitted for a trashed
            // layout — there is nothing to look at until it is restored, and an
            // eye that opened an error is worse than no eye.
            'preview_url' => 'trash' === $post->post_status
                ? ''
                : \ThemeAtelier\Eventful\Admin\Preview\Preview::preview_url((int) $post->ID),
        ];
    }

    /**
     * Post counts per status, for the list screen's filter tabs.
     *
     * @param array $cfg Type config.
     * @return array<string,int>
     */
    protected function status_counts(array $cfg): array
    {
        $counts = (array) \wp_count_posts($cfg['post_type']);
        $out    = [];
        foreach (['publish', 'draft', 'pending', 'private', 'future', 'trash'] as $status) {
            $out[$status] = isset($counts[$status]) ? (int) $counts[$status] : 0;
        }
        $out['all'] = $out['publish'] + $out['draft'] + $out['pending'] + $out['private'] + $out['future'];
        return $out;
    }


    /**
     * GET /posts/{type}/{id} — post fields, meta values merged with defaults,
     * the schema and the shortcode.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function get_post_item(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $schema = $this->full_schema($cfg);
        $stored = ViewStore::instance()->read($id);

        return \rest_ensure_response([
            'post'      => [
                'id'     => (int) $post->ID,
                'title'  => $post->post_title,
                'status' => $post->post_status,
                'slug'   => $post->post_name,
            ],
            'values'    => [
                'layouts' => \array_merge($schema['layouts']['defaults'], $stored['layouts']),
                'options' => \array_merge($schema['options']['defaults'], $stored['options']),
            ],
            'schema'      => $schema,
            'shortcode'   => ViewStore::instance()->shortcode((int) $post->ID),
            'preview_url' => \ThemeAtelier\Eventful\Admin\Preview\Preview::preview_url((int) $post->ID),
        ]);
    }

    // ─── Writes ─────────────────────────────────────────────────────────────

    /**
     * POST /posts/{type} — create a view and return its id.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function create_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => \__('Unknown type.', 'eventful')], 404);
        }

        $id = ViewStore::instance()->create($this->view_args($request));

        if (\is_wp_error($id)) {
            return new WP_REST_Response(['message' => $id->get_error_message()], 500);
        }

        return \rest_ensure_response(['id' => (int) $id]);
    }

    /**
     * PUT /posts/{type}/{id} — update title, status and both meta blobs.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function update_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        ViewStore::instance()->update($id, $this->view_args($request));

        return \rest_ensure_response(['saved' => true, 'id' => $id]);
    }

    /**
     * The view fields a create or update request carried, for ViewStore.
     *
     * A parameter the request did not send is null, which ViewStore reads as
     * "leave it alone".
     *
     * @param WP_REST_Request $request The request.
     * @return array
     */
    protected function view_args(WP_REST_Request $request): array
    {
        return [
            'title'   => $request->get_param('title'),
            'status'  => $request->get_param('status'),
            'layouts' => $request->get_param('layouts'),
            'options' => $request->get_param('options'),
        ];
    }

    /**
     * Refuses a move to the trash while the trash is switched off
     * (EMPTY_TRASH_DAYS 0): wp_trash_post() would delete for good. Same status
     * as WordPress's own REST API.
     *
     * @return WP_REST_Response
     */
    private function trash_off(): WP_REST_Response
    {
        return new WP_REST_Response(['message' => \__('The trash is switched off on this site, so nothing was moved. Reload the page to delete permanently instead.', 'eventful')], 501);
    }

    /**
     * DELETE /posts/{type}/{id} — trash, or delete permanently with ?force=1.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function delete_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $force = \filter_var($request->get_param('force'), FILTER_VALIDATE_BOOLEAN);

        if ($force || 'trash' === $post->post_status) {
            \wp_delete_post($id, true);
            return \rest_ensure_response(['deleted' => true, 'id' => $id]);
        }

        if (! EMPTY_TRASH_DAYS) {
            return $this->trash_off();
        }

        \wp_trash_post($id);
        return \rest_ensure_response(['trashed' => true, 'id' => $id]);
    }

    /**
     * POST /posts/{type}/{id}/restore — bring a trashed view back.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function restore_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $this->untrash($id);

        return \rest_ensure_response(['restored' => true, 'id' => $id]);
    }

    /**
     * Bring a trashed view back with the status it had before the trash.
     *
     * Since WordPress 5.6, wp_untrash_post() restores to "draft", and it
     * deletes `_wp_trash_meta_status` before it returns, so the old status
     * cannot be read afterwards. The `wp_untrash_post_status` filter gets it
     * as an argument; this applies it to this one post only.
     *
     * @param int $id View id.
     * @return \WP_Post|false|null The result of wp_untrash_post().
     */
    private function untrash(int $id)
    {
        $keep = static function ($new_status, $post_id, $previous_status) use ($id) {
            if ((int) $post_id !== $id || ! \is_string($previous_status) || '' === $previous_status) {
                return $new_status;
            }
            return $previous_status;
        };

        \add_filter('wp_untrash_post_status', $keep, 10, 3);
        $result = \wp_untrash_post($id);
        \remove_filter('wp_untrash_post_status', $keep, 10);

        return $result;
    }

    /**
     * POST /posts/{type}/{id}/duplicate — copy a view, meta and all.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function duplicate_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $new_id = ViewStore::instance()->copy($post);

        if (\is_wp_error($new_id)) {
            return new WP_REST_Response(['message' => $new_id->get_error_message()], 500);
        }

        return \rest_ensure_response(['id' => $new_id]);
    }

    /**
     * POST /posts/{type}/bulk — apply one action to several views at once.
     *
     * Every action here is one a single row can already be given from its own
     * menu; this is the same work done to a selection. Each id is checked
     * against the post type before anything happens to it, so an id from
     * somewhere else on the site cannot be trashed through this route.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function bulk_posts(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => \__('Unknown type.', 'eventful')], 404);
        }

        $action = \sanitize_key((string) $request->get_param('action'));
        $ids    = \array_map('intval', (array) $request->get_param('ids'));

        $allowed = ['trash', 'restore', 'delete', 'publish', 'draft', 'duplicate'];

        if (! \in_array($action, $allowed, true)) {
            return new WP_REST_Response(['message' => \__('Unknown action.', 'eventful')], 400);
        }
        if ('trash' === $action && ! EMPTY_TRASH_DAYS) {
            return $this->trash_off();
        }

        $done = 0;
        foreach ($ids as $id) {
            $post = \get_post($id);
            if (! $post || $post->post_type !== $cfg['post_type']) {
                continue;
            }

            switch ($action) {
                case 'trash':
                    \wp_trash_post($id);
                    break;
                case 'restore':
                    $this->untrash($id);
                    break;
                case 'delete':
                    \wp_delete_post($id, true);
                    break;
                case 'publish':
                case 'draft':
                    // Nothing to do if it is already there — and skipping the
                    // write keeps the modified date, which the list sorts on,
                    // from moving for a change that did not happen.
                    if ($post->post_status === $action) {
                        continue 2;
                    }
                    \wp_update_post(['ID' => $id, 'post_status' => $action]);
                    break;
                case 'duplicate':
                    if (\is_wp_error(ViewStore::instance()->copy($post))) {
                        continue 2;
                    }
                    break;
            }

            $done++;
        }

        return \rest_ensure_response(['action' => $action, 'affected' => $done]);
    }

    // ─── Preview ────────────────────────────────────────────────────────────

    /**
     * POST /preview/{type} — preview a layout that has not been saved yet.
     *
     * The values are parked under the same per-user transient the saved path
     * uses, with id 0 (Preview::UNSAVED_ID) standing for "the layout being
     * composed", and the preview screen renders from them. Nothing is created:
     * an auto-draft would leave a layout behind every time someone opened Add
     * New Layout, looked at the preview and closed the tab.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function preview_unsaved(WP_REST_Request $request): WP_REST_Response
    {
        $cfg = $this->type_config((string) $request['type']);
        if (! $cfg) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $layouts = $request->get_param('layouts');
        $options = $request->get_param('options');

        $store   = ViewStore::instance();
        $layouts = \is_array($layouts) ? $store->sanitize('layouts', $layouts) : [];
        $options = \is_array($options) ? $store->sanitize('options', $options) : [];
        $layouts = $store->normalize_layouts($layouts);

        $title = \sanitize_text_field((string) $request->get_param('title'));

        \set_transient(
            \ThemeAtelier\Eventful\Admin\Preview\Preview::draft_key(\ThemeAtelier\Eventful\Admin\Preview\Preview::UNSAVED_ID, \get_current_user_id()),
            ['layouts' => $layouts, 'options' => $options, 'title' => $title],
            self::PREVIEW_TTL
        );

        return \rest_ensure_response([
            'parked'      => true,
            'preview_url' => \ThemeAtelier\Eventful\Admin\Preview\Preview::preview_url(\ThemeAtelier\Eventful\Admin\Preview\Preview::UNSAVED_ID),
        ]);
    }

    /**
     * POST /posts/{type}/{id}/preview — park the editor's current, unsaved
     * state where the preview screen can pick it up, and say where that is.
     *
     * The preview itself is a document of its own, loaded in an iframe (and
     * openable in a tab), not an HTML fragment injected into the admin page.
     * That is what makes it a preview rather than an outline: the layout's own
     * scripts run, its stylesheet is not competing with the admin's, and the
     * markup is laid out at a real viewport width instead of whatever is left
     * beside the sidebar. A fragment could never do the first of those — markup
     * assigned through innerHTML does not execute the script tags in it, so the
     * carousel, accordion, popup and filter bar all stayed inert.
     *
     * Nothing is persisted to the layout: the values go into a short-lived,
     * per-user transient and the preview screen reads them from there.
     *
     * @param WP_REST_Request $request The request.
     * @return WP_REST_Response
     */
    public function preview_post(WP_REST_Request $request): WP_REST_Response
    {
        $cfg  = $this->type_config((string) $request['type']);
        $id   = (int) $request['id'];
        $post = \get_post($id);

        if (! $cfg || ! $post || $post->post_type !== $cfg['post_type']) {
            return new WP_REST_Response(['message' => \__('Not found.', 'eventful')], 404);
        }

        $layouts = $request->get_param('layouts');
        $options = $request->get_param('options');

        $store   = ViewStore::instance();
        $layouts = \is_array($layouts) ? $store->sanitize('layouts', $layouts) : [];
        $options = \is_array($options) ? $store->sanitize('options', $options) : [];

        $layouts = $store->normalize_layouts($layouts);

        // Parked for the preview screen, so both the pane and "open in a new
        // tab" show what the editor is showing rather than what was last saved.
        // Short-lived on purpose: it is a scratch copy of one editing session,
        // not a second place a layout is stored.
        \set_transient(
            \ThemeAtelier\Eventful\Admin\Preview\Preview::draft_key($id, \get_current_user_id()),
            ['layouts' => $layouts, 'options' => $options],
            self::PREVIEW_TTL
        );

        return \rest_ensure_response([
            'parked'      => true,
            // Returned so the caller need not have loaded the layout to know
            // where its preview is. Stable for a given layout.
            'preview_url' => \ThemeAtelier\Eventful\Admin\Preview\Preview::preview_url($id),
        ]);
    }
}
