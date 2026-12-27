=== Royal Publisher ===
Contributors: royaltechnologies
Tags: rest api, draft, publishing, api key
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 26.12.27.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Private REST API for creating and editing WordPress posts (draft, scheduled, or published when enabled) and uploading images with a scoped API key.

== Description ==

Royal Publisher lets an authorized external tool create and update **draft**, **scheduled**, or (when explicitly enabled) **published** items across selected post types, and upload images through the WordPress REST API without a browser login.

Security by design:

* Configurable post types: select one or multiple post types (`post`, `page`, and any registered public/UI custom post type) via checkboxes in Settings, plus choose a Default post type. Only enabled post types can be created, checked, read, or updated via the API key, and author capabilities plus custom taxonomies adapt dynamically.
* Configurable allowed post statuses: multi-select **Draft**, **Schedule (`future`)**, and **Publish (`publish`, opt-in with security warning)** via checkboxes, plus choose a **Default post status**. `private`, `pending`, and `trash` statuses are always blocked.
* Separate API permissions: toggle **Allow creating new items** (`POST /posts`), **Allow editing existing items** (`POST /posts/{id}`), and an opt-in **Allow editing already-published items** checkbox (disabled by default). No delete or trash endpoint exists.
* Scheduled (`future`) items strictly require a `post_date` at least 2 minutes in the future so WordPress can never auto-publish them on creation. Explicit `publish` requests with a future `post_date` (> 2 min ahead) are rejected with HTTP `422`.
* Optional automatic schedule date rule: set a First schedule date & time and Days between posts (1–30); each new post receives the next slot unless an explicit `post_date` is sent in the API request.
* The API key is shown once; only a SHA-256 hash is stored.
* HTTPS is required. The key is sent in a header, never in the URL.
* Failed attempts are rate limited per IP; overall valid API usage is configurable per UTC hour (10–5000 requests/hour, default 120) with live usage display and one-click manual counter reset in Settings.
* Posts are created as one fixed author user (a dedicated Editor is recommended; Schedule/Both modes verify `publish_posts` capability).
* Categories must already exist; tags may be created.
* Optional custom post taxonomies (such as `language`) are opt-in via checkboxes in Settings and only accept existing term slugs (never auto-created).
* Featured image filename must exactly match the post slug.
* Image uploads are JPG, PNG or WebP only, with a size limit, and an existing filename is a conflict instead of a silent rename.
* A request log records time, action, result and object ID — never the key or post content.
* Revoking/deleting the key, disabling the API, or deactivating the plugin stops access immediately.
* Built-in GitHub Releases auto-updater keeps WordPress installations up to date from `Royal-Technologies/royal-publisher`.

SEO fields (SEO title, meta description, focus keyword) are written when Rank Math or Yoast SEO is active. If neither is detected, the API returns a warning instead of pretending they were saved.

== Installation ==

1. Upload the plugin ZIP in Plugins > Add New > Upload Plugin, then activate it.
2. Create a dedicated Editor user for API drafts (recommended).
3. Go to Settings > Royal Publisher, choose that Editor as the draft author, and save.
4. Click "Generate API key" and copy the key immediately from the popup. It is shown only once.
5. Paste the key into your tool's secure connect page. Never send it in chat or email.

== API ==

Base: `/wp-json/royal-publisher/v1/`

Send the key as `X-RPUB-API-Key: <key>` or `Authorization: Bearer <key>`.

* `GET /ping` — verify key, site, author, enabled post types (`allowed_post_types`, `post_types` with `page_templates`, default `post_type`, `post_type_label`, `post_type_available`, `supports_categories`, `supports_tags`), allowed post statuses (`allowed_statuses`, `default_status`, legacy `post_mode`), API permissions (`allow_create`, `allow_edit`, `allow_edit_published`, `allow_page_template`), menu management (`menu_management`, `allow_menu_management`, `allowed_menus`, `allowed_menu_locations`), managed taxonomy whitelist (`allow_taxonomy_management`, `allowed_managed_taxonomies`), Elementor discovery (`allow_elementor_discovery`, `elementor_active`), allowed custom taxonomies (`allowed_taxonomies`), allowed custom meta keys (`allowed_read_meta_keys`, `allowed_write_meta_keys`, `meta_max_length`), schedule rule status, SEO plugin, image limit, and hourly rate-limit quota (`rate_limit_per_hour`, `rate_limit_used`, `rate_limit_remaining`, `retry_after_seconds`).
* `GET /categories` — list existing categories.
* `GET /items?post_type=...&status=publish&page=1&per_page=100` - paginated list of items for an enabled post type (`per_page` max 200, default 100; `status` defaults to `publish`, supports `publish`, `draft`, `future`, `pending`). Returns `items` (`id`, `post_type`, `title`, `slug`, `status`, `link`, `edit_link`, `featured_media_id`, `featured_image_url`, `page_template`, and whitelisted `meta`) plus `total`, `total_pages`, `page`, and `per_page`.
* `GET /check-slug?slug=...&post_type=...` — check whether a slug is already used within an enabled post type (or across all enabled post types when `post_type` is omitted).
* `POST /media` — multipart upload, field `file`; optional `alt_text`, `title`, `caption`, `purpose` (`featured` or `inline`), `client_request_id`.
* `POST /terms` — create a taxonomy term (requires **Allow creating new categories & taxonomy terms**): `name` required, `taxonomy` (defaults to `category`; supports `category`, `post_tag`, and enabled custom taxonomies), optional `slug`, `parent` (term ID or slug for hierarchical taxonomies), `description`. Idempotent by slug.
* `POST /posts` — JSON (requires **Allow creating new items**): `title`, `content`, `slug`, `client_request_id` required (`category_slugs` required when the target post type supports built-in `category`); optional `post_type` (must be enabled in Settings; defaults to the configured Default post type), `status` (`draft`, `future`, or `publish` when enabled in Settings; defaults to Default post status), `post_date` (`Y-m-d H:i:s` in site timezone), `excerpt`, `tags` (when supported), `taxonomies` (object mapping enabled taxonomy slug to array of existing term slugs) or `<taxonomy>_slugs` shortcuts (e.g. `language_slugs`), `page_template` (requires **Allow setting page template**; accepts `default` or registered templates for the target post type), `meta_fields` (whitelisted writable meta keys, validated atomically before insert with HTTP `422` and `rejected_keys`; writing `_elementor_*` meta clears and regenerates Elementor post CSS and returns `elementor_css`), `featured_media_id`, `seo_title`, `meta_description`, `focus_keyword`.
* `GET /posts/{id}` - draft/post summary for verification (scoped to enabled post types, including `page_template` and whitelisted `meta`).
* `POST /posts/{id}` - update an item of an enabled post type (requires **Allow editing existing items**; updating live `publish` items requires **Allow editing already-published items**), including optional `page_template` (requires **Allow setting page template**), optional `taxonomies` or `<taxonomy>_slugs` for enabled custom taxonomies (pass `[]` to clear terms for that taxonomy), and optional `meta_fields` object containing only whitelisted writable meta keys (non-whitelisted or blocked keys such as `_wp_page_template` are rejected atomically with HTTP `422` and `rejected_keys`). Changing an item's `post_type` is rejected. Booleans passed in `meta_fields` are stored as `'1'` / `'0'`. Developers can extend or lock down meta access using `rpub_allowed_read_meta_keys`, `rpub_allowed_write_meta_keys`, `rpub_blocked_meta_keys`, `rpub_sanitize_meta_value`, and `rpub_format_meta_value`.
* `GET /menus` — list navigation menus (`id`, `name`, `slug`, `locations[]`, `item_count`). Requires **Allow menu management**.
* `GET /menus/{menu_id}/items` — list items for a menu including `id`, `title`, `url`, `parent_id`, `menu_order`, `object_type`, `object_id`, `type`, `css_classes[]`, `target`, `attr_title`, `description`, `design`, `dropdown_width`, `dropdown_height`, `dropdown_padding`, `html_block_id`, and `mega_menu` (`enabled`, `columns`, `layout`, and detected theme `meta` including `_menu_item_design`, `_menu_item_width`, `_menu_item_height`, `_menu_item_padding`, `_menu_item_block`). Requires **Allow menu management**.
* `POST /menus/{menu_id}/items` — create a menu item with `url` or `object_type` + `object_id`, optional `title`, `parent_id`, `menu_order`, `css_classes[]`, `target`, `attr_title`, `description`, `design` (or alias `dropdown_design`: `default`, `full-width`, `full-height`, `set-sizes`/`sized`, `aside`), `dropdown_width`, `dropdown_height`, `dropdown_padding`, `html_block_id`, `mega_menu` (`enabled`, `columns`, `layout`), and idempotent `client_request_id`. Setting `mega_menu.enabled: true` automatically sets `_menu_item_design` to `full-width` (or `mega_menu.layout`) when no explicit `design` is supplied. Requires **Allow menu management**.
* `POST /menus/{menu_id}/items/{item_id}` — update any field of an existing menu item (including theme dropdown fields `design`/`dropdown_design`, `dropdown_width`, `dropdown_height`, `dropdown_padding`, and `html_block_id`) and return the full updated item. Sending only unknown fields returns HTTP `422` listing `accepted_fields` and `unknown_fields`. Requires **Allow menu management**.
* `DELETE /menus/{menu_id}/items/{item_id}` (or `POST /menus/{menu_id}/items/{item_id}/delete`) — delete a `nav_menu_item` only (never deletes the linked page, post, product, or taxonomy term). Requires **Allow menu management**.
* `GET /taxonomies/{taxonomy}/terms` — list terms (`id`, `name`, `slug`, `parent_id`, `count`, `link`, `description`) for a whitelisted taxonomy (e.g. `product_cat`). Requires **Allow taxonomy term management** and taxonomy whitelist entry.
* `POST /taxonomies/{taxonomy}/terms` — create a term (`name`, optional `slug`, `parent_id`, `description`, idempotent `client_request_id`) in a whitelisted taxonomy and return the term with `link`. Requires **Allow taxonomy term management** and taxonomy whitelist entry.
* `GET /elementor/widgets` — read-only discovery of registered Elementor and addon widgets. Returns lightweight metadata (`widget_type`, `title`, `categories[]`, `icon`) by default with pagination (`page`, `limit`/`per_page`, `total`, `total_pages`, `has_more`, `controls_included`). Supports `search` (or `q`, matched against widget name, title, and categories), `category`, and comma-separated `widget` (or `widget_type`). Widget `controls` (with `name`, `type`, `label`, `default`, `options`, and repeater `fields`) are loaded only when `controls=1`/`include_controls=1` or when filtering specific `widget`/`widget_type` values (max 25 widgets per request with controls enabled). Large `font`/`icons`/`icon` option lists are skipped to prevent memory exhaustion. Requires **Allow Elementor widget discovery**.

`client_request_id` makes retries safe: repeating a create request with the same ID returns the original draft instead of creating a duplicate.

== Frequently Asked Questions ==

= Can the API publish a post immediately? =

No by default — the plugin starts in Draft-Only mode. Site administrators can opt in to **Schedule (`future`)** and/or **Publish (`publish`)** statuses and **Allow editing already-published items** from Settings > Royal Publisher. `private`, `pending`, and `trash`/delete actions are always blocked.

= What happens if the key leaks? =

Go to Settings > Royal Publisher and delete or rotate the key. The old key stops working immediately. The key could only create/update drafts and upload images; it cannot publish, delete, or change site settings.

= Why do I get an HTTPS error? =

The API only works over HTTPS. Make sure the site URL uses https:// and the certificate is valid.

= Why do I get a filename conflict? =

An image with the exact same filename already exists. The plugin never renames uploads silently, so featured image filenames stay exactly equal to the post slug.

== Changelog ==

= 26.12.27.7 =
* Feature: Added opt-in **Enable public API Docs page** toggle (default off) serving a clean, standalone, responsive, `noindex` API Rules & Reference page at `/?rpub_api_docs=1` (returns HTTP `404` when disabled). Never exposes API keys, key prefixes, author details, activity logs, or site-specific scope settings.
* Feature: Added a live **Public Link** bar inside the **API Docs** tab with one-click Copy Link and Open Page controls (synced live via AJAX when saving Settings).
* Improvement: Refactored API Docs rules, endpoints, cURL examples, and status codes into shared helpers so the admin tab and public page stay strictly in sync.

= 26.12.27.6 =
* Feature: Added theme mega menu dropdown fields on `POST /menus/{menu_id}/items`, `POST /menus/{menu_id}/items/{item_id}`, and `GET /menus/{menu_id}/items`: `design` (and alias `dropdown_design`: `default`, `full-width`, `full-height`, `set-sizes`/`sized`, `aside`), `dropdown_width`, `dropdown_height`, `dropdown_padding` (preserving explicit `0`), and `html_block_id`, saved to `_menu_item_design`, `_menu_item_width`, `_menu_item_height`, `_menu_item_padding`, and `_menu_item_block`. When `mega_menu.enabled` is `true` and no explicit `design` is supplied, `_menu_item_design` is automatically set to `full-width` (or the validated `mega_menu.layout`).
* Fix: Exposed theme mega menu `_menu_item_*` meta keys inside `mega_menu.meta` while keeping WordPress core `_menu_item_*` keys excluded.
* Improvement: Menu item update now returns `unknown_fields` and `accepted_fields` in HTTP `422` `rpub_nothing_to_update` errors (and `ignored_unknown_fields` when mixed with valid fields).
* Fix: Hardened legacy `rdp_settings` migration when `rpub_settings` is empty or non-array, and preserved unavailable custom post type entries when generating/rotating an API key.
* Improvement: Made `GET /elementor/widgets?widget=...` matching case-insensitive across both widget name and registered slug.

= 26.12.27.5 =
* Feature: Added a dedicated **API Docs** tab (`?page=royal-publisher&tab=api`) between Activity and About displaying the live REST API base URL and authentication headers, active site limits and scope badges, core security and validation rules, a complete 17-endpoint reference table with live enabled/disabled status (including `meta_fields` on `POST /posts`, Elementor CSS regeneration, and paginated `GET /elementor/widgets`), copyable cURL examples, response envelopes, developer hooks, and HTTP status codes.
* Improvement: Enabled instant client-side switching and URL sync for the new **API Docs** tab plus reusable `data-copy-target` clipboard copy buttons.

= 26.12.27.4 =
* Fix: Prevented memory exhaustion (500 OOM) on `GET /elementor/widgets` by returning lightweight widget metadata (`widget_type`, `title`, `categories`, `icon`) by default without loading controls, adding pagination (`page`, `limit`/`per_page`, `total`, `total_pages`, `has_more`), matching `search` across widget names, titles, and categories, loading `controls` only when `controls=1`/`include_controls=1` or `widget`/`widget_type` is given (capped at 25 widgets per request), and skipping large `font`/`icons`/`icon` option arrays.
* Feature: Added `meta_fields` support on `POST /posts` (validated atomically before insert with `422` and `rejected_keys`, returning `meta_updated`), sharing the same helper as `POST /posts/{id}`.
* Feature: Automatically clears Elementor post caches (`_elementor_css` and `_elementor_element_cache`) and regenerates the post CSS file when any `_elementor_*` meta key is written via `POST /posts` or `POST /posts/{id}`, returning status in `elementor_css`.
* Improvement: Added one-time migration of non-key settings from legacy `rdp_settings` to `rpub_settings` when `rpub_settings` does not yet exist, preserving configured scopes and whitelists on upgrade from Royal Draft Publisher without reactivating legacy API keys.

= 26.12.27.3 =
* Change: Renamed plugin and full slug from **Royal Draft Publisher** (`royal-draft-publisher`) to **Royal Publisher** (`royal-publisher`), including REST namespace (`/wp-json/royal-publisher/v1/`), auth header (`X-RPUB-API-Key`), options/hooks/prefixes (`rpub_`, `RPUB_`, `rpub-`), main plugin file (`royal-publisher.php`), update manifest (`royal-publisher.json`), release archive (`royal-publisher.zip`), and GitHub repository (`Royal-Technologies/royal-publisher`).
* Feature: Added opt-in **Allow menu management** toggle (default off) and REST routes `GET /menus`, `GET /menus/{menu_id}/items`, `POST /menus/{menu_id}/items` (idempotent `client_request_id`, `mega_menu` support), `POST /menus/{menu_id}/items/{item_id}`, and `DELETE /menus/{menu_id}/items/{item_id}` (or `POST .../delete`), strictly deleting only `nav_menu_item` records and never linked pages, posts, products, or terms.
* Feature: Added opt-in **Allow taxonomy term management** toggle (default off) with a dedicated **Managed taxonomy whitelist** (including `product_cat`, `product_tag`, `category`, `post_tag`, and other registered public/UI taxonomies) and REST routes `GET /taxonomies/{taxonomy}/terms` and `POST /taxonomies/{taxonomy}/terms` (idempotent `client_request_id` and slug lookup, returning `link`).
* Feature: Added opt-in read-only **Allow Elementor widget discovery** toggle (default off) and `GET /elementor/widgets` endpoint returning registered Elementor and addon widgets (`widget_type`, `title`, `categories`, `icon`, and `controls` with `name`, `type`, `label`, `default`, `options`, and repeater `fields`).
* Improvement: Extended `GET /ping` to report `menu_management` / `allow_menu_management`, `allowed_menus`, `allowed_menu_locations`, `allow_taxonomy_management`, `allowed_managed_taxonomies`, `allow_elementor_discovery`, and `elementor_active` alongside existing meta key and `meta_max_length` fields.

= 26.12.27.2 =
* Feature: Added opt-in **Allow setting page template** toggle (default off) and dedicated `page_template` parameter on `POST /posts` and `POST /posts/{id}`, strictly validated against `default` and registered templates for the target post type (including Elementor templates such as `elementor_canvas` and `elementor_header_footer`) and saved via WordPress core. `_wp_page_template` remains blocked in raw `meta_fields`.
* Improvement: Exposed `page_template` in post summaries and `GET /items`, and exposed `allow_page_template` plus per-post-type `page_templates` in `GET /ping`.
* Improvement: Added an inline warning when Settings save skips protected/blocked or invalid meta keys, including a hint to use `page_template` instead of `_wp_page_template`.

= 26.12.27.1 =
* Improvement: Split `royal-publisher.php` (~5,200 lines) into 7 focused trait files under `includes/` (`trait-settings.php`, `trait-admin-page.php`, `trait-admin-actions.php`, `trait-auth.php`, `trait-routes.php`, `trait-content.php`, `trait-posts.php`), leaving a 98-line bootstrap file with no behavioral changes.

= 26.12.27 =
* Feature: Added configurable **Max meta string length** option (`1,000`–`200,000` chars, default `10,000`) to support large JSON payloads such as Elementor `_elementor_data`.
* Feature: Added opt-in **Allow creating new categories & taxonomy terms** option, new `POST /terms` endpoint (`category`, `post_tag`, and enabled custom taxonomies, idempotent by slug), and auto-creation of missing category/allowed taxonomy slugs on `POST /posts` and `POST /posts/{id}`.
* Feature: Added opt-in **Allow raw HTML, `<style>` & `<script>` in content/meta** toggle for trusted keys (requires an author with `unfiltered_html`) to bypass `wp_kses_post()` and preserve raw HTML/CSS/JS in content and whitelisted meta strings.
* Feature: Added opt-in **Relax featured image filename check** toggle to remove the exact post-slug filename match requirement while keeping MIME validation and duplicate filename conflicts enforced.
* Improvement: Exposed `meta_max_length`, `auto_create_terms`, `allow_raw_html`, `raw_html_active`, and `relax_featured_filename` in `GET /ping`.

= 26.12.26.1 =
* Improvement: Enabled instant client-side tab switching across **Dashboard**, **Settings**, **Activity**, and **About** without full page reloads, synced with browser history/URL (`history.pushState` + Back/Forward support) while keeping direct links and no-JS fallback intact.

= 26.12.26 =
* Feature: Added a new default **Dashboard** tab (`options-general.php?page=royal-publisher`) with live KPI stat cards (API Status, Hourly Quota, Managed Content, Activity Health), dependency-free SVG charts (7-day API Activity stacked bar chart and Content by Status donut chart), Top API Actions bars, Content by Post Type breakdown table, Recent Activity preview, and Environment & Scope snapshot.
* Improvement: Moved the API Activity log into a dedicated **Activity** tab (`?page=royal-publisher&tab=activity`) displaying up to 50 logged events with client-side result-filter pills (All, Success, Warnings, Invalid Key), search box, live count badge on the tab, and clear log control.
* Improvement: Updated Plugins list action links to include `Dashboard`, `Settings` (`&tab=settings`), and `About` (`&tab=about`), and updated log-clear redirects to return to the Activity tab.

= 26.12.25 =
* Improvement: Moved the About page from a separate Settings submenu (`royal-publisher-about`) into an **About** tab inside **Settings > Royal Publisher** (`options-general.php?page=royal-publisher&tab=about`), updated the Plugins list `About` action link accordingly, and switched the About view to use the dynamic `RPUB_VERSION` constant.

= 26.12.24 =
* Improvement: Updated About page to use the centralized Royal Hub Showcase client with 24h caching, offline fallback, live stats (26+ plugins, 13+ Laravel suites), promo banner support, and updated brand hero layout.

= 26.12.21.4 =
* Feature: Added paginated `GET /items` endpoint (`post_type`, `status`, `page`, `per_page` max 200, default 100) scoped to enabled post types, ordered deterministically by ID ascending, returning `id`, `post_type`, `title`, `slug`, `status`, `link`, `edit_link`, `featured_media_id`, `featured_image_url`, and whitelisted `meta` plus `total`, `total_pages`, `page`, and `per_page`.
* Feature: Added generic opt-in **Allowed custom meta keys** settings (**Readable meta keys** and **Writable meta keys**, both empty by default) with WordPress filter hooks (`rpub_allowed_read_meta_keys`, `rpub_allowed_write_meta_keys`, `rpub_blocked_meta_keys`, `rpub_sanitize_meta_value`, `rpub_format_meta_value`). Core WordPress, plugin internal, and SEO keys are always blocked.
* Feature: Extended `POST /posts/{id}` to accept a `meta_fields` object for whitelisted writable keys (rejecting any non-whitelisted or blocked key atomically with HTTP `422` and `rejected_keys`), exposed whitelisted `meta` in post summaries (including `GET /posts/{id}`), and exposed configured meta key names in `GET /ping`.
* Fix: `POST /posts/{id}` now checks featured image filename matching only when `featured_media_id` or `slug` is being changed, so updating `meta_fields` or `excerpt` on legacy published items no longer fails on unrelated existing thumbnails. Meta-only updates also skip unnecessary `wp_update_post()` calls.
* Improvement: Added `GET /items` to the `Active Scope & Routes` sidebar reference card.

= 26.12.21.3 =
* Improvement: Redesigned the Settings > Royal Publisher layout with an asymmetric 2-column grid, a sticky right sidebar (`API Key & Endpoint` + a new live `Active Scope & Routes` summary card with endpoint cheat-sheet), compact 2-column scrollable grids for Allowed post types and Allowed custom taxonomies, a 3-column status grid, and paired rows for Default post type/status and image/rate limits.
* Improvement: Added a live selected-count pill, quick search filter (when more than 3 post types exist), and `Select all` / `Only post` actions for Allowed post types.
* Tweak: Removed the outdated Draft-Only Guarantee line from `AGENTS.md` to match the plugin's configurable opt-in status and edit permissions.

= 26.12.21.2 =
* Feature: Replaced the single Allowed post mode dropdown with multi-select **Allowed post statuses** checkboxes (`draft`, `future`, and opt-in `publish` with live-content security warning) plus a **Default post status** selector.
* Feature: Added separate **API permissions (Create & Edit)** checkboxes: **Allow creating new items** (`POST /posts`), **Allow editing existing items** (`POST /posts/{id}`), and opt-in **Allow editing already-published items** (disabled by default). No delete or trash endpoint exists.
* Fix: Built-in `post` and `page` labels (and the Hero KPI like `Post +4`) now strictly use English defaults wrapped in the `'royal-publisher'` text domain instead of leaking WordPress core's translated locale labels, and custom post type / taxonomy labels guard against leaking Bengali strings outside the plugin's `.po`/`.mo` files.
* Improvement: Exposed `allowed_statuses`, `default_status`, `allow_create`, `allow_edit`, and `allow_edit_published` in `GET /ping` while keeping `post_mode` synced for backwards compatibility.

= 26.12.21.1 =
* Feature: Upgraded Post type selection to multi-select **Allowed post types** checkboxes (highlighting Custom Post Types with a `Custom` badge) alongside a **Default post type** selector in Settings > Royal Publisher.
* Feature: Added optional `post_type` parameter on `POST /posts` and `GET /check-slug` (must be enabled in Settings; defaults to Default post type). `GET /posts/{id}` and `POST /posts/{id}` allow access to all enabled post types while blocking disabled types and rejecting `post_type` mismatches on update.
* Improvement: Author capability warnings/validation and Allowed custom taxonomies dynamically merge across all selected post types (showing applicable post type slugs per taxonomy when multiple types are enabled). `GET /ping` now returns `allowed_post_types` and `post_types` metadata.

= 26.12.21 =
* Feature: Added a Post type selector in Settings > Royal Publisher supporting `post`, `page`, and registered public/UI custom post types (internal/system types excluded). All REST API endpoints (`check-slug`, `POST /posts`, `GET /posts/{id}`, `POST /posts/{id}`) are strictly scoped to the configured post type.
* Improvement: Author capability validation (`edit_posts`/`publish_posts` equivalents for each post type) and Allowed custom taxonomies dynamically update when switching post types in Settings. Built-in `category_slugs` and `tags` become optional when the selected post type does not support them, and explicit non-empty values return HTTP `422`.
* Improvement: Exposed `post_type`, `post_type_label`, `post_type_available`, `supports_categories`, and `supports_tags` in `GET /ping`, added `post_type` to post summaries and slug checks, and added a Post Type KPI in the Settings hero banner.

= 26.12.19.1 =
* Feature: Added Allowed custom taxonomies checkboxes in Settings > Royal Publisher so site admins can opt in to which custom post taxonomies (e.g. `language` or other custom taxonomies registered for `post`) may be changed via the REST API. Built-in `category`, `post_tag`, `post_format`, and internal `post_translations` remain excluded.
* Feature: Added support for setting or replacing enabled custom taxonomy terms on `POST /posts` and `POST /posts/{id}` via `<taxonomy>_slugs` (such as `language_slugs: ["english"]` or `["bangla"]`) or `taxonomies` (such as `{"language": ["bangla"]}`). Existing term slugs are resolved to integer term IDs and assigned with `wp_set_post_terms()` (no auto-creation; pass `[]` on update to clear terms).
* Improvement: Exposed `allowed_taxonomies` in `GET /ping` and assigned custom taxonomy terms under `post.taxonomies` in post summaries.

= 26.12.19 =
* Feature: Made the hourly API request limit configurable in Settings (10–5000 requests per UTC hour, default 120) with a high-limit server-load notice above 600 req/hour and dynamic endpoint chip display.
* Feature: Added live current-hour usage display (`Used this hour: X / Y`) and a Reset counter action (AJAX + SweetAlert2 confirmation and `admin-post` fallback) that resets only the active API key's hourly budget without affecting per-IP failed-login locks, recording `reset_rate_limit` in the activity log.
* Improvement: Included `rate_limit_per_hour`, `rate_limit_used`, `rate_limit_remaining`, and `retry_after_seconds` in `GET /ping` responses, plus `rate_limit_per_hour`, `rate_limit_used`, and `retry_after` details in HTTP `429` rate-limit responses.

= 26.12.15 =
* Feature: Added configurable Allowed Post Mode in Settings (`Draft only`, `Schedule only`, or `Draft & Schedule`) with capability checks (`publish_posts` required for scheduling modes) and strict server-side status enforcement.
* Feature: Added optional `post_date` (`Y-m-d H:i:s` in site timezone) on `POST /posts` and `POST /posts/{id}`, plus automatic Schedule Date Rules (`Schedule date in drafts / posts` toggle, First schedule date & time, Days between posts 1–30, live next-slot preview, and queue reset option).
* Security: Enforced a minimum 120-second future buffer on `future` posts (with `post_date_gmt` and `edit_date` handling) so WordPress can never auto-publish a scheduled post immediately; rejected non-scalar `post_date`/`featured_media_id` inputs; and deferred advancing `schedule_next_date` until after `wp_insert_post()` succeeds.

= 26.12.07 =
* Feature: Modernized Settings > Royal Publisher UI with same-page AJAX actions, SweetAlert2 progress & one-time API key reveal popups, one-click Delete API key, Clear log, and GitHub Releases auto-updater.
* Fix: Prevented `rest_send_allow_header()` from counting single REST requests multiple times against rate limits, switched hourly budget to fixed UTC hour buckets, added `wp_slash()` before post/media/meta writes, disallowed dots in media filename stems, and improved attachment filename conflict queries.

= 1.0.0 =
* First release: draft-only post creation/update, image upload, slug/category checks, Rank Math and Yoast SEO fields, hashed API key with rate limiting and request log.
