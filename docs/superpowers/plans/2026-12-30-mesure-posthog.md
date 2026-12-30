# Mesure avec PostHog — plan de réalisation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** voir où les clients cliquent, hésitent et abandonnent, regarder les visites de ceux qui l'acceptent, et recevoir les erreurs du site.

**Architecture :** une façade minuscule (`src/lib/analytics/index.ts`) est la seule partie chargée d'emblée ; elle met les appels en file. Au repos, elle importe `client.ts`, qui contient `posthog-js`, les règles de pages et le nettoyage. La bannière se charge avec lui.

**Tech Stack :** React Router v8, TypeScript, Vitest, `posthog-js` 1.467.14 (exact), GitHub Actions. Aucun changement PHP ni SQL.

**Spec :** [2026-12-30-mesure-posthog-design.md](../specs/2026-12-30-mesure-posthog-design.md). À lire avec ce plan.

## État au 30.12.2026

- Spec validée par Noé (« Oui, fais le plan »). Ce plan n'est **pas encore relu**. Aucun code écrit.
- Branche locale `feat/mesure-posthog`, deux commits de documentation, rien de poussé.
- Noé a créé l'organisation Arbeauté sur PostHog et relié le connecteur PostHog, resté « pending » dans la session précédente : accès non vérifié.

### Prouvé sur une page jetable, avec un faux serveur PostHog

- `cookieless_mode: 'on_reject'` + `opt_out_capturing_by_default: true` : avant la réponse, événements et erreurs partent, et cookies, `localStorage` et `sessionStorage` restent vides. Pas d'enregistrement.
- `opt_in_capturing()` démarre l'enregistrement ; `opt_out_capturing()` l'arrête et efface le cookie. Il reste le choix, son heure, et un repère d'onglet dans `sessionStorage`.
- `stopSessionRecording()` puis `startSessionRecording()` coupent et reprennent d'une page à l'autre. Appelé dans la même tâche que le changement du DOM, le texte de la page privée n'est pas parti.
- `ph-no-capture`, `ph-mask` et le masquage des champs tiennent, contenus décompressés compris. Un clic dans `ph-no-capture` n'est pas capturé.
- La capture des clics attend `autocapture_opt_out: false` dans la configuration du projet : à activer dans PostHog, sinon aucun clic n'arrive.
- **Pas encore prouvé :** l'envoi des cartes de code avec Vite, et les vrais réglages du projet.

## Global Constraints

- `posthog-js` version exacte `1.467.14`. Seuls `src/lib/analytics/client.ts` et ses tests l'importent.
- `identify()` n'est jamais appelé ; `person_profiles: 'never'`. Hôte `https://eu.i.posthog.com`.
- Jamais envoyés : nom, e-mail, téléphone, commentaire, texte cherché, identifiant de rendez-vous, de client ou de forfait acheté, corps de requête ou de réponse.
- Sans `VITE_POSTHOG_TOKEN`, ou si `refusesMeasure()` : PostHog n'est pas chargé et la bannière n'existe pas.
- Une mesure qui échoue ne casse jamais un écran : tout appel à PostHog est protégé.
- Budgets de `scripts/verify-build.ts` inchangés. L'accueil est à **456 Kio sur 460** : rien de plus que la façade et les attributs dans le chargement initial.
- Textes et commentaires en français (fr-CH), selon `docs/vocabulaire.md`. knip : aucun export inutilisé. Pas de test de navigateur.
- Une PR relue par Noé ; aucune fusion sans lui. Titre : `feat: mesurer les clics, les visites et les erreurs avec PostHog`.

Fin de chaque tâche : `pnpm check:com` sans erreur, puis `VITE_POSTHOG_TOKEN=phc_test pnpm build` (le jeton change le poids), puis commit.

## Review Focus

1. **Passage d'une page publique à une page privée pendant l'enregistrement** : rien de la page privée ne part → tâches 2 et 3.
2. **Erreur avant le chargement de PostHog, ou écran d'erreur dès le premier rendu** : elle est envoyée ensuite → tâche 2.
3. **PostHog bloqué ou injoignable** : le site marche, la file ne grossit pas sans fin → tâche 2.
4. **Maintenance (503) et panne de réseau** : aucune rafale de fausses erreurs → tâche 5.
5. **Téléphone, bannière dépliée, étape « Date »** : « Continuer » reste visible et cliquable → tâche 3, contrôle à la main tâche 7.

## Fichiers

| Fichier                                         | Rôle                                                                               |
| ----------------------------------------------- | ---------------------------------------------------------------------------------- |
| `src/lib/analytics/events.ts`                   | Types des événements, aucun code                                                   |
| `src/lib/analytics/index.ts`                    | Façade : file, démarrage, `track`, `reportError`, `reportApiFailure`, `followPage` |
| `src/lib/analytics/queue.ts`                    | File bornée, pure                                                                  |
| `src/lib/analytics/rules.ts`                    | Règles de pages, nettoyage des adresses et des événements, purs                    |
| `src/lib/analytics/client.ts`                   | `posthog-js` : réglages, choix du visiteur                                         |
| `src/lib/analytics/booking.ts`                  | Résultat d'une réservation → événement ; étapes, purs                              |
| `src/components/analytics/analytics.tsx`        | Monté dans la racine : démarre, suit la page, charge la bannière                   |
| `src/components/analytics/recording-banner.tsx` | La bannière                                                                        |
| `tests/analytics/*.test.ts`                     | Un fichier par module pur                                                          |

---

### Tâche 1 : règles de pages et nettoyage

**Files :** créer `src/lib/analytics/rules.ts` ; tests `tests/analytics/rules.test.ts`.

**Produces :**

```ts
export interface PageRule {
  /** all : tout ; named : nos événements, pages vues et erreurs ; errors : erreurs seules. */
  capture: 'all' | 'named' | 'errors'
  record: boolean
}
export const pageRule: (url: URL, team: boolean) => PageRule
export const cleanUrl: (value: string) => string
export const cleanEvent: <E extends { event: string; properties: Record<string, unknown> }>(
  event: E, fallbackUrl: string, team: boolean,
) => E | null
```

- [ ] **Étape 1 : écrire les tests**

`pageRule`, avec `https://www.arbeaute-bulle.ch` devant :

| Adresse                                                                                                                                                        | `team` | Attendu                   |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ | ------------------------- |
| `/`, `/prestations`, `/prestations/laser`, `/forfaits`, `/institut`, `/contact`, `/mentions-legales`, `/conditions-generales`, `/politique-de-confidentialite` | non    | `all`, `record: true`     |
| `/reservation`, `/reservation?service=laser`, `/reservation?type=forfait`, `/reservation?forfait=x`                                                            | non    | `all`, `record: true`     |
| `/reservation?type=mon-forfait`, `/reservation?utiliserForfait=abc`, `/mes-rendez-vous`                                                                        | non    | `named`, `record: false`  |
| `/admin`, `/admin/customers/abc`                                                                                                                               | non    | `errors`, `record: false` |
| `/adresse-inconnue`, `/prestations/a/b`                                                                                                                        | non    | `named`, `record: false`  |
| `/`                                                                                                                                                            | oui    | `errors`, `record: false` |

`cleanUrl` :

```ts
const o = 'https://www.arbeaute-bulle.ch'
const id = 'c0123456789abcdefghijklmn'
expect(cleanUrl(`${o}/reservation?service=laser&token=x&utm_source=ig#a`)).toBe(
  `${o}/reservation?service=laser&utm_source=ig`,
)
expect(
  cleanUrl(`${o}/reservation?type=mon-forfait&utiliserForfait=${id}`),
).toBe(`${o}/reservation?type=mon-forfait`)
expect(cleanUrl(`${o}/admin/customers/${id}?q=Marie`)).toBe(
  `${o}/admin/customers/:id`,
)
expect(cleanUrl(`/api/me/appointments/${id}/move`)).toBe(
  '/api/me/appointments/:id/move',
)
expect(cleanUrl(`${o}/prestations/epilation-dielectrique-a-la-minute`)).toBe(
  `${o}/prestations/epilation-dielectrique-a-la-minute`,
)
```

`cleanEvent` :

- `$autocapture`, `$$heatmap`, `$dead_click`, `$rageclick` sur une page `named` → `null` ; `$exception`, `$pageview`, `$pageleave`, `$opt_in` et `rendez_vous_deplace` passent.
- sur `/admin` ou avec `team`, seul `$exception` passe ; `$snapshot` est refusé quand `team` est vrai et rendu **intact** sinon.
- la règle se lit sur `$current_url` de l'événement, sinon sur `fallbackUrl`, **avant** nettoyage.
- toute adresse du site est nettoyée, à toute profondeur, valeurs et clés : `{ $current_url, $heatmap_data: { [url]: [] }, $session_entry_url }`.

- [ ] **Étape 2 :** `pnpm vitest run tests/analytics/rules.test.ts` → échec, module absent.
- [ ] **Étape 3 : écrire `rules.ts`.** Paramètres gardés : `service`, `forfait`, `type`, `utm_*`. Sous `/admin` et `/api`, un segment de 20 caractères ou plus devient `:id` (les identifiants en ont 25). Ne nettoyer que ce qui commence par `/` ou par l'origine de `fallbackUrl`.
- [ ] **Étape 4 :** relancer → succès. **Commit** `feat: décider ce que la mesure peut voir`.

---

### Tâche 2 : façade, file et PostHog

**Files :** créer `events.ts`, `queue.ts`, `index.ts`, `client.ts` (dans `src/lib/analytics/`), `src/components/analytics/analytics.tsx` ; modifier `package.json`, `src/lib/api/visits.ts` (exporter `refusesMeasure`), `src/root.tsx`, `src/pages/admin/layout.tsx` ; tests `tests/analytics/queue.test.ts`.

**Consumes :** `pageRule`, `cleanUrl`, `cleanEvent`.

**Produces :**

```ts
// events.ts
export type BookingPath = 'soin' | 'forfait' | 'mon-forfait'
export type BookingStage = 'soin' | 'date' | 'email' | 'identite' | 'confirmation'
export interface AnalyticsEvents {
  reservation_etape: { parcours: BookingPath; etape: BookingStage; soin?: string }
  calendrier_semaine: { sens: 'avant' | 'apres' }
  aucune_heure_libre: { soin?: string }
  recherche_sans_resultat: { page: 'prestations' | 'reservation' }
  formulaire_erreur: { champ: string }
  reservation_refusee: { parcours: BookingPath; raison: string }
  reservation_reussie: { parcours: BookingPath; soins: number; dates: number }
  demande_envoyee: undefined
  connexion_code_demande: undefined
  connexion_reussie: undefined
  rendez_vous_deplace: undefined
  rendez_vous_annule: undefined
}
// queue.ts
export const createQueue: <T>(limit: number) => {
  push: (call: (target: T) => void) => void
  open: (target: T) => void
  close: () => void
}
// index.ts
export const track: <K extends keyof AnalyticsEvents>(name: K, ...details: AnalyticsEvents[K] extends undefined ? [] : [AnalyticsEvents[K]]) => void
export const reportError: (error: unknown) => void
export const reportApiFailure: (method: string, path: string, status: number) => void
export const followPage: () => void
export const startAnalytics: () => Promise<boolean>   // faux : pas de mesure, donc pas de bannière
export const markTeamDevice: () => void               // localStorage « arbeaute:equipe »
// client.ts
export type RecordingChoice = 'pending' | 'granted' | 'denied'
export const recordingChoice: () => RecordingChoice
export const chooseRecording: (accepted: boolean) => void
export const recordsCurrentPage: () => boolean
```

- [ ] **Étape 1 : tests de `createQueue`** : les appels d'avant `open` partent dans l'ordre à l'ouverture ; ceux d'après partent aussitôt ; au-delà de `limit`, les nouveaux sont ignorés ; après `close`, rien n'est gardé ni appelé ; un appel qui lève une erreur n'empêche pas le suivant et ne remonte pas.
- [ ] **Étape 2 :** lancer → échec. Écrire `queue.ts` → succès.
- [ ] **Étape 3 :** `pnpm add -E posthog-js@1.467.14`, puis `client.ts` avec exactement :

```ts
posthog.init(token, {
  api_host: 'https://eu.i.posthog.com',
  ui_host: 'https://eu.posthog.com',
  defaults: '2026-08-30',
  cookieless_mode: 'on_reject',
  opt_out_capturing_by_default: true,
  person_profiles: 'never',
  autocapture: { dom_event_allowlist: ['click', 'submit'] },
  capture_heatmaps: true,
  capture_dead_clicks: true,
  capture_exceptions: true,
  capture_performance: false,
  enable_recording_console_log: false,
  disable_surveys: true,
  advanced_disable_feature_flags: true,
  disable_session_recording: !recordsCurrentPage(),
  session_recording: {
    maskAllInputs: true,
    maskCapturedNetworkRequestFn: request => ({
      ...request,
      name: cleanUrl(request.name),
    }),
  },
  before_send: event =>
    event && cleanEvent(event, window.location.href, isTeamDevice()),
})
```

Si un type refuse une de ces lignes, l'adapter sans changer le comportement. Ne pas ajouter `respect_dnt` : `refusesMeasure()` décide avant.

- [ ] **Étape 4 : écrire `index.ts`.** File de 50. Chaque appel retient son heure et `location.href`, passés à PostHog en `timestamp` et `$current_url`. `startAnalytics` attend `requestIdleCallback` (à défaut `setTimeout` 1500 ms, absent de Safari), puis `import('./client')` ; un échec appelle `close`. Jusque-là, `error` et `unhandledrejection` sont écoutés et mis en file, puis ces écouteurs sont retirés.
- [ ] **Étape 5 : `followPage`** appelle `startSessionRecording()` ou `stopSessionRecording()` selon `recordsCurrentPage()`. `analytics.tsx` l'appelle dans un **`useLayoutEffect`** sur `pathname` et `search` : plus tard, l'enregistreur aurait déjà vu la page privée. Monter `<Analytics />` dans `Layout` de `src/root.tsx`, pas dans `App` : `App` disparaît quand l'écran d'erreur s'affiche.
- [ ] **Étape 6 :** dans `src/pages/admin/layout.tsx`, `markTeamDevice()` par effet **quand `session` existe**. Jamais sur `/admin/login` : le pied de page public y mène.
- [ ] **Étape 7 :** build avec jeton → l'accueil reste sous 460 Kio et `posthog` n'apparaît dans aucun module cité par `build/client/index.html`. Noter le poids du morceau PostHog pour la PR. **Commit** `feat: charger PostHog après l'affichage de la page`.

---

### Tâche 3 : bannière et zones privées

**Files :** créer `src/components/analytics/recording-banner.tsx` ; modifier `analytics.tsx`, `src/styles.css`, `src/components/sections/footer.tsx`, `src/components/layout/mobile-booking-bar.tsx`, `src/components/pwa/install-prompt.tsx`, `src/components/reservation/{wizard-parts,reservation-wizard,package-reservation-wizard,booking-done,confirmation-actions,reservation-entry}.tsx`, `src/pages/customer-area.tsx`, `src/pages/admin/layout.tsx`.

**Consumes :** `startAnalytics`, `recordingChoice`, `chooseRecording`, `recordsCurrentPage`.

- [ ] **Étape 1 : la bannière**, chargée par `lazy` quand `startAnalytics()` rend vrai. `<section data-recording-banner data-no-print aria-label="Enregistrement de votre visite">`, fixe en bas, `z-30`, petit texte, sans ombre ni fond assombri, sans prise de focus. Textes exacts :
  - « Peut-on enregistrer votre visite pour améliorer le site ? »
  - `<details>` fermé, résumé « Détails » : « Nous voyons les pages, les clics et le défilement, jamais ce que vous écrivez. Gardé un mois. » suivi du lien « Politique de confidentialité ».
  - « Refuser » puis « Accepter » : même variante de `Button`, même taille, 44 px de haut au moins.
- [ ] **Étape 2 : quand elle s'affiche** : choix `pending` et `recordsCurrentPage()`, ou réouverture par l'événement `mesure:choix`. Répondre la ferme. Le bouton « Enregistrement des visites » du pied de page émet cet événement, comme `InstallAppButton` ; il ne s'affiche que si la mesure tourne.
- [ ] **Étape 3 : elle ne cache rien.** Un `ResizeObserver` pose sa hauteur dans `--bandeau` sur `<html>`, et la retire à la fermeture. `ContinueBar` et `MobileBookingBar` passent de `bottom-0` à `bottom-[var(--bandeau,0px)]` ; `body` reçoit `padding-bottom: var(--bandeau, 0px)`.
- [ ] **Étape 4 : installation.** Dans `showLater`, si `[data-recording-banner]` est à l'écran, reprogrammer au lieu d'ouvrir. En CSS, `body:has([data-install-prompt]) [data-recording-banner]` est masquée : jamais deux propositions à la fois.
- [ ] **Étape 5 : `ph-no-capture`** sur : la racine de `AdminLayout` et de ses écrans d'erreur ; un conteneur autour de tout `customer-area.tsx` ; un conteneur autour de `CustomerPackageReservationWizard` dans `reservation-entry.tsx` ; `ActivePackageNotice` ; la valeur de la ligne « Vous » dans `reservation-wizard.tsx` et `package-reservation-wizard.tsx` ; le bloc `delivery` de `booking-done.tsx` et celui de la demande dans `reservation-wizard.tsx` ; la racine de `ConfirmationActions`. `ReviewRow` reçoit `privateValue?: boolean`, qui pose la classe sur son `<dd>`.
- [ ] **Étape 6 :** `grep -rn "customer.email\|customer.firstName\|customer.phone\|confirmationEmailTo\|acknowledgementEmailTo" src/components/reservation` : chaque **affichage** est dans une zone privée. **Commit** `feat: demander l'accord pour enregistrer une visite`.

---

### Tâche 4 : clics nommés et événements

**Files :** créer `src/lib/analytics/booking.ts`, `tests/analytics/booking.test.ts` ; modifier les fichiers cités ci-dessous.

**Produces :**

```ts
export const bookingOutcome: (parcours: BookingPath, result: { ok: boolean; reason?: string; booking?: { visits: { services: unknown[] }[] } } | null) =>
  | ['reservation_reussie', AnalyticsEvents['reservation_reussie']]
  | ['reservation_refusee', AnalyticsEvents['reservation_refusee']]
export const createStepReporter: (report: (step: AnalyticsEvents['reservation_etape']) => void) =>
  (step: AnalyticsEvents['reservation_etape'] | null) => void
```

- [ ] **Étape 1 : tests.** `bookingOutcome('soin', ...)` : deux dates de 2 et 1 soins → `{ parcours: 'soin', soins: 3, dates: 2 }` ; réussite sans `booking` → `soins: 1, dates: 1` ; refus `SLOT_CONFLICT` → `raison: 'SLOT_CONFLICT'` ; refus sans raison → `'INCONNUE'` ; `null` → `'PANNE'`. `createStepReporter` : `soin, date, date, soin, null, soin` signale `soin, date, soin, soin` ; un `soin` (prestation) différent à la même étape n'est pas une nouvelle arrivée.
- [ ] **Étape 2 :** échec, écrire, succès.
- [ ] **Étape 3 : actions.** `bookingOutcome` dans `createPublicBooking` (`soin`), `createPublicPackageBooking` (`forfait`), `createPublicCustomerPackageSession` (`mon-forfait`). `createLateRequest` : `demande_envoyee`, ou `reservation_refusee`. Au succès : `requestSignInCode`, `signInWithCode`, `moveCustomerAppointment`, `cancelCustomerAppointment`.
- [ ] **Étape 4 : étapes**, par un effet dans chaque parcours, `null` une fois terminé :

| Parcours                              | Étapes 1 → 4                                                                                                  |
| ------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `reservation-wizard`                  | `soin`, `date`, `email` ou `identite` selon `detailsStage`, `confirmation` ; `soin` = `selectedService?.slug` |
| `package-reservation-wizard`          | les mêmes, sans `soin`                                                                                        |
| `customer-package-reservation-wizard` | `soin`, `date`, `confirmation` ; `null` si non connectée                                                      |

- [ ] **Étape 5 : hésitations.** `calendrier_semaine` dans les deux boutons de `week-availability-picker.tsx`. `aucune_heure_libre` aux deux endroits de `use-visit-calendar.ts` qui affichent `nothingFreeNotice` ; le hook reçoit `serviceSlug?: string`. `recherche_sans_resultat` depuis `CatalogEmptyState`, nouvelle prop `page`, après 1 s à l'écran. `formulaire_erreur` avec le premier champ en faute dans `isInvalid` de `customer-fields.tsx`, et `consent` dans les trois confirmations.
- [ ] **Étape 6 : `data-attr`** sur le lien lui-même :

| Valeur                                                               | Fichier                                                             |
| -------------------------------------------------------------------- | ------------------------------------------------------------------- |
| `reserver-entete`                                                    | `layout/public-shell.tsx`                                           |
| `reserver-accueil`                                                   | `sections/hero.tsx`                                                 |
| `reserver-pied`, `appeler-pied`, `email-pied`, `reseau-social`       | `sections/footer.tsx`                                               |
| `reserver-barre-mobile`                                              | `layout/mobile-booking-bar.tsx`                                     |
| `reserver-famille`, `appeler-famille`                                | `sections/family-page.tsx`                                          |
| `reserver-liste`, `appeler-liste`                                    | `sections/service-catalog.tsx`                                      |
| `reserver-forfait`                                                   | `sections/packages-showcase.tsx` (les deux liens)                   |
| `avis-google`                                                        | `sections/google-reviews.tsx`                                       |
| `reserver-soin`, `appeler-soin`                                      | `pages/service.tsx`                                                 |
| `appeler-prestations`                                                | `pages/services.tsx`                                                |
| `reserver-institut`                                                  | `pages/institute.tsx`                                               |
| `reserver-contact`, `appeler-contact`, `email-contact`, `itineraire` | `pages/contact.tsx`                                                 |
| `appeler-reservation`                                                | `reservation-wizard.tsx` (les deux), `week-availability-picker.tsx` |

- [ ] **Étape 7 :** build avec jeton, budgets tenus. **Commit** `feat: suivre les étapes et les hésitations`.

---

### Tâche 5 : erreurs

**Files :** modifier `src/lib/api/client.ts`, `src/root.tsx`, `src/pages/admin/layout.tsx`, et les autres `fetch` de lecture de l'API (`grep -rn "fetch(" src`) ; tests `tests/analytics/api-failure.test.ts`.

- [ ] **Étape 1 : tests**, avec `fetch` et la façade simulés : `apiSend` recevant 500 → un signalement `('POST', path, 500)` et la même réponse qu'avant ; corps illisible en 502 → un signalement et `null` ; 400, 401, 404, 409, 429 et **503** → aucun ; `fetch` qui rejette → aucun ; `apiGet` pareil.
- [ ] **Étape 2 :** échec. Signaler avant de lire le corps ; le 503 est celui de la maintenance. Succès.
- [ ] **Étape 3 :** `reportApiFailure` envoie une `Error` nommée `PanneApi`, message `POST /api/me/appointments/:id/move : 500`, chemin passé par `cleanUrl`, sans paramètres.
- [ ] **Étape 4 :** les deux `ErrorBoundary` appellent `reportError(error)` dans un effet, sauf pour un 404. **Commit** `feat: signaler les erreurs du site`.

---

### Tâche 6 : mise en ligne et cartes de code

**Files :** modifier `vite.config.ts`, `scripts/package.ts`, `.github/workflows/ci.yml`, `docs/deployment.md`, `AGENTS.md`.

- [ ] **Étape 1 :** `build.sourcemap: Boolean(process.env.VITE_POSTHOG_TOKEN)`. Dans `package.ts`, refuser le paquet si un `.map` existe sous `build/client`.
- [ ] **Étape 2 : `quality`** reçoit `permissions: { contents: read, id-token: write }` et `VITE_POSTHOG_TOKEN: ${{ github.ref == 'refs/heads/main' && vars.POSTHOG_TOKEN || github.ref != 'refs/heads/main' && 'phc_ci' || '' }}`. Le faux jeton des PR sert à vérifier les budgets avec PostHog ; ce build n'est jamais publié.
- [ ] **Étape 3 :** entre « Frontend » et « API », dans cet ordre :

```yaml
- name: Cartes de code pour PostHog
  if: github.ref == 'refs/heads/main' && vars.POSTHOG_PROJECT_ID != ''
  continue-on-error: true
  uses: PostHog/upload-source-maps@742c5aad95d8e6393f7df012ff28e24b25e6a905 # v3.0.1
  with:
    directory: build/client
    hog-version: 1.3.4
    hog-sha256: 3317cd6594995044719d79beb50a6dd5fa0464a0a5f0eaf20f1ed2751240c4ca
    project-id: ${{ vars.POSTHOG_PROJECT_ID }}
    host: https://eu.posthog.com
    release-name: arbeaute
    release-version: ${{ github.sha }}
- name: Aucune carte de code publiée, modules intacts
  run: |
    find build/client -name '*.map' -delete
    for file in build/client/assets/*.js; do node --check "$file"; done
```

- [ ] **Étape 4 :** documenter `POSTHOG_TOKEN` (public) et `POSTHOG_PROJECT_ID` dans `docs/deployment.md`, avec l'approbation unique `hog ci setup --scope error_tracking:write`, à faire par Noé. Dans `AGENTS.md` : passer par `src/lib/analytics`, `ph-no-capture` sur toute donnée personnelle affichée, toute nouvelle page publique à ajouter à `pageRule`.
- [ ] **Étape 5 :** build avec jeton, puis `pnpm package` → échec à cause des `.map` ; les supprimer → plus d'échec pour cette raison. **Commit** `ci: envoyer les cartes de code à PostHog`.

---

### Tâche 7 : confidentialité, réglages et contrôle réel

**Files :** modifier `src/pages/privacy.tsx`, `src/lib/config/legal.ts` (date du jour de la PR), `docs/recette.md`.

- [ ] **Étape 1 : la politique.** « Cookies » : garder les deux cookies nécessaires, ajouter celui de PostHog, posé seulement après accord, et retirer « aucun traceur tiers, aucun bandeau à accepter ». « Mesure d'audience » : le compteur du site, inchangé ; sans accord, des clics, étapes et erreurs anonymes, rien d'écrit avant la réponse, puis seulement le choix et un repère d'onglet ; avec accord, l'enregistrement, ce qui est masqué, les pages jamais enregistrées, et le soin et l'heure choisis qui restent visibles ; un mois et un an ; comment changer d'avis ; le navigateur qui refuse le suivi. Retirer « sans prestataire » et « ni votre parcours » là où ils deviennent faux. « Prestataires » : PostHog Inc., société américaine, données en Allemagne. Retirer aussi l'affirmation générale « Aucune suppression automatique » si elle contredit ces durées.
- [ ] **Étape 2 : réglages PostHog**, à lire d'abord par le connecteur. Chaque changement est annoncé à Noé et attend son accord. Région EU, mesure sans cookie, enregistrements, capture des clics, cartes de chaleur et erreurs actifs ; adresse IP ignorée ; capture réseau et console coupées. Le contrat de traitement des données est accepté par Noé.
- [ ] **Étape 3 : contrôle réel**, jeton dans `.env.local`, base locale, identité inventée (`Zoé Essaimesure`, `zoe.essai@example.test`, `079 000 00 00`, commentaire `MOTSECRET`) :
  1. Sans répondre : cookies et stockage vides, événements reçus.
  2. Accepter, réserver jusqu'au bout. Chercher les quatre valeurs dans les événements **et** l'enregistrement : aucune.
  3. En enregistrant, ouvrir « Mes rendez-vous », puis `?type=mon-forfait`, puis revenir : rien de ces pages, l'enregistrement reprend.
  4. Refuser : plus d'enregistrement, clics anonymes toujours reçus.
  5. Se connecter à l'admin, revenir sur l'accueil : seules les erreurs partent.
  6. Écran de 375 px, bannière fermée puis dépliée, étape « Date » : « Continuer » se voit et répond.
  7. Une valeur trouvée au point 2 ou 3 **arrête la livraison**.
- [ ] **Étape 4 :** reporter ces points dans `docs/recette.md`. **Commit** `docs: expliquer la mesure du site`.
- [ ] **Étape 5 : PR**, poussée avec l'accord de Noé. Y mettre : quoi tester, le poids mesuré, ce que Noé doit faire, l'entonnoir à créer (`reservation_etape` : `soin` → `date` → `email` → `confirmation`, puis `reservation_reussie` ; `identite` à part, car une personne connue la saute) et l'alerte sur les nouvelles erreurs.
- [ ] **Étape 6 : après la fusion**, vérifier qu'un fichier de `/assets/` en ligne contient `chunkId`, qu'aucun `.map` ne répond, et qu'une erreur montre la vraie ligne.
