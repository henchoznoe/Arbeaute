import { CalendarCheck, UserPlus } from 'lucide-react'
import { useEffect, useRef, useState, useTransition } from 'react'
import { CheckRow } from '@/components/admin/admin-page'
import {
  type AppointmentPerson,
  CommentField,
  PersonFields,
  readPerson,
} from '@/components/admin/appointment-fields'
import { INVALID_PRICE } from '@/components/admin/appointment-price'
import {
  AppointmentSeries,
  type SeriesRhythm,
} from '@/components/admin/appointment-series'
import {
  type AppointmentMoment,
  AppointmentTimeStep,
} from '@/components/admin/appointment-time-step'
import {
  type AppointmentOverride,
  AppointmentWarning,
} from '@/components/admin/appointment-warning'
import { SearchInput } from '@/components/admin/search-input'
import {
  AddServiceButton,
  hasInvalidPrice,
  MAX_SERVICES,
  type ServiceChoice,
  ServiceLine,
  toServiceInput,
  totalMinutes,
} from '@/components/admin/service-lines'
import { ServicePicker } from '@/components/admin/service-picker'
import { useCustomerSearch } from '@/components/admin/use-customer-search'
import {
  BackButton,
  ChoiceRow,
  ErrorNote,
  ReviewList,
  ReviewRow,
  StepHeading,
  StepThread,
} from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { Link } from '@/components/ui/link'
import {
  type AdminAppointmentSeriesPreview,
  createAdminAppointmentSeries,
  previewAdminAppointmentSeries,
  saveAdminAppointment,
} from '@/lib/actions/admin-agenda'
import { formatCalendarDayTitle } from '@/lib/reservation/calendar-view'
import { formatPhoneForDisplay } from '@/lib/reservation/identity'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { capitalizeFirst, enumerate, formatDuration } from '@/lib/utils/format'
import type { NewAppointmentResponse } from '@/pages/admin/appointment-new'

type Step = 'customer' | 'service' | 'time' | 'review'

const STEP_LABELS: Record<Step, string> = {
  customer: 'Client',
  service: 'Soin',
  time: 'Heure',
  review: 'Vérifier',
}

const describeMoment = ({ date, time }: AppointmentMoment): string =>
  `${capitalizeFirst(formatCalendarDayTitle(date, true))} à ${time}`

const personName = (person: AppointmentPerson): string =>
  [person.firstName, person.lastName].filter(Boolean).join(' ')

const CustomerStep = ({
  onSelect,
}: Readonly<{ onSelect: (person: AppointmentPerson) => void }>) => {
  const [creating, setCreating] = useState(false)
  const { query, setQuery, result, error, pending } = useCustomerSearch(null)
  const typed = query.trim()

  if (creating)
    return (
      <form
        onSubmit={event => {
          event.preventDefault()
          onSelect(readPerson(new FormData(event.currentTarget)))
        }}
      >
        <PersonFields
          // Le nom cherché sans succès est souvent celui de la personne.
          person={{ lastName: /[\d@]/.test(typed) ? '' : typed }}
        />
        <div className="mt-7 flex flex-col gap-2 sm:flex-row">
          <Button type="submit" size="lg">
            Continuer
          </Button>
          <Button
            type="button"
            size="lg"
            variant="outline"
            onClick={() => setCreating(false)}
          >
            Revenir à la liste
          </Button>
        </div>
      </form>
    )

  return (
    <>
      <SearchInput
        value={query}
        onChange={setQuery}
        label="Chercher un client"
        placeholder="Nom, téléphone ou e-mail"
      />
      <Button
        type="button"
        variant="outline"
        size="lg"
        onClick={() => setCreating(true)}
        className="mt-3 w-full"
      >
        <UserPlus className="size-5" /> Nouveau client
      </Button>
      {error ? <ErrorNote>{error}</ErrorNote> : null}
      {result ? (
        <div className={pending ? 'opacity-60' : undefined} aria-live="polite">
          <h3 className="mt-8 font-heading text-xl">
            {typed
              ? result.customers.length
                ? 'Résultats'
                : 'Personne à ce nom'
              : 'Les dernières réservations'}
          </h3>
          {result.customers.length ? (
            <ul className="mt-2 divide-y border-y">
              {result.customers.map(customer => (
                <ChoiceRow
                  key={customer.id}
                  title={
                    [customer.firstName, customer.lastName]
                      .filter(Boolean)
                      .join(' ') || 'Sans nom'
                  }
                  detail={formatPhoneForDisplay(customer.phone)}
                  onClick={() =>
                    onSelect({
                      firstName: customer.firstName ?? '',
                      lastName: customer.lastName,
                      email: customer.email,
                      phone: customer.phone,
                    })
                  }
                />
              ))}
            </ul>
          ) : null}
        </div>
      ) : null}
    </>
  )
}

/**
 * Ajouter un rendez-vous : une question par écran, dans l'ordre d'un appel
 * téléphonique (qui, quoi, quand). Ce qui est déjà connu ne se redemande pas :
 * une heure touchée dans l'agenda, une fiche ouverte ou un forfait sautent
 * l'étape correspondante.
 */
export const AppointmentWizard = ({
  data,
}: Readonly<{ data: NewAppointmentResponse }>) => {
  const { appointment, services, today } = data
  const packageId = data.package?.id
  const [person, setPerson] = useState<AppointmentPerson | null>(
    appointment.lastName && appointment.email && appointment.phone
      ? {
          firstName: appointment.firstName ?? '',
          lastName: appointment.lastName,
          email: appointment.email,
          phone: appointment.phone,
        }
      : null,
  )
  const [choices, setChoices] = useState<ServiceChoice[]>(() => {
    const known = services.find(({ id }) => id === appointment.serviceId)
    return known
      ? [
          {
            service: known,
            hasRealdeals: appointment.hasRealdeals,
            price: null,
          },
        ]
      : []
  })
  const service = choices[0]?.service
  /** Le soin que l'étape « Soin » choisit : le premier, ou un de plus. */
  const [slot, setSlot] = useState(0)
  const [moment, setMoment] = useState<AppointmentMoment | null>(
    data.time ? { date: data.date, time: data.time } : null,
  )
  const steps: Step[] = packageId
    ? ['service', 'time', 'review']
    : ['customer', 'service', 'time', 'review']
  /** La première question sans réponse, sinon la relecture. */
  const nextStep = (known: {
    person: unknown
    service: unknown
    moment: unknown
  }): Step =>
    !known.person
      ? 'customer'
      : !known.service
        ? 'service'
        : !known.moment
          ? 'time'
          : 'review'
  const [step, setStep] = useState<Step>(() =>
    nextStep({ person, service, moment }),
  )
  const [comment, setComment] = useState('')
  const [rhythm, setRhythm] = useState<SeriesRhythm | null>(null)
  const [preview, setPreview] = useState<AdminAppointmentSeriesPreview | null>(
    null,
  )
  const [acknowledged, setAcknowledged] = useState(false)
  const [override, setOverride] = useState<AppointmentOverride | null>(null)
  const [error, setError] = useState<string | null>(null)
  const [done, setDone] = useState<string | null>(null)
  const [pending, startTransition] = useTransition()
  const headingRef = useRef<HTMLHeadingElement>(null)
  const firstRender = useRef(true)

  // biome-ignore lint/correctness/useExhaustiveDependencies: changer d'écran remonte la page et y pose le focus.
  useEffect(() => {
    if (firstRender.current) {
      firstRender.current = false
      return
    }
    window.scrollTo({ top: 0 })
    headingRef.current?.focus({ preventScroll: true })
  }, [step, done])

  const goTo = (next: Step) => {
    setOverride(null)
    setError(null)
    setPreview(null)
    setAcknowledged(false)
    setSlot(0)
    setStep(next)
  }

  const input = () => ({
    customerPackageId: packageId,
    ...(choices[0] ? toServiceInput(choices[0]) : { serviceId: '' }),
    extraServices:
      choices.length > 1 ? choices.slice(1).map(toServiceInput) : undefined,
    date: moment?.date ?? '',
    time: moment?.time ?? '',
    firstName: person?.firstName ?? '',
    lastName: person?.lastName ?? '',
    email: person?.email ?? '',
    phone: person?.phone ?? '',
    comment,
  })

  const save = (accepted?: AppointmentOverride) => {
    if (choices.some(hasInvalidPrice)) {
      setError(INVALID_PRICE)
      return
    }
    setError(null)
    startTransition(async () => {
      if (rhythm) {
        const result = await createAdminAppointmentSeries({
          ...input(),
          ...rhythm,
          acknowledgeOutsideHours: acknowledged,
        })
        if (result.preview) setPreview(result.preview)
        if (result.ok) setDone(result.message)
        else setError(result.message)
        return
      }
      const result = await saveAdminAppointment({
        ...input(),
        acknowledgeOutsideHours: accepted?.outsideHours,
        acknowledgeOverlap: accepted?.overlap,
      })
      if (result.ok) setDone(result.message)
      else if (
        result.needsOutsideHoursConfirmation ||
        result.needsOverlapConfirmation
      )
        setOverride({
          message: result.message,
          outsideHours: Boolean(
            result.needsOutsideHoursConfirmation || accepted?.outsideHours,
          ),
          overlap: Boolean(
            result.needsOverlapConfirmation || accepted?.overlap,
          ),
        })
      else setError(result.message)
    })
  }

  if (done && person && moment)
    return (
      <div className="mt-8 rounded-xl bg-brand-soft p-6 sm:p-8">
        <CalendarCheck className="size-8 text-primary" aria-hidden="true" />
        <h2
          ref={headingRef}
          tabIndex={-1}
          className="mt-4 font-heading text-title text-balance focus:outline-none"
        >
          C’est noté pour {personName(person)}
        </h2>
        <p className="mt-3 text-lg">{describeMoment(moment)}</p>
        <p className="mt-1 text-lg leading-relaxed" role="status">
          {done}
        </p>
        <div className="mt-7 flex flex-col gap-2 sm:flex-row">
          <Button asChild size="lg">
            <Link href={`/admin?date=${moment.date}`}>Voir dans l’agenda</Link>
          </Button>
          <Button asChild size="lg" variant="outline">
            <Link href={`/admin/appointments/new?date=${moment.date}`}>
              Ajouter un autre rendez-vous
            </Link>
          </Button>
        </div>
      </div>
    )

  const position = steps.indexOf(step)
  const previous = position > 0 ? steps[position - 1] : undefined
  const remaining = data.package?.remainingCredits
  const canRepeat =
    choices.length === 1 && (remaining === undefined || remaining > 1)
  const canAddService = !packageId && choices.length < MAX_SERVICES
  const chooseService = (index: number) => {
    goTo('service')
    setSlot(index)
  }
  const blockedSeries =
    rhythm !== null &&
    (!preview ||
      preview.conflictCount > 0 ||
      (preview.outsidePublicHoursCount > 0 && !acknowledged))

  return (
    <>
      <div className="mt-5 mb-8">
        <StepThread
          labels={steps.map(key => STEP_LABELS[key])}
          current={position + 1}
          onSelect={selected => goTo(steps[selected - 1])}
        />
      </div>
      {previous ? (
        <BackButton onClick={() => goTo(previous)}>
          {STEP_LABELS[previous]}
        </BackButton>
      ) : null}

      {step === 'customer' ? (
        <>
          <StepHeading
            ref={headingRef}
            help={moment ? describeMoment(moment) : undefined}
          >
            Pour qui ?
          </StepHeading>
          <CustomerStep
            onSelect={selected => {
              setPerson(selected)
              goTo(nextStep({ person: selected, service, moment }))
            }}
          />
        </>
      ) : null}

      {step === 'service' ? (
        <>
          <StepHeading
            ref={headingRef}
            help={[
              person && personName(person),
              moment && describeMoment(moment).toLowerCase(),
            ]
              .filter(Boolean)
              .join(', ')}
          >
            {slot > 0 ? 'Quel autre soin ?' : 'Quel soin ?'}
          </StepHeading>
          <ServicePicker
            services={services.filter(
              ({ id }) =>
                !choices.some(
                  (choice, index) => index !== slot && choice.service.id === id,
                ),
            )}
            onSelect={selected => {
              const chosen = services.find(({ id }) => id === selected)
              if (!chosen) return
              const next = [...choices]
              next[slot] = {
                service: chosen,
                hasRealdeals: next[slot]?.hasRealdeals ?? false,
                price: null,
              }
              setChoices(next)
              // Plusieurs soins ne se répètent pas : la case disparaît.
              if (next.length > 1) setRhythm(null)
              goTo(nextStep({ person, service: chosen, moment }))
            }}
          />
        </>
      ) : null}

      {step === 'time' && service ? (
        <>
          <StepHeading
            ref={headingRef}
            help={[
              person && personName(person),
              enumerate(
                choices.map(choice =>
                  formatServiceLabel(
                    choice.service.name,
                    choice.service.category?.name,
                  ),
                ),
              ),
              formatDuration(totalMinutes(choices)),
            ]
              .filter(Boolean)
              .join(', ')}
          >
            Quand ?
          </StepHeading>
          {canAddService ? (
            <div className="-mt-3 mb-5">
              <AddServiceButton onClick={() => chooseService(choices.length)} />
            </div>
          ) : null}
          <AppointmentTimeStep
            serviceIds={choices.map(choice => choice.service.id).join(',')}
            initialDate={moment?.date ?? data.date}
            today={today}
            onSelect={selected => {
              setMoment(selected)
              goTo('review')
            }}
          />
        </>
      ) : null}

      {step === 'review' && person && service && moment ? (
        <form
          onSubmit={event => {
            event.preventDefault()
            save()
          }}
        >
          <StepHeading ref={headingRef}>Tout est juste ?</StepHeading>
          <ReviewList>
            <ReviewRow
              label="Client"
              onEdit={packageId ? undefined : () => goTo('customer')}
            >
              <span className="font-medium">{personName(person)}</span>
              <span className="block text-base text-muted-foreground">
                {formatPhoneForDisplay(person.phone)}, {person.email}
              </span>
            </ReviewRow>
            <ReviewRow label="Date et heure" onEdit={() => goTo('time')}>
              <span className="font-medium">{describeMoment(moment)}</span>
            </ReviewRow>
          </ReviewList>

          {choices.map((choice, index) => (
            <ServiceLine
              key={choice.service.id}
              choice={choice}
              label={choices.length > 1 ? `Soin ${index + 1}` : 'Soin'}
              packageName={data.package?.name}
              onEdit={() => chooseService(index)}
              onRemove={
                choices.length > 1
                  ? () => {
                      setOverride(null)
                      setChoices(choices.filter(other => other !== choice))
                    }
                  : undefined
              }
              onChange={changed =>
                setChoices(
                  choices.map(other => (other === choice ? changed : other)),
                )
              }
            />
          ))}
          {canAddService ? (
            <AddServiceButton onClick={() => chooseService(choices.length)} />
          ) : null}

          <div className="mt-3">
            {canRepeat ? (
              <CheckRow
                label="Répéter ce rendez-vous"
                help="Même soin, même jour de la semaine, même heure"
                checked={rhythm !== null}
                onChange={event => {
                  setOverride(null)
                  setPreview(null)
                  setAcknowledged(false)
                  setRhythm(
                    event.target.checked
                      ? {
                          occurrenceCount: Math.min(4, remaining ?? 4),
                          intervalWeeks: 1,
                        }
                      : null,
                  )
                }}
              />
            ) : null}
            {rhythm ? (
              <AppointmentSeries
                rhythm={rhythm}
                onChange={setRhythm}
                maxCount={remaining}
                loadPreview={value =>
                  previewAdminAppointmentSeries({ ...input(), ...value })
                }
                preview={preview}
                onPreview={setPreview}
                acknowledged={acknowledged}
                onAcknowledge={setAcknowledged}
              />
            ) : null}
          </div>

          <div className="mt-5">
            <CommentField value={comment} onChange={setComment} />
          </div>

          {error ? <ErrorNote>{error}</ErrorNote> : null}
          {override ? (
            <AppointmentWarning
              override={override}
              pending={pending}
              onChangeTime={() => goTo('time')}
              onConfirm={() => save(override)}
            />
          ) : (
            <Button
              type="submit"
              size="lg"
              disabled={pending || blockedSeries}
              className="mt-7 w-full sm:w-auto"
            >
              {pending
                ? 'Un instant…'
                : rhythm
                  ? `Enregistrer les ${rhythm.occurrenceCount} rendez-vous`
                  : 'Enregistrer le rendez-vous'}
            </Button>
          )}
        </form>
      ) : null}
    </>
  )
}
