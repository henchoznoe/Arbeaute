# Améliorations possibles

Audit du 24.12.2026 sur la version 1.5.0 : code, site en ligne, fiche Google et
résultats de recherche. À tenir à jour : cocher ce qui est livré, avec le numéro
de la PR, et ajouter les idées à la suite de leur section.

**Taille** : P (petit changement), M (plusieurs fichiers), G (à concevoir
d'abord). **Preuve** : _testé_ (reproduit sur la base de test), _lu_ (constaté
dans le code ou en ligne), _à vérifier_ (soupçon, non confirmé).

## Par où commencer

1. ~~**R1, R2** : règle d'annulation et rappels.~~ Faits.
2. ~~**S1** : fermer l'accès aux rendez-vous d'autrui.~~ Fait.
3. ~~**B1 à B9** : les bugs.~~ Faits.
4. **C1** : le forfait d'épilation, sans code, avec Arzu.
5. **G1** : les horaires de la fiche Google, sans code.
6. **K2** : la liste d'attente, le prochain gros morceau de code.

## Rappels et règle d'annulation

Décidé avec Noé le 24.12.2026 : **le week-end ne compte pas** dans les 24 heures.
Pour un lundi à 9 h, la limite est vendredi à 9 h et le rappel part le jeudi
matin. Un test le contrôle sur toute une année : le rappel laisse au moins 23
heures avant la limite pour un rendez-vous en semaine.

R1, R2, R3 et R5 : [PR 11](https://github.com/henchoznoe/Arbeaute/pull/11).
R4, R8 et R9 : [PR 14](https://github.com/henchoznoe/Arbeaute/pull/14).

- [x] **R1. Une seule règle d'annulation**, sur le site, dans les e-mails et dans
      les conditions générales.
- [x] **R2. Rappel deux jours ouvrables avant**, à 8 h en hiver et 9 h en été.
      Demande de changer l'heure de la tâche `reminders` dans hPanel (`0 7 * * *`).
- [x] **R3. Pas de rappel dans les 24 heures qui suivent la réservation.**
- [x] **R5. Droit à l'erreur.** Trente minutes après la réservation pour déplacer
      ou annuler, même si la limite est déjà passée.
- [x] **R4. Second rappel, la veille** : « À demain, 14:00 », avec l'adresse et le
      formulaire à apporter. Rien à changer dans hPanel : c'est la même tâche.
- [x] **R8. Formulaire de consentement dans l'e-mail** : un bouton dans la
      confirmation et les rappels. Un lien, pour ouvrir toujours la dernière version.
- [x] **R9. Annulation dans l'agenda du client** : un `.ics` retire l'événement, ou
      le met à jour s'il reste des soins.

## Comptes client et sécurité

Décidé avec Noé le 24.12.2026 : **un code reçu par e-mail, pas de mot de passe**,
et l'appareil reconnu 30 jours. Un mot de passe peut s'ajouter plus tard.

S1, S2, S3 et S5 : [PR 12](https://github.com/henchoznoe/Arbeaute/pull/12).
S4 et S9 : [PR 14](https://github.com/henchoznoe/Arbeaute/pull/14).

- [x] **S1. Code avant d'ouvrir « Mes rendez-vous ».** Réserver n'ouvre plus
      l'espace.
- [x] **S2. Liens d'e-mail signés**, valables 30 jours. Les anciens liens mènent à
      la demande de code.
- [x] **S3. Nom et téléphone protégés** : une réservation ne modifie plus la fiche
      d'une personne connue.
- [x] **S4. Mes coordonnées** dans « Mes rendez-vous » : téléphone, rappels, adresse
      (avec un code), téléchargement de ses données.
- [x] **S5. Limites de tentatives derrière le CDN.** Rien à changer : d'après la
      documentation de Hostinger, `REMOTE_ADDR` est bien l'adresse du visiteur.
- [x] **S9. Données de santé** : la politique de confidentialité les nomme et dit
      comment les faire effacer.
- [x] **S10. Un accès pour Arzu, un pour Noé** (décidé le 29.12.2026, après un
      premier refus le 24). Prénom et mot de passe à la connexion, mêmes droits ;
      l'historique nomme la personne et note les connexions pendant 90 jours.

## Bugs

B1 à B9 : corrigés dans la [PR 10](https://github.com/henchoznoe/Arbeaute/pull/10).
B10 et B11 : [PR 14](https://github.com/henchoznoe/Arbeaute/pull/14).

- [x] **B1. Corriger un téléphone change le prix.** _Testé._ Taille P.
      « Corriger les informations » reprend le prix et la durée actuels de la
      prestation : un rendez-vous pris à 90 CHF passe à 120 CHF sans que rien ne
      le dise. Garder les valeurs d'origine si le soin ne change pas
      (`AdminAppointments::save`).
- [x] **B2. Déplacer une séance après la fin du forfait.** _Testé._ Taille P. Le
      calendrier propose ces dates, puis affiche un « problème technique »,
      côté client comme côté Arzu. Arrêter le calendrier à la date de fin et
      donner un message clair.
- [x] **B3. Rétablir une séance déjà redonnée et reprise.** _Testé._ Taille P.
      Même erreur technique ; dire que le forfait n'a plus de séance libre
      (`AppointmentStatus::change`).
- [x] **B4. Demandes restées sans réponse.** _Testé._ Taille P. Deux demandes
      dont l'heure est passée empêchent la personne d'en refaire une, sans
      limite de temps (`LateRequests::create`). Elles restent aussi affichées
      « en attente » chez elle. L'API permet encore d'en accepter une pour une
      heure passée.
- [x] **B5. Déplacement et durée raccourcie.** _Testé._ Taille P. Si un soin
      devient plus court au catalogue, un ancien rendez-vous peut être déplacé à
      une heure où il finit après la fermeture (19:00 au lieu de 18:30 dans le
      test). `Visit::moveRequest` doit suivre la durée enregistrée.
- [x] **B6. Demandes précédentes tronquées.** _Lu._ Taille P. La liste s'arrête à
      50, de la plus ancienne à la plus récente : les nouvelles finiront par ne
      plus apparaître.
- [x] **B7. E-mail bloqué « En attente ».** _Lu._ Taille P. Si le serveur
      s'arrête pendant le troisième essai, le message n'est ni repris ni déclaré
      en échec (`Outbox::drain`).
- [x] **B8. Conditions générales sur les forfaits.** _Lu._ Taille P. Elles disent
      que les séances se planifient avec Arzu, alors qu'elles se réservent en
      ligne.
- [x] **B9. Petites choses.** _Lu._ Taille P. `/favicon.ico` répond 404 ;
      `/api/health` annonce la version « dev » ; un commentaire du code renvoie à
      un `SECURITY.md` qui n'existe pas.

- [x] **B10. Erreur 500 sous plusieurs demandes à la fois.** Hostinger refuse plus de
      20 nouvelles connexions à la base par seconde. Elles sont réutilisées, et un
      refus est retenté.
- [x] **B11. Supprimer les colonnes devenues inutiles** : temps, conseils et
      questions. Le contrôle des chevauchements porte sur les heures du soin.
- [x] **B12. Supprimer `occupiedStartsAt` et `occupiedEndsAt`.** Taille P, à livrer
      dans la version suivante : la 1.8.0 les écrit encore pendant la mise en ligne.

## Pour Arzu

A4 et A5 : [PR 13](https://github.com/henchoznoe/Arbeaute/pull/13).
A6, A8, A9, A10, A12, A14 et A15 : [PR 16](https://github.com/henchoznoe/Arbeaute/pull/16).
A3 : [PR 17](https://github.com/henchoznoe/Arbeaute/pull/17).

- [x] **A3. Plusieurs soins en une fois.** _Lu._ Taille M. Les clients le peuvent,
      Arzu non. C'était la « deuxième étape » prévue.
- [x] **A4. Notes visibles sur le rendez-vous**, avec un champ « Allergies » à
      part.
- [x] **A5. Repères dans l'agenda** : allergies, formulaire à signer, premier
      rendez-vous, absences passées, remarque, note.
- [x] **A6. Bloquer un moment depuis l'agenda.** _Lu._ Taille M. Toucher une heure
      libre ne propose qu'un rendez-vous. Ajouter « Pause ou absence ».
- [x] **A8. Prix différent pour une personne.** Taille M. Rabais, geste
      commercial, soin raccourci.
- [x] **A9. Bilan du mois et de l'année.** _Lu._ Taille M. Les chiffres
      s'arrêtent à la semaine. Montrer l'évolution, les soins qui rapportent, les
      heures creuses, les personnes qui reviennent.
- [x] **A10. Clients à recontacter.** Taille M. Qui n'est pas revenu depuis trois
      mois, quel forfait se termine bientôt.
- [x] **A12. Message aux clients d'une journée.** Taille M. En cas de maladie :
      annuler ou prévenir tout le monde en un geste.
- [x] **A14. Réunir deux fiches.** Taille M. Une adresse corrigée sur un
      rendez-vous crée une seconde fiche pour la même personne.
- [x] **A15. Remplir les trous.** Taille M. Proposer d'abord les heures qui
      touchent un autre rendez-vous, pour éviter les 20 minutes perdues.

## Pour les clients

K1, K5 et K7 : [PR 17](https://github.com/henchoznoe/Arbeaute/pull/17).

- [ ] **K1. Montrer les avis Google.** _Lu._ Taille P. **4,9 sur 5 avec 109 avis**,
      parmi les plus nombreux de Bulle, et le site n'en dit rien. Afficher la
      note, trois avis et le lien. **Fait sauf les trois avis** : leurs textes sont
      à coller dans `src/lib/constants/reviews.ts`.
- [ ] **K2. Liste d'attente.** Taille G. « Prévenez-moi si une heure se libère ».
      Très utile avec deux jours d'ouverture par semaine.
      **Reporté** par Noé.
- [ ] **K3. « Je ne sais pas quel soin choisir ».** Taille M. Deux ou trois
      questions simples, ou un premier rendez-vous de conseil.
      **Reporté** : à voir avec Arzu.
- [x] **K5. Demander un avis après la visite.** Taille M. Un seul e-mail, à toutes
      les personnes et sans trier les mécontents : Google l'interdit.
- [x] **K7. Prochaine heure libre visible.** Taille M. Sur la page d'un soin :
      « Prochaine heure libre : lundi à 9:15 », lue en direct, jamais gardée en
      mémoire.
- [ ] **K8. Photos.** Aucun code pour les soins. L'institut, et des avant-après
      avec accord écrit.
      **Reporté** : à voir avec Arzu.

## Contenu, à voir avec Arzu

Se règle dans l'administration, sans développement.

- [ ] **C1. Forfait épilation laser plus cher que les séances.** _Lu._ 1600 CHF
      pour 8 séances, soit 200 CHF chacune. À l'unité, le visage coûte 100 CHF,
      les aisselles 120, les demi-jambes 170 : seules les jambes complètes
      (290 CHF) y gagnent, et la description ne les cite pas. Prix à revoir, ou
      un forfait par zone. Le soin du dos à l'argile y figure sans doute par
      erreur.
      **Reporté** : à voir avec Arzu.
- [x] **C2. Textes des soins** : les 38 soins ont un texte, installé par la
      migration `0009`. Arzu peut les corriger dans l'administration ; à lui faire
      confirmer, surtout ce qui touche à la santé (laser, peelings, sourcils).
- [ ] **C3. Fautes et doublons.** _Lu._ « Réhaussement » s'écrit « Rehaussement ».
      Endosphères « Corps » et « Corps + visage » ont le même texte et la même
      photo. Trois soins n'ont pas de photo.
      **Reporté** : à voir avec Arzu.
- [ ] **C4. Durées à confirmer.** _Lu._ Retouche des sourcils : 3 h, autant que le
      microblading complet. Lèvre au fil : 30 min.
      **Reporté** : à voir avec Arzu.
- [ ] **C5. Portrait de l'accueil.** _Lu._ Le détourage des cheveux se voit sur
      grand écran. Une photo faite sur place serait plus chaleureuse.
      **Reporté** : à voir avec Arzu.

## Référencement

La base est saine : pages prérendues, adresses canoniques, plan du site, vrais
404, données de l'institut. Ce qui manque, c'est du contenu et de la cohérence
locale. Sur une recherche d'essai « institut de beauté Bulle épilation laser
soins visage », le site n'est pas dans les dix premiers résultats ; il est
premier sur son nom.

G6, G10 et G12 : [PR 17](https://github.com/henchoznoe/Arbeaute/pull/17).

### Hors du site

- [ ] **G1. Horaires de la fiche Google.** _Lu._ Elle annonce lundi et mardi
      8:00–11:30 et 13:30–18:30, plus **mercredi matin**. Le site dit lundi
      8:30–11:30 et 13:30–19:30, mardi 8:30–11:30 et 13:00–19:30, mercredi fermé.
      Corriger celui qui se trompe.
      **Reporté** : Noé s’en occupe plus tard.
- [ ] **G2. Ancien site `arbeaute.ch`.** _Lu._ Toujours en ligne, il concurrence
      le nouveau. Le rediriger (301) vers `www.arbeaute-bulle.ch`, sans toucher
      aux e-mails `@arbeaute.ch`.
      **En attente** : Noé n’a pas la main sur ce site, son créateur doit le
      supprimer.
- [ ] **G3. Annuaires.** _Lu._ local.ch, search.ch et 1820.ch indiquent encore
      « Rue de la Condémine ». Mettre partout le même nom, la même adresse et le
      même téléphone.
      **Reporté** : Noé demandera la mise à jour plus tard.
- [ ] **G4. Compléter la fiche Google.** Lien de réservation direct, soins et
      prix, photos, réponses aux avis, adresse du site avec `www`.
      **Reporté** : Noé s’en occupe plus tard.
- [x] **G5. Search Console.** Premier contrôle fait le 25.12.2026. Le suivi
      continue dans [seo.md](seo.md).

### Dans le site

C2, G7, G8, G9 et G11 : [PR 15](https://github.com/henchoznoe/Arbeaute/pull/15).

- [x] **G6. Une page par famille de soins.** _Lu._ Taille M. « Épilation laser à
      Bulle » n'a aucune page : seulement une ancre dans `/prestations` et neuf
      pages presque vides. Créer `/prestations/epilation-laser`, etc., avec
      présentation, prix, questions fréquentes et liens. **Le plus gros gain
      possible**, les textes de C2 étant écrits.
- [x] **G7. « Bulle » dans les titres** : « Épilation laser visage à Bulle |
      Arbeauté », de même pour les prestations, les forfaits, l'institut et le
      contact.
- [x] **G8. Descriptions de page** : un soin sans texte prend celui de son groupe,
      et un soin à la minute n'annonce plus « 1 min ».
- [x] **G9. Lien vers la bonne fiche Maps** : itinéraire, carte, e-mails et données
      de l'institut visent la fiche Arbeauté et ses avis.
- [x] **G10. Adresses maladroites.** _Lu._ Taille M. `corps-copie` et
      `epilation-dielectrique-tarif` : l'adresse d'une copie ne suit pas son
      nouveau nom. Les corriger avec une redirection de l'ancienne.
- [x] **G11. Données structurées des soins** : le soin, son prix et le fil d'Ariane.
      Pas d'avis : Google n'affiche pas les étoiles qu'un commerce se donne.
- [x] **G12. Mesurer les visites.** _Lu._ Taille M. Aucune statistique : impossible
      de savoir ce qui amène des réservations. Un outil sans cookie suffit ; la
      politique de confidentialité est à adapter.
- [ ] **G13. Articles de conseil.** Taille M. Trois ou quatre, utiles et signés
      Arzu : « Combien de séances de laser ? », « Microblading ou
      microshading ? ». Après G6.
      **Reporté** : à voir avec Arzu.

## Déjà tranché, ne pas reproposer

- Garder le texte des e-mails envoyés (24.12.2026).
- Prévenir Arzu des réservations, par e-mail, SMS ou notification : elle préfère
  ouvrir l'agenda (24.12.2026).
- Temps avant et après un soin, conseils et questions fréquentes par prestation :
  retirés, Arzu ne s'en sert pas (24.12.2026).
- Tests de bout en bout dans un navigateur (`AGENTS.md`).

## Non retenu

Écarté par Noé le 24.12.2026, puis A2 et K4 le 25.12.2026.

- R6, bouton « Je confirme ma venue » dans le rappel ; R7, rappels par SMS.
- S6, sauvegarde hors de Hostinger ; S7, alerte quand une tâche planifiée échoue ;
  S8, durée de conservation.
- A2, ajouter quelqu'un sans adresse : l'e-mail reste obligatoire.
- A7, suivi des paiements ; A11, agenda dans le téléphone d'Arzu ; A13, WhatsApp et
  SMS à côté d'« Appeler » ; A16, jours fériés proposés d'avance.
- K4, e-mail pour reprendre le même soin ; K6, bons cadeaux ; K9, étage, parking et bus ; K10, vacances annoncées ; K11,
  moyens de paiement ; K12, réserver pour quelqu'un d'autre ; K13, autres langues.
