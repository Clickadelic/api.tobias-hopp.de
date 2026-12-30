# api.tobias-hopp.de

Personal REST API of Tobias Hopp — powered by Laravel.

<!-- app-version: 1.0.0 -->
<!-- version-badge:start -->
![Version](https://img.shields.io/badge/version-v1.0.0-blue)
<!-- version-badge:end -->

## Production version

Change the version in the `app-version` marker above (without a leading `v`).
Run `node scripts/version.mjs install-hook` once per clone. The pre-commit hook
copies that version to `VERSION`, updates the badge, and stages both files.
Commit and push to `prod` as usual. The installer will not overwrite an
existing pre-commit hook.

## Features

- Registration and login via Laravel Sanctum
- Profile image upload
- Seasonal Unsplash image collections
- Custom Unsplash image collections via collection-id
- Nextcloud uptime monitor
- Trello-like Todo-boards with Workspaces and Teams
- Categories for content
- Contact submission-management
- Personal quote collections with public API access
- Pageview analytics with an admin-only report
- AI-Agent **Toby** Endpoints
- user management for admins

## Auth endpoints

- /api/auth/login
- /api/auth/registration
- /api/auth/password-reset

## Content endpoints

- /api/v1/monitor/nextcloud
- /api/v1/teams
- /api/v1/workspaces
- /api/v1/cards
- /api/v1/users

## Analytics

`POST /api/v1/track` accepts a `pageview` event with an HTTP(S) `url` and
optional `referrer`. The configured sites default to `tobias-hopp.de` and
`rezeptbuch.tobias-hopp.de`. Pageviews from `www.tobias-hopp.de` are reported
under `tobias-hopp.de`. Override the configured sites with a comma-separated
`ANALYTICS_SITES` environment variable. If adding another domain, also add its
origin to `config/cors.php`. The public endpoint is rate-limited; domain and
Origin checks are not authentication and requests can be forged.

The API stores the site, URL path, referrer hostname, time and a daily,
per-site HMAC pseudonym derived from the IP address and user agent using
`APP_KEY`. It does not store raw IP addresses, raw user agents, URL query
strings or fragments in the analytics table. Different people sharing a
network and browser may be counted as one visitor; the same person on
different days is counted again. `GET /api/v1/analytics` requires a verified
admin and supports `site` and `days` (7, 30 or 90). Its `visitor_days` field
is the sum of daily estimates, not unique visitors across the whole period.

Run migrations when deploying. Records older than 12 months are removed by
the scheduled `analytics:prune` command. Configure the host to run Laravel's
scheduler every minute, or this deletion will not happen automatically:

```
* * * * * cd /path/to/api && php artisan schedule:run >> /dev/null 2>&1
```

The tracker in the sibling analytics project sends an initial pageview; deploy
it separately and include it on each site only when appropriate for that
site's consent and privacy requirements:

```html
<script defer src="https://analytics.tobias-hopp.de/tracker.js"></script>
```

It does not track SPA navigation or
API requests. Pseudonymous analytics still processes IP addresses and may
require consent or other legal safeguards. URL paths can themselves contain
personal data; avoid tracking sensitive paths. Web server, proxy and application
logs or backups can retain data independently and need their own retention
configuration.

## Quotes

Verified users manage their own quotes using `GET/PUT /api/v1/me/quote-handle`
and the authenticated CRUD endpoints `/api/v1/me/quotes` and
`/api/v1/me/quotes/{id}`. Set a unique public handle before creating quotes.
Handles use 3–50 lowercase letters, digits and single hyphens. Changing a
handle invalidates its previous public URLs.

Quotes contain `text` (required, up to 5,000 characters) and `author`
(optional, up to 255 characters). Quotes are publicly readable without
authentication at `GET /api/v1/quotes/{handle}`. This endpoint returns the
standard paginator with `data`, top-level pagination fields and `links`.
Use `page` and `per_page` to navigate; the default page size is 10 and is
clamped to 1–50. An empty collection returns an empty `data` array.
`GET /api/v1/quotes/{handle}/random` returns one random quote, or 404 when
the collection is empty or the handle does not exist. Public endpoints are
rate-limited.

## Pinned board

Verified users can list all boards available through their team memberships with
`GET /api/v1/boards`. `GET /api/v1/me/pinned-board` returns `{ "board_id": null }`
or the saved board UUID. Use `PUT /api/v1/me/pinned-board` with the same shape
to select an accessible board or clear the preference. The preference is
account-specific, and is cleared if the board is deleted. If team access is
revoked, the saved ID remains clearable but the board is no longer listed or
accessible.

For more information, methods and endpoints visit the documentation: https://api.tobias-hopp.de/docs
