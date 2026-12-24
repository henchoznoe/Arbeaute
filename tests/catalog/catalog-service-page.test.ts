import { describe, expect, it } from 'vitest'
import {
  buildServiceMetaDescription,
  buildServiceTitle,
  createServiceJsonLd,
  findServiceBySlug,
} from '@/lib/catalog/service-page'

describe('findServiceBySlug', () => {
  const service = (id: string, slug: string) => ({
    id,
    slug,
    name: slug,
    description: null,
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
      description: null,
      color: '#d99086',
    })
    expect(found?.siblings.map(item => item.id)).toEqual(['a'])
  })

  it('ne trouve rien pour une adresse inconnue', () => {
    expect(findServiceBySlug(categories, 'inconnu')).toBeNull()
  })
})

const laser = {
  name: 'Épilation laser',
  description: 'Épilation laser pour différentes zones du visage et du corps.',
}
const soin = {
  slug: 'epilation-laser-aisselles',
  name: 'Aisselles',
  description: null,
  durationMinutes: 30,
  priceCents: 12_000,
  priceNote: null,
  imageUrl: null,
  isBookable: true,
}
const parMinute = {
  ...soin,
  slug: 'tarif',
  name: 'Tarif',
  durationMinutes: 1,
  priceCents: 200,
  priceNote: '/ min',
  isBookable: false,
}

describe('buildServiceTitle', () => {
  it.each([
    ['Épilation laser', 'Visage', 'Épilation laser visage à Bulle'],
    ['Épilation laser', 'Demi-jambes', 'Épilation laser demi-jambes à Bulle'],
    ['Endosphères Therapy', 'LPG', 'Endosphères Therapy LPG à Bulle'],
    // Ces groupes rangent, ils ne nomment pas le soin.
    ['Soins visage', 'Peeling TCA', 'Peeling TCA à Bulle'],
    ['Sourcils & Cils', 'Microblading', 'Microblading à Bulle'],
  ])('%s, %s', (category, name, title) => {
    expect(
      buildServiceTitle({ ...soin, name }, { ...laser, name: category }),
    ).toBe(title)
  })

  it('nomme un soin à la minute d’après son groupe, jamais « Tarif »', () => {
    expect(
      buildServiceTitle(parMinute, {
        ...laser,
        name: 'Épilation diélectrique',
      }),
    ).toBe('Épilation diélectrique à Bulle')
  })
})

describe('buildServiceMetaDescription', () => {
  it('prend le texte du groupe quand le soin n’en a pas', () => {
    expect(buildServiceMetaDescription(soin, laser)).toBe(
      'Épilation laser aisselles à Bulle, chez Arbeauté : 30\u00a0min, 120\u00a0CHF. Épilation laser pour différentes zones du visage et du corps. Réservation en ligne.',
    )
  })

  it('ne répète pas le nom du soin devant son propre texte', () => {
    expect(
      buildServiceMetaDescription(
        {
          ...soin,
          description: 'L’épilation laser des aisselles, sans rasoir.',
        },
        laser,
      ),
    ).toBe(
      'À Bulle, 30\u00a0min, 120\u00a0CHF. L’épilation laser des aisselles, sans rasoir. Réservation en ligne.',
    )
  })

  it('n’annonce pas « 1 min » pour un soin à la minute', () => {
    expect(
      buildServiceMetaDescription(parMinute, {
        name: 'Épilation diélectrique',
        description: null,
      }),
    ).toBe(
      'Épilation diélectrique à Bulle, chez Arbeauté : 2\u00a0CHF la minute. Sur rendez-vous, par téléphone.',
    )
  })

  it('tient en 160 caractères, sur une seule ligne', () => {
    const description = buildServiceMetaDescription(
      { ...soin, description: 'Première ligne.\n\nDeuxième ligne. '.repeat(9) },
      laser,
    )
    expect(description.length).toBeLessThanOrEqual(160)
    expect(description).toMatch(/Première ligne\. Deuxième ligne\..*…$/)
  })
})

describe('createServiceJsonLd', () => {
  it('donne le soin, son prix, l’institut et le fil d’Ariane', () => {
    const [service, trail] = createServiceJsonLd(
      { ...soin, imageUrl: '/media/laser.webp' },
      laser,
    )
    expect(service).toMatchObject({
      '@type': 'Service',
      name: 'Épilation laser aisselles',
      description: laser.description,
      image: 'https://www.arbeaute-bulle.ch/media/laser.webp',
      provider: { '@id': 'https://www.arbeaute-bulle.ch/#institut' },
      offers: { price: '120.00', priceCurrency: 'CHF' },
    })
    expect(trail).toMatchObject({
      '@type': 'BreadcrumbList',
      itemListElement: [
        { position: 1, name: 'Accueil' },
        { position: 2, item: 'https://www.arbeaute-bulle.ch/prestations' },
        {
          position: 3,
          name: 'Épilation laser aisselles',
          item: 'https://www.arbeaute-bulle.ch/prestations/epilation-laser-aisselles',
        },
      ],
    })
  })

  it('dit qu’un prix vaut par minute', () => {
    expect(createServiceJsonLd(parMinute, laser)[0]).toMatchObject({
      offers: { priceSpecification: { price: '2.00', unitCode: 'MIN' } },
    })
  })
})
