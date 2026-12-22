interface OpeningDay {
  day: string
  ranges: { start: string; end: string }[]
}

export interface OpeningLine {
  label: string
  /** Vide : fermé. */
  hours: string[]
}

/**
 * Les horaires comme on les dit : chaque jour ouvert, puis les jours fermés
 * consécutifs réunis (« Mercredi à dimanche »).
 */
export const summarizeOpeningHours = (days: OpeningDay[]): OpeningLine[] => {
  const lines: (OpeningLine & { first: string })[] = []
  for (const { day, ranges } of days) {
    const previous = lines.at(-1)
    if (ranges.length === 0 && previous?.hours.length === 0) {
      previous.label = `${previous.first} à ${day.toLowerCase()}`
      continue
    }
    lines.push({
      first: day,
      label: day,
      hours: ranges.map(range => `${range.start} – ${range.end}`),
    })
  }
  return lines.map(({ label, hours }) => ({ label, hours }))
}
