import { describe, expect, it } from 'vitest'
import {
  createCatalogPriceRange,
  createLocalBusinessJsonLd,
  createPageMetadata,
} from '@/lib/config/seo'

/** Port de `tests/quality/seo.test.ts`, au format `meta` de React Router. */
describe('métadonnées des pages publiques', () => {
  const meta = createPageMetadata({
    title: 'Nos prestations',
    description: 'Toutes les prestations de l’institut.',
    path: '/prestations/',
  })

  it('applique le gabarit au titre, pas aux titres de partage', () => {
    expect(meta).toContainEqual({ title: 'Nos prestations | Arbeauté' })
    expect(meta).toContainEqual({
      property: 'og:title',
      content: 'Nos prestations',
    })
  })

  it('désigne toujours l’adresse canonique avec www, sans slash final', () => {
    expect(meta).toContainEqual({
      tagName: 'link',
      rel: 'canonical',
      href: 'https://www.arbeaute-bulle.ch/prestations',
    })
  })

  it('conserve une image de partage absolue sur les pages enfants', () => {
    expect(meta).toContainEqual({
      property: 'og:image',
      content: 'https://www.arbeaute-bulle.ch/og.png',
    })
  })

  it('désindexe une page privée', () => {
    expect(
      createPageMetadata({
        title: 'Mes rendez-vous',
        description: 'Espace client',
        path: '/mes-rendez-vous',
        index: false,
      }),
    ).toContainEqual({ name: 'robots', content: 'noindex, nofollow' })
  })
})

describe('fiche de l’institut', () => {
  it('reprend les horaires réels et la fourchette de prix', () => {
    const business = createLocalBusinessJsonLd(
      [{ day: 'Lundi', ranges: [{ start: '08:00', end: '11:30' }] }],
      createCatalogPriceRange([3000, 125_000]),
    )
    expect(business.openingHoursSpecification).toEqual([
      {
        '@type': 'OpeningHoursSpecification',
        dayOfWeek: 'https://schema.org/Monday',
        opens: '08:00',
        closes: '11:30',
      },
    ])
    expect(business.priceRange).toBe("30\u00a0CHF–1'250\u00a0CHF")
  })
})
