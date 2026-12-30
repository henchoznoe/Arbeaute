import { useEffect, useState } from 'react'
import { track } from '@/lib/analytics'
import { createStepReporter } from '@/lib/analytics/booking'
import type { BookingPath, BookingStage } from '@/lib/analytics/events'

/** Dit où en est la personne ; `null` avant ou après le parcours. */
export const useBookingStep = (
  parcours: BookingPath,
  etape: BookingStage | null,
  soin?: string,
): void => {
  const [report] = useState(() =>
    createStepReporter(step => track('reservation_etape', step)),
  )
  useEffect(() => {
    report(etape && { parcours, etape, soin })
  }, [report, parcours, etape, soin])
}
