import { type AdminAccount, adminAccounts } from '@/lib/admin/accounts'
import { emailKindLabels } from '@/lib/admin/emails'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import {
  formatAppointmentDate,
  formatShortMoment,
  formatSlotTime,
} from '@/lib/reservation/time'
import { formatPrice } from '@/lib/utils/format'

/**
 * Port de `lib/admin/activity.ts` et des libellés de `lib/admin/audit.ts` : la
 * mise en mots du fil « Historique ». L'API (`AdminActivity.php`) apparie le
 * journal et l'activité des rendez-vous, et joint les noms ; tout ce qui
 * suit est repris tel quel de la version Next.js.
 */
type JsonValue =
  string | number | boolean | null | JsonValue[] | { [key: string]: JsonValue }
type JsonObject = { [key: string]: JsonValue }

export const activityTopics = {
  all: 'Tout',
  appointments: 'Rendez-vous',
  requests: 'Demandes',
  customers: 'Clients',
  packages: 'Forfaits',
  services: 'Prestations',
  settings: 'Horaires et réglages',
  exports: 'Téléchargements',
  connections: 'Connexions',
} as const
export type ActivityTopic = keyof typeof activityTopics

export const activityActors = {
  all: 'Tous',
  ...adminAccounts,
  site: 'Le site',
} as const
export type ActivityActor = keyof typeof activityActors

/** Une ligne telle que la renvoie `GET /api/admin/activity`. */
export interface ActivityRow {
  id: string
  createdAt: string
  event: {
    actorType: string
    /** Le prénom, ou `admin` avant les deux accès ; `null` pour le site. */
    actorId: string | null
    entityType: string
    entityId: string
    entityLabel: string | null
    action: string
    changes: JsonValue
  } | null
  activity: {
    type: string
    name: string
    serviceName: string
    startsAt: string
    previousStartsAt: string | null
  } | null
  request: { name: string; requestedStartsAt: string } | null
  appointment: { id: string; name: string; categoryName: string | null } | null
  customer: { name: string } | null
  serviceExists: boolean
  signIn: {
    account: AdminAccount
    outcome: string
    device: string | null
    attempts: number
  } | null
  /** Les soins d'une visite changés d'un geste, par heure ; vide pour un seul. */
  group: {
    serviceName: string
    categoryName: string | null
    startsAt: string
    previousStartsAt: string | null
  }[]
}

export interface ActivityItem {
  id: string
  createdAt: Date
  title: string
  /** `null` pour un essai de connexion raté : on ne sait pas qui c'était. */
  actor: string | null
  subject: string
  details: string[]
  href: string | null
  linkLabel: string
}

const auditEntityLabels: Record<string, string> = {
  APPOINTMENT: 'Rendez-vous',
  CUSTOMER: 'Client',
  SERVICE: 'Prestation',
  SERVICE_CATEGORY: 'Groupe de prestations',
  WEEKLY_AVAILABILITY: 'Horaire de la semaine',
  AVAILABILITY_EXCEPTION: 'Jour particulier',
  BOOKING_SETTINGS: 'Règles de réservation',
  AGENDA_SETTINGS: 'Jours affichés dans l’agenda',
  APPOINTMENT_REQUEST: 'Demande de dernière minute',
  PACKAGE: 'Forfait',
  CUSTOMER_PACKAGE: 'Forfait vendu',
  EXPORT: 'Téléchargement',
}

const auditActionLabels: Record<string, string> = {
  CREATED: 'Création',
  UPDATED: 'Modification',
  DELETED: 'Suppression',
  CANCELLED: 'Annulation',
  RESCHEDULED: 'Déplacement',
  REORDERED: 'Ordre changé',
  ARCHIVED: 'Mise de côté',
  RESTORED: 'Rétablissement',
  FILE_ASSIGNED: 'Fichier ajouté',
  FILE_REMOVED: 'Fichier retiré',
  ANONYMIZED: 'Coordonnées effacées',
  MERGED: 'Deux fiches réunies',
  ACCEPTED: 'Demande acceptée',
  DECLINED: 'Demande refusée',
  EMAIL_RESENT: 'E-mail renvoyé',
  MESSAGE_SENT: 'Message envoyé',
  DOWNLOADED: 'Liste téléchargée',
}

const getAuditEntityHref = (event: {
  entityType: string
  entityId: string
}): string | null => {
  if (event.entityType === 'APPOINTMENT_REQUEST') return '/admin/demandes'
  if (event.entityType === 'PACKAGE') return `/admin/packages/${event.entityId}`
  if (event.entityType === 'CUSTOMER_PACKAGE')
    return `/admin/customer-packages/${event.entityId}`
  if (event.entityType === 'APPOINTMENT')
    return `/admin/appointments/${event.entityId}`
  if (event.entityType === 'SERVICE') return `/admin/services/${event.entityId}`
  if (event.entityType === 'SERVICE_CATEGORY') return '/admin/services'
  if (event.entityType === 'CUSTOMER')
    return `/admin/customers/${event.entityId}`
  if (
    event.entityType === 'WEEKLY_AVAILABILITY' ||
    event.entityType === 'AVAILABILITY_EXCEPTION'
  )
    return '/admin/availability'
  if (event.entityType === 'BOOKING_SETTINGS') return '/admin/settings/booking'
  if (event.entityType === 'AGENDA_SETTINGS') return '/admin/settings/agenda'
  return null
}

const changeFieldLabels: Record<string, string> = {
  name: 'Nom',
  startsAt: 'Horaire',
  endsAt: 'Fin du soin',
  serviceName: 'Soin',
  allowsOverlap: 'En même temps qu’un autre',
  status: 'Statut',
  priceCents: 'Prix',
  durationMinutes: 'Durée',
  preparationMinutes: 'Préparation',
  cleanupMinutes: 'Rangement',
  isBookable: 'Réservation en ligne',
  isVisible: 'Montrée sur le site',
  isArchived: 'Mise de côté',
  isActive: 'Sur le site',
  sortOrder: 'Position',
  color: 'Couleur',
  startMinute: 'Début',
  endMinute: 'Fin',
  from: 'Du',
  to: 'Au',
  count: 'Nombre de jours',
  minBookingNoticeHours: 'Réserver au moins à l’avance',
  bookingHorizonMonths: 'Réserver jusqu’à',
  customerChangeCutoffHours: 'Changer un rendez-vous jusqu’à',
  slotIntervalMinutes: 'Espacement des heures proposées',
  lateRequestsEnabled: 'Demandes de dernière minute',
  requestedStartsAt: 'Heure demandée',
  declineReason: 'Motif du refus',
  lateRequestFloorHours: 'Délai minimum d’une demande',
  visibleDays: 'Jours affichés',
  type: 'Type',
  hadImage: 'Image présente',
  hasImage: 'Image présente',
  hadConsentForm: 'Consentement présent',
  hasConsentForm: 'Consentement présent',
  identityChanged: 'Coordonnées modifiées',
  nameChanged: 'Nom modifié',
  phoneChanged: 'Téléphone modifié',
  emailChanged: 'Adresse e-mail modifiée',
  remindersChanged: 'Choix des rappels modifié',
  // `propagatedAppointments` est le nom d'avant la suppression du choix : des
  // lignes d'historique le portent encore, les deux clés restent traduites.
  propagatedAppointments: 'Rendez-vous futurs actualisés',
  updatedAppointments: 'Rendez-vous à venir actualisés',
  noteChanged: 'Note modifiée',
  preferencesChanged: 'Préférences modifiées',
  allergiesChanged: 'Allergies modifiées',
  sourceCustomerId: 'Client source',
  sourceAppointmentCount: 'Rendez-vous repris',
  recontacted: 'Recontact noté',
  sessionDetached: 'Séance sortie du forfait',
  emailKind: 'Message',
}

const asJsonObject = (value: JsonValue | undefined): JsonObject =>
  value && typeof value === 'object' && !Array.isArray(value) ? value : {}

const appointmentStatusLabels: Record<string, string> = {
  CONFIRMED: 'Confirmé',
  COMPLETED: 'Terminé',
  CANCELLED: 'Annulé',
  NO_SHOW: 'Absence',
}

const formatAuditValue = (key: string, value: JsonValue): string => {
  if (value === null) return '—'
  if (typeof value === 'boolean') return value ? 'Oui' : 'Non'
  if (key === 'status' && typeof value === 'string')
    return (
      appointmentStatusLabels[value] ??
      {
        PENDING: 'En attente',
        ACCEPTED: 'Acceptée',
        DECLINED: 'Refusée',
        WITHDRAWN: 'Retirée',
      }[value] ??
      'Modifié'
    )
  if (key === 'emailKind' && typeof value === 'string')
    return (
      (emailKindLabels as Record<string, string | undefined>)[value] ?? 'E-mail'
    )
  if (key === 'type' && typeof value === 'string')
    return value === 'AVAILABLE'
      ? 'Ouverture'
      : value === 'UNAVAILABLE'
        ? 'Fermeture'
        : 'Modifié'
  if (key === 'priceCents' && typeof value === 'number')
    return formatPrice(value)
  if (
    ['durationMinutes', 'preparationMinutes', 'cleanupMinutes'].includes(key) &&
    typeof value === 'number'
  )
    return `${value} min`
  if (['startMinute', 'endMinute'].includes(key) && typeof value === 'number')
    return `${String(Math.floor(value / 60)).padStart(2, '0')}:${String(value % 60).padStart(2, '0')}`
  if (
    [
      'minBookingNoticeHours',
      'customerChangeCutoffHours',
      'lateRequestFloorHours',
    ].includes(key) &&
    typeof value === 'number'
  )
    return `${value} h`
  if (key === 'bookingHorizonMonths' && typeof value === 'number')
    return `${value} mois`
  if (key === 'slotIntervalMinutes' && typeof value === 'number')
    return `${value} min`
  if (
    ['startsAt', 'endsAt', 'requestedStartsAt', 'from', 'to'].includes(key) &&
    typeof value === 'string' &&
    !Number.isNaN(Date.parse(value))
  )
    return formatShortMoment(new Date(value))
  return typeof value === 'string' || typeof value === 'number'
    ? String(value)
    : 'Modifié'
}

const formatAuditChanges = (changes: JsonValue | null): string[] => {
  const root = asJsonObject(changes ?? undefined)
  const before = asJsonObject(root.before)
  const after = asJsonObject(root.after)
  const keys = [...new Set([...Object.keys(before), ...Object.keys(after)])]
  return keys
    .filter(key => key in changeFieldLabels && before[key] !== after[key])
    .map(key => {
      const label = changeFieldLabels[key]
      const previous = before[key]
      const next = after[key]
      if (previous === undefined && next !== undefined)
        return `${label} : ${formatAuditValue(key, next)}`
      if (next === undefined && previous !== undefined)
        return `${label} : ${formatAuditValue(key, previous)}`
      return `${label} : ${formatAuditValue(key, previous ?? null)} → ${formatAuditValue(key, next ?? null)}`
    })
}

const describeActor = (event: ActivityRow['event']): string => {
  if (!event || event.actorType === 'CUSTOMER') return 'le site'
  return adminAccounts[event.actorId as AdminAccount] ?? 'l’institut'
}

const describeSignIn = (
  row: ActivityRow,
  { account, outcome, device, attempts }: NonNullable<ActivityRow['signIn']>,
): ActivityItem => {
  const failed = outcome === 'FAILED'
  const name = adminAccounts[account]
  return {
    id: row.id,
    createdAt: new Date(row.createdAt),
    title: failed
      ? attempts > 1
        ? `${attempts} essais de connexion ratés`
        : 'Essai de connexion raté'
      : outcome === 'SIGNED_OUT'
        ? 'Déconnexion'
        : 'Connexion',
    actor: failed ? null : name,
    subject: [failed ? `Pour ${name}` : null, device ?? 'Appareil inconnu']
      .filter(Boolean)
      .join(', '),
    details: [],
    href: null,
    linkLabel: '',
  }
}

export const describeActivity = (row: ActivityRow): ActivityItem => {
  if (row.signIn) return describeSignIn(row, row.signIn)
  const { event, activity, request, appointment, customer } = row
  const name =
    appointment?.name || request?.name || customer?.name || activity?.name || ''
  const root = asJsonObject(event?.changes ?? undefined)
  const before = asJsonObject(root.before)
  const after = asJsonObject(root.after)
  const appointmentEvent = event?.entityType === 'APPOINTMENT'
  const details = event
    ? formatAuditChanges(event.changes).filter(
        detail =>
          (!(activity || appointmentEvent) ||
            !detail.startsWith('Horaire :')) &&
          (!activity || !detail.startsWith('Heure demandée :')),
      )
    : []
  if (appointmentEvent && !activity) {
    const previous =
      typeof before.startsAt === 'string' ? new Date(before.startsAt) : null
    const next =
      typeof after.startsAt === 'string' ? new Date(after.startsAt) : null
    if (previous && next && previous.getTime() !== next.getTime()) {
      if (!Number.isNaN(previous.getTime()))
        details.unshift(`Ancien horaire : ${formatAppointmentDate(previous)}`)
      if (!Number.isNaN(next.getTime()))
        details.unshift(`Nouvel horaire : ${formatAppointmentDate(next)}`)
    } else {
      const moment = next ?? previous
      if (moment && !Number.isNaN(moment.getTime()))
        details.unshift(`Rendez-vous : ${formatAppointmentDate(moment)}`)
    }
  }
  if (activity) {
    if (activity.previousStartsAt)
      details.unshift(
        `Ancien horaire : ${formatAppointmentDate(new Date(activity.previousStartsAt))}`,
      )
    details.unshift(
      `${activity.type === 'RESCHEDULED' ? 'Nouvel horaire' : 'Rendez-vous'} : ${formatAppointmentDate(new Date(activity.startsAt))}`,
    )
  }
  if (request && !activity)
    details.unshift(
      `Heure demandée : ${formatAppointmentDate(new Date(request.requestedStartsAt))}`,
    )
  // Les horaires disent déjà le mouvement ; reste à nommer chaque soin.
  if (row.group.length)
    details.splice(
      details.findIndex(detail => detail.startsWith('Ancien horaire')) + 1 || 1,
      details.length,
      ...row.group.map(
        service =>
          `${formatServiceLabel(service.serviceName, service.categoryName)}, ${formatSlotTime(new Date(service.startsAt))}`,
      ),
    )
  let href = event
    ? getAuditEntityHref(event)
    : appointment
      ? `/admin/appointments/${appointment.id}`
      : null
  if (event?.entityType === 'APPOINTMENT' && !appointment) href = null
  if (event?.entityType === 'CUSTOMER' && !customer) href = null
  if (event?.entityType === 'SERVICE' && !row.serviceExists) href = null
  if (event?.entityType === 'APPOINTMENT_REQUEST' && !request) href = null
  if (event?.action === 'DELETED') href = null
  const moved =
    appointmentEvent &&
    before.startsAt &&
    after.startsAt &&
    before.startsAt !== after.startsAt
  const action = moved
    ? 'RESCHEDULED'
    : (event?.action ?? activity?.type ?? 'UPDATED')
  const title =
    appointmentEvent || !event
      ? ({
          CREATED: 'Rendez-vous réservé',
          RESCHEDULED: 'Rendez-vous déplacé',
          CANCELLED: 'Rendez-vous annulé',
        }[action] ?? auditActionLabels[action])
      : auditActionLabels[action]
  return {
    id: row.id,
    createdAt: new Date(row.createdAt),
    title: title ?? 'Modification',
    actor: describeActor(event),
    subject: [
      name,
      row.group.length
        ? `${row.group.length} soins`
        : appointment || activity
          ? formatServiceLabel(
              activity?.serviceName ?? event?.entityLabel ?? 'Rendez-vous',
              appointment?.categoryName,
            )
          : (event?.entityLabel ??
            (event ? auditEntityLabels[event.entityType] : 'Rendez-vous')),
    ]
      .filter(Boolean)
      .join(', '),
    details: [...new Set(details)],
    href,
    linkLabel:
      event?.entityType === 'APPOINTMENT_REQUEST'
        ? 'Voir les demandes'
        : appointment
          ? 'Voir le rendez-vous'
          : customer
            ? 'Voir le client'
            : 'Voir les détails',
  }
}
