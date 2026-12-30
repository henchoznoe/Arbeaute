# Architecture

Le site d'Arbeauté tourne sur l'hébergement mutualisé Hostinger de l'institut :
Apache, PHP 8.5 et MariaDB, sans Node.js. Cette contrainte explique l'essentiel
de ce qui suit.

```text
Navigateur
  ├─ pages publiques ──────── HTML prérendu au build, puis React
  ├─ réservation, espace
  │  client, administration ─ React seul (__spa-fallback.html)
  └─ /api ─────────────────── Slim 4 ── MariaDB
                                └────── SMTP Hostinger

Crons Hostinger ── api/bin/cron.php ── e-mails, rappels, sauvegarde, publication
GitHub Actions ─── contrôles, build, déploiement SSH, release
```

## Site

- React Router en mode framework, avec `ssr: false`. Les pages publiques sont
  prérendues à partir du catalogue, une page par soin et par famille de soins.
- Une fois affichées, elles relisent `/api/public/catalog`
  (`src/lib/catalog/live-catalog.ts`) : une modification se voit dès
  l'enregistrement. Si l'API ne répond pas en cinq secondes, la page garde ce que
  le build y a mis.
- `scripts/verify-build.ts` arrête le build si une page publique n'est plus
  prérendue ou dépasse son budget de JavaScript ou d'images.

## API

- `api/src/Http/ApplicationFactory.php` assemble routes et middlewares. Le
  contrat est dans [api.md](api.md).
- Chaque écriture vérifie la session et l'origine de la requête.
- Les règles métier vivent dans `Reservation`, `Packages` et `Admin`. L'heure
  courante y est toujours passée en paramètre, ce qui rend chaque cas testable.

## Jamais deux rendez-vous à la même heure

MariaDB n'a pas de contrainte d'exclusion. La garantie tient en deux temps :

1. chaque réservation prend un verrou (`Database\BookingLock`) **avant** de
   recalculer les heures libres : le contrôle et l'écriture voient le même état ;
2. des triggers relisent les rendez-vous confirmés au moment d'écrire et refusent
   un chevauchement, même si le code PHP se trompe.

`api/tests/Database/ConcurrencyTest.php` le vérifie avec des connexions
simultanées. Les heures libres ne sont jamais mises en cache.

## Heures et délais

La base et l'API travaillent en UTC, les règles en heure suisse
(`Europe/Zurich`). Les dates circulent sous la forme `AAAA-MM-JJ`. On peut
déplacer ou annuler jusqu'à 24 heures avant, sans compter le week-end : lundi 9 h
devient vendredi 9 h.

## E-mails

Un e-mail est mis en file dans la même transaction que le rendez-vous, puis
envoyé après la réponse. La tâche `outbox` reprend ce qui attend, sans dépasser
le débit de l'hébergeur. Une réservation n'attend donc jamais le serveur
d'envoi. Le corps du message est effacé une fois envoyé.

## Publication automatique

Les visiteurs voient les changements tout de suite. Les pages que lisent les
moteurs de recherche, elles, sont refaites la nuit si quelque chose a changé :

1. toute écriture visible sur une page prérendue appelle
   `Catalog\Publication::request()` dans sa transaction ;
2. la tâche `publish`, entre 2 h et 6 h, lance le workflow `ci.yml` ;
3. le build lit le catalogue en ligne et échoue s'il est inaccessible, plutôt que
   de publier un catalogue périmé ;
4. après la mise en ligne, `cron.php published` note ce qui a été publié. Un build
   jamais arrivé repart la nuit suivante.

Entre-temps, une prestation ajoutée est servie par l'API, qui répond un vrai 404
si elle n'existe pas. Le plan du site est produit à la demande.

## Mesure et vie privée

`src/lib/analytics` est le seul module qui connaît PostHog, chargé après
l'affichage. Sans accord, les clics sont anonymes et rien n'est écrit sur
l'appareil. L'enregistrement d'une visite demande un accord. L'administration et
« Mes rendez-vous » ne sont jamais enregistrés.
