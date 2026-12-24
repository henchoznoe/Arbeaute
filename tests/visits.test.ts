import { describe, expect, it } from 'vitest'
import { readArrival } from '@/lib/api/visits'

const at = (search = '') => new URL(`https://www.arbeaute-bulle.ch/${search}`)

describe('d’où vient une visite', () => {
  it('ne garde que le nom du site, jamais l’adresse complète', () => {
    expect(readArrival('https://www.google.ch/search?q=laser', at())).toEqual({
      host: 'www.google.ch',
      campaign: undefined,
    })
  })

  it('ignore une page rechargée ou ouverte depuis le site', () => {
    expect(
      readArrival('https://www.arbeaute-bulle.ch/prestations', at()),
    ).toBeUndefined()
  })

  it('reconnaît la fiche Google et un lien marqué', () => {
    expect(readArrival('', at('?rwg_token=abc'))?.campaign).toBe('fiche-google')
    expect(readArrival('', at('?utm_source=instagram'))?.campaign).toBe(
      'instagram',
    )
    expect(readArrival('', at())).toEqual({})
  })
})
