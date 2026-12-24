import { describe, expect, it } from 'vitest'
import catalog from '@/content/catalog.snapshot.json'
import { familyHref, familySlug, hasFamilyPage } from '@/lib/catalog/family'
import { familyContent } from '@/lib/catalog/family-content.server'
import {
  createFamilyJsonLd,
  findFamilyBySlug,
} from '@/lib/catalog/service-page'
import type { CatalogCategory } from '@/lib/catalog/types'

const categories = catalog.categories as CatalogCategory[]

describe('pages de famille', () => {
  it('a un texte pour chaque famille du catalogue, et aucun de trop', () => {
    expect(Object.keys(familyContent).sort()).toEqual(
      categories.filter(hasFamilyPage).map(familySlug).sort(),
    )
  })

  it('garde titres et descriptions assez courts pour Google', () => {
    for (const { title, description } of Object.values(familyContent)) {
      expect(`${title} | Arbeauté`.length, title).toBeLessThanOrEqual(65)
      expect(description.length, title).toBeLessThanOrEqual(160)
      expect(title).toContain('à Bulle')
    }
  })

  it('mène à la famille, ou à son unique soin', () => {
    const family = (count: number) => ({
      id: 'category-epilation-laser',
      services: Array.from({ length: count }, (_, index) => ({
        slug: `soin-${index}`,
      })),
    })
    // Sans `slug` : catalogue lu avant la mise à jour de l'API.
    expect(familyHref(family(2))).toBe('/prestations/epilation-laser')
    expect(familyHref(family(1))).toBe('/prestations/soin-0')
    expect(familyHref(family(0))).toBe('/prestations')
  })

  it('décrit la famille et sa fourchette de prix aux moteurs', () => {
    const family = findFamilyBySlug(categories, 'epilation-laser')
    expect(family).not.toBeNull()
    const [service, trail] = createFamilyJsonLd(family as CatalogCategory)
    expect(service).toMatchObject({
      offers: { '@type': 'AggregateOffer', priceCurrency: 'CHF' },
    })
    expect(trail).toMatchObject({
      itemListElement: [{}, {}, { position: 3, name: 'Épilation laser' }],
    })
    expect(findFamilyBySlug(categories, 'epilation-dielectrique')).toBeNull()
  })
})
