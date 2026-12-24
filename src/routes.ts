import { index, type RouteConfig, route } from '@react-router/dev/routes'

/**
 * Les adresses de la version Next.js, à l'identique : chaque page indexée garde
 * son URL, et donc sa place dans Google.
 */
export default [
  index('pages/home.tsx'),
  route('prestations', 'pages/services.tsx'),
  route('prestations/:slug', 'pages/service.tsx'),
  route('forfaits', 'pages/packages.tsx'),
  route('institut', 'pages/institute.tsx'),
  route('contact', 'pages/contact.tsx'),
  route('reservation', 'pages/reservation.tsx'),
  route('mes-rendez-vous', 'pages/customer-area.tsx'),
  route('mentions-legales', 'pages/legal-notice.tsx'),
  route('conditions-generales', 'pages/terms.tsx'),
  route('politique-de-confidentialite', 'pages/privacy.tsx'),
  route('offline', 'pages/offline.tsx'),
  // L'administration : écrans rendus dans le navigateur, jamais prérendus.
  route('admin', 'pages/admin/layout.tsx', [
    index('pages/admin/agenda.tsx'),
    route('login', 'pages/admin/login.tsx'),
    route('appointments/new', 'pages/admin/appointment-new.tsx'),
    route('appointments/:id', 'pages/admin/appointment.tsx'),
    route(
      'appointments/:id/deplacer',
      'pages/admin/appointment-reschedule.tsx',
    ),
    route('journee', 'pages/admin/day.tsx'),
    route('conflits', 'pages/admin/conflicts.tsx'),
    route('demandes', 'pages/admin/late-requests.tsx'),
    route('availability', 'pages/admin/availability.tsx'),
    route('customers', 'pages/admin/customers.tsx'),
    route('recontacter', 'pages/admin/recontact.tsx'),
    route('customers/:id', 'pages/admin/customer.tsx'),
    route('customer-packages/:id', 'pages/admin/customer-package.tsx'),
    route('packages/credits', 'pages/admin/package-credits.tsx'),
    route('services', 'pages/admin/services.tsx'),
    // `:id` vaut aussi `new` : création et modification partagent l'écran.
    route('services/:id', 'pages/admin/service.tsx'),
    route('packages', 'pages/admin/packages.tsx'),
    route('packages/:id', 'pages/admin/package.tsx'),
    route('bilan', 'pages/admin/report.tsx'),
    route('visites', 'pages/admin/visits.tsx'),
    route('activity', 'pages/admin/activity.tsx'),
    route('data', 'pages/admin/data.tsx'),
    route('emails', 'pages/admin/emails.tsx'),
    route('settings', 'pages/admin/settings.tsx'),
    route('settings/agenda', 'pages/admin/settings-agenda.tsx'),
    route('settings/booking', 'pages/admin/settings-booking.tsx'),
    route('*', 'pages/admin/not-found.tsx'),
  ]),
  route('*', 'pages/not-found.tsx'),
] satisfies RouteConfig
