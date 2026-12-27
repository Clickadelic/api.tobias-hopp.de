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
