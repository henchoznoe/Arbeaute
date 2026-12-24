import { describe, expect, it } from 'vitest'
import { buildDashboardMetrics } from '@/lib/admin/dashboard-metrics'

describe('admin dashboard metrics', () => {
  it('uses snapshots, effective openings and separate no-shows', () => {
    const metrics = buildDashboardMetrics({
      dateKeys: ['2026-08-10'],
      weekly: [{ dayOfWeek: 1, startMinute: 8 * 60, endMinute: 12 * 60 }],
      exceptions: [
        {
          type: 'UNAVAILABLE',
          startsAt: new Date('2026-08-10T08:00:00.000Z'),
          endsAt: new Date('2026-08-10T09:00:00.000Z'),
        },
      ],
      appointments: [
        {
          startsAt: new Date('2026-08-10T06:00:00.000Z'),
          occupiedStartsAt: new Date('2026-08-10T06:00:00.000Z'),
          occupiedEndsAt: new Date('2026-08-10T07:00:00.000Z'),
          serviceDurationMinutes: 60,
          servicePriceCents: 12_000,
          status: 'CONFIRMED',
        },
        {
          startsAt: new Date('2026-08-10T09:00:00.000Z'),
          occupiedStartsAt: new Date('2026-08-10T09:00:00.000Z'),
          occupiedEndsAt: new Date('2026-08-10T09:30:00.000Z'),
          serviceDurationMinutes: 30,
          servicePriceCents: 8_000,
          status: 'NO_SHOW',
        },
      ],
    })

    expect(metrics).toEqual({
      appointmentCount: 1,
      bookedMinutes: 90,
      plannedRevenueCents: 12_000,
      occupancyRate: 50,
      noShowCount: 1,
    })
  })

  it('compte une visite une seule fois et additionne ses soins', () => {
    const service = (
      visitId: string | null,
      status: 'CONFIRMED' | 'NO_SHOW',
    ) => ({
      visitId,
      startsAt: new Date('2026-08-10T06:00:00.000Z'),
      occupiedStartsAt: new Date('2026-08-10T06:00:00.000Z'),
      occupiedEndsAt: new Date('2026-08-10T06:30:00.000Z'),
      serviceDurationMinutes: 30,
      servicePriceCents: 5_000,
      status,
    })
    const metrics = buildDashboardMetrics({
      dateKeys: ['2026-08-10'],
      weekly: [],
      exceptions: [],
      appointments: [
        service('venue', 'CONFIRMED'),
        service('venue', 'CONFIRMED'),
        service('absente', 'NO_SHOW'),
        service('absente', 'NO_SHOW'),
        service(null, 'CONFIRMED'),
        service(null, 'CONFIRMED'),
      ],
    })

    expect(metrics).toMatchObject({
      appointmentCount: 3,
      noShowCount: 1,
      bookedMinutes: 180,
      plannedRevenueCents: 20_000,
    })
  })

  it('reports an unavailable occupancy rate when there is no opening', () => {
    expect(
      buildDashboardMetrics({
        dateKeys: ['2026-08-16'],
        weekly: [],
        exceptions: [],
        appointments: [],
      }).occupancyRate,
    ).toBeNull()
  })
})
