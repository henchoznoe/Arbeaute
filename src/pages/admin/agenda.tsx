import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import { adminMeta } from '@/lib/admin/meta'
import type {
  AppointmentStatus,
  AvailabilityExceptionType,
} from '@/lib/admin/types'
import { adminGet } from '@/lib/api/admin'
import { query } from '@/lib/api/client'
import type { ConflictsResponse } from '@/pages/admin/conflicts'
import type { LateRequestsResponse } from '@/pages/admin/late-requests'
import type { PackageCreditsResponse } from '@/pages/admin/package-credits'

/**
 * Les routes de l'administration ne gardent que le titre et la lecture des
 * données ; l'écran vit dans `src/screens/admin` et se charge à part.
 *
 * Sans rendu serveur, React Router joint à chaque page du site la liste de
 * toutes les routes, avec les fichiers que chacune importe. Une route admin
 * qui importe tout son écran y ajoute une vingtaine de fichiers : la trentaine
 * d'écrans de la console aurait alourdi l'accueil de plusieurs dizaines de
 * Kio. Le chargement de l'écran part en même temps que celui des données.
 */
const screen = () => import('@/screens/admin/agenda')

export const meta = () => adminMeta('Agenda')

/** Ce que renvoie `GET /api/admin/agenda` : les lignes brutes, dates en ISO. */
interface AgendaResponse {
  today: string
  anchor: string
  visibleDays: number[]
  attentionCount: number
  appointments: {
    id: string
    /** Commun aux soins d'une même visite ; `null` pour un soin seul. */
    visitId: string | null
    startsAt: string
    endsAt: string
    occupiedStartsAt: string
    occupiedEndsAt: string
    preparationMinutes: number
    cleanupMinutes: number
    serviceDurationMinutes: number
    servicePriceCents: number
    hasRealdeals: boolean
    recognisedPackagePriceCents: number | null
    packageName: string | null
    customerId: string | null
    customerFirstName: string | null
    customerLastName: string
    customerPhone: string | null
    serviceNameSnapshot: string
    categoryName: string | null
    source: 'PUBLIC' | 'ADMIN'
    status: AppointmentStatus
  }[]
  exceptions: {
    id: string
    type: AvailabilityExceptionType
    startsAt: string
    endsAt: string
    label: string | null
  }[]
  weekly: { dayOfWeek: number; startMinute: number; endMinute: number }[]
}

/** Le détail de ce qui attend une décision ; `null` quand tout est réglé. */
export interface AgendaAttention {
  requests: LateRequestsResponse
  conflicts: ConflictsResponse
  credits: PackageCreditsResponse
}

const loadAgenda = async (date: string | null) => {
  const agenda = await adminGet<AgendaResponse>(
    `/api/admin/agenda${query({ date: date ?? undefined })}`,
  )
  if (agenda.attentionCount === 0) return { ...agenda, attention: null }
  // Lu seulement quand il y a quelque chose : l'agenda ordinaire ne coûte
  // qu'une requête à l'hébergement.
  const [requests, conflicts, credits] = await Promise.all([
    adminGet<LateRequestsResponse>('/api/admin/late-requests'),
    adminGet<ConflictsResponse>('/api/admin/conflicts'),
    adminGet<PackageCreditsResponse>('/api/admin/package-credits'),
  ])
  return { ...agenda, attention: { requests, conflicts, credits } }
}

export type AgendaData = Awaited<ReturnType<typeof loadAgenda>>

export const clientLoader = async ({ request }: ClientLoaderFunctionArgs) =>
  (
    await Promise.all([
      loadAgenda(new URL(request.url).searchParams.get('date')),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
