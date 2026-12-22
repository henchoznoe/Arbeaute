import { readdirSync, readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

/**
 * « Aucune couleur littérale dans `src/` : les intentions
 * passent par les jetons de `src/styles.css`. » La règle était écrite, sans
 * garde-fou : treize classes de la palette Tailwind y avaient survécu.
 */
describe('aucune couleur littérale dans les écrans', () => {
  const LITERAL_COLOR =
    /\b(?:bg|text|border|from|via|to|ring|fill|stroke|shadow|outline|decoration|accent|caret|divide)-(?:white|black|slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)(?:-\d{2,3})?(?:\/\d{1,3})?\b/

  const listSourceFiles = (directory: string): string[] =>
    readdirSync(directory, { recursive: true, encoding: 'utf8' })
      .filter(entry => entry.endsWith('.ts') || entry.endsWith('.tsx'))
      .map(entry => join(directory, entry))

  it('n’emploie aucune classe de la palette Tailwind', () => {
    const offenders = ['src/pages', 'src/screens', 'src/components']
      .flatMap(listSourceFiles)
      .flatMap(file =>
        readFileSync(file, 'utf8')
          .split('\n')
          .flatMap((line, index) =>
            LITERAL_COLOR.test(line)
              ? [`${file}:${index + 1} ${line.trim()}`]
              : [],
          ),
      )

    expect(offenders).toEqual([])
  })
})
