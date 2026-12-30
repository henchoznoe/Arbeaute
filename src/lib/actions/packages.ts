import { track } from '@/lib/analytics'
import { bookingOutcome } from '@/lib/analytics/booking'
import { apiSend } from '@/lib/api/client'
import { countBooking } from '@/lib/api/visits'

/** Port client des actions publiques de `lib/actions/packages.ts` (version Next.js). */
export interface PackageBookingResult {
  ok: boolean
  message: string
  reason?: 'INVALID_CUSTOMER' | 'SLOT_CONFLICT' | 'TOO_MANY' | 'UNKNOWN'
  appointment?: {
    serviceLabel: string
    packageLabel: string
    dateLabel: string
    priceLabel: string
    installmentLabel: string
    startsAt: string
    endsAt: string
    calendar: string
    confirmationEmailTo: string | null
    remainingCredits: number
  }
}

const unreachable: PackageBookingResult = {
  ok: false,
  reason: 'UNKNOWN',
  message:
    'Le forfait n’a pas pu être réservé. Vérifiez votre connexion internet, puis réessayez.',
}

export const createPublicPackageBooking = async (
  input: unknown,
): Promise<PackageBookingResult> => {
  const result = await apiSend<PackageBookingResult>(
    '/api/package-purchases',
    input,
  )
  if (result?.ok) countBooking()
  track(...bookingOutcome('forfait', result))
  return result ?? unreachable
}

export const createPublicCustomerPackageSession = async (
  input: unknown,
): Promise<PackageBookingResult> => {
  const result = await apiSend<PackageBookingResult>(
    '/api/me/package-sessions',
    input,
  )
  track(...bookingOutcome('mon-forfait', result))
  return result ?? unreachable
}
