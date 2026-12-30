/**
 * Port de `lib/admin/emails.ts` : libellés et conseils de l'écran « E-mails
 * envoyés ». Les messages d'erreur sont ceux du SMTP de Hostinger (PHPMailer),
 * et non plus ceux de Resend.
 */
export type EmailKind =
  | 'BOOKING_CONFIRMATION'
  | 'BOOKING_RESCHEDULED'
  | 'BOOKING_CANCELLED'
  | 'APPOINTMENT_REMINDER'
  | 'DAILY_DIGEST'
  | 'WEEKLY_DIGEST'
  | 'LATE_REQUEST_SUBMITTED'
  | 'LATE_REQUEST_RECEIVED'
  | 'LATE_REQUEST_DECLINED'
  | 'LATE_REQUEST_EXPIRED'
  | 'LOGIN_CODE'
  | 'EVE_REMINDER'
  | 'EMAIL_CHANGED'
  | 'DAY_MESSAGE'
  | 'REVIEW_REQUEST'
type EmailStatus = 'PENDING' | 'SENT' | 'FAILED' | 'SKIPPED'

/** Un envoi tel que le renvoie l'API. */
export interface EmailDelivery {
  id: string
  kind: EmailKind
  status: EmailStatus
  /** L'adresse utilisée à l'époque. */
  recipient: string
  subject: string
  error: string | null
  attempts: number
  appointmentId: string | null
  serviceLabel: string | null
  customer: { id: string; name: string } | null
  forInstitute: boolean
  /** Un renvoi existe. */
  resent: boolean
  sentAt: string | null
  createdAt: string
}

/** Le récapitulatif quotidien reste traduit pour les anciennes lignes. */
export const emailKindLabels: Record<EmailKind, string> = {
  BOOKING_CONFIRMATION: 'Confirmation de rendez-vous',
  BOOKING_RESCHEDULED: 'Rendez-vous déplacé',
  BOOKING_CANCELLED: 'Rendez-vous annulé',
  APPOINTMENT_REMINDER: 'Rappel',
  DAILY_DIGEST: 'Votre récapitulatif du soir',
  WEEKLY_DIGEST: 'Votre bilan de la semaine',
  LATE_REQUEST_SUBMITTED: 'Demande de dernière minute, pour vous',
  LATE_REQUEST_RECEIVED: 'Demande de dernière minute bien reçue',
  LATE_REQUEST_DECLINED: 'Demande de dernière minute refusée',
  LATE_REQUEST_EXPIRED: 'Demande de dernière minute restée sans réponse',
  LOGIN_CODE: 'Code pour « Mes rendez-vous »',
  EVE_REMINDER: 'Rappel de la veille',
  EMAIL_CHANGED: 'Changement d’adresse e-mail',
  DAY_MESSAGE: 'Votre message pour la journée',
  REVIEW_REQUEST: 'Demande d’avis',
}

const emailStates = {
  PENDING: { label: 'En attente', variant: 'warning' },
  SENT: { label: 'Parti', variant: 'success' },
  FAILED: { label: 'Pas parti', variant: 'danger' },
  SKIPPED: { label: 'Non envoyé', variant: 'neutral' },
} as const

/** « Parti », jamais « reçu » : le site sait seulement que le serveur l'a accepté. */
export const describeEmailState = ({
  status,
  resent,
}: Pick<EmailDelivery, 'status' | 'resent'>) =>
  status === 'FAILED' && resent
    ? ({ label: 'Renvoyé', variant: 'neutral' } as const)
    : emailStates[status]

/** Les filtres de la page, dans l'ordre des boutons (voir `AdminEmails::FILTERS`). */
export const emailFilters = {
  all: 'Tous',
  failed: 'Pas partis',
  waiting: 'En attente',
  confirmations: 'Confirmations',
  changes: 'Changements',
  reminders: 'Rappels',
  requests: 'Demandes',
  institute: 'Pour l’institut',
} as const

/**
 * Seuls les messages d'une réservation se reconstruisent depuis le rendez-vous
 * (voir `AdminEmails::RESENDABLE_KINDS`).
 */
export const isResendableKind = (kind: EmailKind): boolean =>
  kind === 'BOOKING_CONFIRMATION' ||
  kind === 'BOOKING_RESCHEDULED' ||
  kind === 'BOOKING_CANCELLED'

/**
 * Traduit l'échec technique en une phrase qui dit quoi faire. Le message brut
 * reste consultable sous « Message pour Noé ».
 */
export const describeEmailError = (error: string | null): string | null => {
  if (!error) return null
  const lower = error.toLowerCase()
  if (lower.includes('authenticate') || lower.includes('535'))
    return 'Le serveur d’envoi a refusé le mot de passe de la boîte d’envoi. Prévenez Noé : il doit être mis à jour dans la configuration du site.'
  if (lower.includes('connect') || lower.includes('timed out'))
    return 'Le serveur d’envoi de Hostinger n’a pas répondu. Le message est retenté automatiquement ; s’il reste en échec, renvoyez-le plus tard.'
  if (
    lower.includes('recipient') ||
    lower.includes('invalid address') ||
    lower.includes('550') ||
    lower.includes('553')
  )
    return 'L’adresse du destinataire a été refusée. Vérifiez-la sur la fiche du client, puis renvoyez.'
  return 'L’envoi a échoué. Réessayez ; si cela recommence, prévenez Noé avec le message ci-dessous.'
}
