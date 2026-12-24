/**
 * Les avis de la fiche Google, relevés à la main le 25.12.2026 : 4,9 sur 5 et
 * 109 avis. « Plus de 100 » reste vrai quand il en arrive d'autres ; la note
 * est à revoir de temps en temps.
 *
 * Jamais dans les données structurées : Google n'admet pas les étoiles qu'un
 * commerce se donne sur son propre site.
 */
export const googleReviews: {
  rating: string
  countLabel: string
  quotes: { author: string; text: string }[]
} = {
  rating: '4,9',
  countLabel: 'plus de 100 avis',
  // Mot pour mot, avec le prénom et l'initiale. Vide, seule la note s'affiche.
  quotes: [],
}
