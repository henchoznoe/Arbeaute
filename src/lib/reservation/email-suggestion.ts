/** Les boîtes courantes ici. Toutes existent : aucune n'est la faute d'une autre. */
const knownDomains = [
  'gmail.com',
  'hotmail.com',
  'hotmail.ch',
  'hotmail.fr',
  'outlook.com',
  'outlook.fr',
  'bluewin.ch',
  'icloud.com',
  'yahoo.com',
  'yahoo.fr',
  'gmx.ch',
  'gmx.net',
  'gmx.com',
  'sunrise.ch',
  'netplus.ch',
  'live.com',
  'live.fr',
  'proton.me',
  'protonmail.com',
  'me.com',
  'mail.com',
  'ymail.com',
  'email.com',
]

const endingTypos: [RegExp, string][] = [
  [/\.(?:con|cmo|ocm|vom|xom|cpm|comm|coml)$/, '.com'],
  [/\.(?:hc|chh|cch)$/, '.ch'],
]

/** Trop court pour deviner : « we.com » n'est pas une faute de « me.com ». */
const SHORTEST_GUESS = 5

/** Une lettre en trop, en moins, fausse, ou deux voisines échangées. */
const isOneSlipAway = (typed: string, right: string): boolean => {
  if (Math.abs(typed.length - right.length) > 1) return false
  let at = 0
  while (at < typed.length && typed[at] === right[at]) at++
  const rest = typed.slice(at)
  const expected = right.slice(at)
  return (
    rest.slice(1) === expected.slice(1) ||
    rest.slice(1) === expected ||
    rest === expected.slice(1) ||
    (rest.slice(2) === expected.slice(2) &&
      rest[0] === expected[1] &&
      rest[1] === expected[0])
  )
}

/** « lea@gmial.con » → « lea@gmail.com » ; `null` quand rien ne semble faux. */
export const suggestEmail = (value: string): string | null => {
  const email = value.trim().toLowerCase()
  const at = email.lastIndexOf('@')
  const domain = email.slice(at + 1)
  if (at < 1 || !domain || knownDomains.includes(domain)) return null
  const ended = endingTypos.reduce(
    (current, [typo, right]) => current.replace(typo, right),
    domain,
  )
  const right = knownDomains.includes(ended)
    ? ended
    : (knownDomains.find(
        known =>
          known.indexOf('.') >= SHORTEST_GUESS && isOneSlipAway(ended, known),
      ) ?? ended)
  return right === domain ? null : `${email.slice(0, at)}@${right}`
}
