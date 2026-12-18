import { describe, expect, it } from 'vitest'
import {
  buildServiceMetaDescription,
  findServiceBySlug,
} from '@/lib/catalog/service-page'

describe('findServiceBySlug', () => {
  const service = (id: string, slug: string) => ({
    id,
    slug,
    name: slug,
    description: null,
    preparationAdvice: null,
    contraindications: null,
    expectedResults: null,
    aftercareAdvice: null,
    faqQuestion1: null,
    faqAnswer1: null,
    faqQuestion2: null,
    faqAnswer2: null,
    faqQuestion3: null,
    faqAnswer3: null,
    durationMinutes: 30,
    priceCents: 5000,
    priceNote: null,
    imageUrl: null,
    imageDisplayMode: 'COVER' as const,
    consentFormUrl: null,
    isBookable: true,
  })
  const categories = [
    {
      id: 'visage',
      name: 'Visage',
      description: null,
      color: '#d99086',
      services: [service('a', 'soin-eclat'), service('b', 'peeling')],
    },
  ]

  it('retrouve le soin, son groupe et les autres soins du groupe', () => {
    const found = findServiceBySlug(categories, 'peeling')
    expect(found?.service.id).toBe('b')
    expect(found?.category).toEqual({
      id: 'visage',
      name: 'Visage',
      color: '#d99086',
    })
    expect(found?.siblings.map(item => item.id)).toEqual(['a'])
  })

  it('ne trouve rien pour une adresse inconnue', () => {
    expect(findServiceBySlug(categories, 'inconnu')).toBeNull()
  })
})

describe('buildServiceMetaDescription', () => {
  it('rend les soins homonymes distincts grâce à leur groupe', () => {
    const description = 'Un soin ciblé pour votre peau.'
    const base = {
      serviceName: 'Visage',
      description,
      durationMinutes: 45,
      priceCents: 10_000,
      priceNote: null,
    }

    expect(
      buildServiceMetaDescription({ ...base, categoryName: 'Laser Erbium' }),
    ).not.toBe(
      buildServiceMetaDescription({ ...base, categoryName: 'Endosphères' }),
    )
  })

  it('mentionne Bulle, la durée et le tarif sans dépasser 160 caractères', () => {
    const description = buildServiceMetaDescription({
      serviceName: 'Visage et décolleté',
      categoryName: 'Laser Erbium',
      description:
        'Une description volontairement très longue qui présente le soin avec assez de détails pour dépasser la taille utile dans les résultats de recherche Google.',
      durationMinutes: 75,
      priceCents: 38_000,
      priceNote: null,
    })

    expect(description).toContain('Laser Erbium — Visage et décolleté')
    expect(description).toContain('à Bulle')
    expect(description).toContain('75 min')
    expect(description).toContain('380\u00a0CHF')
    expect(description.length).toBeLessThanOrEqual(160)
    expect(description).toMatch(/…$/)
  })

  it('précise le tarif à la minute', () => {
    expect(
      buildServiceMetaDescription({
        serviceName: 'Tarif',
        categoryName: 'Épilation diélectrique',
        description: null,
        durationMinutes: 15,
        priceCents: 200,
        priceNote: '/ min',
      }),
    ).toContain('2\u00a0CHF / min')
  })
})
