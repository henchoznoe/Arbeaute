<div align="center">

# Arbeauté

Website, online booking and salon management for a beauty salon in Bulle, Switzerland.

[![CI](https://github.com/henchoznoe/Arbeaute/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/henchoznoe/Arbeaute/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/henchoznoe/Arbeaute)](https://github.com/henchoznoe/Arbeaute/releases)
[![License: MIT](https://img.shields.io/badge/code-MIT-blue.svg)](LICENSE)

**[www.arbeaute-bulle.ch](https://www.arbeaute-bulle.ch)**

![First step of a booking: choosing a treatment](docs/images/reservation.jpg)

</div>

Arbeauté is run by one person, by appointment only. This application presents her treatments, takes bookings around the clock and gives her a calendar to run her days. It has been in production since December 2026, on ordinary shared hosting that the salon owns: Apache, PHP and MariaDB, with no Node.js at runtime.

The interface, code comments and documentation in `docs/` are in French.

## What it does

**For clients**

- Browse treatments, prices and packages on fast, prerendered pages.
- Book up to three treatments in a row and up to four dates in one go, without an account.
- Move or cancel an appointment from a personal link or a code sent by email.
- Buy a package and use its sessions, or request a last-minute slot.
- Receive confirmations, reminders and calendar files.

**For the salon**

- Week and day calendar with allergies, forms to sign, first visits and notes.
- Appointments, repeats, breaks, holidays, client records and packages.
- Treatments, prices, photos and opening hours, visible on the site as soon as they are saved.
- Monthly and yearly report, sent emails, and a history of who changed what.

## How it works

| Part     | Technology                                                                          |
| -------- | ----------------------------------------------------------------------------------- |
| Frontend | React 19, React Router 8 (framework mode, no SSR), TypeScript, Tailwind CSS 4, Vite |
| API      | PHP 8.5, Slim 4, PHPMailer                                                          |
| Database | MariaDB, plain numbered SQL migrations                                              |
| Quality  | Biome, knip, Vitest, PHPStan (max level), PHPUnit                                   |
| Delivery | GitHub Actions, rsync over SSH, semantic-release                                    |

A few decisions worth a look:

- **No double booking.** MariaDB has no exclusion constraint, so each booking takes a lock before recomputing free slots, and triggers check for overlaps again on write. See [`0001_initial.sql`](api/migrations/0001_initial.sql) and [`ConcurrencyTest.php`](api/tests/Database/ConcurrencyTest.php).
- **Static pages, live prices.** Public pages are prerendered for search engines, then read the catalogue again in the browser. A nightly job rebuilds the HTML only when something changed.
- **Time zones and working days.** Everything is anchored to `Europe/Zurich`. Weekends do not count towards the 24-hour cancellation notice.
- **Reversible deployments.** Each release is checksummed, backed up and checked. CI replays a deployment and a rollback in a throwaway container.
- **Measurement without personal data.** Session recording needs consent, and personal details are masked before anything leaves the browser.

More in [docs/architecture.md](docs/architecture.md).

## Run it locally

You need Docker, the Node.js version in [`.node-version`](.node-version) and pnpm. PHP runs in Docker.

```bash
pnpm install
docker compose up -d --wait api
docker compose run --rm api php bin/migrate.php
docker compose run --rm api php bin/seed.php
pnpm dev
```

The two PHP commands create the tables and load a sample catalogue.

| Address                     | What                                                                           |
| --------------------------- | ------------------------------------------------------------------------------ |
| http://localhost:5173       | Website                                                                        |
| http://localhost:5173/admin | Administration; the local-only passwords are in [`compose.yaml`](compose.yaml) |
| http://localhost:8025       | Mailpit, which catches every email                                             |

## Checks

```bash
pnpm check:com   # Biome, knip, types, Vitest, production build and size budgets
pnpm api:check   # PHP lint, PHPStan and PHPUnit against a real MariaDB
```

## Project structure

```text
src/              React application: public pages, booking, client area, admin
api/              Slim API, migrations, scheduled tasks and PHPUnit tests
public/           Static files and Apache rules
scripts/          Build checks, packaging, deployment and rollback
docker/           Local images
tests/            Vitest tests
docs/             Architecture, API, deployment, wording and design (in French)
```

| Document                                    | Content                                         |
| ------------------------------------------- | ----------------------------------------------- |
| [architecture.md](docs/architecture.md)     | How the parts fit together, and why             |
| [api.md](docs/api.md)                       | API contract                                    |
| [deployment.md](docs/deployment.md)         | Hosting, releases, scheduled tasks and rollback |
| [vocabulaire.md](docs/vocabulaire.md)       | Words used on screen                            |
| [systeme-visuel.md](docs/systeme-visuel.md) | Visual system                                   |

## Contributing

This is the site of a real salon, so its features follow the salon's needs. Bug reports and fixes are welcome: read [CONTRIBUTING.md](CONTRIBUTING.md) first. For a security problem, follow [SECURITY.md](SECURITY.md) instead of opening an issue.

## License

The code is under the [MIT license](LICENSE). The Arbeauté name and logo, the photographs, the illustrations and the salon's texts are not: they stay the property of their owners and may not be reused without permission.

Designed and built by [Noé Henchoz](https://henchoznoe.ch).
