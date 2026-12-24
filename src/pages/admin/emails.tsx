import { lazy } from 'react'
import type { ClientLoaderFunctionArgs } from 'react-router'
import type { EmailDelivery, emailFilters } from '@/lib/admin/emails'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/emails')

export const meta = () => adminMeta('E-mails envoyés')

/** Ce que renvoie `GET /api/admin/emails?filter=&q=&customer=&page=`. */
export interface EmailsResponse {
  deliveries: EmailDelivery[]
  page: number
  totalPages: number
  totalCount: number
  filter: keyof typeof emailFilters
  q: string
  customer: { id: string; name: string } | null
  failedCount: number
  usage: {
    sentToday: number
    waiting: number
    dailyLimit: number
    perMinute: number
  }
  emailsEnabled: boolean
}

export const clientLoader = async ({ request }: ClientLoaderFunctionArgs) =>
  (
    await Promise.all([
      adminGet<EmailsResponse>(
        `/api/admin/emails${new URL(request.url).search}`,
      ),
      screen(),
    ])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
