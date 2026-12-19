=== Royal Draft Publisher ===
Contributors: royaltechnologies
Tags: rest api, draft, publishing, api key
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 26.12.19.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Private REST API for creating WordPress draft or scheduled posts and uploading images with a scoped API key.

== Description ==

Royal Draft Publisher lets an authorized external tool create and update **draft** or **scheduled** posts and upload images through the WordPress REST API, without a browser login.

Security by design:

* Configurable post mode: allow **Draft only** (default), **Schedule only** (`future` status), or **Draft & Schedule (Both)** from Settings.
* Never publishes immediately and never deletes: `publish`, `private`, `pending`, and `trash` statuses are always rejected, and scheduled (`future`) posts strictly require a `post_date` at least 2 minutes in the future so WordPress can never auto-publish them on creation.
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
* Built-in GitHub Releases auto-updater keeps WordPress installations up to date from `Royal-Technologies/royal-draft-publisher`.

SEO fields (SEO title, meta description, focus keyword) are written when Rank Math or Yoast SEO is active. If neither is detected, the API returns a warning instead of pretending they were saved.

== Installation ==

1. Upload the plugin ZIP in Plugins > Add New > Upload Plugin, then activate it.
2. Create a dedicated Editor user for API drafts (recommended).
3. Go to Settings > Royal Draft Publisher, choose that Editor as the draft author, and save.
4. Click "Generate API key" and copy the key immediately from the popup. It is shown only once.
5. Paste the key into your tool's secure connect page. Never send it in chat or email.

== API ==

Base: `/wp-json/royal-draft/v1/`

Send the key as `X-RDP-API-Key: <key>` or `Authorization: Bearer <key>`.

* `GET /ping` — verify key, site, author, allowed post mode (`draft`, `future`, `both`), allowed custom taxonomies (`allowed_taxonomies`), schedule rule status, SEO plugin, image limit, and hourly rate-limit quota (`rate_limit_per_hour`, `rate_limit_used`, `rate_limit_remaining`, `retry_after_seconds`).
* `GET /categories` — list existing categories.
* `GET /check-slug?slug=...` — check whether a slug is already used.
* `POST /media` — multipart upload, field `file`; optional `alt_text`, `title`, `caption`, `purpose` (`featured` or `inline`), `client_request_id`.
* `POST /posts` — JSON: `title`, `content`, `slug`, `category_slugs`, `client_request_id` required; optional `status` (`draft` or `future` when permitted by Settings), `post_date` (`Y-m-d H:i:s` in site timezone), `excerpt`, `tags`, `taxonomies` (object mapping enabled taxonomy slug to array of existing term slugs) or `<taxonomy>_slugs` shortcuts (e.g. `language_slugs`), `featured_media_id`, `seo_title`, `meta_description`, `focus_keyword`.
* `GET /posts/{id}` — draft/post summary for verification.
* `POST /posts/{id}` — update a post in an allowed status (`draft` and/or `future` per Settings), including optional `taxonomies` or `<taxonomy>_slugs` for enabled custom taxonomies (pass `[]` to clear terms for that taxonomy). Published posts can never be changed.

`client_request_id` makes retries safe: repeating a create request with the same ID returns the original draft instead of creating a duplicate.

== Frequently Asked Questions ==

= Can the API publish a post immediately? =

No. By default the API is Draft-Only. Even if you enable Schedule-Only or Draft & Schedule mode in Settings, the API only permits `draft` or `future` (scheduled at least 2 minutes ahead in site time) and never permits `publish` or immediate publishing.

= What happens if the key leaks? =

Go to Settings > Royal Draft Publisher and delete or rotate the key. The old key stops working immediately. The key could only create/update drafts and upload images; it cannot publish, delete, or change site settings.

= Why do I get an HTTPS error? =

The API only works over HTTPS. Make sure the site URL uses https:// and the certificate is valid.

= Why do I get a filename conflict? =

An image with the exact same filename already exists. The plugin never renames uploads silently, so featured image filenames stay exactly equal to the post slug.

== Changelog ==

= 26.12.19.1 =
* Feature: Added Allowed custom taxonomies checkboxes in Settings > Royal Draft Publisher so site admins can opt in to which custom post taxonomies (e.g. `language` or other custom taxonomies registered for `post`) may be changed via the REST API. Built-in `category`, `post_tag`, `post_format`, and internal `post_translations` remain excluded.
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
* Feature: Modernized Settings > Royal Draft Publisher UI with same-page AJAX actions, SweetAlert2 progress & one-time API key reveal popups, one-click Delete API key, Clear log, and GitHub Releases auto-updater.
* Fix: Prevented `rest_send_allow_header()` from counting single REST requests multiple times against rate limits, switched hourly budget to fixed UTC hour buckets, added `wp_slash()` before post/media/meta writes, disallowed dots in media filename stems, and improved attachment filename conflict queries.

= 1.0.0 =
* First release: draft-only post creation/update, image upload, slug/category checks, Rank Math and Yoast SEO fields, hashed API key with rate limiting and request log.
