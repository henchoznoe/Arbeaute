import { describe, expect, it } from 'vitest'
import { describeMarkers } from '@/lib/admin/markers'

const none = {
  allergies: false,
  comment: false,
  consentForm: false,
  firstVisit: false,
  absences: 0,
  notes: false,
}

describe('repères d’un rendez-vous', () => {
  it('ne dit rien quand il n’y a rien à savoir', () => {
    expect(describeMarkers(none)).toEqual([])
  })

  it('commence par ce qui touche à la santé', () => {
    expect(
      describeMarkers({
        allergies: true,
        comment: true,
        consentForm: true,
        firstVisit: true,
        absences: 1,
        notes: true,
      }).map(marker => marker.label),
    ).toEqual([
      'Allergies',
      'Formulaire à signer',
      '1er rendez-vous',
      '1 absence',
      'Remarque',
      'Note',
    ])
  })

  it('compte les absences', () => {
    expect(describeMarkers({ ...none, absences: 3 })).toEqual([
      { key: 'absences', label: '3 absences' },
    ])
  })
})
