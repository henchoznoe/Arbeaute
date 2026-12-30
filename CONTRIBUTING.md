# Contributing

Arbeauté runs a real salon. Bug reports and fixes are welcome. Please open an issue before writing a feature: it has to be useful to the salon to be merged.

Write in French or English, whichever you prefer.

## Set up

Follow [Run it locally](README.md#run-it-locally). Never use real client data in tests, issues or screenshots.

## Make a change

1. Fork the repository and branch from `main`.
2. Read [AGENTS.md](AGENTS.md). It holds the working rules for people as well as coding agents.
3. Add or update a Vitest or PHPUnit test when behaviour changes. There are no browser end-to-end tests, on purpose.
4. Run the checks:

   ```bash
   pnpm check:com
   pnpm api:check
   ```

5. Open a pull request against `main`.

A few rules matter most:

- Screens, emails and code comments are in French and follow [docs/vocabulaire.md](docs/vocabulaire.md).
- Never edit a migration that has shipped: add a new one.
- Removing a column takes two releases, because migrations run before the new code is published.

## Pull request titles

Titles follow [Conventional Commits](https://www.conventionalcommits.org), for example `fix: garder le prix convenu`. Accepted types: `feat`, `fix`, `perf`, `refactor`, `test`, `docs`, `ci`, `chore`. CI checks the title.

Merging to `main` deploys to production and publishes a release, so only the maintainer merges.

By contributing, you agree that your work is released under the [MIT license](LICENSE).
