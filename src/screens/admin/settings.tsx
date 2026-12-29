import { ExternalLink, LogOut } from 'lucide-react'
import { useRouteLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  actionRowClass,
  LinkRow,
  rowListClass,
} from '@/components/admin/admin-page'
import { logoutAdmin } from '@/lib/actions/admin'
import { adminAccounts } from '@/lib/admin/accounts'
import type { AdminSession } from '@/pages/admin/layout'

const groups = [
  {
    title: 'L’institut',
    entries: [
      {
        href: '/admin/availability',
        title: 'Horaires',
        detail: 'Heures d’ouverture, vacances, jours particuliers',
      },
      {
        href: '/admin/services',
        title: 'Prestations',
        detail: 'Noms, prix, durées, photos',
      },
      {
        href: '/admin/packages',
        title: 'Forfaits',
        detail: 'Plusieurs séances à un seul prix',
      },
    ],
  },
  {
    title: 'Réservations',
    entries: [
      {
        href: '/admin/settings/booking',
        title: 'Règles de réservation',
        detail: 'Combien de temps à l’avance on peut réserver',
      },
      {
        href: '/admin/settings/agenda',
        title: 'Jours de l’agenda',
        detail: 'Cacher les jours où vous ne travaillez jamais',
      },
      {
        href: '/admin/emails',
        title: 'E-mails envoyés',
        detail: 'Confirmations, rappels, messages non partis',
      },
    ],
  },
  {
    title: 'Suivi',
    entries: [
      {
        href: '/admin/bilan',
        title: 'Bilan',
        detail: 'Mois et année : montants, soins, heures calmes',
      },
      {
        href: '/admin/visites',
        title: 'Visites du site',
        detail: 'Combien, d’où elles viennent, lesquelles réservent',
      },
      {
        href: '/admin/activity',
        title: 'Historique',
        detail: 'Tout ce qui a été réservé ou changé',
      },
      {
        href: '/admin/data',
        title: 'Fichiers et sauvegardes',
        detail: 'Relevé de l’année, listes, effacement de coordonnées',
      },
    ],
  },
] as const

const SettingsScreen = () => {
  const session = useRouteLoaderData<AdminSession>('pages/admin/layout')
  return (
    <AdminPage>
      <AdminPageHeader title="Réglages" />
      {groups.map((group, index) => (
        <AdminSection
          key={group.title}
          title={group.title}
          className={index ? undefined : 'mt-7'}
        >
          <ul className={rowListClass}>
            {group.entries.map(entry => (
              <li key={entry.href}>
                <LinkRow {...entry} />
              </li>
            ))}
          </ul>
        </AdminSection>
      ))}
      <ul className={`mt-12 ${rowListClass}`}>
        <li>
          <a
            href="/"
            target="_blank"
            rel="noopener noreferrer"
            className={actionRowClass}
          >
            <ExternalLink aria-hidden="true" />
            <span className="group-hover:underline">Voir le site</span>
          </a>
        </li>
        <li>
          <button
            type="button"
            onClick={async () => {
              await logoutAdmin()
              window.location.assign('/admin/login')
            }}
            className={actionRowClass}
          >
            <LogOut aria-hidden="true" />
            <span className="group-hover:underline">
              Se déconnecter
              {session ? ` (${adminAccounts[session.account]})` : null}
            </span>
          </button>
        </li>
      </ul>
    </AdminPage>
  )
}

export default SettingsScreen
