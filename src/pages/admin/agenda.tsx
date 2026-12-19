import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import { adminMeta } from '@/lib/admin/meta'
import type {
  AppointmentStatus,
  AvailabilityExceptionType,
} from '@/lib/admin/types'
import { adminGet } from '@/lib/api/admin'
import { query } from '@/lib/api/client'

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
export interface AgendaResponse {
  today: string
  anchor: string
  visibleDays: number[]
  attentionCount: number
  appointments: {
    id: string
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
    serviceColor: string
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

export const clientLoader = async ({ request }: ClientLoaderFunctionArgs) =>
  (
    await Promise.all([
      adminGet<AgendaResponse>(
        `/api/admin/agenda${query({ date: new URL(request.url).searchParams.get('date') ?? undefined })}`,
      ),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
