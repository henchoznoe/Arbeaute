import { describe, expect, it } from 'vitest'
import { describeEmailError, isResendableKind } from '@/lib/admin/emails'

describe('describeEmailError', () => {
  it('dit quoi faire selon la réponse du SMTP', () => {
    expect(describeEmailError(null)).toBeNull()
    expect(describeEmailError('SMTP Error: Could not authenticate.')).toMatch(
      /mot de passe/,
    )
    expect(describeEmailError('SMTP connect() failed.')).toMatch(
      /retenté automatiquement/,
    )
    expect(
      describeEmailError('The following recipients failed: x@example'),
    ).toMatch(/adresse du destinataire/)
    expect(describeEmailError('inattendu')).toMatch(/prévenez Noé/)
  })

  it('ne propose de renvoyer que les messages d’une réservation', () => {
    expect(isResendableKind('BOOKING_RESCHEDULED')).toBe(true)
    expect(isResendableKind('APPOINTMENT_REMINDER')).toBe(false)
    expect(isResendableKind('LATE_REQUEST_DECLINED')).toBe(false)
  })
})
