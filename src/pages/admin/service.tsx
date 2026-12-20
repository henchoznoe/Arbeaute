import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import type { PublicationStatusValue } from '@/components/admin/publication-status'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/service')

export const meta = () => adminMeta('Prestation')

export interface AdminService {
  id: string
  slug: string
  categoryId: string | null
  name: string
  description: string | null
  preparationAdvice: string | null
  contraindications: string | null
  expectedResults: string | null
  aftercareAdvice: string | null
  faqQuestion1: string | null
  faqAnswer1: string | null
  faqQuestion2: string | null
  faqAnswer2: string | null
  faqQuestion3: string | null
  faqAnswer3: string | null
  durationMinutes: number
  preparationMinutes: number
  cleanupMinutes: number
  priceCents: number
  priceNote: string | null
  realdealsValidUntil: string | null
  color: string
  isBookable: boolean
  isVisible: boolean
  isArchived: boolean
  imageDisplayMode: 'COVER' | 'CONTAIN'
  imageUrl: string | null
  consentFormUrl: string | null
}

/** `GET /api/admin/services/:id`, ou `/service-form` pour « Nouvelle prestation ». */
export interface ServiceResponse {
  service: AdminService | null
  categories: Array<{ id: string; name: string }>
  publication?: PublicationStatusValue
}

export const clientLoader = async ({ params }: ClientLoaderFunctionArgs) =>
  (
    await Promise.all([
      adminGet<ServiceResponse>(
        params.id === 'new'
          ? '/api/admin/service-form'
          : `/api/admin/services/${params.id}`,
      ),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
