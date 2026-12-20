import type { AppointmentStatus } from '@/lib/admin/types'

/**
 * Ce que renvoient les recherches de l'administration ; les dates sont en ISO.
 * Les formes reprennent celles de la version Next.js pour que les composants
 * n'aient pas à changer.
 */
export type AppointmentSource = 'PUBLIC' | 'ADMIN'

export interface AdminSearchInput {
  query: string
  serviceId?: string
  status?: AppointmentStatus
  source?: AppointmentSource
  from?: string
  to?: string
  page: number
}

export interface AdminSearchPage {
  appointments: {
    id: string
    customerId: string | null
    customerFirstName: string | null
    customerLastName: string
    customerEmail: string | null
    customerPhone: string | null
    serviceNameSnapshot: string
    startsAt: string
    endsAt: string
    status: AppointmentStatus
    source: AppointmentSource
    service: { color: string; category: { name: string } | null }
    packageSession: {
      customerPackage: { packageNameSnapshot: string }
    } | null
  }[]
  page: number
  totalPages: number
  totalCount: number
}

export interface AdminSearchService {
  id: string
  name: string
  isArchived: boolean
  category: { name: string } | null
}

export interface AdminCustomerSearchPage {
  customers: {
    id: string
    firstName: string | null
    lastName: string
    email: string
    phone: string
    lastSeenAt: string
    _count: { appointments: number }
  }[]
  page: number
  totalPages: number
  totalCount: number
}

export interface AdminCustomer {
  id: string
  firstName: string | null
  lastName: string
  email: string
  phone: string
  firstSeenAt: string
  lastSeenAt: string
  internalNote: string | null
  preferences: string | null
}
