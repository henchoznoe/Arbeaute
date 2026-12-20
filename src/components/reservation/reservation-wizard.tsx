import {
  Check,
  ChevronLeft,
  Clock,
  FileText,
  Mail,
  MapPin,
  Pencil,
  Phone,
  Settings2,
  UserRound,
  Zap,
} from 'lucide-react'
import {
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
  CatalogFilters,
} from '@/components/catalog/catalog-filters'
import { ServiceDetails } from '@/components/catalog/service-details'
import { BookingSummary } from '@/components/reservation/booking-summary'
import { ConfirmationActions } from '@/components/reservation/confirmation-actions'
import { WeekAvailabilityPicker } from '@/components/reservation/week-availability-picker'
import { Button } from '@/components/ui/button'
import { FormField, formControlClass } from '@/components/ui/form-field'
import {
  createLateRequest,
  type LateRequestResult,
} from '@/lib/actions/late-requests'
import {
  type BookingResult,
  createPublicAppointment,
  getNextPublicAvailableSlot,
  getPublicWeekAvailability,
  lookupCustomerByEmail,
} from '@/lib/actions/reservation'
import { filterCatalog } from '@/lib/catalog/filter'
import type { ServiceCareDetails } from '@/lib/catalog/service-content'
import { contact } from '@/lib/constants/contact'
import type { DayAvailability } from '@/lib/reservation/availability'
import {
  availabilityStateLabels,
  formatCalendarDate,
  formatCalendarPeriod,
} from '@/lib/reservation/calendar-view'
import { describeConfirmationDelivery } from '@/lib/reservation/confirmation-wording'
import {
  type CustomerFormErrors,
  type CustomerFormField,
  type CustomerFormValues,
  customerFieldOrder,
  emptyCustomerForm,
  normalizeCustomerFormDisplay,
  validateCustomerField,
  validateCustomerFields,
} from '@/lib/reservation/customer-form'
import {
  buildServiceReservationPath,
  resolveInitialServiceId,
} from '@/lib/reservation/deep-link'
import { formatPhoneForDisplay } from '@/lib/reservation/identity'
import {
  acceptsRealdealsOn,
  REALDEALS_INSTRUCTION,
  REALDEALS_NAME,
} from '@/lib/reservation/realdeals'
import { formatServiceLabel } from '@/lib/reservation/service-label'
import { formatAppointmentDate } from '@/lib/reservation/time'
import {
  hasCompleteWeek,
  mergeAvailability,
  weekDateKeys,
} from '@/lib/reservation/week-cache'
import { cn } from '@/lib/utils/cn'
import { capitalizeFirst, formatPrice } from '@/lib/utils/format'
import { CancellationPolicy } from './cancellation-policy'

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
}

const fieldClass = cn(formControlClass, 'min-h-12 px-4')

const addDateKeyDays = (dateKey: string, amount: number): string => {
  const [year, month, day] = dateKey.split('-').map(Number)
  return new Date(Date.UTC(year, month - 1, day + amount))
    .toISOString()
    .slice(0, 10)
}

const ConsentFormNotice = ({ url }: Readonly<{ url: string }>) => (
  <div className="mt-5 rounded-xl border border-warning-accent bg-warning-subtle p-4 text-sm text-warning-strong">
    <p className="flex items-start gap-2">
      <FileText className="mt-0.5 size-4 shrink-0" />
      <span>
        <strong className="font-semibold">
          Formulaire de consentement obligatoire.
        </strong>{' '}
        Cette prestation nécessite un formulaire à imprimer, remplir et apporter
        le jour du rendez-vous.
      </span>
    </p>
    <Button
      asChild
      variant="outline"
      className="mt-3 border-warning-accent bg-background"
    >
      <a href={url} target="_blank" rel="noopener noreferrer">
        <FileText className="size-4" />
        Télécharger le formulaire (PDF)
      </a>
    </Button>
  </div>
)

/**
 * L'ordre du tunnel, nommé plutôt que numéroté.
 *
 * Les coordonnées passent avant le créneau : la dernière étape redevient une
 * pure vérification, et le créneau — seule donnée qui peut être prise entre
 * temps — se choisit en dernier, à une étape du récapitulatif.
 */
const STEPS = {
  service: 1,
  details: 2,
  slot: 3,
  review: 4,
} as const

type WizardStep = (typeof STEPS)[keyof typeof STEPS]

const STEP_LABELS: Array<{ label: string; step: WizardStep }> = [
  { label: 'Prestation', step: STEPS.service },
  { label: 'Coordonnées', step: STEPS.details },
  { label: 'Créneau', step: STEPS.slot },
  { label: 'Vérification', step: STEPS.review },
]

export const ReservationWizard = ({
  services,
  minDate,
  maxDate: bookingMaxDate,
  customerChangeCutoffLabel,
}: Readonly<ReservationWizardProps>) => {
  const searchParams = useSearchParams()[0]
  const requestedServiceSlug = searchParams.get('service')
  const initialServiceId = resolveInitialServiceId(
    services,
    requestedServiceSlug,
  )
  const deepLinkSelectionKey = `${requestedServiceSlug ?? ''}:${initialServiceId ?? ''}`
  const [step, setStep] = useState<WizardStep>(
    initialServiceId ? STEPS.details : STEPS.service,
  )
  const [serviceId, setServiceId] = useState(initialServiceId ?? '')
  const [realdealsServiceId, setRealdealsServiceId] = useState<string | null>(
    null,
  )
  const [date, setDate] = useState(minDate)
  const [weekAvailability, setWeekAvailability] = useState<
    Record<string, DayAvailability>
  >({})
  // La prestation fait partie de l'identité du cache : changer de soin change
  // les durées, donc les créneaux. `cachedServiceRef` le vide sans attendre un
  // rendu, pour qu'aucune image n'affiche les heures du soin précédent.
  const cachedServiceRef = useRef('')
  const availabilityRef = useRef<Record<string, DayAvailability>>({})
  const [startsAt, setStartsAt] = useState('')
  const [loadingSlots, startSlotsTransition] = useTransition()
  const [submitting, startSubmitTransition] = useTransition()
  const [searchingNext, startNextTransition] = useTransition()
  const [nextSlotNotice, setNextSlotNotice] = useState<string | null>(null)
  const [calendarAnnouncement, setCalendarAnnouncement] = useState('')
  const [result, setResult] = useState<BookingResult | null>(null)
  // Une demande et une réservation ne rendent pas la même chose : les garder
  // séparées évite d'avoir à deviner, à l'affichage, laquelle a abouti.
  const [requestResult, setRequestResult] = useState<LateRequestResult | null>(
    null,
  )
  const [customer, setCustomer] =
    useState<CustomerFormValues>(emptyCustomerForm)
  const [customerErrors, setCustomerErrors] = useState<CustomerFormErrors>({})
  // « Coordonnées » se joue en deux écrans : l'adresse, puis le nom et le
  // numéro pour qui n'est pas encore client. Un seul jalon dans le fil
  // d'Ariane : c'est bien la même étape.
  const [detailsStage, setDetailsStage] = useState<'email' | 'identity'>(
    'email',
  )
  const [checkingEmail, startEmailTransition] = useTransition()
  // Tant que React n'a pas hydraté la page, `onSubmit` n'est attaché à rien :
  // « Continuer » partirait alors en soumission native, c'est-à-dire en `GET`
  // avec l'adresse e-mail et le pot de miel écrits dans l'URL. `method="post"`
  // ferme cette fuite ; désactiver le bouton empêche l'envoi précoce tout court.
  const [hydrated, setHydrated] = useState(false)
  const [website, setWebsite] = useState('')
  // L'étape 1 réemploie la recherche et les pastilles de la vitrine. Le filtre
  // ne survit pas au changement d'étape : le fil d'Ariane promet la liste
  // complète, il doit la rendre.
  const [catalogQuery, setCatalogQuery] = useState('')
  const [catalogCategoryId, setCatalogCategoryId] = useState<string | null>(
    null,
  )
  const confirmed = Boolean(result?.appointment)
  const requested = Boolean(requestResult?.request)
  const deferredCatalogQuery = useDeferredValue(catalogQuery)
  const [viewStart, setViewStart] = useState(minDate)
  const wizardRef = useRef<HTMLElement>(null)
  const stepHeadingRef = useRef<HTMLHeadingElement>(null)
  const customerFormRef = useRef<HTMLFormElement>(null)
  const pendingSlotRef = useRef<{ dateKey: string; startsAt: string } | null>(
    null,
  )
  const synchronizedDeepLinkRef = useRef(deepLinkSelectionKey)
  // Le tunnel ne se place tout seul sur un jour ouvert que tant que personne
  // n'a rien choisi elle-même : dès qu'elle touche au calendrier, elle décide.
  const customerChoseDayRef = useRef(false)
  const autoSearchedServiceRef = useRef<string | null>(null)
  const selectedService = services.find(service => service.id === serviceId)
  const realdealsValidUntil = selectedService?.realdealsValidUntil
  const canUseRealdeals = acceptsRealdealsOn(realdealsValidUntil, minDate)
  const hasRealdeals = canUseRealdeals && realdealsServiceId === serviceId
  const needsRealdeals = Boolean(
    selectedService?.realdealsOnly && !hasRealdeals,
  )
  const availabilityKey = hasRealdeals ? `${serviceId}:realdeals` : serviceId
  const maxDate =
    hasRealdeals && realdealsValidUntil && realdealsValidUntil < bookingMaxDate
      ? realdealsValidUntil
      : bookingMaxDate
  // `filterCatalog` travaille par catégorie : la liste plate du tunnel est
  // regroupée ici, sans requête serveur ni fonction de filtrage nouvelle.
  const catalogCategories = [
    ...new Map(
      services.map(service => [
        service.categoryName,
        { id: service.categoryName, name: service.categoryName },
      ]),
    ).values(),
  ]
  const filteredCategories = filterCatalog(
    catalogCategories.map(category => ({
      ...category,
      services: services.filter(
        service => service.categoryName === category.name,
      ),
    })),
    deferredCatalogQuery,
    catalogCategoryId,
  )
  const weekEnd = addDateKeyDays(viewStart, 6)
  const lastCompleteWeekStart = addDateKeyDays(maxDate, -6)
  const maxViewStart =
    lastCompleteWeekStart < minDate ? minDate : lastCompleteWeekStart
  const weekReady =
    Boolean(serviceId) && hasCompleteWeek(weekAvailability, viewStart)
  // L'heure choisie décide de tout l'écran de vérification : réserver, ou
  // demander. Elle se relit dans la semaine chargée, jamais dans un état à part
  // qui pourrait se désynchroniser du calendrier.
  const isOnRequestSlot =
    weekAvailability[date]?.slots.find(slot => slot.startsAt === startsAt)
      ?.state === 'ON_REQUEST'

  useEffect(() => {
    setHydrated(true)
  }, [])

  /**
   * Le bouton qui vient d'être pressé devient `disabled` ou disparaît avec
   * l'étape : sans reprise explicite, le focus retombe sur `<body>` et la
   * lecture repart du haut de la page à chaque étape. Le titre de l'étape
   * atteinte le reçoit, y compris sur les deux écrans terminaux — le moment le
   * plus important du parcours était le seul à n'être pas annoncé.
   *
   * Le premier rendu ne prend rien : le focus appartient alors à la page.
   */
  const stepFocusKey = `${step}:${detailsStage}:${confirmed}:${requested}`
  const focusedStepRef = useRef(stepFocusKey)
  useEffect(() => {
    if (focusedStepRef.current === stepFocusKey) return
    focusedStepRef.current = stepFocusKey
    stepHeadingRef.current?.focus()
  }, [stepFocusKey])

  const scrollToWizardTop = useCallback(() => {
    const wizard = wizardRef.current
    if (!wizard) return
    const target = wizard.getBoundingClientRect().top + window.scrollY - 80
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

  const goToWeek = (amount: number) => {
    customerChoseDayRef.current = true
    const candidate = addDateKeyDays(viewStart, amount)
    const next =
      candidate < minDate
        ? minDate
        : candidate > maxViewStart
          ? maxViewStart
          : candidate
    setViewStart(next)
    setDate(next)
    setStartsAt('')
    setNextSlotNotice(null)
    setCalendarAnnouncement(
      `Période du ${formatCalendarPeriod(next, addDateKeyDays(next, 6))} affichée.`,
    )
  }

  const selectDate = (dateKey: string) => {
    customerChoseDayRef.current = true
    setDate(dateKey)
    setStartsAt('')
    setNextSlotNotice(null)
    setResult(null)
    const state = weekAvailability[dateKey]?.state
    setCalendarAnnouncement(
      `${formatCalendarDate(dateKey)} sélectionné${
        state ? ` : ${availabilityStateLabels[state].toLowerCase()}` : ''
      }.`,
    )
  }

  const selectService = (service: ReservationService) => {
    window.history.replaceState(
      window.history.state,
      '',
      buildServiceReservationPath(service.slug),
    )
    customerChoseDayRef.current = false
    autoSearchedServiceRef.current = null
    setServiceId(service.id)
    setRealdealsServiceId(null)
    setDate(minDate)
    setViewStart(minDate)
    setStartsAt('')
    setNextSlotNotice(null)
    setResult(null)
    goToStep(STEPS.details)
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
      setServiceId('')
      setRealdealsServiceId(null)
      setStartsAt('')
      goToStep(STEPS.service)
      return
    }

    customerChoseDayRef.current = false
    autoSearchedServiceRef.current = null
    setServiceId(initialServiceId)
    setRealdealsServiceId(null)
    setDate(minDate)
    setViewStart(minDate)
    setStartsAt('')
    setNextSlotNotice(null)
    goToStep(STEPS.details)
  }, [
    deepLinkSelectionKey,
    goToStep,
    initialServiceId,
    minDate,
    requestedServiceSlug,
  ])

  // Le serveur renvoie trois semaines pour le prix d'une : la semaine voisine
  // s'affiche donc sans attendre, et une requête de rafraîchissement part en
  // arrière-plan pour cette semaine-là. Le chargement visible n'apparaît que
  // lorsque la semaine demandée est réellement inconnue.
  useEffect(() => {
    if (step !== STEPS.slot || !serviceId) return
    if (cachedServiceRef.current !== availabilityKey) {
      cachedServiceRef.current = availabilityKey
      availabilityRef.current = {}
      setWeekAvailability({})
    }

    // Le cache se lit dans une référence et non dans l'état : le remettre dans
    // les dépendances relancerait une requête à chaque réponse reçue.
    const known = hasCompleteWeek(availabilityRef.current, viewStart)
    const run = async () => {
      const loaded = await getPublicWeekAvailability(
        serviceId,
        viewStart,
        hasRealdeals,
      )
      const pending = pendingSlotRef.current
      pendingSlotRef.current = null

      // Une réponse arrivée après un changement de prestation ne doit rien
      // écrire : elle décrit un autre soin.
      if (cachedServiceRef.current !== availabilityKey) return

      availabilityRef.current = mergeAvailability(
        availabilityRef.current,
        loaded,
      )
      setWeekAvailability(availabilityRef.current)
      setStartsAt(current => {
        const candidate = pending?.startsAt ?? current
        const stillAvailable = Object.values(loaded).some(day =>
          day.slots.some(slot => slot.startsAt === candidate),
        )
        return stillAvailable ? candidate : ''
      })

      // Sans préférence de date, il ne faut pas avoir à chercher : le
      // tunnel s'ouvre sur le premier jour qui a des heures libres, au lieu de
      // lui annoncer « L'institut est fermé ce jour-là ».
      if (customerChoseDayRef.current || pending) return

      // Dans la semaine affichée seulement : la fenêtre en contient trois, et
      // ouvrir sur un jour de la semaine précédente serait incompréhensible.
      const firstOpenDay = weekDateKeys(viewStart).find(
        dateKey => (loaded[dateKey]?.slots.length ?? 0) > 0,
      )
      if (firstOpenDay) {
        setDate(firstOpenDay)
        return
      }

      // Semaine entièrement fermée ou pleine : on va chercher la suivante, une
      // seule fois par prestation pour ne pas enchaîner les appels.
      if (autoSearchedServiceRef.current === availabilityKey) return
      autoSearchedServiceRef.current = availabilityKey

      const found = await getNextPublicAvailableSlot(
        serviceId,
        viewStart,
        hasRealdeals,
      )
      if (cachedServiceRef.current !== availabilityKey) return
      if (!found) {
        setNextSlotNotice(
          'Aucune heure libre dans les prochains mois pour ce soin. Appelez l’institut, il reste peut-être une solution.',
        )
        return
      }

      setNextSlotNotice(
        `Rien de libre cette semaine-là. Voici le prochain jour disponible : ${formatCalendarDate(found.dateKey)}.`,
      )
      setDate(found.dateKey)
      setViewStart(found.dateKey > maxViewStart ? maxViewStart : found.dateKey)
    }

    // Semaine déjà connue : elle est à l'écran, la requête ne fait que la
    // rafraîchir et ne doit donc rien griser. Semaine inconnue : la transition
    // signale l'attente.
    if (known) void run()
    else startSlotsTransition(run)
  }, [availabilityKey, hasRealdeals, maxViewStart, serviceId, step, viewStart])

  const findNextSlot = () => {
    if (!serviceId) return
    setNextSlotNotice(null)
    startNextTransition(async () => {
      const found = await getNextPublicAvailableSlot(
        serviceId,
        date,
        hasRealdeals,
      )
      if (cachedServiceRef.current !== availabilityKey) return
      if (!found) {
        setNextSlotNotice(
          'Aucun créneau disponible dans les prochains mois pour cette prestation.',
        )
        return
      }

      setDate(found.dateKey)
      const foundNotice = `Prochain créneau trouvé : ${formatCalendarDate(
        found.dateKey,
      )} à ${found.slot.label}.`
      setNextSlotNotice(foundNotice)
      if (found.dateKey >= viewStart && found.dateKey <= weekEnd) {
        setStartsAt(found.slot.startsAt)
        return
      }

      // La semaine change : le créneau sera sélectionné une fois chargée.
      pendingSlotRef.current = {
        dateKey: found.dateKey,
        startsAt: found.slot.startsAt,
      }
      setViewStart(found.dateKey > maxViewStart ? maxViewStart : found.dateKey)
    })
  }

  const updateCustomerField = <Field extends CustomerFormField>(
    field: Field,
    value: CustomerFormValues[Field],
  ) => {
    const next = { ...customer, [field]: value }
    setCustomer(next)
    if (customerErrors[field]) {
      const error = validateCustomerField(field, next)
      setCustomerErrors(current => ({
        ...current,
        [field]: error ?? undefined,
      }))
    }
  }

  const validateCustomerOnBlur = (field: CustomerFormField) => {
    const error = validateCustomerField(field, customer)
    setCustomerErrors(current => ({
      ...current,
      [field]: error ?? undefined,
    }))
  }

  const focusFirstInvalid = (errors: CustomerFormErrors) => {
    const firstInvalidField = customerFieldOrder.find(field => errors[field])
    if (!firstInvalidField) return false
    requestAnimationFrame(() => {
      const element =
        customerFormRef.current?.elements.namedItem(firstInvalidField)
      if (element instanceof HTMLElement) element.focus()
    })
    return true
  }

  /**
   * L'adresse seule décide de la suite : client connu, on passe au créneau ;
   * inconnue, on demande le nom et le numéro.
   *
   * Une recherche qui échoue répond « inconnue » : le second écran s'affiche,
   * et la réservation aboutit quand même — ressaisir ses coordonnées alors
   * qu'on est déjà connu met simplement le client à jour.
   */
  const submitEmailStage = () => {
    const errors = validateCustomerFields(customer, ['email'])
    setCustomerErrors(errors)
    if (focusFirstInvalid(errors)) return

    startEmailTransition(async () => {
      const { known } = await lookupCustomerByEmail(customer.email)
      setResult(null)
      if (known) goToStep(STEPS.slot)
      else setDetailsStage('identity')
    })
  }

  const submitIdentityStage = () => {
    const errors = validateCustomerFields(customer, [
      'firstName',
      'lastName',
      'phone',
    ])
    setCustomerErrors(errors)
    if (focusFirstInvalid(errors)) return

    setCustomer(normalizeCustomerFormDisplay(customer))
    setResult(null)
    goToStep(STEPS.slot)
  }

  /** Le commentaire et l'accord se donnent à la relecture, par tout le monde. */
  const confirmBooking = () => {
    const errors = validateCustomerFields(customer, ['comment', 'consent'])
    setCustomerErrors(errors)
    if (errors.comment || errors.consent) return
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
        setStartsAt('')
        goToStep(STEPS.slot)
      } else if (response.reason === 'INVALID_CUSTOMER') {
        setDetailsStage('identity')
        goToStep(STEPS.details)
      }
    })
  }

  const submitBooking = () => {
    setResult(null)
    setRequestResult(null)
    startSubmitTransition(async () => {
      const response = await createPublicAppointment({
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
      setResult(response)
      if (response.ok) {
        scrollToWizardTop()
        return
      }
      if (response.reason === 'PACKAGE_AVAILABLE' && response.redirectPath) {
        window.location.assign(response.redirectPath)
      } else if (response.reason === 'SLOT_CONFLICT') {
        setStartsAt('')
        goToStep(STEPS.slot)
      } else if (response.reason === 'INVALID_CUSTOMER') {
        // Le client a disparu entre la recherche et l'envoi : on redemande les
        // coordonnées plutôt que de laisser la personne devant un mur.
        setDetailsStage('identity')
        goToStep(STEPS.details)
      }
    })
  }

  const deliveryNotice = describeConfirmationDelivery(
    result?.appointment?.confirmationEmailTo,
  )

  /**
   * L'écran d'une demande transmise.
   *
   * Il emprunte la teinte d'attente et non celle de la réussite, et il répète
   * en toutes lettres que rien n'est réservé : quelqu'un qui se déplacerait
   * sur la foi de cet écran ferait le trajet pour rien.
   */
  if (requestResult?.request) {
    const requestDelivery = describeConfirmationDelivery(
      requestResult.request.acknowledgementEmailTo,
    )
    return (
      <section
        ref={wizardRef}
        className="mx-auto max-w-xl rounded-3xl border bg-card p-6 text-center shadow-sm sm:p-10"
      >
        <p className="sr-only" role="status">
          Demande transmise. Ce n’est pas encore un rendez-vous.
        </p>
        <div className="mx-auto flex size-14 items-center justify-center rounded-full bg-primary/10 text-primary">
          <Clock className="size-7" />
        </div>
        <p className="mt-5 text-sm font-semibold tracking-widest text-primary uppercase">
          Demande transmise
        </p>
        <h2
          ref={stepHeadingRef}
          tabIndex={-1}
          className="mt-2 font-heading text-title font-bold focus:outline-none"
        >
          Ce n’est pas encore un rendez-vous
        </h2>
        <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
          {contact.owner} a reçu votre demande. Elle vous répond dès que
          possible : vous saurez alors si cette heure est retenue.
        </p>
        <div className="mt-6 rounded-2xl bg-muted p-5 text-left">
          <p className="font-semibold">{requestResult.request.serviceLabel}</p>
          <p className="mt-2 text-sm">
            {capitalizeFirst(requestResult.request.dateLabel)}
          </p>
          <p className="mt-1 text-sm text-price">
            {requestResult.request.priceLabel}
          </p>
        </div>
        {requestDelivery ? (
          <div className="mt-4 rounded-2xl border border-primary/25 bg-primary/5 p-4 text-left text-sm">
            <p className="font-semibold">{requestDelivery.title}</p>
            <p className="mt-1 text-muted-foreground">
              {requestDelivery.detail}
            </p>
          </div>
        ) : null}
        <p className="mt-5 text-sm text-muted-foreground">
          C’est urgent ? Appelez l’institut au {contact.phone}.
        </p>
        <div className="mt-6 flex flex-col gap-3 sm:flex-row sm:justify-center">
          <Button asChild variant="secondary">
            <a href={`tel:${contact.phoneRaw}`}>Appeler l’institut</a>
          </Button>
          <Button asChild variant="outline">
            <a href="/mes-rendez-vous">Mes rendez-vous</a>
          </Button>
        </div>
      </section>
    )
  }

  if (result?.appointment)
    return (
      <section
        ref={wizardRef}
        data-print-receipt
        className="mx-auto max-w-xl rounded-3xl border bg-card p-6 text-center shadow-sm sm:p-10"
      >
        <p className="sr-only" role="status">
          Votre rendez-vous est confirmé.
        </p>
        <div className="mx-auto flex size-14 items-center justify-center rounded-full bg-success-soft text-success">
          <Check className="size-7" />
        </div>
        <p className="mt-5 text-sm font-semibold tracking-widest text-success uppercase">
          Rendez-vous confirmé
        </p>
        <h2
          ref={stepHeadingRef}
          tabIndex={-1}
          className="mt-2 font-heading text-title font-bold focus:outline-none"
        >
          Votre rendez-vous est bien enregistré
        </h2>
        <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
          Votre créneau est réservé chez Arbeauté. Vous n’avez rien d’autre à
          faire pour le confirmer.
        </p>
        <div className="mt-6 rounded-2xl bg-muted p-5 text-left">
          <p className="font-semibold">{result.appointment.serviceLabel}</p>
          <p className="mt-2 text-sm">
            {capitalizeFirst(result.appointment.dateLabel)}
          </p>
          <p className="mt-1 text-sm text-muted-foreground">
            {result.appointment.priceLabel}
          </p>
          <div className="mt-4 space-y-2 border-t pt-4 text-sm text-muted-foreground">
            <p className="flex items-start gap-2">
              <MapPin className="mt-0.5 size-4 shrink-0" />
              {contact.address}
            </p>
            <p className="flex items-center gap-2">
              <Phone className="size-4 shrink-0" />
              {contact.phone}
            </p>
          </div>
        </div>
        {deliveryNotice ? (
          <div className="mt-5 rounded-2xl border border-success-line bg-success-subtle p-5 text-left text-success-strong">
            <p className="flex items-start gap-3 font-semibold">
              <Mail className="mt-0.5 size-5 shrink-0" />
              {/* `wrap-anywhere` et non `break-words` : dans un conteneur flex,
                  seul le premier autorise l'adresse à descendre sous sa largeur
                  min-content. Sans lui, une adresse longue déborde l'écran. */}
              <span className="wrap-anywhere">{deliveryNotice.title}</span>
            </p>
            <p className="mt-2 pl-8 text-sm leading-relaxed">
              {deliveryNotice.detail}
            </p>
          </div>
        ) : null}
        {selectedService?.consentFormUrl ? (
          <div className="text-left">
            <ConsentFormNotice url={selectedService.consentFormUrl} />
          </div>
        ) : null}

        <ConfirmationActions appointment={result.appointment} />

        <div className="mt-5 rounded-2xl border p-5 text-left" data-no-print>
          <p className="flex items-start gap-3 font-semibold">
            <Settings2 className="mt-0.5 size-5 shrink-0 text-primary" />
            Modifier ou annuler ce rendez-vous
          </p>
          <p className="mt-2 pl-8 text-sm leading-relaxed text-muted-foreground">
            Retrouvez-le maintenant dans « Mes rendez-vous ». Lors d’une
            prochaine visite, votre adresse e-mail suffira pour y accéder.
          </p>
          <Button asChild variant="outline" className="mt-4 w-full">
            <a href="/mes-rendez-vous">Mes rendez-vous</a>
          </Button>
        </div>
      </section>
    )

  return (
    <section ref={wizardRef} className="mx-auto max-w-3xl">
      {/* Rien n'annonçait le changement d'étape : quelqu'un qui navigue au
          clavier ou à la voix traversait le tunnel dans le silence. */}
      <p className="sr-only" role="status" aria-live="polite">
        Étape {step} sur {STEP_LABELS.length} :{' '}
        {STEP_LABELS[step - 1]?.label ?? ''}
      </p>
      <ol
        className="mb-5 grid grid-cols-4 gap-1 sm:mb-8 sm:gap-2"
        aria-label="Étapes"
      >
        {STEP_LABELS.map(({ label, step: number }) => {
          const done = step > number
          const current = step === number
          return (
            <li key={label}>
              {/* Trois états distingués par la forme autant que par la
                    couleur : une coche pour ce qui est fait, un numéro plein
                    pour l'étape en cours, un numéro discret pour la suite. */}
              <button
                type="button"
                disabled={!done}
                onClick={() => goToStep(number)}
                aria-current={current ? 'step' : undefined}
                className={cn(
                  'flex min-h-16 w-full flex-col items-center justify-center gap-1 rounded-2xl border px-0.5 py-2 text-center transition sm:min-h-0 sm:flex-row sm:gap-2 sm:rounded-full sm:px-3 sm:py-2.5',
                  current &&
                    'border-primary bg-primary font-semibold text-primary-foreground',
                  done &&
                    'cursor-pointer border-primary bg-primary/10 text-foreground',
                  !done &&
                    !current &&
                    'cursor-default border-dashed text-muted-foreground',
                )}
              >
                <span
                  className={cn(
                    'grid size-5 shrink-0 place-items-center rounded-full text-[11px] font-semibold',
                    current && 'bg-primary-foreground/20',
                    done && 'bg-primary text-primary-foreground',
                    !done && !current && 'bg-foreground/10',
                  )}
                >
                  {done ? <Check className="size-3" /> : number}
                </span>
                <span className="text-2xs leading-tight font-medium text-balance sm:text-sm">
                  {label}
                  <span className="sr-only">
                    {done
                      ? ' : étape terminée, revenir ici'
                      : current
                        ? ' : étape en cours'
                        : ' : étape à venir'}
                  </span>
                </span>
              </button>
            </li>
          )
        })}
      </ol>

      {selectedService && step >= STEPS.details ? (
        <BookingSummary
          service={selectedService}
          startsAt={startsAt}
          hasRealdeals={hasRealdeals || selectedService.realdealsOnly}
          sticky={step === STEPS.details || step === STEPS.slot}
          className="mb-5"
        />
      ) : null}

      {step === STEPS.service ? (
        <div>
          {/* L'étape n'avait pas de titre : les catégories en tenaient lieu.
              Il en faut un pour recevoir le focus et nommer l'étape. */}
          <h2 ref={stepHeadingRef} tabIndex={-1} className="sr-only">
            Choisir une prestation
          </h2>
          <CatalogFilters
            categories={catalogCategories}
            query={catalogQuery}
            onQueryChange={setCatalogQuery}
            categoryId={catalogCategoryId}
            onCategoryChange={setCatalogCategoryId}
            resultCount={filteredCategories.reduce(
              (count, category) => count + category.services.length,
              0,
            )}
            searchId="reservation-service-search"
          />
          {filteredCategories.length > 0 ? (
            <div className="space-y-8">
              {filteredCategories.map(category => (
                <div key={category.id}>
                  <h2 className="font-heading text-xl font-bold">
                    {category.name}
                  </h2>
                  <div className="mt-3 grid gap-3 sm:grid-cols-2">
                    {category.services.map(service => (
                      <button
                        key={service.id}
                        type="button"
                        onClick={() => selectService(service)}
                        className="rounded-2xl border bg-card p-5 text-left transition hover:border-primary hover:shadow-sm focus-visible:ring-2 focus-visible:ring-ring"
                      >
                        <span className="block font-semibold">
                          {service.name}
                        </span>
                        <span className="mt-2 flex items-center justify-between gap-3 text-sm">
                          <span className="text-muted-foreground">
                            {service.durationMinutes} min
                          </span>
                          <span className="font-semibold text-price">
                            {service.realdealsOnly
                              ? REALDEALS_NAME
                              : formatPrice(service.priceCents)}
                          </span>
                        </span>
                        {service.description ? (
                          <span className="mt-3 line-clamp-2 block text-xs text-muted-foreground">
                            {service.description}
                          </span>
                        ) : null}
                      </button>
                    ))}
                  </div>
                </div>
              ))}
            </div>
          ) : (
            <CatalogEmptyState
              onReset={() => {
                setCatalogQuery('')
                setCatalogCategoryId(null)
              }}
            />
          )}
        </div>
      ) : null}

      {step === STEPS.details ? (
        <form
          ref={customerFormRef}
          noValidate
          method="post"
          onSubmit={event => {
            event.preventDefault()
            if (needsRealdeals) return
            if (detailsStage === 'email') submitEmailStage()
            else submitIdentityStage()
          }}
          className="rounded-3xl border bg-card p-5 sm:p-8"
        >
          <Button
            type="button"
            variant="ghost"
            size="sm"
            onClick={() =>
              detailsStage === 'email'
                ? goToStep(STEPS.service)
                : setDetailsStage('email')
            }
            className="-ml-2"
          >
            <ChevronLeft className="size-4" />
            {detailsStage === 'email'
              ? 'Changer de prestation'
              : 'Changer d’adresse e-mail'}
          </Button>

          {canUseRealdeals ? (
            <label className="mt-4 flex min-h-11 cursor-pointer items-center gap-3 rounded-xl border p-3 text-sm font-medium">
              <input
                name="hasRealdeals"
                type="checkbox"
                className="size-5 accent-primary"
                checked={hasRealdeals}
                required={selectedService?.realdealsOnly}
                onChange={event => {
                  setRealdealsServiceId(event.target.checked ? serviceId : null)
                  setDate(minDate)
                  setViewStart(minDate)
                  setStartsAt('')
                  setNextSlotNotice(null)
                  customerChoseDayRef.current = false
                  autoSearchedServiceRef.current = null
                }}
              />
              J’ai un bon Realdeals
            </label>
          ) : null}

          {detailsStage === 'email' ? (
            <>
              <h2
                ref={stepHeadingRef}
                tabIndex={-1}
                className="mt-5 font-heading text-2xl font-bold focus:outline-none"
              >
                Votre adresse e-mail
              </h2>
              <p className="mt-1 text-sm text-muted-foreground">
                Elle suffit : si vous êtes déjà venu, nous retrouvons vos
                coordonnées et vous passez directement au choix du créneau.
                C’est aussi à cette adresse que part votre confirmation.
              </p>
              <FormField
                controlId="email"
                label="Adresse e-mail"
                className="mt-6"
                error={customerErrors.email}
                errorId="email-error"
              >
                <input
                  id="email"
                  name="email"
                  type="email"
                  inputMode="email"
                  value={customer.email}
                  onChange={event =>
                    updateCustomerField('email', event.target.value)
                  }
                  onBlur={() => validateCustomerOnBlur('email')}
                  autoComplete="email"
                  spellCheck={false}
                  aria-invalid={Boolean(customerErrors.email)}
                  aria-describedby={
                    customerErrors.email ? 'email-error' : undefined
                  }
                  className={fieldClass}
                />
              </FormField>
              <label className="sr-only" aria-hidden="true">
                Site web
                <input
                  name="website"
                  value={website}
                  onChange={event => setWebsite(event.target.value)}
                  tabIndex={-1}
                  autoComplete="off"
                />
              </label>
              <Button
                type="submit"
                size="lg"
                disabled={!hydrated || checkingEmail || needsRealdeals}
                className="mt-6 w-full"
              >
                {checkingEmail ? 'Vérification…' : 'Continuer'}
              </Button>
            </>
          ) : (
            <>
              <h2
                ref={stepHeadingRef}
                tabIndex={-1}
                className="mt-5 font-heading text-2xl font-bold focus:outline-none"
              >
                Vos coordonnées
              </h2>
              <p className="mt-1 text-sm text-muted-foreground">
                Première visite avec cette adresse : indiquez votre nom et votre
                numéro. Ils ne vous seront plus redemandés.
              </p>
              <div className="mt-6 grid gap-4 sm:grid-cols-2">
                <FormField
                  controlId="firstName"
                  label="Prénom"
                  error={customerErrors.firstName}
                  errorId="firstName-error"
                >
                  <input
                    id="firstName"
                    name="firstName"
                    value={customer.firstName}
                    onChange={event =>
                      updateCustomerField('firstName', event.target.value)
                    }
                    onBlur={() => validateCustomerOnBlur('firstName')}
                    maxLength={100}
                    autoComplete="given-name"
                    aria-invalid={Boolean(customerErrors.firstName)}
                    aria-describedby={
                      customerErrors.firstName ? 'firstName-error' : undefined
                    }
                    className={fieldClass}
                  />
                </FormField>
                <FormField
                  controlId="lastName"
                  label="Nom"
                  error={customerErrors.lastName}
                  errorId="lastName-error"
                >
                  <input
                    id="lastName"
                    name="lastName"
                    value={customer.lastName}
                    onChange={event =>
                      updateCustomerField('lastName', event.target.value)
                    }
                    onBlur={() => validateCustomerOnBlur('lastName')}
                    maxLength={100}
                    autoComplete="family-name"
                    aria-invalid={Boolean(customerErrors.lastName)}
                    aria-describedby={
                      customerErrors.lastName ? 'lastName-error' : undefined
                    }
                    className={fieldClass}
                  />
                </FormField>
                <FormField
                  controlId="phone"
                  label="Téléphone"
                  className="sm:col-span-2"
                  error={customerErrors.phone}
                  errorId="phone-error"
                >
                  {/* Le numéro se remet au format international en quittant le
                      champ : l'exemple du placeholder devient la règle, sans
                      qu'une phrase ait à l'expliquer. */}
                  <input
                    id="phone"
                    name="phone"
                    type="tel"
                    inputMode="tel"
                    value={customer.phone}
                    onChange={event =>
                      updateCustomerField('phone', event.target.value)
                    }
                    onBlur={() => {
                      updateCustomerField(
                        'phone',
                        formatPhoneForDisplay(customer.phone),
                      )
                      validateCustomerOnBlur('phone')
                    }}
                    autoComplete="tel"
                    placeholder="+41791234567"
                    aria-invalid={Boolean(customerErrors.phone)}
                    aria-describedby={
                      customerErrors.phone ? 'phone-error' : undefined
                    }
                    className={fieldClass}
                  />
                </FormField>
              </div>
              <Button
                type="submit"
                size="lg"
                disabled={!hydrated}
                className="mt-6 w-full"
              >
                Choisir mon créneau
              </Button>
            </>
          )}

          {result && !result.ok ? (
            <p
              className="mt-5 rounded-xl bg-destructive/10 p-4 text-sm text-destructive"
              role="alert"
            >
              {result.message}
            </p>
          ) : null}
        </form>
      ) : null}

      {step === STEPS.slot ? (
        <div className="rounded-3xl border bg-card p-5 sm:p-8">
          <Button
            type="button"
            variant="ghost"
            size="sm"
            onClick={() => goToStep(STEPS.details)}
            className="-ml-2"
          >
            <ChevronLeft className="size-4" /> Modifier mes coordonnées
          </Button>
          <h2
            ref={stepHeadingRef}
            tabIndex={-1}
            className="mt-5 font-heading text-2xl font-bold focus:outline-none"
          >
            Choisissez votre créneau
          </h2>
          {selectedService ? (
            <ServiceDetails
              service={selectedService}
              className="mt-4 rounded-xl border px-4 pt-0 [&>summary]:pt-1"
            />
          ) : null}

          {result?.reason === 'SLOT_CONFLICT' ? (
            <p
              className="mt-5 rounded-xl bg-destructive/10 p-4 text-sm text-destructive"
              role="alert"
            >
              {result.message}
            </p>
          ) : null}

          <Button
            type="button"
            variant="secondary"
            onClick={findNextSlot}
            disabled={searchingNext}
            className="mt-5 w-full sm:w-auto"
          >
            <Zap className="size-4 shrink-0" />
            {searchingNext ? 'Recherche…' : 'Prochain créneau disponible'}
          </Button>
          {nextSlotNotice ? (
            <p className="mt-2 text-sm text-muted-foreground" role="status">
              {nextSlotNotice}
            </p>
          ) : null}

          <WeekAvailabilityPicker
            announcement={calendarAnnouncement}
            availability={weekAvailability}
            date={date}
            loading={loadingSlots}
            maxDate={maxDate}
            minDate={minDate}
            onChangeWeek={goToWeek}
            onSelectDate={selectDate}
            onSelectSlot={slot => {
              setStartsAt(slot)
              setResult(null)
            }}
            ready={weekReady}
            startsAt={startsAt}
            viewStart={viewStart}
          />
          <Button
            type="button"
            size="lg"
            disabled={!startsAt}
            onClick={() => goToStep(STEPS.review)}
            className="mt-7 w-full"
          >
            {!startsAt
              ? 'Choisissez une heure pour continuer'
              : isOnRequestSlot
                ? 'Vérifier ma demande'
                : 'Vérifier ma réservation'}
          </Button>
        </div>
      ) : null}

      {step === STEPS.review && selectedService ? (
        <section className="rounded-3xl border bg-card p-5 sm:p-8">
          <Button
            type="button"
            variant="ghost"
            size="sm"
            onClick={() => goToStep(STEPS.slot)}
            className="-ml-2"
          >
            <ChevronLeft className="size-4" /> Changer de créneau
          </Button>
          <h2
            ref={stepHeadingRef}
            tabIndex={-1}
            className="mt-5 font-heading text-2xl font-bold focus:outline-none"
          >
            {isOnRequestSlot
              ? 'Vérifiez votre demande'
              : 'Vérifiez votre réservation'}
          </h2>
          <p className="mt-1 text-sm text-muted-foreground">
            Rien n’est encore créé. Relisez ces informations avant{' '}
            {isOnRequestSlot ? 'de l’envoyer' : 'la confirmation définitive'}.
          </p>
          {isOnRequestSlot ? (
            <div className="mt-5 rounded-xl border border-primary/25 bg-primary/5 p-4 text-sm">
              <p className="flex items-start gap-2">
                <Clock className="mt-0.5 size-4 shrink-0 text-primary" />
                <span>
                  <strong className="font-semibold">
                    Cette heure ne se réserve pas en ligne.
                  </strong>{' '}
                  Elle est trop proche : vous envoyez une demande, et{' '}
                  {contact.owner} vous répond par e-mail. Tant qu’elle n’a pas
                  répondu, vous n’avez pas de rendez-vous.
                </span>
              </p>
            </div>
          ) : null}

          <div className="mt-6 divide-y rounded-2xl border">
            <div className="flex items-start justify-between gap-4 p-4">
              <div>
                <p className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                  Prestation
                </p>
                <p className="mt-1 font-semibold">
                  {formatServiceLabel(
                    selectedService.name,
                    selectedService.categoryName,
                  )}
                </p>
                <p className="mt-1 text-sm text-muted-foreground">
                  {selectedService.durationMinutes} min ·{' '}
                  {hasRealdeals
                    ? REALDEALS_INSTRUCTION
                    : formatPrice(selectedService.priceCents)}
                </p>
              </div>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => goToStep(STEPS.service)}
                className="min-h-11 shrink-0 rounded-full"
              >
                <Pencil className="size-3.5" /> Modifier
              </Button>
            </div>
            <div className="flex items-start justify-between gap-4 p-4">
              <div>
                <p className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                  Créneau
                </p>
                <p className="mt-1 font-semibold">
                  {capitalizeFirst(formatAppointmentDate(new Date(startsAt)))}
                </p>
              </div>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => goToStep(STEPS.slot)}
                className="min-h-11 shrink-0 rounded-full"
              >
                <Pencil className="size-3.5" /> Modifier
              </Button>
            </div>
            <div className="flex items-start justify-between gap-4 p-4">
              <div className="min-w-0">
                <p className="flex items-center gap-1.5 text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                  <UserRound className="size-3.5" /> Coordonnées
                </p>
                {/* Une personne déjà connue n'a saisi que son adresse : son
                    nom et son numéro sont en base, jamais dans ce navigateur.
                    On affiche ce que l'on a, sans inventer une ligne vide. */}
                {customer.lastName ? (
                  <>
                    <p className="mt-1 font-semibold">
                      {customer.firstName} {customer.lastName}
                    </p>
                    <p className="mt-1 break-all text-sm text-muted-foreground">
                      {customer.email}
                    </p>
                    <p className="text-sm text-muted-foreground">
                      {customer.phone}
                    </p>
                  </>
                ) : (
                  <>
                    <p className="mt-1 font-semibold break-all">
                      {customer.email}
                    </p>
                    <p className="mt-1 text-sm text-muted-foreground">
                      Nous utilisons les coordonnées déjà enregistrées pour
                      cette adresse.
                    </p>
                  </>
                )}
              </div>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => goToStep(STEPS.details)}
                className="min-h-11 shrink-0 rounded-full"
              >
                <Pencil className="size-3.5" /> Modifier
              </Button>
            </div>
          </div>

          <FormField
            controlId="comment"
            label="Un mot pour Arzu"
            optional
            className="mt-5"
            error={customerErrors.comment}
            errorId="comment-error"
          >
            <textarea
              id="comment"
              name="comment"
              value={customer.comment}
              onChange={event =>
                updateCustomerField('comment', event.target.value)
              }
              onBlur={() => validateCustomerOnBlur('comment')}
              rows={3}
              maxLength={1000}
              aria-invalid={Boolean(customerErrors.comment)}
              aria-describedby={
                customerErrors.comment ? 'comment-error' : undefined
              }
              className={cn(fieldClass, 'py-3')}
            />
          </FormField>

          {selectedService.consentFormUrl ? (
            <ConsentFormNotice url={selectedService.consentFormUrl} />
          ) : null}

          {isOnRequestSlot ? (
            <p className="mt-5 flex items-start gap-2 rounded-xl border border-primary/25 bg-primary/5 p-4 text-sm">
              <Clock className="mt-0.5 size-4 shrink-0 text-primary" />
              <span>
                <strong className="font-semibold">
                  Si {contact.owner} accepte votre demande,
                </strong>{' '}
                les conditions d’annulation s’appliqueront alors au rendez-vous
                : toute annulation ou modification devra intervenir au moins{' '}
                {customerChangeCutoffLabel} avant l’heure prévue. Passé ce
                délai, la séance est due à 100 %.
              </span>
            </p>
          ) : (
            <CancellationPolicy
              className="mt-5"
              cutoffLabel={customerChangeCutoffLabel}
            />
          )}

          {/* L'accord se donne ici, à la dernière étape : c'est le seul écran
              que tout le monde traverse, qu'un client existe déjà ou non. */}
          <label className="mt-5 flex items-start gap-3 text-sm">
            <input
              name="consent"
              type="checkbox"
              checked={customer.consent}
              onChange={event =>
                updateCustomerField('consent', event.target.checked)
              }
              onBlur={() => validateCustomerOnBlur('consent')}
              aria-invalid={Boolean(customerErrors.consent)}
              aria-describedby={
                customerErrors.consent ? 'consent-error' : undefined
              }
              className="mt-1 size-4"
            />
            <span>
              J’accepte que mes données soient utilisées pour gérer{' '}
              {isOnRequestSlot
                ? 'ma demande et, si elle est acceptée, mon rendez-vous'
                : 'mon rendez-vous'}
              , conformément à la{' '}
              <a href="/politique-de-confidentialite" className="underline">
                politique de confidentialité
              </a>{' '}
              et aux{' '}
              <a href="/conditions-generales" className="underline">
                conditions générales
              </a>
              .
            </span>
          </label>
          {customerErrors.consent ? (
            <p
              id="consent-error"
              className="mt-2 text-xs text-destructive"
              role="alert"
            >
              {customerErrors.consent}
            </p>
          ) : null}

          {(result && !result.ok) || (requestResult && !requestResult.ok) ? (
            <p
              className="mt-5 rounded-xl bg-destructive/10 p-4 text-sm text-destructive"
              role="alert"
            >
              {result && !result.ok ? result.message : requestResult?.message}
            </p>
          ) : null}
          <Button
            type="button"
            size="lg"
            onClick={confirmBooking}
            disabled={submitting}
            className="mt-6 w-full"
          >
            {isOnRequestSlot
              ? submitting
                ? 'Envoi de la demande…'
                : 'Envoyer ma demande'
              : submitting
                ? 'Création du rendez-vous…'
                : 'Confirmer et créer le rendez-vous'}
          </Button>
        </section>
      ) : null}
    </section>
  )
}
