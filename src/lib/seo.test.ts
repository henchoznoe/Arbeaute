import { describe, expect, it } from 'vitest'
import { canonicalUrl, pageMeta } from './seo'

describe('canonicalUrl', () => {
  it("ramène l'accueil à l'hôte nu", () => {
    expect(canonicalUrl('/')).toBe('https://www.arbeaute-bulle.ch')
  })

  it('retire le slash final', () => {
    expect(canonicalUrl('/prestations/')).toBe(
      'https://www.arbeaute-bulle.ch/prestations',
    )
  })
})

describe('pageMeta', () => {
  it('désindexe une page privée', () => {
    const meta = pageMeta({
      title: 'Mes rendez-vous',
      description: 'Espace client',
      path: '/mes-rendez-vous',
      index: false,
    })
    expect(meta).toContainEqual({
      name: 'robots',
      content: 'noindex, nofollow',
    })
  })
})
