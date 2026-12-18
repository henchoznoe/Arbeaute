/**
 * Identité du site. Reprise de `lib/config/site.ts` de la version Next.js ;
 * le reste (contact, horaires, réseaux) arrivera avec les pages publiques.
 *
 * `www` est l'adresse canonique depuis le premier jour : Google l'a indexée
 * ainsi, et le domaine nu redirige vers elle. En changer à la migration
 * reviendrait à faire déménager chaque page dans les résultats de recherche.
 */
export const siteConfig = {
  name: 'Arbeauté',
  url: 'https://www.arbeaute-bulle.ch',
  locale: 'fr_CH',
  language: 'fr-CH',
  themeColor: '#faf7f2',
} as const
