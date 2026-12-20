/** Un forfait encore utilisable en ligne, tel que `GET /api/me/packages` le renvoie. */
export interface BookableCustomerPackage {
  id: string
  name: string
  priceCents: number
  sessionCount: number
  installmentCount: number
  remainingCredits: number
  pendingDecisions: number
  expiresAt: string | null
  services: {
    id: string
    name: string
    durationMinutes: number
    categoryName: string
  }[]
}
