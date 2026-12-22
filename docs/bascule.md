# Bascule vers Hostinger (phase 9)

Rien n'est perdu tant que la maintenance n'est pas levée (étape 13) : jusque-là, le retour arrière consiste à remettre le DNS et à annuler la PR de maintenance.

## L'après-midi, sans effet sur le site en service

1. **Maintenance éprouvée en recette** : `touch maintenance.enable` dans le `public_html` de recette, contrôle, puis suppression du fichier.
2. **DNS** : TTL de `@` (A) et `www` (CNAME) à 300. Noter les deux valeurs actuelles, pour le retour arrière.
3. **Site `arbeaute-bulle.ch`** ajouté dans hPanel, en PHP 8.5. Contrôler aussitôt que la zone DNS n'a pas changé : `@` et `www` doivent encore viser Vercel.
4. **Base de production** et son utilisateur, distincts de ceux de la recette.
5. **`api/.env`** dans `domains/arbeaute-bulle.ch/public_html/api` (droits 600), comme en recette, sauf :
   - `SITE_ORIGIN=https://www.arbeaute-bulle.ch` et la base de production ;
   - `ADMIN_PASSWORD`, `ADMIN_SESSION_SECRET`, `CUSTOMER_SESSION_SECRET` : valeurs **Production** de Vercel ;
   - `ADMIN_NOTIFICATION_EMAIL` : valeur **Production** de Vercel ;
   - **pas de `MAIL_REDIRECT_TO`**.
6. `touch maintenance.enable` dans ce `public_html`, et retrait de `default.php`.

## Le soir

7. **Fermer Vercel** : fusionner la PR « maintenance » de `henchoznoe/Arbeaute`. Attendre que `https://www.arbeaute-bulle.ch` réponde 503, puis exporter Neon (**Production**) dans `storage/import-prod`.
8. **DNS** : `@` et `www` vers les valeurs données par hPanel. Ne toucher ni aux MX, ni aux TXT, ni aux `_domainkey`. Attendre le certificat SSL du domaine et de `www`.
9. **Supprimer les cinq crons de la recette**, puis viser la production :

   ```bash
   gh secret set HOSTINGER_DEPLOY_PATH --env production --body /home/<utilisateur>/domains/arbeaute-bulle.ch/public_html
   gh variable set HOSTINGER_SITE_ORIGIN --body https://www.arbeaute-bulle.ch
   gh variable set CATALOG_FROM_API --body false
   gh workflow run ci.yml --ref main
   ```

10. **Importer** : `rsync` de `storage/import-prod`, puis `php bin/import-apply.php ~/import-prod`. Attendu : « Contrôles identiques à l'export ».
11. **Reconstruire avec le vrai catalogue** : `gh variable set CATALOG_FROM_API --body true`, puis `gh workflow run ci.yml --ref main`.
12. **Contrôler** par `https://www.arbeaute-bulle.ch/?apercu=1` : agenda, une fiche, une réservation et son annulation, l'e-mail reçu **sans** `[Recette → …]`. Créer les cinq crons avec le chemin de production.
13. **Rouvrir** : supprimer `maintenance.enable`.

## Juste après

14. `https://www.arbeaute-bulle.ch/robots.txt` doit autoriser l'exploration et citer le sitemap (Hostinger remplace ce fichier sur ses domaines temporaires). Le domaine nu redirige vers `www`.
15. Search Console : renvoyer `sitemap.xml`.
16. Supprimer les exports du serveur et du poste. Le lendemain : rappels du matin et sauvegarde de la nuit dans les journaux des crons.

La page de maintenance de Vercel reste en place : elle accueille les visiteurs dont le DNS n'est pas encore à jour, et empêche une réservation dans l'ancienne base. Après la réouverture, un retour vers Vercel demanderait de recopier à la main les rendez-vous pris entre-temps.
