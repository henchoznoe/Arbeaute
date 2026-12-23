import { useEffect, useRef, useState, useTransition } from 'react'
import { WeekAvailabilityPicker } from '@/components/reservation/week-availability-picker'
import { ErrorNote } from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import {
  cancelCustomerAppointment,
  getCustomerMoveWeekAvailability,
  getNextCustomerMoveAvailableSlot,
  type MutationResult,
  moveCustomerAppointment,
} from '@/lib/actions/reservation'
import { useRefresh } from '@/lib/api/refresh'
import { contact } from '@/lib/constants/contact'
import type { DayAvailability } from '@/lib/reservation/availability'
import {
  availabilityStateLabels,
  clampDateKey,
  formatCalendarDate,
  formatCalendarPeriod,
} from '@/lib/reservation/calendar-view'
import { describeConfirmationDelivery } from '@/lib/reservation/confirmation-wording'
import {
  addLocalDays,
  formatAppointmentDate,
  formatSlotTime,
} from '@/lib/reservation/time'
import { gapAfterCancelling } from '@/lib/reservation/visits'
import {
  hasCompleteWeek,
  mergeAvailability,
  weekDateKeys,
} from '@/lib/reservation/week-cache'
import { capitalizeFirst, formatDuration } from '@/lib/utils/format'
import { openCalendar } from './calendar-download'
import { CancellationPolicy } from './cancellation-policy'

interface CardService {
  id: string
  serviceLabel: string
  priceLabel: string
  startsAt: string
  endsAt: string
  dateLabel: string
  /** Jour du rendez-vous en cours : le calendrier s'y ouvre. */
  dateKey: string
  // Ces trois-là valent pour tout le rendez-vous : on lit ceux du premier soin.
  canChange: boolean
  changeDeadlineLabel: string
  calendar: string | null
}

interface CustomerAppointmentCardProps {
  /** Les soins qui se suivent, par heure ; le plus souvent un seul. */
  services: CardService[]
  maxDate: string
  minDate: string
  /** Le succès s'affiche en haut de page : la carte, elle, peut disparaître. */
  onChanged: (message: string) => void
  /** La page se relit : session expirée, elle redemande l'adresse. */
  onFailed: (message: string) => void
}

const timeOf = (service: CardService) =>
  formatSlotTime(new Date(service.startsAt))

const nameAndTime = (service: CardService) =>
  `${service.serviceLabel} à ${timeOf(service)}`

const enumerate = (items: string[]) =>
  [items.slice(0, -1).join(', '), ...items.slice(-1)]
    .filter(Boolean)
    .join(' et ')

/** Ce qui reste, et ce que ça change, une fois ce soin retiré. */
const describeRemaining = (services: CardService[], id: string): string => {
  const kept = services.filter(service => service.id !== id)
  const names = enumerate(kept.map(nameAndTime))
  const gap = gapAfterCancelling(services, id)
  return [
    kept.length > 1
      ? `Vos soins ${names} sont maintenus.`
      : `Votre ${names} est maintenu.`,
    services[0].id === id &&
      `Vous arriverez à ${timeOf(kept[0])} au lieu de ${timeOf(services[0])}.`,
    gap > 0 &&
      `Il restera ${formatDuration(gap)} entre vos deux soins. Vous pourrez les rapprocher avec «\u00a0Déplacer\u00a0».`,
  ]
    .filter(Boolean)
    .join(' ')
}

export const CustomerAppointmentCard = ({
  services,
  maxDate,
  minDate,
  onChanged,
  onFailed,
}: Readonly<CustomerAppointmentCardProps>) => {
  const [first] = services
  const {
    canChange,
    changeDeadlineLabel,
    dateKey,
    dateLabel,
    id,
    priceLabel,
    serviceLabel,
  } = first
  const calendar = first.calendar ?? ''
  const several = services.length > 1
  const longestWait = Math.max(
    0,
    ...services
      .slice(1)
      .map(
        (service, index) =>
          (Date.parse(service.startsAt) - Date.parse(services[index].endsAt)) /
          60_000,
      ),
  )
  const router = useRefresh()
  const [choosing, setChoosing] = useState(false)
  const chooseHeadingRef = useRef<HTMLHeadingElement>(null)
  const cancelButtonRef = useRef<HTMLButtonElement>(null)
  const [moving, setMoving] = useState(false)
  const [date, setDate] = useState(minDate)
  const [viewStart, setViewStart] = useState(minDate)
  const [availability, setAvailability] = useState<
    Record<string, DayAvailability>
  >({})
  // Le cache se lit dans une référence : le remettre dans les dépendances de
  // l'effet relancerait une requête à chaque réponse reçue.
  const availabilityRef = useRef<Record<string, DayAvailability>>({})
  const [startsAt, setStartsAt] = useState('')
  const [calendarAnnouncement, setCalendarAnnouncement] = useState('')
  const [nextSlotNotice, setNextSlotNotice] = useState<string | null>(null)
  const [calendarNotice, setCalendarNotice] = useState<string | null>(null)
  const [error, setError] = useState<string | null>(null)
  const moveHeadingRef = useRef<HTMLHeadingElement>(null)
  const [loadingWeek, startWeekTransition] = useTransition()
  const [searchingNext, startNextTransition] = useTransition()
  const [mutating, startMutationTransition] = useTransition()
  const pendingSlotRef = useRef<{ startsAt: string } | null>(null)
  const weekEnd = addLocalDays(viewStart, 6)
  const lastCompleteWeekStart = addLocalDays(maxDate, -6)
  const maxViewStart =
    lastCompleteWeekStart < minDate ? minDate : lastCompleteWeekStart
  const weekReady = hasCompleteWeek(availability, viewStart)

  // Le serveur renvoie trois semaines pour le prix d'une : la semaine voisine
  // est déjà là quand on y arrive, et la requête qui part alors ne fait que la
  // rafraîchir. Voir `lib/reservation/week-cache.ts`.
  useEffect(() => {
    if (!moving) return

    const known = hasCompleteWeek(availabilityRef.current, viewStart)
    const run = async () => {
      const loaded = await getCustomerMoveWeekAvailability(id, viewStart)
      const pending = pendingSlotRef.current
      pendingSlotRef.current = null
      availabilityRef.current = mergeAvailability(
        availabilityRef.current,
        loaded,
      )
      setAvailability(availabilityRef.current)
      // Un jour sans heure ne sert à rien : on ouvre sur le premier qui en a.
      setDate(current =>
        (loaded[current]?.slots.length ?? 0) > 0
          ? current
          : (weekDateKeys(viewStart).find(
              key => (loaded[key]?.slots.length ?? 0) > 0,
            ) ?? current),
      )
      setStartsAt(current => {
        const candidate = pending?.startsAt ?? current
        const stillAvailable = Object.values(loaded).some(day =>
          day.slots.some(slot => slot.startsAt === candidate),
        )
        return stillAvailable ? candidate : ''
      })
    }

    if (known) void run()
    else startWeekTransition(run)
  }, [id, moving, viewStart])

  useEffect(() => {
    if (moving) moveHeadingRef.current?.focus()
  }, [moving])

  useEffect(() => {
    if (choosing) chooseHeadingRef.current?.focus()
  }, [choosing])

  const succeed = (response: MutationResult) => {
    setMoving(false)
    setChoosing(false)
    const delivery = describeConfirmationDelivery(response.notifiedEmail)
    onChanged([response.message, delivery?.title].filter(Boolean).join(' '))
    router.refresh()
  }

  const fail = (message: string) => {
    setError(message)
    onFailed(message)
    router.refresh()
  }

  const openMoveCalendar = () => {
    // Il s'ouvre sur la semaine du rendez-vous : décaler d'un jour ne demande
    // alors aucun changement de semaine.
    const anchor = clampDateKey(dateKey, minDate, maxViewStart)
    setDate(anchor)
    setViewStart(anchor)
    setStartsAt('')
    setError(null)
    setNextSlotNotice(null)
    setMoving(true)
  }

  const changeWeek = (amount: number) => {
    const next = clampDateKey(
      addLocalDays(viewStart, amount),
      minDate,
      maxViewStart,
    )
    setViewStart(next)
    setDate(
      weekDateKeys(next).find(
        key => (availability[key]?.slots.length ?? 0) > 0,
      ) ?? next,
    )
    setStartsAt('')
    setNextSlotNotice(null)
    setCalendarAnnouncement(
      `Période du ${formatCalendarPeriod(next, addLocalDays(next, 6))} affichée.`,
    )
  }

  const selectDate = (dateKey: string) => {
    setDate(dateKey)
    setStartsAt('')
    setNextSlotNotice(null)
    const state = availability[dateKey]?.state
    setCalendarAnnouncement(
      `${formatCalendarDate(dateKey)} sélectionné${
        state ? ` : ${availabilityStateLabels[state].toLowerCase()}` : ''
      }.`,
    )
  }

  const findNextSlot = () => {
    setNextSlotNotice(null)
    startNextTransition(async () => {
      const found = await getNextCustomerMoveAvailableSlot(id, date)
      if (!found) {
        setNextSlotNotice(
          'Rien de libre ces prochains mois. Appelez Arzu, il reste peut-être une solution.',
        )
        return
      }

      setDate(found.dateKey)
      setNextSlotNotice(
        `Prochaine heure libre : ${formatCalendarDate(found.dateKey)} à ${found.slot.label}.`,
      )
      if (found.dateKey >= viewStart && found.dateKey <= weekEnd) {
        setStartsAt(found.slot.startsAt)
        return
      }
      pendingSlotRef.current = { startsAt: found.slot.startsAt }
      setViewStart(found.dateKey > maxViewStart ? maxViewStart : found.dateKey)
    })
  }

  const move = () => {
    setError(null)
    startMutationTransition(async () => {
      const response = await moveCustomerAppointment({
        appointmentId: id,
        startsAt,
      })
      if (response.ok) succeed(response)
      else fail(response.message)
    })
  }

  const cancel = (appointmentId: string, scope?: 'visit') => {
    setError(null)
    startMutationTransition(async () => {
      const response = await cancelCustomerAppointment({ appointmentId, scope })
      if (response.ok) succeed(response)
      else fail(response.message)
    })
  }

  const addToCalendar = async () => {
    const opened = await openCalendar(calendar, 'rendez-vous-arbeaute.ics')
    if (opened === 'DOWNLOADED')
      setCalendarNotice(
        'Le fichier a été téléchargé. Ouvrez-le depuis vos téléchargements avec votre application calendrier.',
      )
    else if (opened === 'SHARED')
      setCalendarNotice('Le calendrier a été transmis à l’application choisie.')
  }

  // Les mêmes soins, resserrés sans changer l'heure d'arrivée.
  const sameArrival =
    several && Date.parse(startsAt) === Date.parse(first.startsAt)
  const arrival = `Arrivée à ${timeOf(first)}`
  const nothingToMove = sameArrival && longestWait === 0

  const choiceClass = 'h-auto justify-start py-3 text-left whitespace-normal'
  const cancelChoices = several
    ? [
        {
          key: 'visit',
          label: 'Tout le rendez-vous',
          title: 'Annuler tout le rendez-vous ?',
          description: `${capitalizeFirst(dateLabel)}. Seront annulés : ${enumerate(services.map(nameAndTime))}. Les heures seront proposées à quelqu’un d’autre.`,
          onConfirm: () => cancel(id, 'visit'),
        },
        ...services.map(service => ({
          key: service.id,
          label: nameAndTime(service),
          title: 'Annuler ce soin ?',
          description: `${capitalizeFirst(service.dateLabel)}, ${service.serviceLabel}. ${describeRemaining(services, service.id)}`,
          onConfirm: () => cancel(service.id),
        })),
      ]
    : []

  return (
    <article className="rounded-xl border border-input bg-card p-5 sm:p-7">
      <h3 className="font-heading text-2xl leading-snug text-balance sm:text-3xl">
        {capitalizeFirst(dateLabel)}
      </h3>
      {several ? (
        <ul className="mt-3 space-y-3">
          {services.map(service => (
            <li key={service.id} className="flex gap-3">
              <span className="text-lg font-medium tabular-nums">
                {timeOf(service)}
              </span>
              <div>
                <p className="text-lg">{service.serviceLabel}</p>
                <p className="text-muted-foreground">{service.priceLabel}</p>
              </div>
            </li>
          ))}
        </ul>
      ) : (
        <>
          <p className="mt-2 text-lg">{serviceLabel}</p>
          <p className="text-muted-foreground">{priceLabel}</p>
        </>
      )}

      {moving ? (
        <div className="mt-6 border-t pt-6">
          <h4
            ref={moveHeadingRef}
            tabIndex={-1}
            className="mb-5 font-heading text-2xl focus:outline-none"
          >
            Quelle nouvelle date ?
          </h4>
          {several ? (
            <p className="mb-4 leading-relaxed">
              Vos {services.length} soins se suivent à partir de cette heure.
            </p>
          ) : null}
          {nextSlotNotice ? (
            <p className="mb-4 leading-relaxed" role="status">
              {nextSlotNotice}
            </p>
          ) : null}
          <WeekAvailabilityPicker
            announcement={calendarAnnouncement}
            availability={availability}
            date={date}
            findingNext={searchingNext}
            loading={loadingWeek}
            maxDate={maxDate}
            minDate={minDate}
            onChangeWeek={changeWeek}
            onFindNext={findNextSlot}
            onSelectDate={selectDate}
            onSelectSlot={setStartsAt}
            ready={weekReady}
            startsAt={startsAt}
            viewStart={viewStart}
          />
          {nothingToMove ? (
            <p className="mt-6 leading-relaxed" role="status">
              C’est déjà l’heure de votre rendez-vous. Choisissez-en une autre.
            </p>
          ) : startsAt ? (
            <dl className="mt-6 grid gap-4 rounded-xl bg-brand-soft p-5 sm:grid-cols-2">
              <div>
                <dt className="text-sm">Avant</dt>
                <dd className="mt-0.5 line-through decoration-foreground/40">
                  {sameArrival && longestWait > 0
                    ? `${arrival}, avec ${formatDuration(longestWait)} entre vos soins`
                    : capitalizeFirst(dateLabel)}
                </dd>
              </div>
              <div>
                <dt className="text-sm">Après</dt>
                <dd className="mt-0.5 font-medium">
                  {sameArrival && longestWait > 0
                    ? `${arrival}, vos soins se suivent`
                    : capitalizeFirst(
                        formatAppointmentDate(new Date(startsAt)),
                      )}
                </dd>
              </div>
            </dl>
          ) : null}
          {error ? <ErrorNote>{error}</ErrorNote> : null}
          <div className="mt-6 flex flex-col gap-2 sm:flex-row-reverse sm:justify-end">
            <Button
              type="button"
              size="lg"
              disabled={!startsAt || nothingToMove || mutating}
              onClick={move}
            >
              {mutating ? 'Un instant…' : 'Confirmer la nouvelle date'}
            </Button>
            <Button
              type="button"
              variant="outline"
              size="lg"
              onClick={() => setMoving(false)}
            >
              Ne rien changer
            </Button>
          </div>
        </div>
      ) : choosing && canChange && several ? (
        <div className="mt-6 border-t pt-6">
          <h4
            ref={chooseHeadingRef}
            tabIndex={-1}
            className="mb-5 font-heading text-2xl focus:outline-none"
          >
            Que voulez-vous annuler ?
          </h4>
          <div className="flex flex-col gap-2">
            {cancelChoices.map(choice => (
              <ConfirmDialog
                key={`${choice.key}${error}`}
                title={choice.title}
                description={choice.description}
                confirmLabel="Oui, annuler"
                cancelLabel="Non, le garder"
                onConfirm={choice.onConfirm}
                pending={mutating}
                trigger={
                  <Button
                    type="button"
                    variant="outline"
                    size="lg"
                    className={`border-input ${choiceClass}`}
                    disabled={mutating}
                  >
                    {choice.label}
                  </Button>
                }
              />
            ))}
          </div>
          {error ? <ErrorNote>{error}</ErrorNote> : null}
          <Button
            type="button"
            variant="ghost"
            size="lg"
            className="mt-3"
            onClick={() => {
              setChoosing(false)
              requestAnimationFrame(() => cancelButtonRef.current?.focus())
            }}
          >
            Ne rien annuler
          </Button>
        </div>
      ) : canChange ? (
        <>
          <div className="mt-5 grid grid-cols-2 gap-2 sm:max-w-sm">
            <Button
              type="button"
              variant="outline"
              size="lg"
              className="border-primary text-primary"
              onClick={openMoveCalendar}
            >
              Déplacer
            </Button>
            {several ? (
              <Button
                ref={cancelButtonRef}
                type="button"
                variant="outline"
                size="lg"
                className="border-input"
                disabled={mutating}
                onClick={() => {
                  setError(null)
                  setChoosing(true)
                }}
              >
                Annuler
              </Button>
            ) : (
              // La clé referme le dialogue après un échec : le message est
              // dans la carte, derrière lui.
              <ConfirmDialog
                key={error}
                title="Annuler ce rendez-vous ?"
                description={`${capitalizeFirst(dateLabel)}, ${serviceLabel}. L’heure sera proposée à quelqu’un d’autre.`}
                confirmLabel="Oui, annuler"
                cancelLabel="Non, le garder"
                onConfirm={() => cancel(id)}
                pending={mutating}
                trigger={
                  <Button
                    type="button"
                    variant="outline"
                    size="lg"
                    className="border-input"
                    disabled={mutating}
                  >
                    Annuler
                  </Button>
                }
              />
            )}
          </div>
          {error ? <ErrorNote>{error}</ErrorNote> : null}
          <CancellationPolicy
            className="mt-4"
            deadlineLabel={changeDeadlineLabel}
          />
        </>
      ) : (
        <div className="mt-5 rounded-lg bg-brand-subtle p-4">
          <p className="leading-relaxed">
            Il est trop tard pour changer en ligne. Un empêchement ? Appelez
            Arzu. En cas d’absence, la séance est due à 100 %.
          </p>
          <Button asChild size="lg" className="mt-3">
            <a href={`tel:${contact.phoneRaw}`}>Appeler le {contact.phone}</a>
          </Button>
        </div>
      )}

      {moving ? null : (
        <button
          type="button"
          onClick={addToCalendar}
          className="mt-2 inline-flex min-h-11 items-center font-medium underline decoration-foreground/30 underline-offset-6 hover:decoration-foreground"
        >
          Ajouter à mon agenda
        </button>
      )}
      {calendarNotice ? (
        <p className="mt-1 leading-relaxed text-muted-foreground" role="status">
          {calendarNotice}
        </p>
      ) : null}
    </article>
  )
}
