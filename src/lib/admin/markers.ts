/** Ce qu'Arzu doit savoir avant un rendez-vous (voir `AdminController::MARKERS`). */
export interface AppointmentMarkers {
  allergies: boolean
  /** Un mot laissé en réservant. */
  comment: boolean
  consentForm: boolean
  /** Le premier rendez-vous connu du site, pas forcément la première venue. */
  firstVisit: boolean
  /** Visites manquées, sans compter celle-ci. */
  absences: number
  /** Préférences ou note de la fiche. */
  notes: boolean
}

export type MarkerKey = keyof AppointmentMarkers

/** Dans l'ordre d'importance : l'agenda n'a pas toujours la place de tout montrer. */
export const describeMarkers = (
  markers: AppointmentMarkers,
): { key: MarkerKey; label: string }[] => {
  const all: { key: MarkerKey; label: string }[] = [
    { key: 'allergies', label: 'Allergies' },
    { key: 'consentForm', label: 'Formulaire à signer' },
    { key: 'firstVisit', label: '1er rendez-vous' },
    {
      key: 'absences',
      label: `${markers.absences} absence${markers.absences > 1 ? 's' : ''}`,
    },
    { key: 'comment', label: 'Remarque' },
    { key: 'notes', label: 'Note' },
  ]
  return all.filter(({ key }) => markers[key])
}
