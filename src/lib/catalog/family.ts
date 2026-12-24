import type { CatalogCategory } from './types.ts'

type Family = Pick<CatalogCategory, 'id' | 'slug'> & {
  services: { slug: string }[]
}

/**
 * L'adresse d'une famille de soins. Un catalogue lu avant l'ajout de `slug`
 * (instantané, API pas encore à jour pendant une mise en ligne) la porte dans
 * son identifiant.
 */
export const familySlug = (family: Pick<Family, 'id' | 'slug'>): string =>
  family.slug ?? family.id.replace(/^category-/, '')

/** Une famille d'un seul soin n'a pas de page : celle du soin dit déjà tout. */
export const hasFamilyPage = (family: Family): boolean =>
  family.services.length > 1 &&
  !family.services.some(service => service.slug === familySlug(family))

export const familyPath = (family: Pick<Family, 'id' | 'slug'>): string =>
  `/prestations/${familySlug(family)}`

/** Où mène le nom d'une famille : sa page, ou celle de son unique soin. */
export const familyHref = (family: Family): string =>
  hasFamilyPage(family)
    ? familyPath(family)
    : family.services[0]
      ? `/prestations/${family.services[0].slug}`
      : '/prestations'
