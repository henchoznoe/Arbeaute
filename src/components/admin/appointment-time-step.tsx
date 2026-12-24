import { useEffect, useState } from 'react'
import { DateTimeFields } from '@/components/admin/appointment-fields'
import { WeekAvailabilityPicker } from '@/components/reservation/week-availability-picker'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { loadFreeHours } from '@/lib/actions/admin-agenda'
import type { DayAvailability } from '@/lib/reservation/availability'
import { addLocalDays } from '@/lib/reservation/time'

export interface AppointmentMoment {
  date: string
  time: string
}

/** Les heures libres du soin, semaine par semaine, et une saisie libre dessous. */
export const AppointmentTimeStep = ({
  serviceIds,
  initialDate,
  today,
  onSelect,
}: Readonly<{
  /** Les soins à la suite, séparés par une virgule. */
  serviceIds: string
  initialDate: string
  today: string
  onSelect: (moment: AppointmentMoment) => void
}>) => {
  const [viewStart, setViewStart] = useState(
    initialDate < today ? today : initialDate,
  )
  const [week, setWeek] = useState<{
    from: string
    days: Record<string, DayAvailability>
  } | null>(null)
  const [date, setDate] = useState('')
  const [failed, setFailed] = useState(false)

  useEffect(() => {
    let current = true
    setFailed(false)
    loadFreeHours({ serviceIds: serviceIds.split(','), date: viewStart })
      .then(result => {
        if (!current) return
        setWeek(result)
        const firstFree = Object.keys(result.days).find(
          dateKey => result.days[dateKey].slots.length,
        )
        setDate(firstFree ?? '')
      })
      .catch(() => {
        if (current) setFailed(true)
      })
    return () => {
      current = false
    }
  }, [serviceIds, viewStart])

  const ready = week?.from === viewStart

  return (
    <>
      {failed ? (
        <ErrorNote>
          Les heures libres n’ont pas pu être lues. Vérifiez le réseau, puis
          changez de semaine pour réessayer.
        </ErrorNote>
      ) : null}
      <WeekAvailabilityPicker
        announcement=""
        suggestedTitle="Juste avant ou après un autre rendez-vous"
        availability={ready ? week.days : {}}
        date={date}
        loading={false}
        maxDate={addLocalDays(today, 730)}
        minDate={today}
        onChangeWeek={amount =>
          setViewStart(current => {
            const next = addLocalDays(current, amount)
            return next < today ? today : next
          })
        }
        onSelectDate={setDate}
        onSelectSlot={startsAt => {
          const slot = week?.days[date]?.slots.find(
            candidate => candidate.startsAt === startsAt,
          )
          if (slot) onSelect({ date, time: slot.label })
        }}
        ready={ready || failed}
        startsAt=""
        viewStart={viewStart}
      />

      <details className="mt-8 border-t pt-2">
        <summary className="flex min-h-12 cursor-pointer items-center font-medium text-primary underline decoration-primary/35 underline-offset-5 [&::-webkit-details-marker]:hidden">
          L’heure voulue n’est pas dans la liste
        </summary>
        <form
          onSubmit={event => {
            event.preventDefault()
            const formData = new FormData(event.currentTarget)
            onSelect({
              date: String(formData.get('date')),
              time: String(formData.get('time')),
            })
          }}
          className="pt-3"
        >
          <p className="mb-4 leading-relaxed text-muted-foreground">
            Par exemple en dehors de vos heures d’ouverture, ou en même temps
            qu’un autre rendez-vous
          </p>
          <DateTimeFields date={date || viewStart} />
          <Button type="submit" variant="outline" className="mt-4">
            Prendre cette heure
          </Button>
        </form>
      </details>
    </>
  )
}
