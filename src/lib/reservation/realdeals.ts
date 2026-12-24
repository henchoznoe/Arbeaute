import { formatPrice } from '@/lib/utils/format'

export const REALDEALS_NAME = 'Bon Realdeals'
export const REALDEALS_INSTRUCTION = 'Bon Realdeals à présenter sur place'

const formatPriceOrFree = (priceCents: number): string =>
  priceCents === 0 ? 'Offert' : formatPrice(priceCents)

export const acceptsRealdealsOn = (
  validUntil: string | null | undefined,
  dateKey: string,
): boolean => Boolean(validUntil && dateKey <= validUntil)

export const formatAppointmentPrice = ({
  servicePriceCents,
  hasRealdeals,
}: {
  servicePriceCents: number
  hasRealdeals?: boolean
}): string =>
  hasRealdeals ? REALDEALS_INSTRUCTION : formatPriceOrFree(servicePriceCents)

/** « 90 CHF et bon Realdeals » : le total ne compte que ce qui se paie sur place. */
export const formatVisitPrice = (
  services: { priceCents: number; hasRealdeals: boolean }[],
): string => {
  const paid = services.filter(service => !service.hasRealdeals)
  const vouchers = services.length - paid.length
  return [
    paid.length > 0 &&
      formatPriceOrFree(
        paid.reduce((sum, service) => sum + service.priceCents, 0),
      ),
    vouchers > 0 && (vouchers > 1 ? 'bons Realdeals' : 'bon Realdeals'),
  ]
    .filter(Boolean)
    .join(' et ')
}
