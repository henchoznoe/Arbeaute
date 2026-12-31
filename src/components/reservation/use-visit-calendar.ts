import {
  useEffect,
  useEffectEvent,
  useRef,
  useState,
  useTransition,
} from 'react'
import {
  getNextPublicAvailableSlot,
  getPublicWeekAvailability,
  type VisitTimings,
} from '@/lib/actions/reservation'
import { track } from '@/lib/analytics'
import type { DayAvailability } from '@/lib/reservation/availability'
import {
  availabilityStateLabels,
  clampDateKey,
  formatCalendarDate,
  formatCalendarPeriod,
  SEARCH_UNREACHABLE,
} from '@/lib/reservation/calendar-view'
import { addLocalDays, getLocalDateKey } from '@/lib/reservation/time'
import {
  hasCompleteWeek,
  mergeAvailability,
  weekDateKeys,
} from '@/lib/reservation/week-cache'

const nothingFreeNotice = ({ services }: Record<string, string>): string =>
  services?.includes(',')
    ? 'Rien d’assez long pour ces soins à la suite. Retirez un soin et prenez-le à une autre date, ou appelez Arzu.'
    : 'Rien de libre ces prochains mois pour ce soin. Appelez Arzu, il reste peut-être une solution.'

const SLOT_GONE =
  'L’heure que vous aviez choisie n’est plus libre. Choisissez-en une autre.'

interface CalendarCache {
  key: string
  days: Record<string, DayAvailability>
  visit: VisitTimings | null
}

const emptyCache = (key: string): CalendarCache => ({
  key,
  days: {},
  visit: null,
})

/** Le calendrier du parcours de réservation, pour les soins d'une date. */
export const useVisitCalendar = ({
  params,
  serviceSlug,
  active,
  minDate,
  maxDate,
  startsAt,
  initialStartsAt = '',
  onStartsAtChange,
}: {
  /** Voir `availabilityParams`. */
  params: Record<string, string>
  /** Le premier soin, pour savoir lesquels manquent de place. */
  serviceSlug?: string
  /** Rien ne se charge tant que le calendrier n'est pas à l'écran. */
  active: boolean
  minDate: string
  maxDate: string
  startsAt: string
  /** Une réservation reprise : le calendrier s'ouvre sur ce jour. */
  initialStartsAt?: string
  /** `offsets` vient de la réponse qui a donné ou confirmé cette heure. */
  onStartsAtChange: (startsAt: string, offsets: number[]) => void
}) => {
  // `params` change d'identité à chaque rendu ; son texte, non.
  const availabilityKey = JSON.stringify(params)
  const [initialDate] = useState(() =>
    initialStartsAt ? getLocalDateKey(new Date(initialStartsAt)) : minDate,
  )
  const [date, setDate] = useState(initialDate)
  const [weekAvailability, setWeekAvailability] = useState<
    Record<string, DayAvailability>
  >({})
  const [visitTimings, setVisitTimings] = useState<VisitTimings | null>(null)
  // Les soins font partie de l'identité du cache : en changer change les
  // durées, donc les créneaux. Le remplacer n'attend pas un rendu : aucune image
  // n'affiche les heures du choix précédent, et une réponse partie avant ne
  // retrouve plus son cache, même si l'on revient aux mêmes soins.
  const cacheRef = useRef(emptyCache(''))
  // Compté dans la clé pour que `reset` recharge toujours, même sans autre choix.
  const [resetCount, setResetCount] = useState(0)
  const cacheKey = `${resetCount}:${availabilityKey}`
  const [loadingSlots, startSlotsTransition] = useTransition()
  const [searchingNext, startNextTransition] = useTransition()
  // La dernière lecture est restée sans réponse ; `retries` la relance.
  const [failed, setFailed] = useState(false)
  const [retries, setRetries] = useState(0)
  const [nextSlotNotice, setNextSlotNotice] = useState<string | null>(null)
  const [announcement, setAnnouncement] = useState('')
  const pendingSlotRef = useRef<{ dateKey: string; startsAt: string } | null>(
    null,
  )
  // Le tunnel ne se place tout seul sur un jour ouvert que tant que personne
  // n'a rien choisi elle-même : dès qu'elle touche au calendrier, elle décide.
  const customerChoseDayRef = useRef(false)
  // Avance à chaque geste sur le calendrier : une recherche lancée avant ne doit
  // plus rien déplacer.
  const gestureRef = useRef(0)
  const autoSearchedKeyRef = useRef<string | null>(null)
  const lastCompleteWeekStart = addLocalDays(maxDate, -6)
  const maxViewStart =
    lastCompleteWeekStart < minDate ? minDate : lastCompleteWeekStart
  // Bornée à la lecture : d'une date à l'autre, un bon change la dernière semaine.
  const [wantedViewStart, setViewStart] = useState(initialDate)
  const viewStart = clampDateKey(wantedViewStart, minDate, maxViewStart)
  // L'heure choisie décide de tout l'écran de vérification : réserver, ou
  // demander. Elle se relit dans la semaine chargée, jamais dans un état à part
  // qui pourrait se désynchroniser du calendrier.
  const isOnRequestSlot =
    weekAvailability[date]?.slots.find(slot => slot.startsAt === startsAt)
      ?.state === 'ON_REQUEST'

  /** Rend le numéro du geste, pour reconnaître plus tard qu'il est le dernier. */
  const startGesture = () => {
    pendingSlotRef.current = null
    gestureRef.current += 1
    return gestureRef.current
  }

  /**
   * Repartir du premier jour, ou de celui de `around`. À appeler chaque fois que
   * les soins, les bons ou la date en cours changent : une recherche encore en
   * route poserait sinon l'heure du choix d'avant. L'heure est effacée ; pour en
   * remettre une, la poser juste après.
   */
  const reset = (around = '') => {
    const dateKey = around ? getLocalDateKey(new Date(around)) : minDate
    startGesture()
    cacheRef.current = emptyCache('')
    setResetCount(count => count + 1)
    customerChoseDayRef.current = false
    autoSearchedKeyRef.current = null
    setDate(dateKey)
    // Un jour déjà à l'écran ne fait pas bouger la semaine.
    setViewStart(
      around && weekDateKeys(viewStart).includes(dateKey) ? viewStart : dateKey,
    )
    onStartsAtChange('', [])
    setNextSlotNotice(null)
    setAnnouncement('')
  }

  const goToWeek = (amount: number) => {
    startGesture()
    // En feuilletant, on tombe sur le premier jour libre de la semaine, mais on
    // ne saute jamais plus loin tout seul.
    customerChoseDayRef.current = false
    autoSearchedKeyRef.current = availabilityKey
    const next = clampDateKey(
      addLocalDays(viewStart, amount),
      minDate,
      maxViewStart,
    )
    setViewStart(next)
    setDate(
      weekDateKeys(next).find(
        dateKey => (weekAvailability[dateKey]?.slots.length ?? 0) > 0,
      ) ?? next,
    )
    onStartsAtChange('', [])
    setNextSlotNotice(null)
    setAnnouncement(
      `Période du ${formatCalendarPeriod(next, addLocalDays(next, 6))} affichée.`,
    )
  }

  const selectDate = (dateKey: string) => {
    startGesture()
    customerChoseDayRef.current = true
    setDate(dateKey)
    onStartsAtChange('', [])
    setNextSlotNotice(null)
    const state = weekAvailability[dateKey]?.state
    setAnnouncement(
      `${formatCalendarDate(dateKey)} sélectionné${
        state ? ` : ${availabilityStateLabels[state].toLowerCase()}` : ''
      }.`,
    )
  }

  // L'heure a pu changer pendant le chargement : c'est la dernière qui compte.
  const keepSlotIfFree = useEffectEvent(
    (
      loaded: Record<string, DayAvailability>,
      visit: VisitTimings | null,
      pendingStartsAt?: string,
    ) => {
      const candidate = pendingStartsAt ?? startsAt
      const stillAvailable = Object.values(loaded).some(day =>
        day.slots.some(slot => slot.startsAt === candidate),
      )
      if (stillAvailable) onStartsAtChange(candidate, visit?.offsets ?? [])
      else {
        onStartsAtChange('', [])
        if (candidate) setNextSlotNotice(SLOT_GONE)
      }
    },
  )

  // Le jour affiché reste s'il a encore des heures ; sinon, le premier de la
  // semaine affichée qui en a. La fenêtre chargée en contient trois : ouvrir sur
  // un jour de la semaine précédente serait incompréhensible.
  const openFreeDay = useEffectEvent(
    (loaded: Record<string, DayAvailability>): boolean => {
      const isFree = (dateKey: string) =>
        (loaded[dateKey]?.slots.length ?? 0) > 0
      const openDay = isFree(date) ? date : weekDateKeys(viewStart).find(isFree)
      if (openDay) setDate(openDay)
      return Boolean(openDay)
    },
  )

  const reportNothingFree = useEffectEvent(() =>
    track('aucune_heure_libre', { soin: serviceSlug }),
  )

  // Le serveur renvoie trois semaines pour le prix d'une : la semaine voisine
  // s'affiche donc sans attendre, et une requête de rafraîchissement part en
  // arrière-plan pour cette semaine-là. Le chargement visible n'apparaît que
  // lorsque la semaine demandée est réellement inconnue.
  // biome-ignore lint/correctness/useExhaustiveDependencies: `retries` force la relecture.
  useEffect(() => {
    if (!active) {
      // Avancer dans le parcours est aussi un choix.
      pendingSlotRef.current = null
      gestureRef.current += 1
      return
    }
    let left = false
    if (cacheRef.current.key !== cacheKey) {
      cacheRef.current = emptyCache(cacheKey)
      setWeekAvailability({})
      setVisitTimings(null)
      setFailed(false)
    }
    const cache = cacheRef.current
    const requested: Record<string, string> = JSON.parse(availabilityKey)

    // Le cache se lit dans une référence et non dans l'état : le remettre dans
    // les dépendances relancerait une requête à chaque réponse reçue.
    const known = hasCompleteWeek(cache.days, viewStart)
    const run = async () => {
      const gesture = gestureRef.current
      const answer = await getPublicWeekAvailability(requested, viewStart)
      // Une réponse arrivée après un changement de soin ne doit rien écrire :
      // elle décrit un autre choix.
      if (cacheRef.current !== cache) return
      if (!answer) {
        // L'heure choisie reste : la réservation la revérifie de toute façon.
        setFailed(true)
        return
      }
      const { days: loaded, visit } = answer
      setFailed(false)
      cache.days = mergeAvailability(cache.days, loaded)
      setWeekAvailability(cache.days)
      // Un rafraîchissement sans réponse n'efface pas les durées déjà connues.
      if (visit) {
        cache.visit = visit
        setVisitTimings(visit)
      }
      // Une autre semaine ou une autre étape est à l'écran : ce qui est chargé
      // sert encore, mais ne décide plus de l'heure.
      if (left) return
      const pending = pendingSlotRef.current
      pendingSlotRef.current = null
      keepSlotIfFree(loaded, visit, pending?.startsAt)

      // Sans préférence de date, il ne faut pas avoir à chercher : le
      // tunnel s'ouvre sur le premier jour qui a des heures libres, au lieu de
      // lui annoncer « L'institut est fermé ce jour-là ».
      if (
        customerChoseDayRef.current ||
        pending ||
        gesture !== gestureRef.current ||
        openFreeDay(loaded)
      )
        return

      // Semaine entièrement fermée ou pleine : on va chercher la suivante, une
      // seule fois par choix de soins pour ne pas enchaîner les appels.
      if (autoSearchedKeyRef.current === availabilityKey) return

      const found = await getNextPublicAvailableSlot(requested, viewStart)
      if (left || gesture !== gestureRef.current) return
      if (found === undefined) {
        setNextSlotNotice(SEARCH_UNREACHABLE)
        return
      }
      autoSearchedKeyRef.current = availabilityKey
      if (!found) {
        setNextSlotNotice(nothingFreeNotice(requested))
        reportNothingFree()
        return
      }

      setNextSlotNotice(
        `Voici le premier jour libre : ${formatCalendarDate(found.dateKey)}.`,
      )
      setDate(found.dateKey)
      setViewStart(found.dateKey)
    }

    // Semaine déjà connue : elle est à l'écran, la requête ne fait que la
    // rafraîchir et ne doit donc rien griser. Semaine inconnue : la transition
    // signale l'attente.
    if (known) void run()
    else startSlotsTransition(run)
    return () => {
      left = true
    }
  }, [active, availabilityKey, cacheKey, viewStart, retries])

  const selectSlot = (slot: string) => {
    startGesture()
    setNextSlotNotice(current => (current === SLOT_GONE ? null : current))
    onStartsAtChange(slot, cacheRef.current.visit?.offsets ?? [])
  }

  const findNextSlot = () => {
    const cache = cacheRef.current
    const gesture = startGesture()
    setNextSlotNotice(null)
    startNextTransition(async () => {
      const found = await getNextPublicAvailableSlot(params, date)
      if (cacheRef.current !== cache || gesture !== gestureRef.current) return
      if (found === undefined) {
        setNextSlotNotice(SEARCH_UNREACHABLE)
        return
      }
      if (!found) {
        setNextSlotNotice(nothingFreeNotice(params))
        track('aucune_heure_libre', { soin: serviceSlug })
        return
      }

      setDate(found.dateKey)
      const foundNotice = `Prochaine heure libre : ${formatCalendarDate(
        found.dateKey,
      )} à ${found.slot.label}.`
      setNextSlotNotice(foundNotice)
      if (
        found.dateKey >= viewStart &&
        found.dateKey <= addLocalDays(viewStart, 6)
      ) {
        selectSlot(found.slot.startsAt)
        return
      }

      // La semaine change : le créneau sera sélectionné une fois chargée, et
      // celui d'avant ne doit pas pouvoir partir à sa place.
      onStartsAtChange('', [])
      pendingSlotRef.current = {
        dateKey: found.dateKey,
        startsAt: found.slot.startsAt,
      }
      setViewStart(found.dateKey)
    })
  }

  return {
    isOnRequestSlot,
    nextSlotNotice,
    reset,
    visitTimings,
    pickerProps: {
      announcement,
      availability: weekAvailability,
      date,
      findingNext: searchingNext,
      loading: loadingSlots,
      maxDate,
      minDate,
      onChangeWeek: goToWeek,
      onFindNext: findNextSlot,
      onSelectDate: selectDate,
      onSelectSlot: selectSlot,
      onRetry: failed ? () => setRetries(count => count + 1) : undefined,
      ready: hasCompleteWeek(weekAvailability, viewStart),
      startsAt,
      viewStart,
    },
  }
}
