# Réserver plusieurs soins et plusieurs dates en une fois

Statut : validé par Noé le 23.12.2026. Rien n'est construit.

## Pourquoi

Des clients le demandent : aujourd'hui, prendre deux soins, ou deux fois le même
dans le mois, oblige à refaire tout le parcours.

**Réussi si**, avec une seule saisie de coordonnées et un seul e-mail de
confirmation, on peut réserver :

- plusieurs soins à la suite le même jour ;
- plusieurs dates, par exemple les ongles deux fois dans le mois ;
- les deux à la fois.

**Raté si** la réservation d'un seul soin à une seule date, le cas courant, gagne
une étape.

## Vocabulaire du document

Une **réservation** est ce qu'on confirme d'un coup. Elle contient une ou
plusieurs **visites**. Une visite est une venue à l'institut : une date, une
heure, un à trois soins à la suite. Le site dit « rendez-vous » pour une visite.

## Décidé avec Noé

- Aucun ordre imposé entre les soins.
- Aucune pause entre eux : ils s'enchaînent.
- Une réservation peut contenir plusieurs dates, chacune choisie librement dans
  le calendrier.
- Aucune combinaison de soins n'est interdite.
- Deux soins ensemble durent la somme des deux.
- Pas de plafond au nombre de rendez-vous à venir par personne. Risque accepté :
  sans acompte, une même personne peut occuper beaucoup d'heures. Seules restent
  les limites par réservation et la limite d'envois existante.

Déduit, à corriger au besoin : les soins peuvent changer d'une date à l'autre.

## Hors périmètre

- Une répétition automatique (« toutes les trois semaines ») côté public.
- Venir à plusieurs, ou prendre deux fois le même soin dans la même visite.
- Plusieurs séances de forfait en une fois, ou un forfait mêlé à un soin payant.
- Les demandes de dernière minute à plusieurs soins ou plusieurs dates.
- La saisie groupée par Arzu : deuxième étape. Elle peut déjà répéter un même
  soin à intervalle régulier.

## Approches

| Approche                                                                | Pour                                                                         | Contre                                                          |
| ----------------------------------------------------------------------- | ---------------------------------------------------------------------------- | --------------------------------------------------------------- |
| A. Bouton « ajouter un soin juste après » une fois la réservation faite | Très peu de travail                                                          | L'heure suivante peut être prise ; e-mails et rappels en double |
| **B. Plusieurs rendez-vous liés par une visite**                        | Prix, forfaits, statistiques et contrôle des superpositions restent par soin | Écrans et e-mails doivent regrouper                             |
| C. Un rendez-vous contenant plusieurs soins                             | Modèle le plus naturel                                                       | Reprend forfaits, statistiques, exports, historique et triggers |
| D. Une liste de rendez-vous ordinaires confirmés ensemble               | Bien moins de travail, couvre la demande                                     | Pas de déplacement en bloc ; un rappel par soin                 |

**B est choisie par Noé** (« le design complet »), D lui ayant été proposée comme
première étape.

Pour choisir plusieurs dates :

| Approche                                      | Pour                                             | Contre                                                            |
| --------------------------------------------- | ------------------------------------------------ | ----------------------------------------------------------------- |
| **1. Une date après l'autre**                 | Même calendrier, soins modifiables à chaque date | Un passage par date                                               |
| 2. Cocher plusieurs heures dans le calendrier | Rapide pour un même soin                         | Un appui de trop réserve une date ; impossible de changer de soin |
| 3. Répéter toutes les x semaines              | Un seul réglage                                  | L'heure n'est pas toujours libre, on ne choisit pas vraiment      |

**1 est retenue** : elle fait partie du design complet choisi par Noé.

## Parcours public

Le choix du premier soin mène toujours directement au calendrier. C'est là, et
non à l'étape « Soin », qu'on peut en ajouter un : un seul soin ne coûte donc
aucun geste de plus.

```
Quand voulez-vous venir ?

  Épilation sourcils     30 min    30 CHF   Retirer
  Soin visage            1 h       90 CHF   Retirer
  + Ajouter un autre soin
  ------------------------------------------------
  1 h 30 en tout · 120 CHF

  [ calendrier : débuts où 1 h 30 d'affilée est libre ]
```

- « Ajouter » rouvre la liste sous le titre « Quel autre soin souhaitez-vous ? »,
  sans les soins déjà pris. Le bouton disparaît au troisième.
- Avec un seul soin, l'écran garde « Changer de soin » et n'affiche pas de total.
- Ajouter ou retirer un soin efface l'heure choisie et recharge le calendrier.
- Les soins se font dans l'ordre où ils ont été choisis.
- L'adresse de la page ne porte que le premier soin : la modifier à chaque ajout
  réinitialiserait le parcours.
- Aucun jour assez long : « Rien d'assez long pour ces soins à la suite. Retirez
  un soin et prenez-le à une autre date, ou appelez Arzu. »

### Ajouter une date

Une fois l'heure choisie, « Ajouter une autre date » apparaît à côté de
« Continuer ». Ne pas y toucher laisse le parcours actuel intact.

```
Quand voulez-vous revenir ?

  Déjà choisi
  Mardi 5 janvier à 14:00    Manucure             Retirer

  Pour cette nouvelle date
  Manucure                   1 h      60 CHF      Changer
  + Ajouter un autre soin

  [ calendrier ]
  [ Continuer ]   Ajouter une autre date
```

- La nouvelle date reprend les mêmes soins ; on peut les changer.
- Renoncer à une date commencée ramène aux dates déjà choisies, sans les perdre.
- Une heure qui se superpose à une date déjà choisie n'est pas proposée.
- Deux visites le même jour sont permises : matin et après-midi, par exemple.
- Le bouton disparaît à la quatrième date.
- Rien n'est retenu avant la confirmation ; l'écran le dit dès deux dates.
- Relecture : les dates dans l'ordre, chacune avec ses soins, leurs heures, son
  prix à payer sur place, « Modifier » et « Retirer ». Pas de total général : on
  paie à chaque visite.
- Écran final : la même liste, tous les formulaires à apporter, et un fichier
  d'agenda contenant un événement par visite.

### Règles de réservation

- **Tout ou rien** : une seule transaction pour toutes les dates. Si une heure
  est prise ou si un soin n'est plus réservable, rien n'est créé. Le message
  nomme la date en cause et rouvre son calendrier ; les autres dates et les
  coordonnées sont gardées.
- **Installation et rangement** réglés sur un soin comptent aussi entre deux
  soins : début du suivant = fin du précédent + son rangement + installation du
  suivant. À zéro, les soins se touchent.
- **Fermetures** : la visite entière tient dans une même plage d'ouverture ; elle
  n'enjambe jamais la pause de midi.
- **Forfait actif** couvrant un des soins : refus qui nomme le soin et propose de
  le retirer ou de le réserver avec le forfait. Le renvoi automatique actuel
  reste réservé au cas d'un seul soin.
- **Bon Realdeals** : coché par soin et par date, jamais repris sur une nouvelle
  date. La date de fin la plus proche borne le calendrier de cette visite. Son
  total compte les autres soins et rappelle le bon.
- **Heures sur demande** : masquées dès deux soins ou deux dates. Si la première
  heure choisie est sur demande, « Ajouter une autre date » n'est pas proposé.
- **Jusqu'à quand** : chaque date respecte la limite de réservation en vigueur.
- Une réservation compte pour une seule tentative dans la limite d'envois.

## Mes rendez-vous

Une carte par visite, avec ses soins et leurs heures. Une fois réservées, les
dates sont indépendantes : déplacer ou annuler l'une ne touche pas les autres.

- **Déplacer** déplace toute la visite. Si un soin du milieu a été annulé, les restants se
  resserrent.
- **Annuler** propose « Tout le rendez-vous » ou un soin précis. Les autres
  gardent leur heure.
- Annuler le soin du milieu laisse un trou, que quelqu'un d'autre peut réserver.
  Avant de confirmer, l'écran annonce l'attente (« Il restera 1 h entre vos deux
  soins ») ; ensuite, « Déplacer » permet de les resserrer, y compris en gardant
  la même heure d'arrivée. Aucune heure ne change sans qu'on l'ait demandé.
- **24 heures** : le délai se compte depuis le premier soin encore confirmé, pour
  toute la visite, y compris pour annuler un seul soin plus tardif.
- Quand il ne reste qu'un soin, il se comporte comme un rendez-vous ordinaire.

## E-mails

- Confirmation : un seul message pour toute la réservation, avec chaque date, ses
  soins, leurs heures et son prix. Le fichier joint contient un événement par
  visite. Le bouton d'ajout direct à l'agenda n'apparaît qu'avec une seule date.
- Déplacement et annulation complète : un message par visite.
- Annulation d'un seul soin : le message actuel, plus ce qui est maintenu
  (« Votre Soin visage à 14:30 est maintenu »).
- Rappel : un seul par visite. Il se vérifie juste avant l'envoi sur toute la
  visite, et non sur le seul premier soin : si elle a changé depuis sa mise en
  file, le message est refait avec les soins restants, ou supprimé s'il n'en reste
  aucun. Sa clé anti-doublon porte la visite et son heure de début : une arrivée
  qui change donne un nouveau rappel, un soin du milieu annulé n'en donne pas.
- Un renvoi depuis « E-mails envoyés » reconstruit le message entier : toutes les
  dates encore confirmées pour une confirmation, la visite pour le reste. Une
  annulation reprend les soins annulés au même instant.
- La page d'un rendez-vous montre les e-mails de toute sa visite et la
  confirmation commune, même si l'envoi est rattaché à un autre soin.

## Admin

- **Agenda** : un bloc par soin, visiblement reliés, sans espace entre eux.
- **Page d'un rendez-vous** : section « Dans la même visite », avec un lien vers
  chaque autre soin. Les autres dates se lisent sur la page du client, comme
  aujourd'hui.
- **Déplacer** : toute la visite par défaut, ou ce soin seulement ; il quitte
  alors la visite.
- **Annuler, noter une absence** : toute la visite, ou ce soin seulement.
  Rétablir reste soin par soin.
- **Soin annulé puis visite déplacée** : le déplacement détache les soins annulés.
  Rétabli plus tard, un tel soin reprend son ancienne heure, seul.
- **Modifier** : corriger les coordonnées ou changer de client vaut pour tous les
  soins confirmés de la visite. Changer l'heure depuis ce formulaire fait sortir
  le soin de la visite ; changer de soin l'y laisse.
- **Bilan de la semaine et page d'un client** : une visite compte une fois, quel
  que soit son nombre de soins, « à venir » compris. Montants et soin habituel ne changent pas.
- **Historique** : une ligne par soin, comme aujourd'hui.
- Si Arzu remplace un soin par un plus long, l'avertissement de superposition
  existant s'applique, y compris avec le soin suivant de la visite.

## Contraintes techniques

- **Base** : `0004` ajoute à `appointment` deux colonnes nullables indexées.
  `visitId` relie les soins d'une visite ; `bookingId` relie les dates confirmées
  ensemble et ne sert qu'à reconstruire la confirmation. `NULL` = rien à relier.
  Migration additive, compatible avec le code en ligne : une seule version
  suffit. Aucun trigger ne change.
- **Créneaux** : le calcul existant reçoit une durée totale, l'installation du
  premier soin et le rangement du dernier. Pas de second moteur. Fournir une durée
  fait sauter le contrôle « ce soin est-il réservable » du chargeur : il faut donc
  le refaire pour chaque soin.
- **Écriture** : `Transaction::run`, puis `BookingLock`, puis, visite après visite,
  recalcul des heures libres et ajout. Le recalcul voit les visites déjà ajoutées :
  deux dates de la même réservation ne peuvent pas se superposer.
- **Déplacement, piège principal** : le trigger contrôle chaque ligne. Décaler
  une visite de 30 minutes ferait buter le premier soin sur l'ancienne place du
  second. Écrire d'abord les soins déplacés vers plus tard, du dernier au
  premier, puis ceux déplacés vers plus tôt, du premier au dernier. Le calcul des heures
  libres exclut tous les rendez-vous de la visite, pas un seul. Les durées sont
  celles enregistrées à la réservation, pour le contrôle comme pour l'écriture.
- **API** : l'ancienne forme à un seul `serviceId` reste acceptée, car des onglets
  ouverts l'utilisent pendant le déploiement. « Mes rendez-vous » reste une liste
  à plat, avec `visitId` en plus ; l'écran regroupe. Déplacer agit toujours sur
  toute la visite ; annuler n'agit que sur un soin, sauf demande explicite pour
  la visite. `docs/api.md` est mis à jour.
- L'API vérifie les limites : trois soins par visite sans doublon, quatre dates.

## Vérification

Tests PHPUnit :

- créneaux avec durée totale, pause de midi et rangement intermédiaire ;
- tout ou rien, y compris face à une réservation simultanée, et la date en cause
  nommée ;
- même soin à deux dates, soins différents, deux visites le même jour, deux dates
  qui se superposent ;
- annuler ou déplacer une date sans toucher l'autre ;
- déplacement de 15 minutes dans les deux sens, et après l'annulation du milieu ;
- délai de 24 heures compté depuis le premier soin, même pour annuler le dernier ;
- resserrer sans changer l'heure d'arrivée ; soin annulé détaché par un déplacement ;
- rappel refait quand un soin est annulé entre la file et l'envoi ;
- une confirmation par réservation, un rappel par visite ; visites comptées une
  fois ;
- forfait actif, bons, doublon, quatrième soin, cinquième date, ancienne forme de l'API.

Vitest pour les totaux, l'ajout ou le retrait d'un soin ou d'une date, et les
heures masquées par une date déjà choisie. Pas de test de
navigateur. La PR liste les parcours à essayer à la main.

## Choix faits par Claude, à relire

1. Trois soins au maximum par visite, quatre dates par réservation.
2. Soins et dates s'ajoutent sur l'écran du calendrier.
3. Le client déplace toute la visite, jamais un soin isolé.
4. Le délai de 24 heures suit le premier soin.
5. Le commentaire est recopié sur chaque soin, pour qu'Arzu le voie partout.
6. La saisie groupée par Arzu attend la deuxième étape.
7. Une seule date indisponible bloque toute la confirmation, jusqu'à ce qu'on en
   choisisse une autre.
8. Un soin du milieu annulé laisse un trou annoncé, plutôt que d'avancer les
   suivants d'office.
9. Un soin annulé quitte la visite dès qu'elle est déplacée.
10. Dans l'admin, coordonnées et client se modifient pour toute la visite.

## Laissé à la réalisation

Noms de classes, forme exacte des requêtes et des réponses, rendu du lien entre
les blocs de l'agenda (dans le système visuel existant), formulations finales
selon `docs/vocabulaire.md`.
