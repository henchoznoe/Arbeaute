# Suivi SEO

Ce que Google voit du site, ce qu'on a changé et ce qu'il reste à surveiller.
À chaque contrôle : suivre la liste, ajouter une ligne aux tableaux et une entrée
au journal, sans effacer les anciennes.

**Prochain contrôle : fin janvier 2027**, puis une fois par mois.

## Contrôle mensuel

Dans la [Search Console](https://search.google.com/search-console?resource_id=sc-domain:arbeaute-bulle.ch),
propriété `arbeaute-bulle.ch` (domaine entier, avec et sans `www`) :

1. **Performances**, 3 mois : relever clics, affichages, taux de clic et position.
2. **Requêtes**, 500 lignes : relever les recherches suivies ci-dessous, et
   repérer celles qui ont beaucoup d'affichages mais aucun clic.
3. **Indexation des pages** : relever les nombres. Les pages du plan du site
   doivent passer peu à peu dans l'index.
4. **Sitemaps** : lu récemment, sans erreur, avec le bon nombre d'adresses.
5. **Expérience** et **Améliorations** : aucune erreur nouvelle.
6. Comparer avec `/admin/visites`, qui compte les visites du site lui-même.

Après l'ajout ou le renommage d'une page importante : inspecter son adresse
(loupe en haut) et « Demander une indexation ». Une fois suffit : redemander ne
change pas la place dans la file.

## Chiffres

Trois mois glissants. La Search Console a un à deux jours de retard.

| Contrôle   | Période       | Clics | Affichages | Taux de clic | Position |
| ---------- | ------------- | ----- | ---------- | ------------ | -------- |
| 25.12.2026 | 24.09 – 23.12 | 257   | 7 076      | 3,6 %        | 30,9     |

| Contrôle   | Indexées | Non indexées | Dont « détectée, non indexée » | Adresses au plan du site |
| ---------- | -------- | ------------ | ------------------------------ | ------------------------ |
| 25.12.2026 | 29       | 25           | 17                             | 51                       |
| 27.12.2026 | 40       | 24           | 15                             | 51                       |

### Recherches suivies

Position moyenne, affichages entre parenthèses.

| Recherche                  | Page visée      | 25.12.2026 |
| -------------------------- | --------------- | ---------- |
| arbeauté                   | Accueil         | 1,1 (75)   |
| institut de beauté bulle   | Accueil         | 29,7 (227) |
| salon de beauté bulle      | Accueil         | 21,1 (111) |
| esthéticienne bulle        | Institut        | 8,3 (79)   |
| epilation bulle            | Épilation laser | 1,9 (51)   |
| epilation homme bulle      | Épilation laser | 27,1 (131) |
| épilation laser bulle      | Épilation laser | 37,8 (88)  |
| epilation définitive bulle | Épilation laser | 46,3 (98)  |
| soin du visage bulle       | Soins visage    | 23,6 (104) |
| cicatrices laser bulle     | Laser Erbium    | 47,4 (115) |
| laser taches brunes bulle  | Laser Erbium    | 56,2 (64)  |
| onglerie bulle             | Onglerie        | 15,0 (54)  |

## Pages par famille

Indexation demandée le 25.12.2026 pour les sept.

| Page                               | 25.12.2026 | 27.12.2026 |
| ---------------------------------- | ---------- | ---------- |
| `/prestations/laser-erbium`        | indexée    | indexée    |
| `/prestations/soins-visage`        | indexée    | indexée    |
| `/prestations/endospheres-therapy` | indexée    | indexée    |
| `/prestations/epilation-laser`     | pas encore | indexée    |
| `/prestations/onglerie`            | pas encore | indexée    |
| `/prestations/sourcils-cils`       | pas encore | indexée    |
| `/prestations/epilation-au-fil`    | pas encore | indexée    |

## Ce qui n'est pas un problème

- **Des centaines d'adresses `/reservation?rwg_token=…`** dans les performances :
  ce sont les liens « Réserver » de la fiche Google, un par clic. Leur adresse
  canonique est `/reservation`.
- **« Page avec redirection »** : les adresses sans `www` et les anciennes
  adresses, redirigées exprès.
- **« Exclue par la balise noindex »** : normal pour les pages privées. À
  regarder seulement si une page du plan du site y figure.
- **« Explorée, non indexée » sur `favicon.ico`** : c'est une icône, pas une
  page.
- **`/docs/consentement-laser.pdf` en 404** : document d'un ancien site, sans
  équivalent aujourd'hui. Google finira par l'oublier.
- **Recherches de soins que l'institut ne propose pas** (hydrafacial,
  microneedling, radiofréquence, mésothérapie…) : ne pas écrire de texte pour
  les attirer.

## Règles pour les textes

- Un titre par page, avec « Bulle » et les mots que les gens cherchent ;
  « | Arbeauté » s'ajoute tout seul (`src/lib/config/seo.ts`).
- Deux pages ne visent pas la même recherche : l'accueil porte « institut de
  beauté », la page Institut « esthéticienne ».
- Description Google : 160 signes au plus.
- Ne rien promettre de plus que le soin : l'épilation laser est une « réduction
  durable », pas une épilation définitive.
- Titres et textes des familles : `src/lib/catalog/family-content.server.ts`.
  Ceux des soins se modifient dans l'administration.
- Une adresse qui change garde une redirection 301 dans `public/.htaccess`.

## À faire

Le détail de G1 à G4 est dans [ameliorations.md](ameliorations.md).

- [x] Vérifier que les quatre pages « pas encore » sont indexées.
- [x] Une fois la PR des anciennes adresses en ligne : « Valider la correction »
      dans le motif « Introuvable (404) » (lancée le 27.12.2026).
- [ ] Faire confirmer par Arzu la réponse sur l'acné (page Laser Erbium).
- [ ] Fiche Google (G1, G4) : corriger les horaires, et mettre l'adresse
      `https://www.arbeaute-bulle.ch`. L'adresse sans `www` reçoit encore
      113 clics en trois mois, sans doute depuis la fiche.
- [ ] Ancien site `arbeaute.ch` (G2) et annuaires (G3).
- [ ] Trois vrais avis Google à afficher sur l'accueil
      (`src/lib/constants/reviews.ts`).
- [ ] Faire confirmer par Arzu les textes des pages par famille.

## Quand Arzu modifie une prestation

Les visiteurs voient le changement tout de suite et le plan du site suit. Les
pages complètes que Google lit sont refaites dans la nuit : un prix peut donc y
avoir une journée de retard, sans conséquence.

## Journal

### 27.12.2026

- Mail de Google : une page « Introuvable (404) », `/services`. C'est l'adresse
  d'un site plus ancien. `/about` était dans le même cas (16 clics et
  315 affichages en 16 mois). Les deux redirigent maintenant, vers
  `/prestations` et `/institut`.
- Les autres motifs sont normaux : redirections voulues, et 15 pages de soins ou
  de forfaits que Google connaît mais n'a pas encore lues.
- 11 pages indexées de plus en deux jours, dont les sept pages par famille.
- Recherches sur le laser et l'acné vues cette semaine, au-delà de la
  60e place : une question ajoutée à la page Laser Erbium. Les titres changés le
  25.12 ne bougent pas, il est trop tôt pour les juger.

### 25.12.2026

- Premier contrôle. Aucune chute visible après le changement de site du 22.12,
  mais les chiffres s'arrêtent au 23.12 : à confirmer en janvier.
- Site premier sur son nom, loin sur les recherches de soins à Bulle.
- Plan du site renvoyé, indexation demandée pour les sept pages par famille.
- [PR 19](https://github.com/henchoznoe/Arbeaute/pull/19) : titres de l'accueil,
  de l'institut, de l'épilation laser et du laser Erbium ajustés aux recherches,
  deux questions de plus sur l'épilation laser. Effet à mesurer à partir de la
  mise en ligne.
