/**
 * L'adresse d'une liste filtrée. Changer un filtre garde les autres et revient
 * à la première page ; « all » et vide n'y figurent pas.
 */
export const filterHref = (
  path: string,
  current: Record<string, string>,
  change: Record<string, string>,
): string => {
  const { page: _page, ...kept } = current
  const query = new URLSearchParams(
    Object.entries({ ...kept, ...change }).filter(
      ([, value]) => value !== '' && value !== 'all',
    ),
  ).toString()
  return query ? `${path}?${query}` : path
}
