# Arbeauté

Site et système de réservation d'**Arbeauté**, institut de beauté à Bulle. En ligne depuis le 22 décembre 2026 sur l'hébergement Hostinger d'Arzu, à la place de la version Next.js de Vercel (dépôt archivé `henchoznoe/Arbeaute-legacy`) :

- **React Router + Vite** pour les pages publiques, prérendues pour le référencement, et pour les écrans de réservation et d'administration ;
- une **API PHP 8.5 (Slim 4)** avec une base **MariaDB** ;
- les e-mails par le **SMTP Hostinger** ;
- un déploiement automatique par **SSH** depuis `main`, versionné par **semantic-release**.

Le socle (phase 1) est en place : frontend prérendu, API Slim, pile Docker et CI. Les décisions, l'architecture et les étapes sont dans [docs/migration-hostinger.md](docs/migration-hostinger.md).

## Démarrer

```bash
pnpm install
docker compose up api      # API sur :8080, MariaDB sur :3307, Mailpit sur :8025
pnpm dev                   # site sur :5173
```

Contrôles : `pnpm check:com` (frontend) et `pnpm api:check` (API, dans Docker). Les consignes de travail sont dans [AGENTS.md](AGENTS.md).

## Branches

On travaille sur une branche partie de `main`, fusionnée par une PR. Les titres de PR suivent Conventional Commits (`feat`, `fix`, `chore`, `ci`, `docs`, `refactor`, `test`, `perf`). Une fusion dans `main` publie en production.
