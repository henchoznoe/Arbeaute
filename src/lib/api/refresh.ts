import { useRevalidator } from 'react-router'

/**
 * Remplace `useRouter().refresh()` de Next.js : relance les `clientLoader` de
 * la page, qui relisent l'API. Les composants repris gardent `router.refresh()`.
 */
export const useRefresh = () => {
  const revalidator = useRevalidator()
  return { refresh: () => void revalidator.revalidate() }
}
