import { apiSend } from '@/lib/api/client'

/** Port client des actions publiques de `lib/actions/packages.ts` (version Next.js). */
export interface PackageBookingResult {
  ok: boolean
  message: string
  reason?: 'INVALID_CUSTOMER' | 'SLOT_CONFLICT' | 'UNKNOWN'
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
): Promise<PackageBookingResult> =>
  (await apiSend<PackageBookingResult>('/api/package-purchases', input)) ??
  unreachable

export const createPublicCustomerPackageSession = async (
  input: unknown,
): Promise<PackageBookingResult> =>
  (await apiSend<PackageBookingResult>('/api/me/package-sessions', input)) ??
  unreachable

/**
 * Ouvre la session avec l'adresse seule, puis recharge le tunnel en mode
 * « Utiliser mon forfait » — comme la redirection de l'action serveur.
 */
export const identifyCustomerForPackageBooking = async (
  formData: FormData,
): Promise<void> => {
  const packageId = formData.get('customerPackageId')
  const suffix =
    typeof packageId === 'string' && packageId !== ''
      ? `&utiliserForfait=${encodeURIComponent(packageId)}`
      : ''
  const result = await apiSend<{ ok: boolean }>('/api/session', {
    email: formData.get('email'),
    website: formData.get('website') ?? '',
  })
  window.location.assign(
    `/reservation?type=mon-forfait${suffix}${result?.ok ? '' : '&error=identification'}`,
  )
}
