# api.tobias-hopp.de

Personal REST API of Tobias Hopp — powered by Laravel.

## Local Development Setup

### Requirements

- PHP 8.4
- Composer
- MySQL

### Install

```bash
composer install
cp .env.template .env
php artisan key:generate
php artisan migrate
```

### Running Tests

The test suite requires an `APP_KEY` to boot the application. It is
pre-configured in `phpunit.xml` for the test environment, so no `.env.testing`
is needed.

```bash
php artisan test
```

For the local Docker devstack, run tests in a disposable, network-isolated
container instead of the running development container. From the API directory:

```powershell
docker run --rm --network none `
  --mount "type=bind,source=$($PWD.Path),target=/app" `
  --mount "type=volume,source=devstacktobias-hoppde_devstack_api_vendor,target=/app/vendor" `
  --mount "type=tmpfs,destination=/app/storage/framework/testing" `
  --workdir /app --entrypoint php `
  -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e DB_URL= `
  devstacktobias-hoppde-api:latest artisan test --compact
```

Feature tests refuse to run unless the application uses the testing environment
and an in-memory SQLite database. This protects the development database from
database-refresh tests.

Administrators can open or close self-registration from the dashboard settings.
Registration defaults to open when the setting has not yet been saved; closing it
does not prevent administrators from creating users.

Administrators can also set up to 20 comma-separated Unsplash collection IDs
for dashboard backgrounds. These override the seasonal collections for the
dashboard; clearing the list restores seasonal defaults. Reload the dashboard
to see a newly selected background. Other Unsplash endpoints are unaffected.

### Profile images

Verified users can upload a JPEG, PNG, or WebP profile image of up to 2 MB.
Images are public; uploading another replaces the previous image. PHP's
`upload_max_filesize` must be at least `2M` and `post_max_size` must allow
the image plus multipart overhead. Apply the media UUID migration before use.

### Profile details

Verified users can update their name and up to 20 social links via
`PATCH /api/v1/me`. Each link has a custom `name` and an HTTP(S) `url`.
The request replaces the complete list; send an empty array to remove all links.
Social links and pending email are returned only to the account owner.

To request an email change, send `email` and `current_password` to
`POST /api/v1/me/email-change`. The existing email remains active until the
new address is confirmed using the emailed link. The link expires after one
hour and is invalidated by a new request or a password change. If the address
has been taken before confirmation, submit a new request with another address.
Mail delivery must be configured; if sending fails, retry the request.
Apply the profile details migration before using these features.

### Windows: SSL Certificate Fix

PHP on Windows ships without a CA bundle, which causes `cURL error 60` for
outbound HTTPS. Fix it once per machine:

1. Download the Mozilla CA bundle:
    ```powershell
    Invoke-WebRequest -Uri "https://curl.se/ca/cacert.pem" -OutFile "$env:USERPROFILE\scoop\apps\php84\current\cacert.pem"
    ```
2. Enable it in `php.ini` (find path with `php --ini`):
    ```ini
    curl.cainfo = "C:\path\to\cacert.pem"
    openssl.cafile = "C:\path\to\cacert.pem"
    ```

## Unsplash Image API

### Endpoints

| Method | URL                               | Description                                                           |
| ------ | --------------------------------- | --------------------------------------------------------------------- |
| GET    | `/api/v1/unsplash/image/general`  | Random photo from configured collections (redirect or JSON)           |
| GET    | `/api/v1/unsplash/image/seasonal` | Random photo for the current (or specified) season (redirect or JSON) |
| GET    | `/api/v1/unsplash/image/dashboard` | Dashboard-selected collections, or seasonal defaults (redirect or JSON) |

### Query Parameters

The general endpoint accepts:

- `collections=ID1,ID2` — comma-separated collection override
- `collection_ids[]=ID1` — array form
- `collection_id=ID1` — single ID

All three endpoints support:

- `response=redirect|json` — response mode (default: `redirect`)
- `variant=regular|full|raw|small|thumb` — image size variant
- `strategy=random|daily` — caching strategy
- `w`, `h`, `q`, `fit` — Unsplash image transform parameters

The seasonal and dashboard endpoints additionally accept:

- `season=spring|summer|autumn|winter|fall` — override auto-detected season

Dashboard collection IDs are managed by administrators through `GET` and
`PATCH /api/v1/dashboard-settings/unsplash-collections`.

### Required Environment Variables

```env
UNSPLASH_ACCESS_KEY=your_access_key
UNSPLASH_COLLECTION_SPRING_ID=collection_id
UNSPLASH_COLLECTION_SUMMER_ID=collection_id
UNSPLASH_COLLECTION_AUTUMN_ID=collection_id
UNSPLASH_COLLECTION_WINTER_ID=collection_id
```

Season detection uses the Northern Hemisphere calendar. The `Season` enum
(`App\Enums\Season`) resolves the collection ID automatically from config.
