# PostHog : voir où les clients hésitent, et savoir quand le site casse

Statut : à valider par Noé (30.12.2026).

## Pourquoi

Noé veut voir où les clients cliquent, hésitent et abandonnent, surtout en
regardant l'enregistrement de leur visite. Il veut aussi être informé des
erreurs, sans attendre qu'une cliente appelle.

**Réussi si** l'on peut répondre à :

- « À quelle étape de la réservation les gens partent-ils ? » puis regarder les
  visites qui se sont arrêtées là.
- « Quel bouton « Prendre rendez-vous » sert vraiment ? »
- « Quelle erreur a eu cette cliente, sur quelle page, dans quelle version du
  site ? »

**Raté si** un nom, une adresse, un numéro ou un commentaire arrive chez
PostHog, si le site ralentit, ou si la demande d'accord gêne la réservation.

## Décidé avec Noé

- PostHog remplace l'idée d'Umami : son offre gratuite comprend les
  enregistrements (5 000 par mois, gardés un mois).
- Il sert à l'enregistrement des visites et au suivi des erreurs, en plus des
  clics et des étapes.

Tout le reste est une proposition, à corriger en relisant.

## Hors périmètre

- Remplacer « Visites du site » : ce compteur reste, Arzu le lit dans l'admin.
- Relier une visite à une fiche cliente. `identify()` n'est jamais appelé.
- Sondages, tests A/B, publicité, captures réseau et console.
- Le détail des erreurs PHP (voir « Erreurs »).

## Approches

| Approche                                             | Pour                                                          | Contre                                                                                    |
| ---------------------------------------------------- | ------------------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| **A. Paquet `posthog-js`, chargé après l'affichage** | Version épinglée, typée, testable ; la page s'affiche d'abord | Environ 120 Kio compressés de plus, puis 83 Kio si la personne accepte d'être enregistrée |
| B. Script à coller dans la page                      | Le plus rapide à poser                                        | Code tiers non épinglé, plus souvent bloqué, réglages dispersés                           |
| C. Comme A, en passant par notre domaine             | Contourne une partie des bloqueurs                            | Un relais PHP à maintenir, qui charge l'hébergement partagé                               |

A est retenue. Conséquence : les personnes équipées d'un bloqueur ne seront pas
mesurées. Les chiffres montrent des tendances, pas un total exact.

## Qui est mesuré, et comment

| Situation                                  | Clics, étapes, erreurs | Enregistrement | Sur l'appareil                         |
| ------------------------------------------ | ---------------------- | -------------- | -------------------------------------- |
| Pas encore répondu                         | Oui, anonymes          | Non            | Rien                                   |
| Refuse                                     | Oui, anonymes          | Non            | Son choix                              |
| Accepte                                    | Oui                    | **Oui**        | Son choix, un cookie et un identifiant |
| Navigateur qui demande à ne pas être suivi | Non                    | Non            | Rien, et pas de demande                |
| Appareil déjà passé par l'admin            | Erreurs seulement      | Non            | Un repère local                        |

- Réglage : `cookieless_mode: 'on_reject'` avec
  `opt_out_capturing_by_default: true`. C'est ce couple qui compte les
  personnes n'ayant pas répondu sans rien poser chez elles.
- « Ne pas être suivi » reprend `refusesMeasure()` de `src/lib/api/visits.ts` :
  PostHog n'est alors même pas chargé.
- Données en Allemagne (PostHog Cloud EU), adresse IP non conservée,
  `person_profiles: 'never'`.
- Sans accord, une personne qui revient un autre jour compte comme nouvelle : les
  étapes se comparent dans une même visite, pas d'un jour à l'autre.

### La demande d'accord

Noé la veut discrète : une petite bannière en bas de l'écran, à déplier pour en
savoir plus.

```text
Fermée, sur ordinateur (une ligne) :
 Peut-on enregistrer votre visite pour améliorer le site ?  Détails ⌄   Refuser  Accepter

Fermée, sur téléphone (deux lignes) :
 Peut-on enregistrer votre visite
 pour améliorer le site ?
 Détails ⌄          Refuser  Accepter

Dépliée, le texte s'ajoute au-dessus des boutons :
 Nous voyons les pages, les clics et le défilement, jamais ce que
 vous écrivez. Gardé un mois. Politique de confidentialité
```

- Fine, petit texte, couleurs du site, sans ombre marquée, sans fond assombri ni
  animation voyante. Elle ne prend pas le focus et ne bloque rien.
- « Détails » est un `<details>` natif, fermé au départ : clavier et lecteur
  d'écran compris.
- « Refuser » et « Accepter » ont le même style et la même taille, avec une zone
  de toucher de 44 px. Rien n'est coché d'avance.
- Elle apparaît une fois la page affichée, sans la décaler. Sans réponse, elle
  reste en place ; une réponse la fait disparaître pour de bon.
- Elle ne recouvre jamais un bouton de réservation : la barre « Continuer » et la
  barre mobile « Réserver » se placent juste au-dessus.
- La proposition d'installer l'application attend la réponse.
- Absente de l'admin et de « Mes rendez-vous ».
- Un lien « Enregistrement des visites » dans le pied de page rouvre la bannière.
  Refuser après avoir accepté arrête l'enregistrement aussitôt.

## Ce qui est enregistré en vidéo

Oui : la vitrine, les fiches de soin, les forfaits, la réservation d'un soin et
l'achat d'un forfait.

Jamais : `/admin`, `/mes-rendez-vous`, et la réservation d'une séance de forfait
(`type=mon-forfait` ou `utiliserForfait`), qui montre le forfait d'une cliente
connectée. L'enregistrement s'arrête en y entrant et reprend en sortant. Une
fonction pure décide à partir de l'adresse ; toute adresse inconnue est refusée.

Dans les pages enregistrées :

- tous les champs sont masqués, recherche comprise ;
- sont remplacés par un bloc gris (`ph-no-capture`, qui coupe aussi la capture
  des clics) : la ligne « Vous » de la relecture, dans les deux parcours ; la
  phrase qui répète l'adresse e-mail après une réservation ou une demande ; le
  rappel « Il vous reste des séances » ;
- les liens d'agenda de la confirmation sont exclus aussi, car leur adresse
  contient le rendez-vous.

Le soin et l'heure choisis restent visibles : sans eux, l'enregistrement
n'explique rien. Il n'y a pas de nom à côté, et la politique le dit.

## Ce qui est mesuré

### Les clics

La capture automatique prend chaque clic sur un lien ou un bouton des pages
publiques. S'y ajoutent les cartes de chaleur, les clics répétés avec
agacement et les clics sans effet : ce sont les signes d'hésitation.

Plusieurs boutons portent le même texte. Un attribut `data-attr` dit lequel a
servi, sans autre code :

| Où       | Valeurs                                                                                                                                                                                             |
| -------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Réserver | `reserver-entete`, `reserver-accueil`, `reserver-pied`, `reserver-barre-mobile`, `reserver-famille`, `reserver-liste`, `reserver-soin`, `reserver-forfait`, `reserver-institut`, `reserver-contact` |
| Appeler  | `appeler-pied`, `appeler-famille`, `appeler-liste`, `appeler-soin`, `appeler-prestations`, `appeler-contact`, `appeler-reservation`                                                                 |
| Autres   | `email-pied`, `email-contact`, `itineraire`, `avis-google`, `reseau-social`                                                                                                                         |

« Mes rendez-vous » est exclu de la capture automatique : seuls les événements
ci-dessous en sortent.

### Les événements

| Événement                                     | Détails joints                         | Répond à                                             |
| --------------------------------------------- | -------------------------------------- | ---------------------------------------------------- |
| `reservation_etape`                           | `parcours`, `etape`, `soin`            | Où l'on part, où l'on revient en arrière             |
| `calendrier_semaine`                          | `sens`                                 | Combien de semaines on feuillette                    |
| `aucune_heure_libre`                          | `soin`                                 | Quels soins manquent de place                        |
| `recherche_sans_resultat`                     | `page`                                 | La recherche aide-t-elle ? Le texte n'est pas envoyé |
| `formulaire_erreur`                           | `champ`                                | Quel champ bloque                                    |
| `reservation_refusee`                         | `parcours`, `raison`                   | Heure prise, forfait à utiliser, panne               |
| `reservation_reussie`                         | `parcours`, `soins`, `dates` (nombres) | Le but atteint                                       |
| `demande_envoyee`                             | aucun                                  | Les heures trop proches                              |
| `connexion_code_demande`, `connexion_reussie` | aucun                                  | L'accès à « Mes rendez-vous »                        |
| `rendez_vous_deplace`, `rendez_vous_annule`   | aucun                                  | Leur usage                                           |

`parcours` vaut `soin`, `forfait` ou `mon-forfait`. `etape` vaut `soin`, `date`,
`email`, `identite` ou `confirmation`. `soin` est l'identifiant public de
l'adresse (`epilation-laser`), jamais un identifiant de rendez-vous ; quand il y
en a plusieurs, c'est le premier.

Une étape est signalée à chaque fois qu'on y arrive, jamais deux fois sans en
être sorti : un retour en arrière compte donc à nouveau. `reservation_reussie` part de la réponse de
l'API, à côté de `countBooking()`, pas d'un clic.

## Erreurs

- Les erreurs JavaScript non rattrapées et les promesses rejetées.
- Celles qu'affichent les deux écrans d'erreur (site et admin) : React les
  rattrape, elles échapperaient sinon à PostHog.
- Les réponses 5xx de l'API, signalées depuis `src/lib/api/client.ts` avec la
  méthode, le statut et le chemin, où les identifiants sont remplacés par `:id`.
  Une panne de réseau n'est pas une erreur du site et n'est pas envoyée.
- L'admin envoie ses erreurs, et rien d'autre.
- Ni corps de requête, ni corps de réponse, ni saisie.

Chaque erreur porte la version du site. Pour lire le vrai fichier et la vraie
ligne, l'intégration continue envoie les cartes de code à PostHog sur `main`,
puis les supprime : elles ne sont jamais publiées. Cette étape modifie les
fichiers du build ; elle passe donc avant la recette HTTP et le paquet. Si
PostHog ne répond pas, la mise en ligne continue, avec des erreurs moins
lisibles, et les cartes sont supprimées quand même.

Limite assumée : pour une panne de l'API, PostHog dit où et quand, le journal de
Hostinger dit pourquoi. Les messages d'erreur MariaDB peuvent contenir une
adresse e-mail ; les envoyer demanderait un tri à part. Les tâches de nuit ne
sont pas couvertes non plus.

## Comment c'est construit

- Un module `src/lib/analytics/` est le seul à connaître PostHog. Les écrans
  appellent `track(événement, détails)` et `reportError(erreur)`, typés : un
  événement hors de la liste ne compile pas.
- PostHog se charge par `import()` quand le navigateur est au repos. Ce qui
  arrive avant, première étape et erreurs comprises, attend dans une file.
- Une mesure qui échoue ne casse jamais un écran.
- Un filtre unique avant l'envoi (`before_send`) applique les règles de pages et
  nettoie les adresses : le chemin, plus `service`, `forfait`, `type` et
  `utm_*`. Dans l'admin, les identifiants deviennent `:id`. Les adresses vues
  dans les enregistrements passent par le même nettoyage.
- Le jeton public vient de `VITE_POSTHOG_TOKEN`, donné au build de `main`
  seulement. Sans lui, ni PostHog ni demande d'accord : le développement, les PR
  et la recette n'envoient rien.
- Aucun changement de l'API PHP ni de la base. Les en-têtes de sécurité actuels
  ne bloquent pas PostHog.
- Les budgets de `verify-build.ts` ne bougent pas : PostHog ne doit pas entrer
  dans le JavaScript chargé d'emblée. Son module est mesuré à part.

## Politique de confidentialité

Dans la même PR, réécrire « Cookies », « Mesure d'audience » et
« Prestataires » : la page affirme aujourd'hui « aucun traceur tiers », « sans
prestataire » et « ni votre parcours ». Elle devra dire ce qui est compté sans
accord, ce qui est enregistré avec accord, ce qui est masqué, les durées
(enregistrements un mois, événements un an), l'hébergement en Allemagne par une
société américaine, et comment changer d'avis. La date de mise à jour change.

Ce document n'est pas un avis juridique.

## Vérifier

- Vitest, sans navigateur : règles de pages, nettoyage des adresses, qui est
  mesuré, file d'attente, étape signalée une fois par arrivée.
- Le build : budgets tenus, aucune carte de code dans le paquet.
- À la main, avec un projet PostHog de test : accepter, réserver avec une fausse
  identité, puis chercher ce nom, cette adresse et ce numéro dans
  l'enregistrement et les événements. **Rien ne doit apparaître.** Refaire en
  refusant, puis depuis « Mes rendez-vous » et l'admin.
- Sur téléphone : la bannière, fermée ou dépliée, ne cache ni « Continuer » ni « Réserver ».

## Ce que Noé doit faire

1. Créer un compte sur `eu.posthog.com` et un projet « Arbeauté ».
2. Dans ses réglages, activer la mesure sans cookie, les enregistrements, les
   cartes de chaleur et la capture des erreurs ; vérifier que l'adresse IP est
   ignorée ; accepter le contrat de traitement des données.
3. Donner le jeton public du projet, ajouté aux variables GitHub. Il est visible
   dans le site par nature ; aucun mot de passe n'est à transmettre.
4. Approuver l'accès de GitHub Actions pour l'envoi des cartes de code.
5. Après la mise en ligne, créer l'entonnoir de réservation et une alerte par
   e-mail sur les nouvelles erreurs. Les étapes seront dans la PR.

## Laissé à la réalisation

Noms de fichiers, style exact de la bannière dans le système visuel, version
épinglée du paquet, et outil d'envoi des cartes de code.

Trois points sont à prouver tôt, car la documentation seule ne suffit pas :
l'arrêt et la reprise de l'enregistrement d'une page à l'autre, l'absence de
tout stockage avant la réponse, et l'envoi des cartes de code avec Vite.
