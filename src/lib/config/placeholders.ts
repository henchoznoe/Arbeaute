/**
 * Photos d'attente restantes, en attendant celles d'Arzu.
 *
 * **Ce fichier est fait pour disparaître.** Le jour où les photos de l'institut
 * arrivent, elles sont téléversées comme le reste des visuels, depuis
 * l'administration, et il ne reste plus qu'à supprimer ce module et ses deux
 * usages.
 *
 * Les images restent distantes plutôt que copiées dans `public/`, pour ne pas
 * alourdir le site de photos destinées à disparaître. Les visuels des
 * prestations, eux, ne sont **pas** concernés : ils sont envoyés depuis
 * l'administration.
 */

export interface Placeholder {
  alt: string
  src: string
}

const unsplash = (id: string, width = 1600): string =>
  `https://images.unsplash.com/photo-${id}?auto=format&fit=crop&w=${width}&q=70`

/** L'institut, sur la page « L'institut ». */
export const institutePlaceholders: Placeholder[] = [
  {
    alt: 'Table de soin préparée',
    src: unsplash('1570172619644-dfd03ed5d881', 1200),
  },
  {
    alt: 'Détail de produits de soin',
    src: unsplash('1596178065887-1198b6148b2b', 1200),
  },
  {
    alt: 'Espace d’accueil de l’institut',
    src: unsplash('1487412720507-e7ab37603c6f', 1200),
  },
]

/** Le bandeau de la page de contact. */
export const contactPlaceholder: Placeholder = {
  alt: 'Devanture d’un institut de beauté',
  src: unsplash('1521590832167-7bcbfaa6381f', 1400),
}
