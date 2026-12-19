export const REALDEALS_NAME = 'Bon Realdeals'
export const REALDEALS_INSTRUCTION = 'Bon Realdeals à présenter sur place'

export const acceptsRealdealsOn = (
  validUntil: string | null | undefined,
  dateKey: string,
): boolean => Boolean(validUntil && dateKey <= validUntil)
