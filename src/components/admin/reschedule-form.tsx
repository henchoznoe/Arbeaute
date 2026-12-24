import { useRef, useState, useTransition } from 'react'
import { useNavigate } from 'react-router'
import { VisitScopeChoice } from '@/components/admin/visit-scope-choice'
import { WeekAvailabilityPicker } from '@/components/reservation/week-availability-picker'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import { moveAdminAppointment } from '@/lib/actions/admin-agenda'
import type { VisitScope } from '@/lib/admin/types'
import { query } from '@/lib/api/client'
import { useRefresh } from '@/lib/api/refresh'
import type { DayAvailability } from '@/lib/reservation/availability'
import { addLocalDays, formatAppointmentDate } from '@/lib/reservation/time'
import { capitalizeFirst } from '@/lib/utils/format'

export const RescheduleForm = ({
  appointmentId,
  expectedStartsAt,
  currentStartsAt,
  serviceCount,
  loadedScope,
  today,
  from,
  days,
  loading,
  emailExpected,
}: Readonly<{
  appointmentId: string
  expectedStartsAt: string
  /** L'heure affichée dans « Avant » : l'arrivée, pour toute la visite. */
  currentStartsAt: string
  /** Soins confirmés de la visite ; 1 pour un soin seul. */
  serviceCount: number
  /** La portée des heures reçues. */
  loadedScope: VisitScope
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
  const [done, setDone] = useState<{ title: string; message: string } | null>(
    null,
  )
  const [scope, setScope] = useState(loadedScope)
  const [pending, startTransition] = useTransition()
  const confirmationRef = useRef<HTMLDivElement>(null)
  const date =
    chosenDate && days[chosenDate]
      ? chosenDate
      : (Object.keys(days).find(dateKey => days[dateKey].slots.length) ?? '')

  const several = serviceCount > 1
  const wholeVisit = several && scope === 'visit'
  const sameArrival = Date.parse(selected) === Date.parse(currentStartsAt)

  const load = (nextDate: string, nextScope: VisitScope) => {
    setSelected('')
    setChosenDate(null)
    setError(null)
    navigate(
      query({ date: nextDate, scope: several ? nextScope : undefined }),
      { replace: true, preventScrollReset: true },
    )
  }

  const move = () => {
    startTransition(async () => {
      setError(null)
      const result = await moveAdminAppointment({
        appointmentId,
        expectedStartsAt,
        startsAt: selected,
        scope: several ? scope : undefined,
      })
      if (result.ok) {
        setDone({
          title: wholeVisit
            ? 'La visite est déplacée'
            : several
              ? 'Le soin est déplacé'
              : 'Le rendez-vous est déplacé',
          message: result.message,
        })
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
        <h2 className="font-heading text-title text-balance">{done.title}</h2>
        <p className="mt-3 text-lg font-medium">
          {capitalizeFirst(formatAppointmentDate(new Date(selected)))}
        </p>
        <p className="mt-1 text-lg leading-relaxed" role="status">
          {done.message.replace(/^Le rendez-vous est déplacé\.\s*/, '')}
        </p>
        <Button asChild size="lg" className="mt-7 w-full sm:w-auto">
          <Link href={`/admin?date=${date}`}>Voir dans l’agenda</Link>
        </Button>
      </div>
    )

  return (
    <section className="mt-8">
      {several ? (
        <div className="mb-8">
          <VisitScopeChoice
            legend="Que faut-il déplacer ?"
            asHeading
            name="deplacement"
            scope={scope}
            disabled={pending}
            help={{
              visit: `Les ${serviceCount} soins se déplacent et se suivent`,
              service:
                'Un seul soin se déplace, il sort de la visite et les autres gardent leur heure',
            }}
            onChange={next => {
              setScope(next)
              load(from, next)
            }}
          />
        </div>
      ) : null}
      <h2 className="mb-5 font-heading text-2xl">À quelle date ?</h2>
      <WeekAvailabilityPicker
        announcement=""
        suggestedTitle="Juste avant ou après un autre rendez-vous"
        availability={days}
        date={date}
        loading={loading}
        maxDate={addLocalDays(today, 730)}
        minDate={today}
        onChangeWeek={amount => {
          const next = addLocalDays(from, amount)
          load(next < today ? today : next, scope)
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
        // Jamais les heures d'une portée sous l'autre.
        ready={scope === loadedScope}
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
                  formatAppointmentDate(new Date(currentStartsAt)),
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
          {several ? (
            <p className="mt-4 leading-relaxed">
              {wholeVisit
                ? sameArrival
                  ? `L’heure d’arrivée ne change pas : les ${serviceCount} soins se suivent sans attente.`
                  : `${serviceCount} soins se déplacent, à la suite.`
                : 'Un seul soin se déplace.'}
            </p>
          ) : null}
          <p className="mt-4 leading-relaxed">
            {emailExpected
              ? wholeVisit
                ? 'La personne recevra un seul e-mail, avec la nouvelle date.'
                : 'La personne recevra la nouvelle date par e-mail.'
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
