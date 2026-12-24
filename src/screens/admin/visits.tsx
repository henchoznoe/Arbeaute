import { useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  rowListClass,
} from '@/components/admin/admin-page'
import { PeriodNav } from '@/components/admin/period-nav'
import { EmptyState } from '@/components/ui/empty-state'
import { formatCalendarDayDate } from '@/lib/reservation/calendar-view'
import { formatCount } from '@/lib/utils/format'
import type { VisitsResponse } from '@/pages/admin/visits'

const SOURCES: Record<string, string> = {
  google: 'Recherche Google',
  'fiche-google': 'Votre fiche Google',
  instagram: 'Instagram',
  facebook: 'Facebook',
  whatsapp: 'WhatsApp',
  tiktok: 'TikTok',
  recherche: 'Un autre moteur de recherche',
  ia: 'Un assistant comme ChatGPT',
  annuaire: 'Un annuaire',
  realdeals: 'Realdeals',
  email: 'Un e-mail',
  direct: 'Adresse tapée, favori, e-mail ou message',
  autre: 'Un autre site',
  inconnue: 'Origine inconnue',
}

const PAGES: Record<string, string> = {
  '/': 'Accueil',
  '/prestations': 'Prestations',
  '/forfaits': 'Forfaits',
  '/institut': 'L’institut',
  '/contact': 'Contact',
  '/reservation': 'Réservation',
  '/mes-rendez-vous': 'Mes rendez-vous',
}

/** « /prestations/epilation-laser » se lit « epilation laser ». */
const pageName = (path: string): string =>
  PAGES[path] ?? path.replace(/^\/(prestations\/)?/, '').replaceAll('-', ' ')

const VisitsScreen = () => {
  const { period, thisMonth, firstDay, sources, pages } =
    useLoaderData<VisitsResponse>()
  const arrivals = sources.reduce((sum, { arrivals }) => sum + arrivals, 0)
  const bookings = sources.reduce((sum, { bookings }) => sum + bookings, 0)

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="Visites du site"
      />
      <PeriodNav
        period={period}
        thisMonth={thisMonth}
        href={value => `/admin/visites?period=${value}`}
      />
      {sources.length || pages.length ? (
        <>
          <dl className="mt-5 grid grid-cols-2 gap-6">
            {[
              ['Visites', arrivals],
              ['Réservations en ligne', bookings],
            ].map(([label, value]) => (
              <div key={label}>
                <dt className="text-muted-foreground">{label}</dt>
                <dd className="mt-1 text-2xl font-medium tabular-nums">
                  {formatCount(Number(value))}
                </dd>
              </div>
            ))}
          </dl>
          <AdminSection title="D’où viennent les visites">
            <ul className={rowListClass}>
              {sources.map(source => (
                <li
                  key={source.source}
                  className="flex items-baseline justify-between gap-4 py-3"
                >
                  <span className="min-w-0">
                    <span className="block font-medium">
                      {SOURCES[source.source] ?? source.source}
                    </span>
                    <span className="text-sm text-muted-foreground">
                      {source.bookings === 0
                        ? 'Aucune réservation'
                        : `${formatCount(source.bookings)} réservation${source.bookings > 1 ? 's' : ''}`}
                    </span>
                  </span>
                  <span className="shrink-0 font-medium tabular-nums">
                    {formatCount(source.arrivals)}
                  </span>
                </li>
              ))}
            </ul>
          </AdminSection>
          <AdminSection title="Les pages les plus vues">
            <ol className={rowListClass}>
              {pages.slice(0, 15).map(page => (
                <li
                  key={page.path}
                  className="flex items-baseline justify-between gap-4 py-3"
                >
                  <span className="min-w-0 font-medium wrap-anywhere">
                    {pageName(page.path)}
                  </span>
                  <span className="shrink-0 tabular-nums">
                    {formatCount(page.total)}
                  </span>
                </li>
              ))}
            </ol>
          </AdminSection>
        </>
      ) : (
        <EmptyState className="mt-6" title="Aucune visite comptée" />
      )}
      <p className="mt-6 text-sm leading-relaxed text-muted-foreground">
        {firstDay
          ? `Compté depuis le ${formatCalendarDayDate(firstDay)}. `
          : ''}
        Sans cookie, le site compte des visites, pas des personnes : quelqu’un
        qui revient compte deux fois. Vos propres visites ne comptent pas quand
        cet appareil est connecté ici.
      </p>
    </AdminPage>
  )
}

export default VisitsScreen
