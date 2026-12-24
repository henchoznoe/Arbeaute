/** Ce que renvoie la recherche de clients ; les dates sont en ISO. */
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
  allergies: string | null
  remindersEnabled: boolean
}
