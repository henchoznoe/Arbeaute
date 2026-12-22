import { useRef, useState, useTransition } from 'react'
import { useNavigate } from 'react-router'
import { WeekAvailabilityPicker } from '@/components/reservation/week-availability-picker'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { moveAdminAppointment } from '@/lib/actions/admin-agenda'
import { useRefresh } from '@/lib/api/refresh'
import type { DayAvailability } from '@/lib/reservation/availability'
import { addLocalDays, formatAppointmentDate } from '@/lib/reservation/time'
import { capitalizeFirst } from '@/lib/utils/format'

export const RescheduleForm = ({
  appointmentId,
  expectedStartsAt,
  today,
  from,
  days,
  loading,
  emailExpected,
}: Readonly<{
  appointmentId: string
  expectedStartsAt: string
  today: string
  from: string
  days: Record<string, DayAvailability>
  loading: boolean
  emailExpected: boolean
}>) => {
  const navigate = useNavigate()
  const router = useRefresh()
  const [chosenDate, setChosenDate] = useState<string | null>(null)
  const [selected, setSelected] = useState('')
  const [error, setError] = useState<string | null>(null)
  const [done, setDone] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()
  const confirmationRef = useRef<HTMLDivElement>(null)
  const date =
    chosenDate && days[chosenDate]
      ? chosenDate
      : (Object.keys(days).find(dateKey => days[dateKey].slots.length) ?? '')

  const move = () => {
    startTransition(async () => {
      setError(null)
      const result = await moveAdminAppointment({
        appointmentId,
        expectedStartsAt,
        startsAt: selected,
      })
      if (result.ok) {
        setDone(result.message)
        window.scrollTo({ top: 0 })
        return
      }
      setError(result.message)
      setSelected('')
      router.refresh()
    })
  }

  if (done)
    return (
      <div className="mt-8 rounded-xl bg-brand-soft p-6 sm:p-8">
        <h2 className="font-heading text-title text-balance">
          Le rendez-vous est déplacé
        </h2>
        <p className="mt-3 text-lg font-medium">
          {capitalizeFirst(formatAppointmentDate(new Date(selected)))}
        </p>
        <p className="mt-1 text-lg leading-relaxed" role="status">
          {done.replace(/^Le rendez-vous est déplacé\.\s*/, '')}
        </p>
        <Button asChild size="lg" className="mt-7 w-full sm:w-auto">
          <Link href={`/admin?date=${date}`}>Voir dans l’agenda</Link>
        </Button>
      </div>
    )

  return (
    <section className="mt-8">
      <h2 className="mb-5 font-heading text-2xl">À quelle date ?</h2>
      <WeekAvailabilityPicker
        announcement=""
        availability={days}
        date={date}
        loading={loading}
        maxDate={addLocalDays(today, 730)}
        minDate={today}
        onChangeWeek={amount => {
          const next = addLocalDays(from, amount)
          setSelected('')
          setChosenDate(null)
          navigate(`?date=${next < today ? today : next}`, {
            replace: true,
            preventScrollReset: true,
          })
        }}
        onSelectDate={dateKey => {
          setChosenDate(dateKey)
          setSelected('')
        }}
        onSelectSlot={startsAt => {
          setChosenDate(date)
          setSelected(startsAt)
          setError(null)
          requestAnimationFrame(() =>
            confirmationRef.current?.scrollIntoView({ block: 'nearest' }),
          )
        }}
        ready
        startsAt={selected}
        viewStart={from}
      />
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      {selected ? (
        <div
          ref={confirmationRef}
          className="mt-8 scroll-mb-28 rounded-xl bg-brand-soft p-5"
        >
          <dl className="grid gap-4 sm:grid-cols-2">
            <div>
              <dt className="text-sm">Avant</dt>
              <dd className="mt-0.5 line-through decoration-foreground/40">
                {capitalizeFirst(
                  formatAppointmentDate(new Date(expectedStartsAt)),
                )}
              </dd>
            </div>
            <div>
              <dt className="text-sm">Après</dt>
              <dd className="mt-0.5 font-medium">
                {capitalizeFirst(formatAppointmentDate(new Date(selected)))}
              </dd>
            </div>
          </dl>
          <p className="mt-4 leading-relaxed">
            {emailExpected
              ? 'La personne recevra la nouvelle date par e-mail.'
              : 'Aucun e-mail ne partira : prévenez la personne par téléphone.'}
          </p>
          <Button
            type="button"
            size="lg"
            className="mt-4 w-full sm:w-auto"
            disabled={pending}
            onClick={move}
          >
            {pending ? 'Un instant…' : 'Confirmer la nouvelle date'}
          </Button>
        </div>
      ) : null}
    </section>
  )
}
