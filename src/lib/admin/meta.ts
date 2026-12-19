/**
 * Titre et consignes d'un écran de l'administration : jamais indexé, comme
 * le `robots` du layout admin de la version Next.js.
 */
export const adminMeta = (title?: string) => [
  { title: title ? `${title} | Arbeauté Admin` : 'Administration' },
  { name: 'robots', content: 'noindex, nofollow' },
]
