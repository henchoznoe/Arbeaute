import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import type { PublicationStatusValue } from '@/components/admin/publication-status'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/package')

export const meta = () => adminMeta('Forfait')

/** `GET /api/admin/packages/:id`, ou `/package-form` pour « Nouveau forfait ». */
export interface PackageResponse {
  item: {
    id: string
    name: string
    description: string | null
    priceCents: number
    sessionCount: number
    validityMonths: number
    imageUrl: string | null
    isVisible: boolean
    isArchived: boolean
    serviceIds: string[]
  } | null
  services: Array<{ id: string; name: string; categoryName: string | null }>
  publication?: PublicationStatusValue
}

export const clientLoader = async ({ params }: ClientLoaderFunctionArgs) =>
  (
    await Promise.all([
      adminGet<PackageResponse>(
        params.id === 'new'
          ? '/api/admin/package-form'
          : `/api/admin/packages/${params.id}`,
      ),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
