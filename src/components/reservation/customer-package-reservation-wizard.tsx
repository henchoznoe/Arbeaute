import { useEffect, useRef, useState, useTransition } from 'react'
import { BookingDone } from '@/components/reservation/booking-done'
import { CancellationPolicy } from '@/components/reservation/cancellation-policy'
import {
  Honeypot,
  ReviewFields,
} from '@/components/reservation/customer-fields'
import { usePackageCalendar } from '@/components/reservation/use-package-calendar'
import { WeekAvailabilityPicker } from '@/components/reservation/week-availability-picker'
import {
  BackButton,
  ChoiceRow,
  ContinueBar,
  ErrorNote,
  ReviewList,
  ReviewRow,
  StepHeading,
  StepThread,
} from '@/components/reservation/wizard-parts'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { Link } from '@/components/ui/link'
import {
  createPublicCustomerPackageSession,
  identifyCustomerForPackageBooking,
  type PackageBookingResult,
} from '@/lib/actions/packages'
import type { BookableCustomerPackage } from '@/lib/packages/customer-packages'
import {
  emptyCustomerForm,
  validateCustomerField,
} from '@/lib/reservation/customer-form'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import {
  formatAppointmentDate,
  formatLongDate,
  getLocalDateKey,
} from '@/lib/reservation/time'
import { capitalizeFirst, formatDuration } from '@/lib/utils/format'

const STEP_LABELS = ['Séance', 'Date', 'Confirmer'] as const

const describeRemaining = (item: BookableCustomerPackage): string =>
  `${item.remainingCredits} séance${item.remainingCredits > 1 ? 's' : ''} sur ${item.sessionCount}`

const onlyServiceId = (item: BookableCustomerPackage | null): string =>
  item?.services.length === 1 ? (item.services[0]?.id ?? '') : ''

export const CustomerPackageReservationWizard = ({
  packages,
  requestedId,
  requestedServiceId,
  requestedStartsAt,
  authenticated,
  identificationError,
  minDate,
  maxDate,
  customerChangeCutoffLabel,
}: Readonly<{
  packages: BookableCustomerPackage[]
  requestedId: string | null
  requestedServiceId: string | null
  requestedStartsAt: string | null
  authenticated: boolean
  identificationError: boolean
  minDate: string
  maxDate: string
  customerChangeCutoffLabel: string
}>) => {
  const initial =
    packages.find(item => item.id === requestedId) ??
    (packages.length === 1 ? (packages[0] ?? null) : null)
  const initialServiceId =
    initial?.services.find(service => service.id === requestedServiceId)?.id ??
    onlyServiceId(initial)
  const requestedDate = (() => {
    if (!requestedStartsAt) return null
    const value = new Date(requestedStartsAt)
    return Number.isNaN(value.getTime()) ? null : getLocalDateKey(value)
  })()
  const dateIsBookable =
    requestedDate !== null &&
    requestedDate >= minDate &&
    requestedDate <= maxDate
  const [step, setStep] = useState(initialServiceId ? 2 : 1)
  const [packageId, setPackageId] = useState(initial?.id ?? '')
  const [serviceId, setServiceId] = useState(initialServiceId)
  const [customer, setCustomer] = useState(emptyCustomerForm)
  const [website, setWebsite] = useState('')
  const [consentError, setConsentError] = useState<string | null>(null)
  const [result, setResult] = useState<PackageBookingResult | null>(null)
  const [submitting, startSubmitting] = useTransition()
  const headingRef = useRef<HTMLHeadingElement>(null)
  const selectedPackage = packages.find(item => item.id === packageId)
  const selectedService = selectedPackage?.services.find(
    service => service.id === serviceId,
  )
  const packageMaxDate = selectedPackage?.expiresAt
    ? getLocalDateKey(new Date(selectedPackage.expiresAt))
    : maxDate
  const { startsAt, reset, pickerProps } = usePackageCalendar({
    serviceId,
    minDate,
    maxDate: packageMaxDate < maxDate ? packageMaxDate : maxDate,
    initialDate: dateIsBookable ? requestedDate : minDate,
    initialStartsAt: dateIsBookable ? (requestedStartsAt ?? '') : '',
  })

  const focusKey = `${step}:${packageId}:${Boolean(result?.appointment)}`
  const focusedRef = useRef(focusKey)
  useEffect(() => {
    if (focusedRef.current === focusKey) return
    focusedRef.current = focusKey
    window.scrollTo({ top: 0 })
    headingRef.current?.focus({ preventScroll: true })
  }, [focusKey])

  if (!authenticated)
    return (
      <section className="mx-auto max-w-2xl">
        <StepHeading help="Votre adresse e-mail suffit pour retrouver vos séances.">
          Réserver une séance de mon forfait
        </StepHeading>
        <form
          action={identifyCustomerForPackageBooking}
          className="max-w-md space-y-5"
        >
          {requestedId ? (
            <input type="hidden" name="customerPackageId" value={requestedId} />
          ) : null}
          <FormField
            controlId="package-customer-email"
            label="Adresse e-mail"
            className="text-base"
          >
            <input
              id="package-customer-email"
              name="email"
              type="email"
              required
              maxLength={254}
              autoComplete="email"
              className={formControlClass}
            />
          </FormField>
          <Honeypot />
          {identificationError ? (
            <ErrorNote>
              Nous ne trouvons pas de forfait avec cette adresse. Vérifiez-la
              dans votre e-mail de confirmation, ou appelez Arzu.
            </ErrorNote>
          ) : null}
          <Button type="submit" size="lg" className="w-full sm:w-auto">
            Voir mes forfaits
          </Button>
        </form>
      </section>
    )

  if (result?.appointment) {
    const { remainingCredits, packageLabel } = result.appointment
    return (
      <BookingDone headingRef={headingRef} appointment={result.appointment}>
        <p className="mt-5 text-lg leading-relaxed">
          {packageLabel}.{' '}
          {remainingCredits > 0
            ? `Il vous reste ${remainingCredits} séance${remainingCredits > 1 ? 's' : ''}.`
            : 'Cette séance termine le forfait.'}
        </p>
      </BookingDone>
    )
  }

  if (packages.length === 0)
    return (
      <section className="mx-auto max-w-2xl">
        <StepHeading help="Vos forfaits sont terminés ou ne sont plus valables. S’il vous reste une séance, appelez Arzu.">
          Aucune séance à réserver
        </StepHeading>
        <Button asChild size="lg" variant="outline">
          <Link href="/mes-rendez-vous">Voir mes rendez-vous</Link>
        </Button>
      </section>
    )

  const chooseService = (id: string) => {
    if (id !== serviceId) {
      setServiceId(id)
      reset()
    }
    setResult(null)
    setStep(2)
  }

  const choosePackage = (item: BookableCustomerPackage | null) => {
    setPackageId(item?.id ?? '')
    window.history.replaceState(
      window.history.state,
      '',
      item
        ? `/reservation?type=mon-forfait&utiliserForfait=${encodeURIComponent(item.id)}`
        : '/reservation?type=mon-forfait',
    )
    const single = onlyServiceId(item)
    if (single) chooseService(single)
  }

  const submit = () => {
    const error = validateCustomerField('consent', customer)
    setConsentError(error)
    if (error || !selectedPackage) return
    setResult(null)
    startSubmitting(async () => {
      const response = await createPublicCustomerPackageSession({
        customerPackageId: selectedPackage.id,
        serviceId,
        startsAt,
        comment: customer.comment,
        consent: customer.consent,
        website,
      })
      setResult(response)
      if (response.reason === 'SLOT_CONFLICT') {
        reset()
        setStep(2)
      }
    })
  }

  const selectedMoment = startsAt
    ? capitalizeFirst(formatAppointmentDate(new Date(startsAt)))
    : ''
  const failure =
    result && !result.ok ? <ErrorNote>{result.message}</ErrorNote> : null

  return (
    <section className="mx-auto max-w-2xl">
      <StepThread labels={STEP_LABELS} current={step} onSelect={setStep} />
      <div className="mt-8 sm:mt-10">
        {step === 1 && !selectedPackage ? (
          <>
            <StepHeading ref={headingRef}>
              Quel forfait utilisez-vous ?
            </StepHeading>
            <ul className="divide-y border-y">
              {packages.map(item => (
                <ChoiceRow
                  key={item.id}
                  title={item.name.replace(' — ', ' : ')}
                  detail={`Il vous reste ${describeRemaining(item)}`}
                  onClick={() => choosePackage(item)}
                />
              ))}
            </ul>
          </>
        ) : null}

        {step === 1 && selectedPackage ? (
          <>
            {packages.length > 1 ? (
              <BackButton onClick={() => choosePackage(null)}>
                Changer de forfait
              </BackButton>
            ) : null}
            <StepHeading
              ref={headingRef}
              help={selectedPackage.name.replace(' — ', ' : ')}
            >
              Quel soin pour cette séance ?
            </StepHeading>
            <ul className="divide-y border-y">
              {selectedPackage.services.map(service => (
                <ChoiceRow
                  key={service.id}
                  title={formatServiceLabel(service.name, service.categoryName)}
                  aside={
                    <span className="text-muted-foreground">
                      {formatDuration(service.durationMinutes)}
                    </span>
                  }
                  onClick={() => chooseService(service.id)}
                />
              ))}
            </ul>
          </>
        ) : null}

        {step === 2 && selectedPackage && selectedService ? (
          <>
            <BackButton
              onClick={() => {
                if (selectedPackage.services.length === 1) choosePackage(null)
                setStep(1)
              }}
            />
            <StepHeading
              ref={headingRef}
              help={`Il vous reste ${describeRemaining(selectedPackage)}${
                selectedPackage.expiresAt
                  ? `, à utiliser jusqu’au ${formatLongDate(new Date(selectedPackage.expiresAt))}`
                  : ''
              }.`}
            >
              Quand voulez-vous venir ?
            </StepHeading>
            {selectedPackage.pendingDecisions > 0 ? (
              <p className="mb-5 rounded-lg bg-brand-subtle p-4 leading-relaxed">
                Arzu doit encore décider si une séance annulée vous est rendue.
                Ce nombre peut changer.
              </p>
            ) : null}
            {failure}
            <WeekAvailabilityPicker {...pickerProps} />
            <ContinueBar choice={selectedMoment || 'Choisissez une heure'}>
              <Button
                type="button"
                size="lg"
                disabled={!startsAt}
                onClick={() => {
                  setResult(null)
                  setStep(3)
                }}
              >
                Continuer
              </Button>
            </ContinueBar>
          </>
        ) : null}

        {step === 3 && selectedPackage && selectedService ? (
          <>
            <BackButton onClick={() => setStep(2)} />
            <StepHeading ref={headingRef}>Tout est juste ?</StepHeading>
            <ReviewList>
              <ReviewRow label="Date" onEdit={() => setStep(2)}>
                {selectedMoment}
              </ReviewRow>
              <ReviewRow label="Soin" onEdit={() => setStep(1)}>
                {formatServiceLabel(
                  selectedService.name,
                  selectedService.categoryName,
                )}
                <span className="block text-base text-muted-foreground">
                  {formatDuration(selectedService.durationMinutes)}
                </span>
              </ReviewRow>
              <ReviewRow label="Forfait">
                {selectedPackage.name.replace(' — ', ' : ')}
                <span className="block text-base text-muted-foreground">
                  Une séance sera déduite
                </span>
              </ReviewRow>
            </ReviewList>
            <ReviewFields
              customer={customer}
              onCustomerChange={next => {
                setCustomer(next)
                if (next.consent) setConsentError(null)
              }}
              consentError={consentError}
            >
              <CancellationPolicy
                cutoffLabel={customerChangeCutoffLabel}
                startsAt={startsAt ? [startsAt] : []}
              />
            </ReviewFields>
            <Honeypot value={website} onChange={setWebsite} />
            {failure}
            <Button
              type="button"
              size="lg"
              onClick={submit}
              disabled={submitting || !startsAt}
              className="mt-7 w-full sm:w-auto"
            >
              {submitting ? 'Un instant…' : 'Confirmer ma séance'}
            </Button>
          </>
        ) : null}
      </div>
    </section>
  )
}
