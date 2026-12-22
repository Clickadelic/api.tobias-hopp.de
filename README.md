# api.tobias-hopp.de

Personal REST API of Tobias Hopp — powered by Laravel.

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
