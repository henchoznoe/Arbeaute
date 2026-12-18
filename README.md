# Arbeauté V2

Site et système de réservation d'**Arbeauté**, institut de beauté à Bulle. Cette version remplace la version Next.js hébergée sur Vercel (dépôt `henchoznoe/Arbeaute`) par une version qui tourne entièrement sur l'hébergement Hostinger d'Arzu :

- **React Router + Vite** pour les pages publiques, prérendues pour le référencement, et pour les écrans de réservation et d'administration ;
- une **API PHP 8.5 (Slim 4)** avec une base **MariaDB** ;
- les e-mails par le **SMTP Hostinger** ;
- un déploiement automatique par **SSH** depuis `main`, versionné par **semantic-release**.

Le projet en est au stade du plan. Les décisions, l'architecture et les étapes sont dans [docs/migration-hostinger.md](docs/migration-hostinger.md).

## Branches

On travaille sur `develop`. Les titres de PR suivent Conventional Commits (`feat`, `fix`, `chore`, `ci`, `docs`, `refactor`, `test`, `perf`). Une fusion dans `main` publie en production.
