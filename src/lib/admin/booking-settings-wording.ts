/**
 * Phrases d’exemple des règles de réservation.
 *
 * Chaque réglage est expliqué par ce qu’il produit concrètement, avec la valeur
 * réellement enregistrée : « 12 heures » ne dit rien à Arzu, « quelqu'un qui
 * regarde le site à 8 h ne peut rien prendre avant 20 h » se comprend tout de
 * suite. Les phrases ne prétendent jamais calculer un jour de la semaine, que
 * seul le moteur de disponibilité sait établir.
 */

const plural = (
  value: number,
  singular: string,
  pluralForm = `${singular}s`,
): string => `${value} ${value > 1 ? pluralForm : singular}`

export const describeBookingNotice = (hours: number): string => {
  if (hours === 0)
    return 'Aucun délai : une heure qui commence dans quelques minutes peut encore être réservée.'
  if (hours < 24)
    return `Avec ${plural(hours, 'heure')}, quelqu’un qui regarde le site à 8 h du matin ne peut rien prendre avant ${(8 + hours) % 24} h le ${8 + hours < 24 ? 'jour même' : 'lendemain'}.`

  const days = Math.round(hours / 24)
  return `Avec ${plural(hours, 'heure')}, soit environ ${plural(days, 'jour')}, les heures des ${plural(days, 'prochain jour', 'prochains jours')} ne se réservent plus en ligne.`
}

export const describeBookingHorizon = (months: number): string =>
  `Le calendrier s’arrête après ${plural(months, 'mois', 'mois')}. Au-delà, plus aucune date ne s’affiche et il faut vous appeler.`

export const describeSlotInterval = (minutes: number): string => {
  const first = 9 * 60
  const times = [0, 1, 2]
    .map(step => {
      const total = first + step * minutes
      return `${Math.floor(total / 60)} h ${(total % 60).toString().padStart(2, '0')}`
    })
    .join(', ')
  return `Les heures proposées seront ${times}, et ainsi de suite.`
}

export const formatSlotIntervalLabel = (minutes: number): string =>
  minutes === 60 ? 'Toutes les heures' : `Toutes les ${minutes} minutes`

export const describeLateRequests = (
  enabled: boolean,
  noticeHours: number,
  floorHours: number,
): string => {
  if (!enabled)
    return 'Sans cette option, une journée dont les heures libres sont trop proches s’affiche comme complète.'
  // Un plancher qui rattrape le délai de réservation ne laisse aucune heure
  // entre les deux : le dire vaut mieux qu'un réglage sans effet visible.
  if (floorHours >= noticeHours)
    return `Aucune heure ne sera proposée sur demande : il faut un délai plus court que ${plural(noticeHours, 'heure')}, celui de la réservation en ligne.`

  const window = floorHours
    ? `entre ${plural(floorHours, 'heure')} et ${plural(noticeHours, 'heure')}`
    : `moins de ${plural(noticeHours, 'heure')}`
  return `Une heure encore libre ${window} avant le soin s’affiche « sur demande ». Vous recevez la demande et vous décidez.`
}

export const describeLateRequestFloor = (hours: number): string => {
  if (hours === 0)
    return 'Aucun délai : une demande peut vous arriver pour une heure qui commence dans quelques minutes.'
  return hours === 1
    ? 'Dans la dernière heure avant le soin, plus personne ne peut demander.'
    : `Dans les ${hours} dernières heures avant le soin, plus personne ne peut demander.`
}
