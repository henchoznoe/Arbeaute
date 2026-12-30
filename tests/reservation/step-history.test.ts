import { describe, expect, it } from 'vitest'
import {
  arriveAt,
  followView,
  readStepEntry,
  type StepTrail,
  startTrail,
} from '@/lib/reservation/step-history'

const entry = (rank: number, trail = 'a') =>
  ({ parcours: 'soin', trail, rank }) as const

const walk = (...views: string[]): StepTrail =>
  views
    .slice(1)
    .reduce(
      (trail, view) => followView(trail, view).trail,
      startTrail('a', views[0] ?? '', null),
    )

const always = () => true

describe('les étapes dans l’historique', () => {
  it('ajoute une entrée par nouvel écran', () => {
    const trail = walk('soin', 'date', 'email')
    expect(trail).toMatchObject({
      views: ['soin', 'date', 'email'],
      position: 2,
    })
    expect(followView(trail, 'email').delta).toBe(0)
    expect(followView(trail, 'confirmation').delta).toBe(1)
  })

  it('recule vers un écran déjà vu au lieu de l’empiler', () => {
    const { trail, delta } = followView(
      walk('soin', 'date', 'email', 'confirmation'),
      'date',
    )
    expect(delta).toBe(-2)
    expect(trail.position).toBe(1)
    // Repartir de là remplace la suite, comme le fait le navigateur.
    expect(followView(trail, 'confirmation').trail.views).toEqual([
      'soin',
      'date',
      'confirmation',
    ])
  })

  it('montre l’écran où le bouton « retour » du téléphone se pose', () => {
    const trail = walk('soin', 'date', 'email')
    expect(arriveAt(trail, entry(1), always)).toEqual({
      type: 'show',
      view: 'date',
      rank: 1,
      delta: 0,
    })
    expect(arriveAt(trail, entry(2), always)).toEqual({ type: 'stay' })
  })

  it('refuse un écran devenu impossible et revient où l’on était', () => {
    // L'heure a été effacée : « suivant » ne mène plus à la relecture.
    const { trail } = followView(walk('soin', 'date', 'email'), 'soin')
    expect(arriveAt(trail, entry(2), () => false)).toEqual({
      type: 'return',
      delta: -2,
    })
    expect(arriveAt(trail, entry(9), always)).toEqual({
      type: 'return',
      delta: -9,
    })
  })

  it('saute en arrière un écran devenu impossible', () => {
    // La date ajoutée a été retirée à la relecture.
    const trail = walk('soin', 'date', 'date+1', 'confirmation')
    const possible = (view: string) => view !== 'date+1'
    expect(arriveAt(trail, entry(2), possible)).toEqual({
      type: 'show',
      view: 'date',
      rank: 1,
      delta: -1,
    })
    expect(arriveAt(trail, entry(2), () => false)).toEqual({
      type: 'leave',
      delta: -3,
    })
  })

  it('n’ouvre aucune étape pendant un envoi', () => {
    const trail = walk('soin', 'date', 'confirmation')
    expect(arriveAt(trail, entry(1), always, true)).toEqual({
      type: 'return',
      delta: 1,
    })
  })

  it('passe d’un coup les écrans perdus par un rechargement', () => {
    const trail = startTrail('b', 'date', entry(2))
    expect(arriveAt(trail, entry(1), always)).toEqual({
      type: 'leave',
      delta: -2,
    })
    expect(arriveAt(trail, entry(3), always)).toEqual({
      type: 'return',
      delta: -1,
    })
  })

  it('ignore une entrée posée par quelqu’un d’autre', () => {
    expect(readStepEntry(null)).toBeNull()
    expect(readStepEntry({ autre: true })).toBeNull()
    expect(readStepEntry(entry(1))).toEqual(entry(1))
  })
})
