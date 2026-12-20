import { formatPrice } from '@/lib/utils/format'

export const REALDEALS_NAME = 'Bon Realdeals'
export const REALDEALS_INSTRUCTION = 'Bon Realdeals à présenter sur place'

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
  hasRealdeals ? REALDEALS_INSTRUCTION : formatPrice(servicePriceCents)
