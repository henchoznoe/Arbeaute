import {
  type ReactNode,
  useCallback,
  useDeferredValue,
  useEffect,
  useRef,
  useState,
  useTransition,
} from 'react'
import {
  CatalogEmptyState,
  CatalogSearch,
} from '@/components/catalog/catalog-filters'
import { BookingDone } from '@/components/reservation/booking-done'
import { CancellationPolicy } from '@/components/reservation/cancellation-policy'
import { ChosenVisits } from '@/components/reservation/chosen-visits'
import { ConsentFormNotice } from '@/components/reservation/consent-form-notice'
import {
  type CustomerAccount,
  CustomerDetailsStep,
  type DetailsStage,
  ReviewFields,
} from '@/components/reservation/customer-fields'
import { SeveralVisitsNotice } from '@/components/reservation/several-visits-notice'
import { useBookingStep } from '@/components/reservation/use-booking-step'
import { useStepHistory } from '@/components/reservation/use-step-history'
import { useVisitCalendar } from '@/components/reservation/use-visit-calendar'
import {
  chosenServices,
  PackageServiceNote,
  RowAction,
  VisitServices,
  VisitServicesReview,
  visitPrice,
} from '@/components/reservation/visit-services'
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
import { track } from '@/lib/analytics'
import { filterCatalog } from '@/lib/catalog/filter'
import { getCategoryIllustration } from '@/lib/catalog/illustration'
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
  REALDEALS_INSTRUCTION,
  REALDEALS_NAME,
} from '@/lib/reservation/realdeals'
import {
  readSavedBooking,
  restoreVisits,
  saveBooking,
} from '@/lib/reservation/saved-booking'
import {
  describeService,
  formatServiceLabel,
} from '@/lib/reservation/service-label'
import { formatAppointmentDate } from '@/lib/reservation/time'
import {
  addService,
  availabilityParams,
  type BookingDraft,
  consentForms,
  MAX_BOOKING_VISITS,
  MAX_VISIT_SERVICES,
  nextVisit,
  pickVisit,
  removeService,
  resolveConflict,
  serviceStarts,
  sortVisits,
  type VisitDraft,
} from '@/lib/reservation/visits'
import {
  capitalizeFirst,
  formatDuration,
  formatPrice,
} from '@/lib/utils/format'

export interface ReservationService {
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
  /** Le soin du lien suivi pour arriver ici. */
  requestedSlug: string | null
  account: CustomerAccount | null
  onDeclineAccount: () => void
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

/** Hors du composant : une fonction stable ne reprend le focus qu'à l'apparition. */
const focusOnMount = (element: HTMLElement | null) => element?.focus()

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
  requestedSlug,
  account,
  onDeclineAccount,
}: Readonly<ReservationWizardProps>) => {
  const [initialServiceId] = useState(() =>
    resolveInitialServiceId(services, requestedSlug),
  )
  const [restored] = useState(() =>
    restoreVisits(
      readSavedBooking('soin'),
      services,
      requestedSlug,
      Date.now(),
    ),
  )
  const [step, setStep] = useState<WizardStep>(
    restored || initialServiceId ? STEPS.slot : STEPS.service,
  )
  const [address, setAddress] = useState<string | null>(null)
  // La date au calendrier, à part de celles déjà choisies.
  const [visit, setVisit] = useState(
    () => restored?.editing ?? visitFor(initialServiceId),
  )
  const [others, setOthers] = useState<VisitDraft[]>(restored?.others ?? [])
  // La date au calendrier vient d'être ajoutée : on peut encore y renoncer.
  const [addingDate, setAddingDate] = useState(restored?.addingDate ?? false)
  // La liste des soins sert aussi à en ajouter un à la date en cours.
  const [adding, setAdding] = useState(false)
  // … ou à changer ceux d'une date, quand d'autres sont déjà choisies.
  const [changing, setChanging] = useState(false)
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
  const { startsAt } = visit
  const chosen = chosenServices(visit, services, minDate)
  const several = chosen.length > 1
  const severalDates = others.length > 0
  const newDate = severalDates && addingDate
  // Ce qui se confirme : l'ordre envoyé est celui que la relecture montre.
  const visits = sortVisits(
    [...others, visit].filter(({ startsAt }) => startsAt),
  )
  const selectedService = chosen[0]?.service
  const needsRealdeals = chosen.find(
    ({ service, hasRealdeals }) => service.realdealsOnly && !hasRealdeals,
  )?.service
  // Le bon qui finit le plus tôt borne le calendrier.
  const maxDate = chosen.reduce(
    (earliest, { service, hasRealdeals }) =>
      hasRealdeals &&
      service.realdealsValidUntil &&
      service.realdealsValidUntil < earliest
        ? service.realdealsValidUntil
        : earliest,
    bookingMaxDate,
  )
  /** Les soins d'une date tels qu'ils partent au serveur. */
  const choicesOf = (draft: VisitDraft) =>
    chosenServices(draft, services, minDate).map(
      ({ service, hasRealdeals }) => ({ serviceId: service.id, hasRealdeals }),
    )
  const {
    isOnRequestSlot,
    nextSlotNotice,
    pickerProps,
    reset: resetCalendar,
    visitTimings,
  } = useVisitCalendar({
    params: availabilityParams(
      { ...visit, services: choicesOf(visit) },
      others,
    ),
    serviceSlug: selectedService?.slug,
    active: step === STEPS.slot && chosen.length > 0 && !needsRealdeals,
    minDate,
    maxDate,
    startsAt,
    initialStartsAt: restored?.editing.startsAt,
    onStartsAtChange: (next, offsets) =>
      setVisit(current => ({
        ...current,
        startsAt: next,
        offsets,
      })),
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
      service =>
        service.categoryName === category.name &&
        !(adding && chosen.some(item => item.service.id === service.id)),
    ),
  }))
  const visibleFamilies = filterCatalog(
    families,
    deferredCatalogQuery,
    catalogQuery ? null : catalogCategoryId,
  )
  const choosingFamily = !catalogQuery && catalogCategoryId === null

  useBookingStep(
    'soin',
    confirmed || requested
      ? null
      : step === STEPS.service
        ? 'soin'
        : step === STEPS.slot
          ? 'date'
          : step === STEPS.details
            ? detailsStage === 'email'
              ? 'email'
              : 'identite'
            : 'confirmation',
    selectedService?.slug,
  )

  /**
   * Le bouton qui vient d'être pressé devient `disabled` ou disparaît avec
   * l'étape : sans reprise explicite, le focus retombe sur `<body>` et la
   * lecture repart du haut de la page à chaque étape. Le titre de l'étape
   * atteinte le reçoit, y compris sur les deux écrans terminaux — le moment le
   * plus important du parcours était le seul à n'être pas annoncé.
   *
   * Le premier rendu ne prend rien : le focus appartient alors à la page.
   */
  const stepFocusKey = `${step}:${detailsStage}:${catalogCategoryId}:${confirmed}:${requested}:${others.length}`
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
      setAdding(false)
      setChanging(false)
      setCatalogQuery('')
      setCatalogCategoryId(null)
      scrollToWizardTop()
    },
    [scrollToWizardTop],
  )

  /** Un refus ne concerne que le choix qui l'a reçu. */
  const clearRefusals = () => {
    setResult(null)
    setRequestResult(null)
  }

  /**
   * L'adresse ne porte que le premier soin de la date au calendrier. Elle doit
   * suivre chaque changement : au rechargement, un soin absent de la
   * réservation gardée passerait pour un nouveau lien.
   */
  const showInAddress = (shown: VisitDraft) => {
    const first = services.find(({ id }) => id === shown.services[0]?.serviceId)
    if (first) setAddress(buildServiceReservationPath(first.slug))
  }

  /** Mettre une date au calendrier, ouvert sur le jour de `around`. */
  const openVisit = (
    { editing, others: kept }: BookingDraft,
    around = editing.startsAt,
  ) => {
    resetCalendar(around)
    // Après `resetCalendar`, qui efface l'heure.
    setVisit(editing)
    showInAddress(editing)
    setOthers(kept)
    setAddingDate(false)
    clearRefusals()
  }

  const addDate = () => {
    openVisit({ editing: nextVisit(visit), others: [...others, visit] })
    setAddingDate(true)
    scrollToWizardTop()
  }

  /** Renoncer à la date au calendrier : la dernière choisie la remplace. */
  const dropCurrentDate = () => {
    const previous = pickVisit(others, others.length - 1)
    if (!previous) return
    openVisit(previous)
    goToStep(detailsDone ? STEPS.review : STEPS.slot)
  }

  const dropDate = (dropped: VisitDraft) => {
    if (dropped === visit) {
      dropCurrentDate()
      return
    }
    setOthers(others.filter(other => other !== dropped))
    showInAddress(visit)
    clearRefusals()
  }

  const editDate = (edited: VisitDraft) => {
    const picked = pickVisit(visits, visits.indexOf(edited))
    if (!picked) return
    openVisit(picked)
    goToStep(STEPS.slot)
  }

  /** D'autres soins, ou un bon coché : l'heure et les refus ne valent plus. */
  const changeServices = (next: VisitDraft) => {
    showInAddress(next)
    setVisit(next)
    resetCalendar()
    clearRefusals()
  }

  const selectService = (service: ReservationService) => {
    changeServices(
      adding ? addService(visit, service.id) : visitFor(service.id),
    )
    goToStep(STEPS.slot)
  }

  const openAddService = () => {
    goToStep(STEPS.service)
    setAdding(true)
  }

  const openChangeServices = () => {
    goToStep(STEPS.service)
    setChanging(true)
  }

  const dropService = (serviceId: string) => {
    // Sans soin, la date n'a plus lieu d'être.
    if (!several) {
      dropCurrentDate()
      return
    }
    changeServices(removeService(visit, serviceId))
    // Le bouton pressé disparaît avec sa ligne.
    stepHeadingRef.current?.focus()
  }

  // Plusieurs soins ou plusieurs dates se changent au-dessus du calendrier : la
  // liste, elle, remplacerait tous les soins sans dire de quelle date.
  const editServices = () =>
    goToStep(several || severalDates ? STEPS.slot : STEPS.service)

  const finished = confirmed || requested
  useEffect(
    () => saveBooking('soin', finished ? null : { visit, others, addingDate }),
    [finished, visit, others, addingDate],
  )

  // `date+2` : une date de plus au calendrier, deux déjà choisies.
  const view =
    step === STEPS.service
      ? [adding ? 'ajout' : changing ? 'autre' : 'soin', catalogCategoryId]
          .filter(Boolean)
          .join(':')
      : step === STEPS.slot
        ? newDate
          ? `date+${others.length}`
          : 'date'
        : step === STEPS.details
          ? detailsStage === 'email'
            ? 'email'
            : 'identite'
          : 'confirmation'

  const canShow = (next: string): boolean => {
    if (next.startsWith('soin')) return true
    if (!selectedService) return false
    if (next.startsWith('autre')) return severalDates
    if (next.startsWith('ajout')) return chosen.length < MAX_VISIT_SERVICES
    if (next.startsWith('date'))
      return others.length >= Number(next.split('+')[1] ?? 0)
    if (!startsAt || needsRealdeals || result?.reason === 'PACKAGE_AVAILABLE')
      return false
    return next !== 'confirmation' || detailsDone
  }

  const showView = (next: string) => {
    if (next.startsWith('date')) {
      const kept = Number(next.split('+')[1] ?? 0)
      const previous = pickVisit(others, others.length - 1)
      // Reculer depuis une date ajoutée, c'est y renoncer.
      if (newDate && previous && others.length > kept) openVisit(previous)
      goToStep(STEPS.slot)
      setAddingDate(kept > 0)
    } else if (next === 'confirmation') goToStep(STEPS.review)
    else if (next === 'email' || next === 'identite') {
      setDetailsStage(next === 'email' ? 'email' : 'identity')
      goToStep(STEPS.details)
    } else {
      const [list, ...category] = next.split(':')
      goToStep(STEPS.service)
      setAdding(list === 'ajout')
      setChanging(list === 'autre')
      setCatalogCategoryId(category.join(':') || null)
    }
  }

  useStepHistory({
    parcours: 'soin',
    view,
    path: address,
    locked: submitting,
    done: finished,
    canShow,
    onShow: showView,
  })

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
    // Le bouton garde le focus pendant l'envoi : il n'est donc pas `disabled`.
    if (submitting) return
    const error = validateCustomerField('consent', customer)
    setConsentError(error)
    if (error) track('formulaire_erreur', { champ: 'consent' })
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
        ...choicesOf(visit)[0],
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
        visits: visits.map(sent => ({
          startsAt: sent.startsAt,
          services: choicesOf(sent),
        })),
        firstName: customer.firstName,
        lastName: customer.lastName,
        email: customer.email,
        phone: customer.phone,
        comment: customer.comment,
        consent: customer.consent,
        website,
      })
      if (response.reason === 'PACKAGE_AVAILABLE' && response.redirectPath) {
        // Le renvoi ferait perdre le reste : la personne décide.
        if (visits.length === 1 && !several) {
          saveBooking('soin', null)
          window.location.assign(response.redirectPath)
        } else {
          const refused = pickVisit(visits, response.visitIndex)
          if (refused) openVisit(refused)
          goToStep(STEPS.slot)
        }
      } else if (response.reason === 'SLOT_CONFLICT') {
        const visitIndex = visits.length === 1 ? 0 : response.visitIndex
        const conflict = resolveConflict(visits, visitIndex)
        // Sans savoir quelle date est prise, le message reste à la relecture.
        if (conflict) {
          openVisit(conflict, visits[visitIndex ?? 0]?.startsAt)
          goToStep(STEPS.slot)
        }
      } else if (response.reason === 'INVALID_CUSTOMER') {
        askDetailsAgain()
      }
      // Après `openVisit`, qui efface les refus.
      setResult(response)
      if (response.ok) scrollToWizardTop()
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
          attendez sa réponse avant de venir. Si elle n’a pas pu répondre à{' '}
          {requestResult.request.answerByLabel}, votre demande sera close et
          vous recevrez un e-mail.
        </p>
        <div className="mt-5 rounded-xl border-2 border-dashed border-brand-line p-5 sm:p-7">
          <p className="font-heading text-2xl leading-snug text-balance">
            {capitalizeFirst(requestResult.request.dateLabel)}
          </p>
          <p className="mt-3 text-lg">{requestResult.request.serviceLabel}</p>
          <p>{requestResult.request.priceLabel}</p>
        </div>
        {delivery ? (
          <div className="ph-no-capture mt-6 leading-relaxed">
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
            data-attr="appeler-reservation"
            className="inline-flex min-h-11 items-center font-medium underline underline-offset-4"
          >
            C’est urgent, appeler Arzu
          </a>
        </div>
      </section>
    )
  }

  // Une fois réservé, les formulaires suivent ce que le serveur a enregistré.
  const bookedVisits: { services: { serviceId: string }[] }[] =
    result?.booking?.visits ?? visits
  const forms = consentForms(
    bookedVisits
      .flatMap(booked => booked.services)
      .flatMap(({ serviceId }) => services.filter(({ id }) => id === serviceId))
      .map(service => ({
        label: formatServiceLabel(service.name, service.categoryName),
        consentFormUrl: service.consentFormUrl,
      })),
  )

  if (result?.booking)
    return (
      <BookingDone
        sectionRef={wizardRef}
        headingRef={stepHeadingRef}
        booking={result.booking}
        consentForms={forms}
      />
    )

  const selectedPrice = !selectedService
    ? ''
    : several
      ? capitalizeFirst(visitPrice(chosen))
      : chosen[0]?.hasRealdeals || selectedService.realdealsOnly
        ? REALDEALS_INSTRUCTION
        : formatPrice(selectedService.priceCents)
  const selectedLabel = selectedService
    ? formatServiceLabel(selectedService.name, selectedService.categoryName)
    : ''
  // Avec un seul soin à une seule date, la page du forfait s'ouvre d'elle-même :
  // retirer ce soin viderait le parcours.
  const packageRefusal =
    (several || severalDates) && result?.reason === 'PACKAGE_AVAILABLE'
      ? result
      : null
  // La liste des soins s'ouvre alors qu'un choix attend au calendrier : on peut
  // y revenir, et rien n'invite à quitter le parcours.
  const keepsDate = adding || severalDates
  const selectedMoment = startsAt
    ? capitalizeFirst(formatAppointmentDate(new Date(startsAt)))
    : ''

  return (
    <section ref={wizardRef} className="mx-auto max-w-2xl">
      <StepThread
        labels={STEP_LABELS}
        current={step}
        locked={submitting}
        onSelect={number =>
          number === STEPS.service
            ? editServices()
            : goToStep(number as WizardStep)
        }
      />
      <div className="mt-8 sm:mt-10">
        {step === STEPS.service ? (
          <>
            {choosingFamily && !keepsDate ? (
              <>
                {notice}
                <SeveralVisitsNotice />
              </>
            ) : null}
            {keepsDate && (choosingFamily || catalogQuery) ? (
              <BackButton onClick={() => goToStep(STEPS.slot)}>
                Revenir au calendrier
              </BackButton>
            ) : null}
            {choosingFamily || catalogQuery ? null : (
              <BackButton onClick={() => setCatalogCategoryId(null)}>
                Tous les soins
              </BackButton>
            )}
            <StepHeading ref={stepHeadingRef}>
              {choosingFamily || catalogQuery
                ? adding
                  ? 'Quel autre soin souhaitez-vous ?'
                  : 'Quel soin souhaitez-vous ?'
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
                page="reservation"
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
                data-attr="appeler-reservation"
                className="font-medium underline underline-offset-4"
              >
                Appelez Arzu
              </a>
            </p>
            {choosingFamily && !keepsDate ? packageLinks : null}
          </>
        ) : null}

        {step === STEPS.slot && selectedService ? (
          <>
            {/* Un lien « Réserver » d'un soin arrive directement ici. */}
            {several || severalDates ? null : <SeveralVisitsNotice />}
            {newDate ? (
              <BackButton onClick={dropCurrentDate}>
                Ne pas ajouter cette date
              </BackButton>
            ) : several || severalDates ? null : (
              <BackButton onClick={() => goToStep(STEPS.service)}>
                Changer de soin
              </BackButton>
            )}
            <StepHeading
              ref={stepHeadingRef}
              help={
                several || severalDates
                  ? undefined
                  : `${selectedLabel}, ${selectedPrice}`
              }
            >
              {newDate
                ? 'Quand voulez-vous revenir ?'
                : 'Quand voulez-vous venir ?'}
            </StepHeading>

            {packageRefusal?.redirectPath ? (
              <PackageServiceNote
                redirectPath={packageRefusal.redirectPath}
                onRemove={() => dropService(packageRefusal.serviceId ?? '')}
              >
                {packageRefusal.message}
              </PackageServiceNote>
            ) : null}
            {result?.reason === 'SLOT_CONFLICT' ? (
              <ErrorNote>{result.message}</ErrorNote>
            ) : null}
            {requestResult?.reason === 'SLOT_TAKEN' ? (
              <ErrorNote>{requestResult.message}</ErrorNote>
            ) : null}

            {severalDates ? (
              <>
                <h3 className="mb-2 text-lg font-medium">Déjà choisi</h3>
                <ChosenVisits
                  visits={sortVisits(others)}
                  services={services}
                  minDate={minDate}
                  onRemove={dropDate}
                />
                <div className="mt-8 mb-2 flex items-center justify-between gap-4">
                  <h3 className="text-lg font-medium">
                    {newDate ? 'Pour cette nouvelle date' : 'Pour cette date'}
                  </h3>
                  {newDate ? null : (
                    <RowAction onClick={dropCurrentDate}>
                      Retirer cette date
                    </RowAction>
                  )}
                </div>
              </>
            ) : null}
            <VisitServices
              chosen={chosen}
              minDate={minDate}
              durationMinutes={
                needsRealdeals ? undefined : visitTimings?.durationMinutes
              }
              onAdd={
                chosen.length >= MAX_VISIT_SERVICES || isOnRequestSlot
                  ? undefined
                  : openAddService
              }
              onChange={severalDates ? openChangeServices : undefined}
              onRemove={dropService}
              onRealdealsChange={(serviceId, checked) =>
                changeServices({
                  ...visit,
                  services: visit.services.map(choice =>
                    choice.serviceId === serviceId
                      ? { ...choice, hasRealdeals: checked }
                      : choice,
                  ),
                })
              }
            />

            {needsRealdeals ? (
              <p className="text-lg leading-relaxed">
                {several ? `«\u00a0${needsRealdeals.name}\u00a0»` : 'Ce soin'}{' '}
                se réserve avec un bon Realdeals. Cochez la case pour voir les
                heures libres.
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
                  onChangeWeek={amount => {
                    pickerProps.onChangeWeek(amount)
                    clearRefusals()
                  }}
                  onFindNext={() => {
                    pickerProps.onFindNext()
                    clearRefusals()
                  }}
                  onSelectDate={dateKey => {
                    pickerProps.onSelectDate(dateKey)
                    clearRefusals()
                  }}
                  onSelectSlot={slot => {
                    pickerProps.onSelectSlot(slot)
                    clearRefusals()
                  }}
                />
              </>
            )}
            <ContinueBar
              choice={selectedMoment || 'Choisissez une heure'}
              secondary={
                startsAt &&
                !isOnRequestSlot &&
                !packageRefusal &&
                others.length < MAX_BOOKING_VISITS - 1 ? (
                  <RowAction onClick={addDate}>
                    Ajouter une autre date
                  </RowAction>
                ) : null
              }
            >
              <Button
                type="button"
                size="lg"
                disabled={
                  !startsAt || Boolean(needsRealdeals || packageRefusal)
                }
                onClick={() => {
                  setAddingDate(false)
                  goToStep(detailsDone ? STEPS.review : STEPS.details)
                }}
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
            account={account}
            onDeclineAccount={onDeclineAccount}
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
            {/* Rien ne change ni ne se quitte pendant l'envoi : ce qui est parti
                est ce qui sera réservé. */}
            <div inert={submitting}>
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
              {severalDates ? (
                <div className="mb-6">
                  <ChosenVisits
                    visits={visits}
                    services={services}
                    minDate={minDate}
                    onEdit={editDate}
                    onRemove={dropDate}
                  />
                </div>
              ) : null}
              <ReviewList>
                {severalDates ? null : (
                  <>
                    <ReviewRow label="Date" onEdit={() => goToStep(STEPS.slot)}>
                      {selectedMoment}
                    </ReviewRow>
                    <ReviewRow
                      label={several ? 'Soins' : 'Soin'}
                      onEdit={editServices}
                    >
                      {several ? (
                        <VisitServicesReview
                          chosen={chosen}
                          starts={serviceStarts(visit)}
                        />
                      ) : (
                        <>
                          {selectedLabel}
                          <span className="block text-base text-muted-foreground">
                            {formatDuration(selectedService.durationMinutes)}
                          </span>
                        </>
                      )}
                    </ReviewRow>
                    <ReviewRow label="Prix">{selectedPrice}</ReviewRow>
                  </>
                )}
                <ReviewRow
                  label="Vous"
                  privateValue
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
                {forms.map(form => (
                  <ConsentFormNotice key={form.url} {...form} />
                ))}
                <CancellationPolicy
                  cutoffLabel={customerChangeCutoffLabel}
                  startsAt={visits.map(({ startsAt }) => startsAt)}
                />
              </ReviewFields>
            </div>
            {result && !result.ok ? (
              <ErrorNote ref={focusOnMount}>{result.message}</ErrorNote>
            ) : null}
            {requestResult && !requestResult.ok ? (
              <ErrorNote ref={focusOnMount}>{requestResult.message}</ErrorNote>
            ) : null}
            <p className="sr-only" role="status">
              {submitting ? 'Un instant…' : null}
            </p>
            <Button
              type="button"
              size="lg"
              onClick={confirmBooking}
              aria-disabled={submitting}
              className="mt-7 w-full aria-disabled:pointer-events-none aria-disabled:opacity-50 sm:w-auto"
            >
              {submitting
                ? 'Un instant…'
                : isOnRequestSlot
                  ? 'Envoyer ma demande'
                  : severalDates
                    ? `Confirmer mes ${visits.length} rendez-vous`
                    : 'Confirmer mon rendez-vous'}
            </Button>
          </>
        ) : null}
      </div>
    </section>
  )
}
