import { describe, expect, it } from 'vitest'
import { suggestEmail } from '@/lib/reservation/email-suggestion'

describe('une faute de frappe dans l’adresse', () => {
  it.each([
    ['lea@gmail.con', 'lea@gmail.com'],
    ['lea@gmial.com', 'lea@gmail.com'],
    [' Lea@GMIAL.con ', 'lea@gmail.com'],
    ['lea@gmail.co', 'lea@gmail.com'],
    ['lea@gmal.com', 'lea@gmail.com'],
    ['lea@hotmial.ch', 'lea@hotmail.ch'],
    ['lea@bluewin.hc', 'lea@bluewin.ch'],
    ['lea@blewin.ch', 'lea@bluewin.ch'],
    ['lea@entreprise.con', 'lea@entreprise.com'],
  ])('%s → %s', (typed, right) => expect(suggestEmail(typed)).toBe(right))

  it.each([
    'lea@gmail.com',
    'lea@ymail.com',
    'lea@mail.com',
    'lea@gmx.net',
    'lea@example.ch',
    'lea@arbeaute-bulle.ch',
    'lea@societe.co',
    'lea@gmx.co',
    'lea@we.com',
    'lea@olive.com',
    'lea',
    'lea@',
  ])('ne dit rien de %s', typed => expect(suggestEmail(typed)).toBeNull())
})
