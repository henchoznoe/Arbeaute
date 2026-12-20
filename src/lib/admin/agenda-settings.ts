/** Lundi d'abord, dimanche en dernier : l'ordre dans lequel l'agenda se lit. */
export const AGENDA_DAY_ORDER = [1, 2, 3, 4, 5, 6, 0] as const

export const AGENDA_DAY_LABELS: Record<number, string> = {
  1: 'Lundi',
  2: 'Mardi',
  3: 'Mercredi',
  4: 'Jeudi',
  5: 'Vendredi',
  6: 'Samedi',
  0: 'Dimanche',
}

/** Les espacements que l'API accepte (`AdminSettings::SLOT_INTERVAL_OPTIONS`). */
export const SLOT_INTERVAL_OPTIONS = [5, 10, 15, 20, 30, 60] as const
