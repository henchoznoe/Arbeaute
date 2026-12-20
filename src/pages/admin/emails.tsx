import { lazy } from 'react'
import type { EmailDelivery } from '@/lib/admin/emails'
import { adminMeta } from '@/lib/admin/meta'
import { adminGet } from '@/lib/api/admin'

const screen = () => import('@/screens/admin/emails')

export const meta = () => adminMeta('E-mails envoyés')

/** Ce que renvoie `GET /api/admin/emails`. */
export interface EmailsResponse {
  deliveries: EmailDelivery[]
  failedCount: number
  usage: {
    sentToday: number
    waiting: number
    dailyLimit: number
    perMinute: number
  }
  emailsEnabled: boolean
}

export const clientLoader = async () =>
  (
    await Promise.all([adminGet<EmailsResponse>('/api/admin/emails'), screen()])
  )[0]

const Screen = lazy(screen)

export default function AdminRoute() {
  return <Screen />
}
