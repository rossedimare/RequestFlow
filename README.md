# RequestFlow

[![tests](https://github.com/rossedimare/RequestFlow/actions/workflows/tests.yml/badge.svg)](https://github.com/rossedimare/RequestFlow/actions/workflows/tests.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

## 1. Overview & Live Demo

RequestFlow is a full-stack service request management application, built as a portfolio project. It combines a Laravel 13 backend with a React 19 and TypeScript frontend, connected through Inertia.js. Authenticated users submit, track and update internal business requests, monitor their budgets with a dashboard and exportable reports, and a central "My Applications" dashboard acts as the entry point to the available applications.

The project is covered by automated tests (Pest), static analysis and a GitHub Actions CI pipeline, and it runs in the cloud as a Docker image on Render with a Neon PostgreSQL database.

**Live demo:** <https://requestflow-fn05.onrender.com>

- Register with your own email address. New accounts must verify their email before they can use the app, so the verification link is sent to the address you provide. Password reset works the same way.
- The demo runs on Render's free plan, which spins the service down after a period of inactivity. The first request after a pause can take up to a minute while it wakes up.

## 2. Features

- **Request management**: create, view, edit and delete service requests with a title, description, status, priority and timestamps.
- **Optional budgets and currency conversion**: enter a budget in USD (from 0 to 999,999,999.99, with up to two decimal places) and optionally convert a positive amount to another currency using Frankfurter. The request details show the saved converted amount and exchange rate date.
- **Status and priority**: four statuses (open, in progress, resolved, closed) and four priorities (low, medium, high, urgent). New requests always start as open.
- **Search, filtering, sorting and pagination**: case-insensitive search in the title and description, filters for status and priority, sortable columns (title, status, priority, creator and creation date), 15 requests per page.
- **Budgets dashboard**: a separate Budgets application lists the requests with a USD budget above zero. It shows four KPIs (total budget, number of budgeted requests, active budget for open and in-progress requests, and average budget) and charts of the budget by status and by priority. Requests can be filtered by search text, status, priority, creation date range and minimum and maximum budget (all limits inclusive) and sorted by any column. The KPIs and charts always cover every filtered request, not just the current page.
- **CSV export, printable report and PDF**: Budgets can export every filtered request in the chosen order as a CSV file (semicolon-separated, UTF-8 with BOM, decimal point, no currency symbols). A report page shows the applied filters, KPIs, charts and the complete table, ready to print. The PDF is generated in the browser with jsPDF and jsPDF-AutoTable and downloaded directly from Budgets or from the report. If a title or the search text contains characters the bundled font cannot render (for example emoji), the app shows a warning and suggests using Print instead.
- **Authorization**: everyone signed in can view all requests and create new ones, but only a request's creator can edit or delete it. The server enforces this, and the Edit and Delete buttons are only shown to the creator.
- **Authentication**: registration, login, password reset and email verification through Laravel Fortify. The dashboard, the requests and Budgets require a verified email address. Unverified users can still update their profile, resend the verification email and delete their account.
- **Email changes**: changing the email address clears the verification and sends a new link. Each user can change their email at most 3 times per hour (name-only updates are never limited). If the email cannot be delivered, the profile is still saved and a warning is shown.
- **User settings**: profile, security (password) and appearance pages.
- **Application launcher**: the "My Applications" dashboard lists applications from a typed registry (`resources/js/config/applications.ts`), which currently contains RequestFlow and Budgets.

## 3. Screenshots

### My Applications

![My Applications dashboard](docs/screenshots/dashboard.png)

### Requests

![Requests list showing search, status and priority filters](docs/screenshots/requests.png)

### Request Details

![Request details showing the request description, status, priority and creator](docs/screenshots/request-details.png)

## 4. Tech Stack

| Layer               | Technology                                                              |
| ------------------- | ----------------------------------------------------------------------- |
| Backend             | PHP 8.4+, Laravel 13, Laravel Fortify                                   |
| Frontend            | React 19, TypeScript, Inertia.js 3, Tailwind CSS 4, Radix UI components |
| Routing bridge      | Laravel Wayfinder (generated, typed route helpers)                      |
| Build tooling       | Vite+, React Compiler                                                   |
| Database            | SQLite (local development and tests), PostgreSQL on Neon (production)   |
| Email               | Brevo transactional email HTTP API                                      |
| Exchange rates      | Frankfurter v2 HTTP API                                                 |
| PDF reports         | jsPDF and jsPDF-AutoTable (in the browser), Noto Sans font (SIL OFL)    |
| Testing and quality | Pest, PHPStan (Larastan, level 7), Pint                                 |
| CI                  | GitHub Actions                                                          |
| Deployment          | Docker (Apache + PHP 8.5) on Render                                     |

## 5. Architecture & Technical Decisions

- **Inertia instead of a separate API.** Controllers return Inertia responses and React renders the pages, so there is one codebase and one deployment. Wayfinder generates typed route helpers from the PHP routes, so the frontend never hardcodes URLs.
- **Validation and authorization live on the server.** Form Requests validate input (rules shared between create and update), a policy decides who can edit or delete a request, and status and priority are backed enums. The creator (`user_id`) is set from the signed-in user and is never mass-assignable. If a creator deletes their account, their requests stay visible but become read-only.
- **Portable search.** The search compares `LOWER()` on both sides and escapes `LIKE` wildcards, so it behaves the same on SQLite (development and tests) and PostgreSQL (production).
- **Email through Brevo's HTTP API, with no extra package.** A small custom Symfony mail transport uses Laravel's HTTP client. Some hosting plans block outbound SMTP, which is why it uses HTTP. The transport:
    - requires an exact `201` response with a message id, and never follows redirects;
    - reports every failure as a `TransportException` whose message never contains the API key or any email content.
- **Currency conversion.** `FrankfurterService` uses Laravel's HTTP client to fetch supported currencies and exchange rates. The valid currency list is cached for 24 hours; failed or malformed responses are not cached. The server validates new target currencies against that list, validates the rate and date, and checks that the converted amount fits the database column. The original USD amount, target currency, converted amount and exchange rate date are stored on the request. Editing a request with a positive budget and a selected currency prompts for confirmation before attempting to refresh the conversion.
- **Budgets share one query.** A budget is a service request with `amount_usd` above zero. A single filtered query feeds the dashboard, the CSV export and the report, so they always agree, and the KPIs and chart totals are computed in the database over the whole filtered set. `IndexBudgetRequest` validates the filters (whitelisted sort column and direction, amounts with at most two decimal places, an end date not before the start date), and the Budgets routes require a signed-in user with a verified email address. Sorting is shared with the requests list through `ServiceRequestOrdering`: statuses and priorities follow their natural order instead of the alphabet, titles and creator names ignore letter case, and ties are broken by id so a row is never repeated or skipped between pages.
- **Exports and the report endpoint.**
    - The CSV is streamed row by row, so a large export is not loaded into memory. It uses a semicolon separator, a UTF-8 BOM, a decimal point and no currency symbols. A title that a spreadsheet could run as a formula (for example one starting with `=`, `+`, `-` or `@`) is prefixed with an apostrophe.
    - `GET /budgets/report` returns the Inertia report page, or JSON when the request sends `Accept: application/json`. The JSON contains the KPIs, the chart groups, every filtered row in order, the filters, the sort and the generation time, and it is sent with `Cache-Control: private, no-store`.
    - The PDF is built in the browser from that JSON, so the server needs no PDF engine. The Noto Sans fonts are bundled in `public/fonts/pdf/` with their SIL OFL 1.1 license, and the text is checked against the font before drawing. Print opens the report page and the browser's print dialog.
- **Dates and time zones.** Creation dates in Budgets (table, date filters, CSV and PDF) are in UTC. The report's generation date and time is shown in the viewer's local time.
- **Graceful degradation.** If a verification email cannot be sent after a profile email change, the change is kept and the user is told to use the resend link. Currency conversion failures also have explicit handling:
    - Requests can be created and edited without a conversion even when the currency list is unavailable. If an existing request has a target currency, the form locks its budget during a known list outage and permits editing other fields without changing the saved budget.
    - If a rate lookup fails, the request is saved with a warning. The previous conversion is preserved when the amount and target currency are unchanged; otherwise the converted amount and rate date are cleared.
    - A previously saved target currency can be retained without revalidating it against the external list, even if it is no longer listed. New target currencies must still be validated; if the list cannot be retrieved, the user receives a validation error.
- **Database-backed sessions and cache.** Render's free plan has an ephemeral filesystem, so nothing important is stored on disk.
- **Reverse proxy awareness.** Behind Render's TLS proxy the app trusts only the `X-Forwarded-Proto` and `X-Forwarded-Port` headers, from the proxies listed in `TRUSTED_PROXIES`. It does not trust `X-Forwarded-For` or `X-Forwarded-Host`, so clients cannot spoof their IP or host.

## 6. Testing & CI

The test suite uses Pest. It covers requests (CRUD, search, filtering, sorting, validation, authorization), Budgets (authorization, filters, KPIs and charts, ordering and pagination, the CSV export including formula protection, and the report in both its Inertia and JSON forms), authentication, email verification, password reset, profile updates, the rate limit, trusted proxy handling and the Brevo transport. Currency conversion tests cover budget limits, partial updates, currency validation, API failures, malformed responses, conversion overflow, cache reuse and expiration, and Inertia form props. Tests run against an in-memory SQLite database. Brevo and Frankfurter HTTP calls are faked, and unexpected outbound HTTP requests are prevented. The React confirmation dialog, unavailable-currency states, PDF rendering and printing are checked manually in the browser.

```bash
composer test         # Pint (check only), PHPStan, then the Pest test suite
php artisan test      # Pest test suite only
npm run check         # frontend lint and format check
npm run types:check   # TypeScript type check
composer ci:check     # the full set of checks that CI runs
```

To fix code style automatically:

```bash
composer lint         # PHP (Pint)
npm run check:fix     # frontend
```

**CI** ([`tests.yml`](.github/workflows/tests.yml)) runs on every push to `main` and on pull requests, using PHP 8.5 and Node.js 22. It installs the project with `composer setup` (which includes a production frontend build) and then runs `composer ci:check`: the frontend lint and format check, the TypeScript check, Pint, PHPStan and the Pest suite. CI does not build the Docker image. Dependabot keeps the GitHub Actions versions up to date.

## 7. Getting Started

### Prerequisites

- PHP 8.4 or later with the `pdo_sqlite` extension (CI and the Docker image use 8.5)
- [Composer](https://getcomposer.org/) 2
- Node.js 22.18 or later (or 24.11 or later) and npm

Local development uses SQLite, so no database server is needed.

### Installation

```bash
git clone https://github.com/rossedimare/RequestFlow
cd RequestFlow
composer setup
```

`composer setup` installs the PHP dependencies, creates `.env` from `.env.example`, generates the application key, runs the database migrations, installs the npm dependencies and builds the frontend assets.

### Running the application

```bash
composer dev
```

This starts the PHP development server and the Vite dev server together. Open <http://localhost:8000> and register. New accounts must verify their email address before they can use the app.

In local development the mail driver is `log`, so no email is sent. Verification and password reset links are written to `storage/logs/laravel.log`. To verify an account locally, copy the full link from the latest verification email in that file and open it in the browser while signed in. Use the same host as `APP_URL` (`http://localhost:8000`), because the link is signed for that host, and open it within 60 minutes.

To send real email, set `MAIL_MAILER=brevo` and the variables described under [Deployment & Configuration](#8-deployment--configuration).

## 8. Deployment & Configuration

The app is deployed as a Docker image on Render's free web service, with a Neon PostgreSQL database and Brevo for email.

### Docker image

The `Dockerfile` is a multi-stage build:

1. A build stage with PHP and Node installs the Composer dependencies (without dev packages) and builds the frontend. PHP is needed there because Wayfinder generates its route helpers by running an Artisan command.
2. The final image is `php:8.5-apache-bookworm` with `pdo_pgsql`. It contains only the application code, the built assets and the dependencies: no Node, no tests and no `.env`.

Apache listens on Render's `PORT` and serves `public/`. At container start, `docker/entrypoint.sh`:

1. checks that the required settings are present and warns about missing production settings;
2. caches the configuration, so the runtime environment variables are used;
3. runs `php artisan migrate --force` with a bounded number of retries, because the database may still be waking up, and exits with a clear error if it never succeeds;
4. starts Apache.

Laravel's built-in `/up` endpoint can be used as the health check path.

### Environment variables

Set these as environment variables on the host. Never commit them or put them in the image.

| Variable                              | Purpose                                                              |
| ------------------------------------- | -------------------------------------------------------------------- |
| `APP_KEY`                             | Application key. Generate one with `php artisan key:generate --show` |
| `APP_URL`                             | Public HTTPS URL of the app                                          |
| `DB_CONNECTION`                       | Must be `pgsql` in the Docker image                                  |
| `DB_URL`                              | PostgreSQL connection string (for example from Neon)                 |
| `DB_SSLMODE`                          | `require` for Neon                                                   |
| `TRUSTED_PROXIES`                     | `*` behind Render's proxy                                            |
| `SESSION_SECURE_COOKIE`               | `true`, so session cookies carry the `Secure` flag                   |
| `MAIL_MAILER`                         | `brevo`                                                              |
| `BREVO_API_KEY`                       | Brevo API key (secret)                                               |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Sender address (verified in Brevo) and name                          |

The image already defaults `APP_ENV=production`, `APP_DEBUG=false` and `LOG_CHANNEL=stderr`, so logs appear in the host's log viewer. `MIGRATE_MAX_ATTEMPTS` and `MIGRATE_RETRY_DELAY` optionally tune the migration retries.

## 9. License

This project is licensed under the [MIT License](LICENSE).

The Noto Sans fonts used for PDF reports in `public/fonts/pdf/` are licensed under the [SIL Open Font License 1.1](public/fonts/pdf/OFL.txt).
