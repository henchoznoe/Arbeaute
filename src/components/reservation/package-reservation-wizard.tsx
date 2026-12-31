import { useEffect, useRef, useState, useTransition } from 'react'
import { BookingDone } from '@/components/reservation/booking-done'
import { CancellationPolicy } from '@/components/reservation/cancellation-policy'
import {
  type CustomerAccount,
  CustomerDetailsStep,
  type DetailsStage,
  ReviewFields,
} from '@/components/reservation/customer-fields'
import { useBookingStep } from '@/components/reservation/use-booking-step'
import { usePackageCalendar } from '@/components/reservation/use-package-calendar'
import { useStepHistory } from '@/components/reservation/use-step-history'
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
import {
  createPublicPackageBooking,
  type PackageBookingResult,
} from '@/lib/actions/packages'
import { track } from '@/lib/analytics'
import type { PublicPackage } from '@/lib/catalog/types'
import { buildPackageReservationPath } from '@/lib/packages/deep-link'
import {
  emptyCustomerForm,
  validateCustomerField,
} from '@/lib/reservation/customer-form'
import {
  readSavedBooking,
  restorePackageBooking,
  saveBooking,
} from '@/lib/reservation/saved-booking'
import { formatAppointmentDate, getLocalDateKey } from '@/lib/reservation/time'
import {
  capitalizeFirst,
  formatDuration,
  formatPrice,
} from '@/lib/utils/format'

const STEP_LABELS = ['Forfait', 'Date', 'Vous', 'Confirmer'] as const

/** Un forfait à un seul soin n'a rien à demander de plus. */
const onlyServiceId = (item: PublicPackage | null): string =>
  item?.services.length === 1 ? (item.services[0]?.id ?? '') : ''

export const PackageReservationWizard = ({
  packages,
  requestedSlug,
  minDate,
  maxDate,
  customerChangeCutoffLabel,
  account,
  onDeclineAccount,
}: Readonly<{
  packages: PublicPackage[]
  requestedSlug: string | null
  minDate: string
  maxDate: string
  customerChangeCutoffLabel: string
  account: CustomerAccount | null
  onDeclineAccount: () => void
}>) => {
  const requested = packages.find(item => item.slug === requestedSlug) ?? null
  const [restored] = useState(() =>
    restorePackageBooking(
      readSavedBooking('forfait'),
      packages,
      requested?.id ?? null,
      Date.now(),
    ),
  )
  const initial =
    packages.find(item => item.id === restored?.packageId) ?? requested
  const initialServiceId = restored?.serviceId ?? onlyServiceId(initial)
  const [step, setStep] = useState(initialServiceId ? 2 : 1)
  const [packageId, setPackageId] = useState(initial?.id ?? '')
  const [address, setAddress] = useState<string | null>(null)
  const [serviceId, setServiceId] = useState(initialServiceId)
  const [installmentCount, setInstallmentCount] = useState(1)
  const [customer, setCustomer] = useState(emptyCustomerForm)
  const [detailsStage, setDetailsStage] = useState<DetailsStage>('email')
  const [detailsDone, setDetailsDone] = useState(false)
  const [website, setWebsite] = useState('')
  const [consentError, setConsentError] = useState<string | null>(null)
  const [result, setResult] = useState<PackageBookingResult | null>(null)
  const [submitting, startSubmitting] = useTransition()
  const { startsAt, reset, pickerProps } = usePackageCalendar({
    serviceId,
    minDate,
    maxDate,
    initialDate: restored
      ? getLocalDateKey(new Date(restored.startsAt))
      : minDate,
    initialStartsAt: restored?.startsAt,
  })
  const finished = Boolean(result?.appointment)
  useEffect(
    () =>
      saveBooking(
        'forfait',
        finished ? null : { packageId, serviceId, startsAt },
      ),
    [finished, packageId, serviceId, startsAt],
  )
  const headingRef = useRef<HTMLHeadingElement>(null)
  const selectedPackage = packages.find(item => item.id === packageId)
  const selectedService = selectedPackage?.services.find(
    service => service.id === serviceId,
  )

  // Le titre de l'étape atteinte reçoit le focus ; le premier rendu, rien.
  const focusKey = `${step}:${packageId}:${detailsStage}:${Boolean(result?.appointment)}`
  const focusedRef = useRef(focusKey)
  useEffect(() => {
    if (focusedRef.current === focusKey) return
    focusedRef.current = focusKey
    window.scrollTo({ top: 0 })
    headingRef.current?.focus({ preventScroll: true })
  }, [focusKey])

  useBookingStep(
    'forfait',
    result?.appointment || packages.length === 0
      ? null
      : step === 1
        ? 'soin'
        : step === 2
          ? 'date'
          : step === 3
            ? detailsStage === 'email'
              ? 'email'
              : 'identite'
            : 'confirmation',
  )

  const chooseService = (id: string) => {
    if (id !== serviceId) {
      setServiceId(id)
      reset()
    }
    setResult(null)
    setStep(2)
  }

  const openPackage = (item: PublicPackage | null) => {
    setPackageId(item?.id ?? '')
    setAddress(
      item
        ? buildPackageReservationPath(item.slug)
        : '/reservation?type=forfait',
    )
  }

  const choosePackage = (item: PublicPackage | null) => {
    openPackage(item)
    const single = onlyServiceId(item)
    if (single) chooseService(single)
  }

  useStepHistory({
    parcours: 'forfait',
    view:
      step === 1
        ? ['soin', packageId].filter(Boolean).join(':')
        : step === 2
          ? 'date'
          : step === 3
            ? detailsStage === 'email'
              ? 'email'
              : 'identite'
            : 'confirmation',
    path: address,
    locked: submitting,
    done: finished,
    canShow: next =>
      next.startsWith('soin') ||
      (selectedService !== undefined &&
        (next === 'date' ||
          (startsAt !== '' && (next !== 'confirmation' || detailsDone)))),
    onShow: next => {
      setResult(null)
      if (next.startsWith('soin')) {
        openPackage(packages.find(({ id }) => next === `soin:${id}`) ?? null)
        setStep(1)
      } else if (next === 'date') setStep(2)
      else if (next === 'confirmation') setStep(4)
      else {
        setDetailsStage(next === 'email' ? 'email' : 'identity')
        setStep(3)
      }
    },
  })

  const submit = () => {
    const error = validateCustomerField('consent', customer)
    setConsentError(error)
    if (error) track('formulaire_erreur', { champ: 'consent' })
    if (error || !selectedPackage) return
    setResult(null)
    startSubmitting(async () => {
      const response = await createPublicPackageBooking({
        packageId: selectedPackage.id,
        serviceId,
        startsAt,
        installmentCount,
        firstName: customer.firstName || undefined,
        lastName: customer.lastName || undefined,
        email: customer.email,
        phone: customer.phone || undefined,
        comment: customer.comment,
        consent: customer.consent,
        website,
      })
      setResult(response)
      if (response.reason === 'INVALID_CUSTOMER') {
        setDetailsDone(false)
        setDetailsStage('identity')
        setStep(3)
      } else if (response.reason === 'SLOT_CONFLICT') {
        reset()
        setStep(2)
      }
    })
  }

  if (result?.appointment) {
    const { remainingCredits, packageLabel, installmentLabel } =
      result.appointment
    return (
      <BookingDone headingRef={headingRef} appointment={result.appointment}>
        <p className="mt-5 text-lg leading-relaxed">
          {packageLabel}. {installmentLabel}.{' '}
          {remainingCredits > 0
            ? `Il vous reste ${remainingCredits} séance${remainingCredits > 1 ? 's' : ''} à réserver dans « Mes rendez-vous ».`
            : 'Cette séance termine le forfait.'}
        </p>
      </BookingDone>
    )
  }

  if (packages.length === 0)
    return (
      <section className="mx-auto max-w-2xl">
        <StepHeading help="Tous les soins se réservent à la séance.">
          Aucun forfait en ce moment
        </StepHeading>
        <Button asChild size="lg">
          <a href="/reservation">Réserver un soin</a>
        </Button>
      </section>
    )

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
              Quel forfait souhaitez-vous ?
            </StepHeading>
            <ul className="divide-y border-y">
              {packages.map(item => (
                <ChoiceRow
                  key={item.id}
                  title={item.name.replace(' — ', ' : ')}
                  detail={item.description}
                  aside={
                    <>
                      <span className="block font-medium">
                        {formatPrice(item.priceCents)}
                      </span>
                      <span className="block text-muted-foreground">
                        {item.sessionCount} séances
                      </span>
                    </>
                  }
                  onClick={() => choosePackage(item)}
                />
              ))}
            </ul>
          </>
        ) : null}

        {step === 1 && selectedPackage ? (
          <>
            <BackButton onClick={() => choosePackage(null)}>
              Changer de forfait
            </BackButton>
            <StepHeading
              ref={headingRef}
              help={selectedPackage.name.replace(' — ', ' : ')}
            >
              Quel soin pour la première séance ?
            </StepHeading>
            <ul className="divide-y border-y">
              {selectedPackage.services.map(service => (
                <ChoiceRow
                  key={service.id}
                  title={service.name}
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
              help={`${selectedPackage.name.replace(' — ', ' : ')}. Les séances suivantes se réservent plus tard.`}
            >
              Quand commencer ?
            </StepHeading>
            {failure}
            <WeekAvailabilityPicker {...pickerProps} />
            <ContinueBar choice={selectedMoment || 'Choisissez une heure'}>
              <Button
                type="button"
                size="lg"
                disabled={!startsAt}
                onClick={() => {
                  setResult(null)
                  setStep(detailsDone ? 4 : 3)
                }}
              >
                Continuer
              </Button>
            </ContinueBar>
          </>
        ) : null}

        {step === 3 ? (
          <CustomerDetailsStep
            headingRef={headingRef}
            customer={customer}
            onCustomerChange={setCustomer}
            stage={detailsStage}
            onStageChange={setDetailsStage}
            website={website}
            onWebsiteChange={setWebsite}
            onBack={() => setStep(2)}
            account={account}
            onDeclineAccount={onDeclineAccount}
            onDone={() => {
              setDetailsDone(true)
              setResult(null)
              setStep(4)
            }}
          >
            {failure}
          </CustomerDetailsStep>
        ) : null}

        {step === 4 && selectedPackage && selectedService ? (
          <>
            <BackButton onClick={() => setStep(3)} />
            <StepHeading ref={headingRef}>Tout est juste ?</StepHeading>
            <ReviewList>
              <ReviewRow label="Première séance" onEdit={() => setStep(2)}>
                {selectedMoment}
                <span className="block text-base text-muted-foreground">
                  {selectedService.name},{' '}
                  {formatDuration(selectedService.durationMinutes)}
                </span>
              </ReviewRow>
              <ReviewRow label="Forfait" onEdit={() => setStep(1)}>
                {selectedPackage.name.replace(' — ', ' : ')}
                <span className="block text-base text-muted-foreground">
                  {selectedPackage.sessionCount} séances, valable{' '}
                  {selectedPackage.validityMonths} mois
                </span>
              </ReviewRow>
              <ReviewRow label="Prix du forfait">
                {formatPrice(selectedPackage.priceCents)}
              </ReviewRow>
              <ReviewRow
                label="Vous"
                privateValue
                onEdit={() => {
                  setDetailsStage('email')
                  setStep(3)
                }}
              >
                {customer.lastName ? (
                  <span className="block">
                    {customer.firstName} {customer.lastName}
                  </span>
                ) : null}
                {customer.email}
              </ReviewRow>
            </ReviewList>
            <fieldset className="mt-6">
              <legend className="font-medium">
                Payer sur place, en combien de fois ?
              </legend>
              <div className="mt-2 grid max-w-md grid-cols-3 gap-2">
                {[1, 2, 3].map(count => (
                  <label
                    key={count}
                    className="flex min-h-12 cursor-pointer items-center justify-center rounded-lg border border-input bg-card font-medium transition-colors has-checked:border-primary has-checked:bg-primary has-checked:text-primary-foreground has-focus-visible:ring-3 has-focus-visible:ring-ring/50"
                  >
                    <input
                      type="radio"
                      name="installments"
                      className="sr-only"
                      checked={installmentCount === count}
                      onChange={() => setInstallmentCount(count)}
                    />
                    {count} fois
                  </label>
                ))}
              </div>
            </fieldset>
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
            {failure}
            <Button
              type="button"
              size="lg"
              onClick={submit}
              disabled={submitting || !startsAt}
              className="mt-7 w-full sm:w-auto"
            >
              {submitting ? 'Un instant…' : 'Confirmer mon forfait'}
            </Button>
          </>
        ) : null}
      </div>
    </section>
  )
}
