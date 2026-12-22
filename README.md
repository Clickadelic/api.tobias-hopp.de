# api.tobias-hopp.de

Personal REST API of Tobias Hopp — powered by Laravel.

<!-- app-version: 1.0.0 -->
<!-- version-badge:start -->
![Version](https://img.shields.io/badge/version-v1.0.0-blue)
<!-- version-badge:end -->

<img src="/Screenshot.png" width="100%" height="auto" alt="Toby's Rest API" />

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

For more information, methods and endpoints visit the documentation: https://api.tobias-hopp.de/docs
