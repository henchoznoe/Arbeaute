import {
  type ReactNode,
  useCallback,
  useDeferredValue,
  useEffect,
  useRef,
  useState,
  useTransition,
} from 'react'
import { useSearchParams } from 'react-router'
import {
  CatalogEmptyState,
  CatalogSearch,
} from '@/components/catalog/catalog-filters'
import { ServiceDetails } from '@/components/catalog/service-details'
import { BookingDone } from '@/components/reservation/booking-done'
import { CancellationPolicy } from '@/components/reservation/cancellation-policy'
import { ConsentFormNotice } from '@/components/reservation/consent-form-notice'
import {
  CustomerDetailsStep,
  type DetailsStage,
  ReviewFields,
} from '@/components/reservation/customer-fields'
import { useVisitCalendar } from '@/components/reservation/use-visit-calendar'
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
  createLateRequest,
  type LateRequestResult,
} from '@/lib/actions/late-requests'
import {
  type BookingResult,
  createPublicBooking,
} from '@/lib/actions/reservation'
import { filterCatalog } from '@/lib/catalog/filter'
import { getCategoryIllustration } from '@/lib/catalog/illustration'
import type { ServiceCareDetails } from '@/lib/catalog/service-content'
import { contact } from '@/lib/constants/contact'
import { describeConfirmationDelivery } from '@/lib/reservation/confirmation-wording'
import {
  type CustomerFormValues,
  emptyCustomerForm,
  validateCustomerField,
} from '@/lib/reservation/customer-form'
import {
  buildServiceReservationPath,
  resolveInitialServiceId,
} from '@/lib/reservation/deep-link'
import {
  acceptsRealdealsOn,
  REALDEALS_INSTRUCTION,
  REALDEALS_NAME,
} from '@/lib/reservation/realdeals'
import {
  describeService,
  formatServiceLabel,
} from '@/lib/reservation/service-label'
import { formatAppointmentDate } from '@/lib/reservation/time'
import { availabilityParams, type VisitDraft } from '@/lib/reservation/visits'
import {
  capitalizeFirst,
  formatDuration,
  formatPrice,
} from '@/lib/utils/format'

export interface ReservationService extends ServiceCareDetails {
  id: string
  slug: string
  name: string
  description: string | null
  durationMinutes: number
  priceCents: number
  priceNote: string | null
  consentFormUrl: string | null
  categoryName: string
  realdealsValidUntil: string | null
  realdealsOnly: boolean
}

export interface ReservationWizardProps {
  services: ReservationService[]
  minDate: string
  maxDate: string
  customerChangeCutoffLabel: string
  /** Les familles dans l'ordre de la vitrine, avec l'identifiant du dessin. */
  categories: { id: string; name: string }[]
  /** Les forfaits, proposés avec la première question. */
  packageLinks?: ReactNode
  /** Un forfait actif à utiliser d'abord. */
  notice?: ReactNode
}

/** Une date à choisir pour ce soin, sans bon ; vide, on choisit encore le soin. */
const visitFor = (serviceId: string | null): VisitDraft => ({
  services: serviceId ? [{ serviceId, hasRealdeals: false }] : [],
  startsAt: '',
  offsets: [],
})

/**
 * L'ordre du parcours, nommé plutôt que numéroté.
 *
 * L'heure passe avant les coordonnées : on veut savoir si c'est possible avant
 * de se présenter. Si elle est prise entre-temps, on revient ici sans rien
 * ressaisir.
 */
const STEPS = {
  service: 1,
  slot: 2,
  details: 3,
  review: 4,
} as const

type WizardStep = (typeof STEPS)[keyof typeof STEPS]

const STEP_LABELS = ['Soin', 'Date', 'Vous', 'Confirmer'] as const

export const ReservationWizard = ({
  services,
  minDate,
  maxDate: bookingMaxDate,
  customerChangeCutoffLabel,
  categories,
  packageLinks,
  notice,
}: Readonly<ReservationWizardProps>) => {
  const searchParams = useSearchParams()[0]
  const requestedServiceSlug = searchParams.get('service')
  const initialServiceId = resolveInitialServiceId(
    services,
    requestedServiceSlug,
  )
  const deepLinkSelectionKey = `${requestedServiceSlug ?? ''}:${initialServiceId ?? ''}`
  const [step, setStep] = useState<WizardStep>(
    initialServiceId ? STEPS.slot : STEPS.service,
  )
  const [visit, setVisit] = useState(() => visitFor(initialServiceId))
  const [submitting, startSubmitTransition] = useTransition()
  const [result, setResult] = useState<BookingResult | null>(null)
  // Une demande et une réservation ne rendent pas la même chose : les garder
  // séparées évite d'avoir à deviner, à l'affichage, laquelle a abouti.
  const [requestResult, setRequestResult] = useState<LateRequestResult | null>(
    null,
  )
  const [customer, setCustomer] =
    useState<CustomerFormValues>(emptyCustomerForm)
  const [consentError, setConsentError] = useState<string | null>(null)
  const [detailsStage, setDetailsStage] = useState<DetailsStage>('email')
  // Une fois présentée, une personne qui change de soin ou d'heure revient
  // directement à la relecture.
  const [detailsDone, setDetailsDone] = useState(false)
  const [website, setWebsite] = useState('')
  // La première question se pose en deux temps : la famille, puis le soin. Le
  // choix ne survit pas au changement d'étape, pour qu'y revenir rende tout.
  const [catalogQuery, setCatalogQuery] = useState('')
  const [catalogCategoryId, setCatalogCategoryId] = useState<string | null>(
    null,
  )
  const confirmed = Boolean(result?.booking)
  const requested = Boolean(requestResult?.request)
  const deferredCatalogQuery = useDeferredValue(catalogQuery)
  const wizardRef = useRef<HTMLElement>(null)
  const stepHeadingRef = useRef<HTMLHeadingElement>(null)
  const synchronizedDeepLinkRef = useRef(deepLinkSelectionKey)
  const { startsAt } = visit
  const serviceId = visit.services[0]?.serviceId ?? ''
  const selectedService = services.find(service => service.id === serviceId)
  const realdealsValidUntil = selectedService?.realdealsValidUntil
  const canUseRealdeals = acceptsRealdealsOn(realdealsValidUntil, minDate)
  const hasRealdeals =
    canUseRealdeals && Boolean(visit.services[0]?.hasRealdeals)
  const needsRealdeals = Boolean(
    selectedService?.realdealsOnly && !hasRealdeals,
  )
  const maxDate =
    hasRealdeals && realdealsValidUntil && realdealsValidUntil < bookingMaxDate
      ? realdealsValidUntil
      : bookingMaxDate
  // Le bon tel qu'il vaut aujourd'hui, pas tel qu'il a été coché.
  const chosenServices = [{ serviceId, hasRealdeals }]
  const {
    isOnRequestSlot,
    nextSlotNotice,
    pickerProps,
    reset: resetCalendar,
  } = useVisitCalendar({
    params: availabilityParams({ ...visit, services: chosenServices }, []),
    active: step === STEPS.slot && Boolean(serviceId) && !needsRealdeals,
    minDate,
    maxDate,
    startsAt,
    onStartsAtChange: next =>
      setVisit(current => ({ ...current, startsAt: next })),
  })
  // Un soin réservable peut appartenir à une famille que la vitrine ne montre
  // pas (bon Realdeals seul) : elle s'ajoute alors à la fin.
  const familyNames = [
    ...new Set(services.map(service => service.categoryName)),
  ]
  const families = [
    ...categories.filter(category => familyNames.includes(category.name)),
    ...familyNames
      .filter(name => !categories.some(category => category.name === name))
      .map(name => ({ id: name, name })),
  ].map(category => ({
    ...category,
    services: services.filter(
      service => service.categoryName === category.name,
    ),
  }))
  const visibleFamilies = filterCatalog(
    families,
    deferredCatalogQuery,
    catalogQuery ? null : catalogCategoryId,
  )
  const choosingFamily = !catalogQuery && catalogCategoryId === null

  /**
   * Le bouton qui vient d'être pressé devient `disabled` ou disparaît avec
   * l'étape : sans reprise explicite, le focus retombe sur `<body>` et la
   * lecture repart du haut de la page à chaque étape. Le titre de l'étape
   * atteinte le reçoit, y compris sur les deux écrans terminaux — le moment le
   * plus important du parcours était le seul à n'être pas annoncé.
   *
   * Le premier rendu ne prend rien : le focus appartient alors à la page.
   */
  const stepFocusKey = `${step}:${detailsStage}:${catalogCategoryId}:${confirmed}:${requested}`
  const focusedStepRef = useRef(stepFocusKey)
  useEffect(() => {
    if (focusedStepRef.current === stepFocusKey) return
    focusedStepRef.current = stepFocusKey
    stepHeadingRef.current?.focus()
  }, [stepFocusKey])

  const scrollToWizardTop = useCallback(() => {
    const wizard = wizardRef.current
    if (!wizard) return
    const target = wizard.getBoundingClientRect().top + window.scrollY - 88
    const behavior = window.matchMedia('(prefers-reduced-motion: reduce)')
      .matches
      ? 'auto'
      : 'smooth'
    requestAnimationFrame(() =>
      window.scrollTo({ top: Math.max(0, target), behavior }),
    )
  }, [])

  const goToStep = useCallback(
    (nextStep: WizardStep) => {
      setStep(nextStep)
      setCatalogQuery('')
      setCatalogCategoryId(null)
      scrollToWizardTop()
    },
    [scrollToWizardTop],
  )

  const selectService = (service: ReservationService) => {
    window.history.replaceState(
      window.history.state,
      '',
      buildServiceReservationPath(service.slug),
    )
    setVisit(visitFor(service.id))
    resetCalendar()
    setResult(null)
    goToStep(STEPS.slot)
  }

  // L'état React peut survivre à une navigation vers la même route.
  // On resynchronise donc le tunnel avec l'URL au lieu de ne lire le slug
  // qu'une seule fois lors de l'initialisation des useState.
  useEffect(() => {
    // Une action serveur peut recréer le tableau `services` sans changer son
    // contenu. Seule cette clé stable doit alors pouvoir réinitialiser l'étape.
    if (synchronizedDeepLinkRef.current === deepLinkSelectionKey) return
    synchronizedDeepLinkRef.current = deepLinkSelectionKey

    if (requestedServiceSlug === null || initialServiceId === null) {
      setVisit(visitFor(null))
      goToStep(STEPS.service)
      return
    }

    setVisit(visitFor(initialServiceId))
    resetCalendar()
    goToStep(STEPS.slot)
  }, [
    deepLinkSelectionKey,
    goToStep,
    initialServiceId,
    requestedServiceSlug,
    resetCalendar,
  ])

  const completeDetails = () => {
    setDetailsDone(true)
    setResult(null)
    goToStep(STEPS.review)
  }

  const askDetailsAgain = () => {
    // Le client a disparu entre la recherche et l'envoi : on redemande les
    // coordonnées plutôt que de laisser la personne devant un mur.
    setDetailsDone(false)
    setDetailsStage('identity')
    goToStep(STEPS.details)
  }

  const confirmBooking = () => {
    const error = validateCustomerField('consent', customer)
    setConsentError(error)
    if (error) return
    if (isOnRequestSlot) submitLateRequest()
    else submitBooking()
  }

  /**
   * Une heure trop proche ne se réserve pas : elle se demande. Rien n'est créé
   * ici, et la formulation de l'écran suivant ne doit jamais laisser croire
   * l'inverse.
   */
  const submitLateRequest = () => {
    setRequestResult(null)
    setResult(null)
    startSubmitTransition(async () => {
      const response = await createLateRequest({
        serviceId,
        hasRealdeals,
        startsAt,
        firstName: customer.firstName,
        lastName: customer.lastName,
        email: customer.email,
        phone: customer.phone,
        comment: customer.comment,
        consent: customer.consent,
        website,
      })
      setRequestResult(response)
      if (response.ok) {
        scrollToWizardTop()
        return
      }
      if (response.reason === 'SLOT_TAKEN') {
        setVisit(current => ({ ...current, startsAt: '' }))
        goToStep(STEPS.slot)
      } else if (response.reason === 'INVALID_CUSTOMER') {
        askDetailsAgain()
      }
    })
  }

  const submitBooking = () => {
    setResult(null)
    setRequestResult(null)
    startSubmitTransition(async () => {
      const response = await createPublicBooking({
        visits: [{ startsAt, services: chosenServices }],
        firstName: customer.firstName,
        lastName: customer.lastName,
        email: customer.email,
        phone: customer.phone,
        comment: customer.comment,
        consent: customer.consent,
        website,
      })
      setResult(response)
      if (response.ok) {
        scrollToWizardTop()
        return
      }
      if (response.reason === 'PACKAGE_AVAILABLE' && response.redirectPath) {
        window.location.assign(response.redirectPath)
      } else if (response.reason === 'SLOT_CONFLICT') {
        setVisit(current => ({ ...current, startsAt: '' }))
        goToStep(STEPS.slot)
      } else if (response.reason === 'INVALID_CUSTOMER') {
        askDetailsAgain()
      }
    })
  }

  /**
   * L'écran d'une demande transmise. Il répète en toutes lettres que rien n'est
   * réservé : quelqu'un qui se déplacerait sur sa foi ferait le trajet pour
   * rien. Le fil ne s'y noue pas.
   */
  if (requestResult?.request) {
    const delivery = describeConfirmationDelivery(
      requestResult.request.acknowledgementEmailTo,
    )
    return (
      <section ref={wizardRef} className="mx-auto max-w-2xl">
        <h2
          ref={stepHeadingRef}
          tabIndex={-1}
          className="font-heading text-title focus:outline-none"
        >
          Votre demande est partie
        </h2>
        <p className="mt-3 text-lg leading-relaxed">
          Ce n’est pas encore un rendez-vous. Arzu vous répond dès que possible,
          attendez sa réponse avant de venir.
        </p>
        <div className="mt-5 rounded-xl border-2 border-dashed border-brand-line p-5 sm:p-7">
          <p className="font-heading text-2xl leading-snug text-balance">
            {capitalizeFirst(requestResult.request.dateLabel)}
          </p>
          <p className="mt-3 text-lg">{requestResult.request.serviceLabel}</p>
          <p>{requestResult.request.priceLabel}</p>
        </div>
        {delivery ? (
          <div className="mt-6 leading-relaxed">
            <p className="font-medium wrap-anywhere">{delivery.title}</p>
            {/* `delivery.detail` parle d'un rendez-vous enregistré. */}
            <p className="text-muted-foreground">
              Cette adresse comporte une faute ? Appelez-nous, sinon la réponse
              ne vous parviendra pas.
            </p>
          </div>
        ) : null}
        <div className="mt-7 flex flex-wrap items-center gap-x-6 gap-y-2">
          <Button asChild size="lg">
            <a href="/mes-rendez-vous">Suivre ma demande</a>
          </Button>
          <a
            href={`tel:${contact.phoneRaw}`}
            className="inline-flex min-h-11 items-center font-medium underline underline-offset-4"
          >
            C’est urgent, appeler Arzu
          </a>
        </div>
      </section>
    )
  }

  const bookedVisit = result?.booking?.visits[0]
  if (result?.booking && bookedVisit)
    return (
      <BookingDone
        sectionRef={wizardRef}
        headingRef={stepHeadingRef}
        appointment={{
          ...bookedVisit,
          serviceLabel: bookedVisit.services[0]?.serviceLabel ?? '',
          calendar: result.booking.calendar,
          confirmationEmailTo: result.booking.confirmationEmailTo,
        }}
        consentFormUrl={selectedService?.consentFormUrl}
      />
    )

  const selectedPrice = !selectedService
    ? ''
    : hasRealdeals || selectedService.realdealsOnly
      ? REALDEALS_INSTRUCTION
      : formatPrice(selectedService.priceCents)
  const selectedLabel = selectedService
    ? formatServiceLabel(selectedService.name, selectedService.categoryName)
    : ''
  const selectedMoment = startsAt
    ? capitalizeFirst(formatAppointmentDate(new Date(startsAt)))
    : ''

  return (
    <section ref={wizardRef} className="mx-auto max-w-2xl">
      <StepThread
        labels={STEP_LABELS}
        current={step}
        onSelect={number => goToStep(number as WizardStep)}
      />
      <div className="mt-8 sm:mt-10">
        {step === STEPS.service ? (
          <>
            {choosingFamily ? notice : null}
            {choosingFamily || catalogQuery ? null : (
              <BackButton onClick={() => setCatalogCategoryId(null)}>
                Tous les soins
              </BackButton>
            )}
            <StepHeading ref={stepHeadingRef}>
              {choosingFamily || catalogQuery
                ? 'Quel soin souhaitez-vous ?'
                : visibleFamilies[0]?.name}
            </StepHeading>
            {choosingFamily ? (
              <ul className="grid grid-cols-3 gap-x-3 gap-y-6">
                {visibleFamilies.map(family => (
                  <li key={family.id}>
                    <button
                      type="button"
                      onClick={() => {
                        setCatalogCategoryId(family.id)
                        scrollToWizardTop()
                      }}
                      className="group flex h-full w-full flex-col items-center gap-2 rounded-xl py-2"
                    >
                      <img
                        src={getCategoryIllustration(family.id)}
                        alt=""
                        width={160}
                        height={160}
                        className="size-20 sm:size-28"
                      />
                      <span className="font-medium text-balance decoration-primary/50 underline-offset-4 group-hover:underline">
                        {family.name}
                      </span>
                    </button>
                  </li>
                ))}
              </ul>
            ) : visibleFamilies.length > 0 ? (
              visibleFamilies.map(family => (
                <div key={family.id} className="mb-8">
                  {catalogQuery ? (
                    <h3 className="font-heading text-xl">{family.name}</h3>
                  ) : null}
                  <ul className="mt-3 divide-y border-y">
                    {family.services.map(service => {
                      const label = describeService(service, family.name)
                      return (
                        <ChoiceRow
                          key={service.id}
                          title={label.name}
                          detail={service.description}
                          aside={
                            <>
                              <span className="block font-medium">
                                {service.realdealsOnly
                                  ? REALDEALS_NAME
                                  : label.price}
                              </span>
                              <span className="block text-muted-foreground">
                                {label.duration}
                              </span>
                            </>
                          }
                          onClick={() => selectService(service)}
                        />
                      )
                    })}
                  </ul>
                </div>
              ))
            ) : (
              <CatalogEmptyState
                onReset={() => {
                  setCatalogQuery('')
                  setCatalogCategoryId(null)
                }}
              />
            )}
            {choosingFamily || catalogQuery ? (
              <div className="mt-8">
                <CatalogSearch
                  id="reservation-service-search"
                  query={catalogQuery}
                  onQueryChange={setCatalogQuery}
                />
              </div>
            ) : null}
            <p className="mt-6 text-lg">
              Vous hésitez ?{' '}
              <a
                href={`tel:${contact.phoneRaw}`}
                className="font-medium underline underline-offset-4"
              >
                Appelez Arzu
              </a>
            </p>
            {choosingFamily ? packageLinks : null}
          </>
        ) : null}

        {step === STEPS.slot && selectedService ? (
          <>
            <BackButton onClick={() => goToStep(STEPS.service)}>
              Changer de soin
            </BackButton>
            <StepHeading
              ref={stepHeadingRef}
              help={`${selectedLabel}, ${selectedPrice}`}
            >
              Quand voulez-vous venir ?
            </StepHeading>
            <ServiceDetails
              service={selectedService}
              className="mb-5 border-b"
            />

            {result?.reason === 'SLOT_CONFLICT' ? (
              <ErrorNote>{result.message}</ErrorNote>
            ) : null}
            {requestResult?.reason === 'SLOT_TAKEN' ? (
              <ErrorNote>{requestResult.message}</ErrorNote>
            ) : null}

            {canUseRealdeals ? (
              <label className="mb-5 flex min-h-12 cursor-pointer items-center gap-3 rounded-lg bg-brand-subtle px-4 font-medium">
                <input
                  name="hasRealdeals"
                  type="checkbox"
                  className="size-6 accent-primary"
                  checked={hasRealdeals}
                  onChange={event => {
                    setVisit({
                      ...visit,
                      services: [
                        { serviceId, hasRealdeals: event.target.checked },
                      ],
                    })
                    resetCalendar()
                  }}
                />
                J’ai un bon Realdeals
              </label>
            ) : null}

            {needsRealdeals ? (
              <p className="text-lg leading-relaxed">
                Ce soin se réserve avec un bon Realdeals. Cochez la case pour
                voir les heures libres.
              </p>
            ) : (
              <>
                {nextSlotNotice ? (
                  <p className="mb-4 text-lg leading-relaxed" role="status">
                    {nextSlotNotice}
                  </p>
                ) : null}
                <WeekAvailabilityPicker
                  {...pickerProps}
                  onSelectDate={dateKey => {
                    pickerProps.onSelectDate(dateKey)
                    setResult(null)
                  }}
                  onSelectSlot={slot => {
                    pickerProps.onSelectSlot(slot)
                    setResult(null)
                    setRequestResult(null)
                  }}
                />
              </>
            )}
            <ContinueBar choice={selectedMoment || 'Choisissez une heure'}>
              <Button
                type="button"
                size="lg"
                disabled={!startsAt}
                onClick={() =>
                  goToStep(detailsDone ? STEPS.review : STEPS.details)
                }
              >
                Continuer
              </Button>
            </ContinueBar>
          </>
        ) : null}

        {step === STEPS.details ? (
          <CustomerDetailsStep
            headingRef={stepHeadingRef}
            customer={customer}
            onCustomerChange={setCustomer}
            stage={detailsStage}
            onStageChange={setDetailsStage}
            website={website}
            onWebsiteChange={setWebsite}
            onBack={() => goToStep(STEPS.slot)}
            onDone={completeDetails}
          >
            {result && !result.ok ? (
              <ErrorNote>{result.message}</ErrorNote>
            ) : null}
            {requestResult && !requestResult.ok ? (
              <ErrorNote>{requestResult.message}</ErrorNote>
            ) : null}
          </CustomerDetailsStep>
        ) : null}

        {step === STEPS.review && selectedService ? (
          <>
            <BackButton onClick={() => goToStep(STEPS.details)} />
            <StepHeading
              ref={stepHeadingRef}
              help={
                isOnRequestSlot
                  ? 'Vous envoyez une demande. Arzu vous répond par e-mail, et le rendez-vous n’existe que si elle accepte.'
                  : undefined
              }
            >
              Tout est juste ?
            </StepHeading>
            <ReviewList>
              <ReviewRow label="Date" onEdit={() => goToStep(STEPS.slot)}>
                {selectedMoment}
              </ReviewRow>
              <ReviewRow label="Soin" onEdit={() => goToStep(STEPS.service)}>
                {selectedLabel}
                <span className="block text-base text-muted-foreground">
                  {formatDuration(selectedService.durationMinutes)}
                </span>
              </ReviewRow>
              <ReviewRow label="Prix">{selectedPrice}</ReviewRow>
              <ReviewRow
                label="Vous"
                onEdit={() => {
                  setDetailsStage('email')
                  goToStep(STEPS.details)
                }}
              >
                {/* Une personne déjà connue n'a donné que son adresse : son nom
                    et son numéro ne sont jamais dans ce navigateur. */}
                {customer.lastName ? (
                  <>
                    {customer.firstName} {customer.lastName}
                    <span className="block text-base text-muted-foreground">
                      {customer.phone}
                    </span>
                  </>
                ) : null}
                <span
                  className={
                    customer.lastName
                      ? 'block text-base text-muted-foreground'
                      : 'block'
                  }
                >
                  {customer.email}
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
              {selectedService.consentFormUrl ? (
                <ConsentFormNotice url={selectedService.consentFormUrl} />
              ) : null}
              <CancellationPolicy cutoffLabel={customerChangeCutoffLabel} />
            </ReviewFields>
            {result && !result.ok ? (
              <ErrorNote>{result.message}</ErrorNote>
            ) : null}
            {requestResult && !requestResult.ok ? (
              <ErrorNote>{requestResult.message}</ErrorNote>
            ) : null}
            <Button
              type="button"
              size="lg"
              onClick={confirmBooking}
              disabled={submitting}
              className="mt-7 w-full sm:w-auto"
            >
              {submitting
                ? 'Un instant…'
                : isOnRequestSlot
                  ? 'Envoyer ma demande'
                  : 'Confirmer mon rendez-vous'}
            </Button>
          </>
        ) : null}
      </div>
    </section>
  )
}
