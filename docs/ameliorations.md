# Améliorations possibles

Audit du 24.12.2026 sur la version 1.5.0 : code, site en ligne, fiche Google et
résultats de recherche. À tenir à jour : cocher ce qui est livré, avec le numéro
de la PR, et ajouter les idées à la suite de leur section.

**Taille** : P (petit changement), M (plusieurs fichiers), G (à concevoir
d'abord). **Preuve** : _testé_ (reproduit sur la base de test), _lu_ (constaté
dans le code ou en ligne), _à vérifier_ (soupçon, non confirmé).

## Par où commencer

1. **R1, R2** : une seule règle d'annulation, et des rappels qui laissent le
   temps d'annuler.
2. **S1** : fermer l'accès aux rendez-vous d'autrui avec sa seule adresse.
3. ~~**B1 à B9** : les bugs.~~ Faits.
4. **C1, C2** : le forfait d'épilation et les textes des soins, sans code.
5. **G1 à G3** : fiche Google, ancien site et annuaires, sans code.
6. **A1, A2** : prévenir Arzu, et accepter une personne sans e-mail.

## Rappels et règle d'annulation

Arzu reçoit surtout le lundi et le mardi. Le rappel part à 6 h en hiver (7 h en
été), la veille en jours de calendrier. Pour un lundi à 8 h 30, il arrive donc
**dimanche à 6 h, 2 h 30 avant la fin du délai d'annulation**.

- [ ] **R1. Une seule règle d'annulation.** _Lu._ Taille P, **à décider**.
      Les conditions générales disent que le week-end ne compte pas dans les 24
      heures (`src/pages/terms.tsx`). Le site et les e-mails, eux, le comptent
      (`LocalTime::customerChangeDeadline`). Pour un lundi à 9 h, les conditions
      donnent vendredi 9 h et le site dimanche 9 h. Comme la séance est due à
      100 % après le délai, un désaccord est probable. Soit on corrige le texte,
      soit on change le calcul (et la règle « 24 heures réelles » d'`AGENTS.md`).
- [ ] **R2. Rappel deux jours ouvrables avant, vers 9 h.** _Lu._ Taille P.
      Lundi → jeudi, mardi → vendredi, mercredi → lundi. Il suffit d'étendre la
      fenêtre de `ScheduledMail::reminderWindow` et de décaler le cron de hPanel.
      Rien n'est envoyé en double : la clé dépend de l'heure du rendez-vous.
      Convient aux deux réponses possibles à R1.
- [ ] **R3. Pas de rappel juste après une réservation.** Taille P. Avec R2, qui
      réserve le vendredi pour le lundi recevrait un rappel aussitôt. Ne pas
      rappeler un rendez-vous pris depuis moins de 24 heures.
- [ ] **R4. Second rappel court, la veille.** Taille M. « À demain, 14:00 »,
      avec l'adresse et le formulaire à apporter. Utile contre les oublis une
      fois le délai passé.
- [ ] **R5. Droit à l'erreur.** Taille P. On peut réserver 12 heures avant, mais
      plus rien changer à moins de 24 heures : une erreur d'heure est alors
      définitive. Laisser annuler en ligne pendant 30 minutes après la prise.
- [ ] **R6. Bouton « Je confirme ma venue »** dans le rappel, visible dans
      l'agenda. Taille M. Arzu saurait qui appeler.
- [ ] **R7. Rappels par SMS.** Taille G, service payant. À n'envisager que si
      les absences restent nombreuses après R2.
- [ ] **R8. Formulaire de consentement dans l'e-mail.** _Lu._ Taille P. Il n'est
      montré qu'à l'écran, or « sans lui, le soin ne peut pas commencer ». Le
      joindre à la confirmation et au rappel.
- [ ] **R9. Annulation dans l'agenda du client.** Taille P. L'e-mail
      d'annulation ne contient pas de `.ics` : l'événement reste dans son
      téléphone.

## Comptes client et sécurité

- [ ] **S1. Vérifier l'adresse avant d'ouvrir « Mes rendez-vous ».** _Lu._
      Taille M. Aujourd'hui, connaître l'adresse de quelqu'un suffit pour voir
      ses soins, les déplacer ou les annuler. Réserver avec cette adresse ouvre
      aussi son espace, et peut remplacer son nom et son téléphone
      (`BookingController::book`, `Customers::upsert`). C'était un choix assumé
      dans la politique de confidentialité ; les soins affichés sont pourtant
      intimes (épilation du maillot, par exemple).

      | Option                      | Pour                                              | Contre                                                                   |
      | --------------------------- | ------------------------------------------------- | ------------------------------------------------------------------------ |
      | **A. Code reçu par e-mail** | Rien à retenir, prouve que l'adresse est la sienne | Attendre un e-mail ; compte dans la limite d'envoi                       |
      | B. Mot de passe             | Familier, immédiat                                | Vite oublié pour deux visites par an ; il faut aussi « mot de passe oublié » |
      | C. Les deux                 | Chacun son choix                                  | Deux fois plus d'écrans et de cas à tester                               |

      **Conseil : A**, avec « Rester connecté sur cet appareil ». Le compte existe
      déjà, il ne lui manque qu'une preuve. B peut s'ajouter plus tard. Réserver
      doit rester possible sans compte.

- [ ] **S2. Liens d'e-mail signés.** _Lu._ Taille P, avec S1. Le lien « Déplacer
      ou annuler » contient l'adresse en clair et marche pour n'importe quelle
      adresse. Le remplacer par un jeton signé, limité dans le temps. Garder
      l'ancien lien quelque temps : il mènerait au code.
- [ ] **S3. Nom et téléphone protégés.** Taille P, avec S1. Une réservation non
      vérifiée ne doit plus modifier la fiche d'une personne connue.
- [ ] **S4. Mon profil.** Taille M, après S1. Changer soi-même son téléphone, son
      adresse et ses rappels ; télécharger ses données.
- [ ] **S5. Limites de tentatives derrière le CDN.** _À vérifier._ Taille P. Le
      site répond par le CDN de Hostinger (`server: hcdn`). Si PHP reçoit
      l'adresse du CDN au lieu de celle du visiteur, tout le monde partage les
      mêmes limites : cinq réservations par heure pour tout le site. À contrôler
      en notant `REMOTE_ADDR` pour deux connexions différentes.
- [ ] **S6. Sauvegarde hors de Hostinger.** _Lu._ Taille M. Les copies de la nuit
      sont chez le même hébergeur que la base. En garder une ailleurs, chiffrée,
      et essayer une restauration.
- [ ] **S7. Alerte quand une tâche planifiée échoue.** _Lu._ Taille P. Si les
      rappels ou la sauvegarde s'arrêtent, personne n'est prévenu.
- [ ] **S8. Durée de conservation.** _Lu._ Taille M. Rien n'est jamais effacé.
      Fixer une durée, par exemple après plusieurs années sans visite.
- [ ] **S9. Données de santé.** _Lu._ Taille P. La politique de confidentialité
      dit « aucune donnée de santé », puis cite une allergie notée sur la fiche.
      Corriger le texte ; à faire relire si les notes en contiennent.

## Bugs

B1 à B9 : corrigés dans la [PR 10](https://github.com/henchoznoe/Arbeaute/pull/10).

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

## Pour Arzu

- [ ] **A1. Être prévenue d'une réservation ou d'une annulation.** _Lu._ Taille M.
      Aujourd'hui, seules les demandes de dernière minute lui écrivent. Le plus
      utile : une notification sur son téléphone, l'administration étant déjà
      installable. Plus simple : un e-mail, seulement pour aujourd'hui et demain.
- [ ] **A2. Ajouter quelqu'un sans adresse e-mail.** _Lu._ Taille G. L'e-mail est
      obligatoire même pour un rendez-vous pris par téléphone, ce qui pousse à
      inventer une adresse. L'adresse sert d'identité partout : à concevoir.
- [ ] **A3. Plusieurs soins en une fois.** _Lu._ Taille M. Les clients le peuvent,
      Arzu non. C'était la « deuxième étape » prévue.
- [ ] **A4. Notes visibles sur le rendez-vous.** _Lu._ Taille P. Allergies et
      préférences ne se voient qu'en ouvrant la fiche du client.
- [ ] **A5. Repères dans l'agenda.** _Lu._ Taille P. Remarque du client, première
      visite, formulaire à signer, absences passées.
- [ ] **A6. Bloquer un moment depuis l'agenda.** _Lu._ Taille M. Toucher une heure
      libre ne propose qu'un rendez-vous. Ajouter « Pause ou absence ».
- [ ] **A7. Suivre les paiements.** _Lu._ Taille G. Noter « payé », comment et
      combien. Surtout pour les forfaits en deux ou trois fois : rien ne dit ce
      qui a été réglé.
- [ ] **A8. Prix différent pour une personne.** Taille M. Rabais, geste
      commercial, soin raccourci.
- [ ] **A9. Bilan du mois et de l'année.** _Lu._ Taille M. Les chiffres
      s'arrêtent à la semaine. Montrer l'évolution, les soins qui rapportent, les
      heures creuses, les personnes qui reviennent.
- [ ] **A10. Clients à recontacter.** Taille M. Qui n'est pas revenu depuis trois
      mois, quel forfait se termine bientôt.
- [ ] **A11. Agenda dans son téléphone.** Taille M. Un lien secret à ajouter dans
      l'agenda Apple ou Google, en lecture seule.
- [ ] **A12. Message aux clients d'une journée.** Taille M. En cas de maladie :
      annuler ou prévenir tout le monde en un geste.
- [ ] **A13. WhatsApp et SMS à côté d'« Appeler ».** Taille P. Ouvre un message
      déjà rédigé, sans service payant.
- [ ] **A14. Réunir deux fiches.** Taille M. Une adresse corrigée sur un
      rendez-vous crée une seconde fiche pour la même personne.
- [ ] **A15. Remplir les trous.** Taille M. Proposer d'abord les heures qui
      touchent un autre rendez-vous, pour éviter les 20 minutes perdues.
- [ ] **A16. Jours fériés fribourgeois.** Taille P. Les proposer d'avance dans
      « Jours particuliers ».

## Pour les clients

- [ ] **K1. Montrer les avis Google.** _Lu._ Taille P. **4,9 sur 5 avec 109 avis**,
      parmi les plus nombreux de Bulle, et le site n'en dit rien. Afficher la
      note, deux ou trois avis choisis avec accord, et le lien.
- [ ] **K2. Liste d'attente.** Taille G. « Prévenez-moi si une heure se libère ».
      Très utile avec deux jours d'ouverture par semaine.
- [ ] **K3. « Je ne sais pas quel soin choisir ».** Taille M. Deux ou trois
      questions simples, ou un premier rendez-vous de conseil.
- [ ] **K4. Reprendre le même soin.** Taille P. Après la visite, un e-mail qui
      propose la bonne date (remplissage à trois semaines, laser à six), avec les
      conseils après le soin.
- [ ] **K5. Demander un avis après la visite.** Taille M. Un seul e-mail, à toutes
      les personnes et sans trier les mécontents : Google l'interdit.
- [ ] **K6. Bons cadeaux.** Taille G. Commande en ligne, paiement sur place ou par
      TWINT, code vérifié par Arzu.
- [ ] **K7. Prochaine heure libre visible.** Taille M. Sur la page d'un soin :
      « Prochaine heure libre : lundi à 9:15 », lue en direct, jamais gardée en
      mémoire.
- [ ] **K8. Photos.** Aucun code pour les soins. L'institut, et des avant-après
      avec accord écrit.
- [ ] **K9. Venir à l'institut.** Taille P. Étage, sonnette, parking, bus : dans la
      page Contact et dans le rappel.
- [ ] **K10. Vacances annoncées.** _Lu._ Taille P. Les fermetures de l'agenda ne
      s'affichent pas sur l'accueil ni dans Contact.
- [ ] **K11. Moyens de paiement.** Taille P. « Payer sur place » ne dit pas si
      TWINT ou la carte sont acceptés.
- [ ] **K12. Réserver pour quelqu'un d'autre.** Taille M. Une mère qui réserve pour
      sa fille avec la même adresse renomme sa propre fiche.
- [ ] **K13. Autres langues.** Taille G. Allemand ou anglais, si Arzu en voit le
      besoin.

## Contenu, à voir avec Arzu

Se règle dans l'administration, sans développement.

- [ ] **C1. Forfait épilation laser plus cher que les séances.** _Lu._ 1600 CHF
      pour 8 séances, soit 200 CHF chacune. À l'unité, le visage coûte 100 CHF,
      les aisselles 120, les demi-jambes 170 : seules les jambes complètes
      (290 CHF) y gagnent, et la description ne les cite pas. Prix à revoir, ou
      un forfait par zone. Le soin du dos à l'argile y figure sans doute par
      erreur.
- [ ] **C2. Textes des soins.** _Lu._ **27 soins sur 38 n'ont aucune
      description**, et aucun n'a de conseils, de contre-indications ni de
      questions fréquentes. Les champs existent et la page les affiche déjà.
      Commencer par l'épilation laser, puis le microblading, les peelings et
      l'onglerie. Je peux préparer des brouillons ; Arzu doit valider tout ce qui
      touche à la santé.
- [ ] **C3. Fautes et doublons.** _Lu._ « Réhaussement » s'écrit « Rehaussement ».
      Endosphères « Corps » et « Corps + visage » ont le même texte et la même
      photo. Trois soins n'ont pas de photo.
- [ ] **C4. Durées à confirmer.** _Lu._ Retouche des sourcils : 3 h, autant que le
      microblading complet. Lèvre au fil : 30 min.
- [ ] **C5. Portrait de l'accueil.** _Lu._ Le détourage des cheveux se voit sur
      grand écran. Une photo faite sur place serait plus chaleureuse.

## Référencement

La base est saine : pages prérendues, adresses canoniques, plan du site, vrais
404, données de l'institut. Ce qui manque, c'est du contenu et de la cohérence
locale. Sur une recherche d'essai « institut de beauté Bulle épilation laser
soins visage », le site n'est pas dans les dix premiers résultats ; il est
premier sur son nom.

### Hors du site

- [ ] **G1. Horaires de la fiche Google.** _Lu._ Elle annonce lundi et mardi
      8:00–11:30 et 13:30–18:30, plus **mercredi matin**. Le site dit lundi
      8:30–11:30 et 13:30–19:30, mardi 8:30–11:30 et 13:00–19:30, mercredi fermé.
      Corriger celui qui se trompe.
- [ ] **G2. Ancien site `arbeaute.ch`.** _Lu._ Toujours en ligne, il concurrence
      le nouveau. Le rediriger (301) vers `www.arbeaute-bulle.ch`, sans toucher
      aux e-mails `@arbeaute.ch`.
- [ ] **G3. Annuaires.** _Lu._ local.ch, search.ch et 1820.ch indiquent encore
      « Rue de la Condémine ». Mettre partout le même nom, la même adresse et le
      même téléphone.
- [ ] **G4. Compléter la fiche Google.** Lien de réservation direct, soins et
      prix, photos, réponses aux avis, adresse du site avec `www`.
- [ ] **G5. Search Console.** _À vérifier._ Contrôler que le site y est, que le
      plan du site est lu et que rien n'est tombé depuis le changement du 22.12.

### Dans le site

- [ ] **G6. Une page par famille de soins.** _Lu._ Taille M. « Épilation laser à
      Bulle » n'a aucune page : seulement une ancre dans `/prestations` et neuf
      pages presque vides. Créer `/prestations/epilation-laser`, etc., avec
      présentation, prix, questions fréquentes et liens. **Le plus gros gain
      possible, à condition d'écrire C2.**
- [ ] **G7. « Bulle » dans les titres.** _Lu._ Taille P. « Épilation laser —
      Visage | Arbeauté » deviendrait « Épilation laser visage à Bulle |
      Arbeauté ». Même chose pour « Nos prestations » et « Forfaits de soins ».
- [ ] **G8. Descriptions de page.** _Lu._ Taille P. Les 27 soins sans texte
      partagent la même phrase vide. L'épilation diélectrique annonce « 1 min,
      2 CHF / min ».
- [ ] **G9. Lien vers la bonne fiche Maps.** _Lu._ Taille P. « Itinéraire », la
      carte et les données de l'institut visent l'adresse « Rue du Marché 25 »,
      sans nom ni avis. La fiche Arbeauté existe et porte désormais l'adresse
      « Place du marché 25 » (identifiant `ChIJadVPbANjjkcRRCAGUiDOG2E`).
- [ ] **G10. Adresses maladroites.** _Lu._ Taille M. `corps-copie` et
      `epilation-dielectrique-tarif` : l'adresse d'une copie ne suit pas son
      nouveau nom. Les corriger avec une redirection de l'ancienne.
- [ ] **G11. Données structurées des soins.** _Lu._ Taille P. Ajouter le soin, son
      prix et le fil d'Ariane. Ne pas baliser les avis de l'institut : Google
      n'affiche pas les étoiles qu'un commerce se donne à lui-même.
- [ ] **G12. Mesurer les visites.** _Lu._ Taille M. Aucune statistique : impossible
      de savoir ce qui amène des réservations. Un outil sans cookie suffit ; la
      politique de confidentialité est à adapter.
- [ ] **G13. Articles de conseil.** Taille M. Trois ou quatre, utiles et signés
      Arzu : « Combien de séances de laser ? », « Microblading ou
      microshading ? ». Après G6.

## Déjà tranché, ne pas reproposer

- Comptes séparés pour l'administration et journal des connexions (24.12.2026).
- Garder le texte des e-mails envoyés (24.12.2026).
- Tests de bout en bout dans un navigateur (`AGENTS.md`).
