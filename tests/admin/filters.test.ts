import { describe, expect, it } from 'vitest'
import { filterHref } from '@/lib/admin/filters'

describe('filterHref', () => {
  it('garde les autres filtres et revient à la première page', () => {
    expect(
      filterHref(
        '/admin/emails',
        { filter: 'failed', q: 'léa', page: '3' },
        { filter: 'reminders' },
      ),
    ).toBe('/admin/emails?filter=reminders&q=l%C3%A9a')
  })

  it('garde les filtres en changeant de page', () => {
    expect(filterHref('/admin/emails', { q: 'léa' }, { page: '2' })).toBe(
      '/admin/emails?q=l%C3%A9a&page=2',
    )
  })

  it('laisse une adresse nette quand plus rien n’est filtré', () => {
    expect(filterHref('/admin/emails', { q: 'léa' }, { q: '' })).toBe(
      '/admin/emails',
    )
    expect(
      filterHref('/admin/emails', { filter: 'failed' }, { filter: 'all' }),
    ).toBe('/admin/emails')
  })
})
