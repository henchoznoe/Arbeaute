/**
 * Mises en forme partagées par le site public, l'administration et les e-mails.
 *
 * Elles existent pour qu'une même donnée ne s'écrive pas de deux façons selon
 * l'écran : un prix affiché « 30 CHF » ici et « 30.00 CHF » là suffit à faire
 * douter quelqu'un qui n'a pas les repères pour distinguer une coquille d'une
 * vraie erreur.
 */

/**
 * Met une majuscule à la première lettre, et à elle seule.
 *
 * Remplace la classe CSS `capitalize`, qui met une majuscule à *chaque* mot :
 * appliquée à une phrase elle produisait « Créneau À Choisir », et appliquée à
 * une date « Lundi, 17 Août 2026 ».
 */
export const capitalizeFirst = (text: string): string =>
  text.charAt(0).toUpperCase() + text.slice(1)

/**
 * « 30 CHF », « 1'250 CHF », « 75.50 CHF ».
 *
 * Le formateur monétaire `fr-CH` sépare les décimales par un point, là où le
 * formateur numérique met une virgule : un prix de 75.50 s'affichait « 75,5 CHF »,
 * qui n'est ni une somme suisse ni même un prix. Les francs entiers restent
 * sans décimale, les autres en portent exactement deux.
 */
export const formatPrice = (priceCents: number): string => {
  // Node et Chromium n'emploient pas toujours le même séparateur `fr-CH`
  // (apostrophe ASCII, typographique ou espace fine). Une chaîne construite
  // explicitement évite une régénération du tunnel lors de l'hydratation.
  const absoluteCents = Math.abs(Math.trunc(priceCents))
  const francs = Math.floor(absoluteCents / 100)
    .toString()
    .replace(/\B(?=(\d{3})+(?!\d))/g, "'")
  const centimes = absoluteCents % 100
  return `${priceCents < 0 ? '-' : ''}${francs}${centimes ? `.${centimes.toString().padStart(2, '0')}` : ''}\u00a0CHF`
}

const counts = new Intl.NumberFormat('fr-CH')

export const formatCount = (value: number): string => counts.format(value)

const contrastRatios = new Intl.NumberFormat('fr-CH', {
  minimumFractionDigits: 1,
  maximumFractionDigits: 1,
})

/** « 4,6:1 » : le contraste d'une couleur de groupe, affiché sous le sélecteur. */
export const formatContrastRatio = (ratio: number): string =>
  `${contrastRatios.format(ratio)}:1`
