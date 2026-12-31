# AGENTS.md

Guidance for AI coding agents (Claude Code, Copilot, Cursor, etc.) working in
this repository. `CLAUDE.md` is a symlink to this file.

## Fast start

- Website and booking system for **Arbeauté**, a beauty salon in Bulle
  (Switzerland). In production since 22.12.2026. It replaced a Next.js
  version, now in a private archive; how the parts fit together is in
  [docs/architecture.md](docs/architecture.md).
- **This repository is public.** Never write client data, hosting identifiers,
  salon figures or internal notes in code, docs, commits, PRs or CI logs.
- Production is **Hostinger Premium shared hosting** owned by the salon:
  Apache + PHP 8.5 + MariaDB, **no Node.js at runtime**, deployed over SSH.
- All user-facing copy is in **French (fr-CH)**, and so are code comments.
  Wording follows [docs/vocabulaire.md](docs/vocabulaire.md): no screen may
  expose data-model vocabulary.
- Boundaries:
  - `src/` — React Router v8 in framework mode with `ssr: false`. Public pages
    are **prerendered** at build (`react-router.config.ts`); booking, customer
    area and admin are client-rendered behind `__spa-fallback.html`.
  - `api/migrations/` — numbered SQL files applied by `api/bin/migrate.php`
    (DELIMITER-aware, checksummed, never edited once applied). Deployment runs
    it before publishing.
  - `api/` — Slim 4 API (`Arbeaute\` PSR-4), served under `/api`, plus the
    historical `/mes-rendez-vous/connexion` email link. Contract in
    [docs/api.md](docs/api.md).
    `api/src/Http/ApplicationFactory.php` is the single place routes and
    middlewares are assembled; tests go through it.
  - `public/.htaccess` — canonical host, trailing slashes, prerendered pages,
    SPA fallback, real 404s, security headers, immutable assets.
  - `docker/`, `compose.yaml` — local stack and the production-like preview.
  - `scripts/smoke.mjs` — HTTP checks against the preview.
  - `scripts/package.ts`, `deploy.sh`, `remote-release.sh`, `rollback.sh` —
    SSH deployment; `test-deploy.sh` replays it in a throwaway container. See
    [docs/deployment.md](docs/deployment.md).

## Commands

```bash
pnpm dev                 # Vite on :5173, proxies /api to :8080
docker compose up api    # API + MariaDB (:3307) + Mailpit (:8025)
pnpm check:com           # biome + knip + typecheck + vitest + build
pnpm api:check           # php -l + PHPStan (level max) + PHPUnit, in Docker
docker compose --profile preview up -d --build --wait preview
node scripts/smoke.mjs   # against http://localhost:8081
```

PHP is not installed on the host: run every PHP command through
`docker compose run --rm api …`. Tests extending
`tests/Database/DatabaseTestCase.php` run against a throwaway
`arbeaute_test` MariaDB database (recreated and migrated on each run) and are
skipped when `DB_TEST_NAME` is absent.

CI (`.github/workflows/ci.yml`) runs the frontend gate, the API gate and the
smoke checks and the deployment fixture on every PR and push. On `main` it
then deploys to Hostinger over SSH and runs semantic-release, so
**PR titles must follow Conventional Commits** (`feat`, `fix`, `chore`, `ci`,
`docs`, `refactor`, `test`, `perf`). semantic-release only creates the tag and
the GitHub release: it never pushes to `main`, which is protected. Work on a
branch cut from `main`, merged by PR; `main` is the only long-lived branch.

`.github/workflows/audit.yml` refuses packages with known vulnerabilities
(`composer audit`, `pnpm audit`) on every PR and every Monday. It is kept out of
`ci.yml` and is not a required check, so an advisory published today cannot hold
back the nightly publication or an urgent fix.

### No end-to-end browser tests — do not add any

Vitest and PHPUnit are the automated suites, plus the HTTP-only
`scripts/smoke.mjs`. Do not add Playwright, Cypress, Puppeteer or reference
screenshots: the previous project removed them because their maintenance
outweighed the regressions they caught. If a regression escapes, add a unit
test on the function responsible.

## Database invariants live in triggers

MariaDB has no exclusion constraint, so `api/migrations/0001_initial.sql`
replaces `appointment_no_confirmed_overlap` with triggers that lock the
`booking_settings` row and re-read overlapping confirmed appointments with a
locking read. Triggers also keep `identityVersion`, the append-only audit log
and the package-session rules. They refuse writes with
`SIGNAL SQLSTATE '45000'` and a stable code (`appointment_overlap`,
`customer_package_no_credit`, …) that the API maps to French messages. Keep the
PHP checks too — they give the readable message; the trigger is the last line.
Cascading foreign-key actions do not fire triggers in MariaDB.

## Writing to the database

- Every booking write goes through `Database\Transaction::run` (READ
  COMMITTED, retried on deadlock or lock timeout) and takes
  `Database\BookingLock` **before** recomputing the slots, so the check and the
  write see the same state. The overlap trigger stays as the last line.
- Domain refusals are exceptions carrying a stable `reason`
  (`ReservationException`, `LateRequestException`, `PackagePurchaseException`);
  trigger signals are mapped to them with `Database\DatabaseSignal`.
- Hostinger refuses more than 20 new MySQL connections per second (`[2002]
  Operation not permitted`): `api/index.php` therefore uses a persistent
  connection. Never leave session state behind (`SET SESSION`, `GET_LOCK`,
  temporary tables) in web code: the next request inherits it.
- Pass `now` explicitly; never call `new DateTimeImmutable()` inside domain code.
- Mark methods that read the database `@phpstan-impure` when a test calls them
  twice with the same arguments.

## HTTP layer

- Controllers in `api/src/Http/Controller/` keep the response shapes of the
  Next.js server actions (`ok`, `message`, `reason`) so the React screens only
  change transport; HTTP codes are added on top (see `docs/api.md`).
- Every `/api` write passes `SameOrigin`; reads never need it.
- Session tokens are byte-compatible with `lib/core/session.ts`: never change
  the payload order or encoding.
- The admin has two accesses, Arzu and Noé (`Admin\AdminAccount`, one password
  each in `api/.env`), with the same rights. Domain code keeps writing
  `Audit::write($pdo, 'ADMIN', 'admin', …)`: `Audit::actingAs`, set by
  `AdminOnly`, adds the name. A route outside that group must call it itself.
- `https://www.arbeaute-bulle.ch` (with `www`) is the canonical origin, as it
  has always been for Google.
- Tests under `tests/Http/` drive the full Slim app; read JSON with
  `self::at()`, `self::str()` and `self::arrayAt()` so PHPStan max stays clean.

## Frontend conventions

- Components were copied from the Next.js version and changed as little as
  possible: `@/components/ui/link` and `@/components/ui/image` stand in for
  `next/link` and `next/image`; `src/lib/actions/*` keep the server actions'
  names and result shapes but call the API through `src/lib/api/client.ts`.
- Public pages read the catalogue in route `loader`s from
  `src/lib/catalog/catalog.server.ts` (build time only), then re-read it live in
  a hydrating `clientLoader` through `src/lib/catalog/live-catalog.ts`: Arzu's
  changes show at once. Never add a `HydrateFallback` to these routes, it would
  replace the prerendered HTML. Screens that depend on
  the URL, the session or today's date render after mount, behind a prerendered
  skeleton, and refresh from the API.
- Admin routes in `src/pages/admin/*` hold only `meta` and a `clientLoader`
  that loads the data and the screen (`src/screens/admin/*`) together; the
  route renders the screen through `lazy`. Without SSR, React Router ships the
  whole route list, with every route's imports, to every public page: a route
  that imports its screen adds about 2 KiB to the home page, a thin one about
  0.5 KiB. Read `/api/admin` with `adminGet` (401 → login, 404 → not found).
- Every screen of a booking wizard is a browser history entry, written by
  `use-step-history.ts` from the name of the current view (rules and tests in
  `src/lib/reservation/step-history.ts`). A new step needs a name, a `canShow`
  condition and an `onShow` branch; never call `window.history` there.
- The booking in progress lives in `sessionStorage` through
  `src/lib/reservation/saved-booking.ts`: services, dates and hours only, never
  contact details (the privacy page says so). It always resumes on the
  calendar, which checks the hour again.
- E-mails go through `Notifier` (`MailNotifier` when `MAIL_HOST` is set,
  `SilentNotifier` otherwise): templates in `api/src/Mail/Templates.php` are
  pure and tested; messages are queued in `email_delivery` with their body in
  `payload`, sent by `Mail\Outbox::drain` after the response and by
  `cron.php outbox`, and the body is cleared once sent or abandoned. Never
  call the SMTP inside a booking transaction.
- Measuring goes through `src/lib/analytics` only (`track`, `reportError`): it
  queues until PostHog loads after the page, and `client.ts` alone imports
  `posthog-js`. Any element that shows personal data on a public page carries
  `ph-no-capture`; a new public page is measured in full only once added to
  `pageRule` (`src/lib/analytics/rules.ts`). Never call `identify()`.
- Anything that changes a prerendered public page must call
  `Catalog\Publication::request()` inside its transaction: that is what
  rebuilds the prerendered HTML the following night (see
  `docs/architecture.md`, « Publication automatique »). Uploaded files go through `Media\MediaStore` only.
- `scripts/verify-build.ts` fails the build when a public page stops being
  prerendered or exceeds its JavaScript or image budget (full download,
  React runtime included).

## Rules that carry over from the Next.js version

- **Availability slots are never cached** — stale slots cause double bookings.
- **Everything is anchored to `Europe/Zurich`**, dates travel as `YYYY-MM-DD`
  date keys, and the customer change deadline is 24 hours, weekends not counted
  (Monday 9:00 → Friday 9:00), with 30 minutes to undo a late booking. The API runs
  with `date_default_timezone_set('UTC')`; convert explicitly.
- **Schema changes that remove something ship in two releases**: migrations run
  before the new code is published, so dropping a column the live code still
  uses breaks bookings during the deployment.
- Mutations re-check the session **and** the request origin (CSRF defence).

## Conventions

- Biome: no semicolons, single quotes, no parens on single arrow params.
  Run `pnpm check` rather than hand-formatting. `@/` maps to `src/`.
- **knip is CI-blocking**: don't export what nothing imports.
- PHP: `declare(strict_types=1)`, `final` classes, readonly where possible,
  PHPStan at level max with no baseline.
- Dependencies are pinned to exact versions (`saveExact` in
  `pnpm-workspace.yaml`, `minimumReleaseAge` of one day).
- Comments explain _why_, in French, sparingly.
