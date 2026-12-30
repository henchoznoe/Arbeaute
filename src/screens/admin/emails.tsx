import { Form, useLoaderData } from 'react-router'
import {
  AdminPage,
  AdminPageHeader,
  AdminSection,
  Notice,
  rowListClass,
} from '@/components/admin/admin-page'
import { DisclosureRow } from '@/components/admin/disclosure-row'
import { EmailList } from '@/components/admin/email-list'
import { FilterLinks } from '@/components/admin/filter-links'
import { PageNav } from '@/components/admin/page-nav'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { FormField, formControlClass } from '@/components/ui/form-field'
import { Link } from '@/components/ui/link'
import { emailFilters } from '@/lib/admin/emails'
import { filterHref } from '@/lib/admin/filters'
import type { EmailsResponse } from '@/pages/admin/emails'

const sentByTheSite = [
  'La confirmation, dès qu’un rendez-vous est pris',
  'Le changement d’heure ou l’annulation',
  'Les rappels : deux jours ouvrables avant, puis la veille',
  'La réponse à une demande de dernière minute, ou un mot si elle est restée sans réponse',
  'Pour vous : chaque demande de dernière minute, et le bilan du dimanche soir',
]

const EmailsScreen = () => {
  const {
    deliveries,
    page,
    totalPages,
    totalCount,
    filter,
    q,
    customer,
    failedCount,
    usage,
    emailsEnabled,
  } = useLoaderData<EmailsResponse>()
  const current = { filter, q, customer: customer?.id ?? '' }
  const href = (change: Record<string, string>) =>
    filterHref('/admin/emails', current, change)

  return (
    <AdminPage>
      <AdminPageHeader
        backHref="/admin/settings"
        backLabel="Réglages"
        title="E-mails envoyés"
        description={`${usage.sentToday} aujourd’hui${usage.waiting > 0 ? `, ${usage.waiting} en attente` : ''}`}
      />

      {emailsEnabled ? null : (
        <Notice tone="warning" className="mt-5">
          L’envoi d’e-mails n’est pas activé. Les rendez-vous fonctionnent, mais
          personne ne reçoit de message.
        </Notice>
      )}
      {usage.sentToday >= usage.dailyLimit ? (
        <Notice tone="warning" className="mt-5">
          La limite de {usage.dailyLimit} e-mails par jour est atteinte. Les
          suivants partiront demain, les réservations continuent normalement.
        </Notice>
      ) : null}
      {failedCount > 0 && filter !== 'failed' ? (
        <Notice tone="danger" className="mt-5">
          {failedCount > 1
            ? `${failedCount} e-mails ne sont pas partis.`
            : 'Un e-mail n’est pas parti.'}{' '}
          <Link
            href="/admin/emails?filter=failed"
            className="font-medium underline underline-offset-4"
          >
            Voir quoi faire
          </Link>
        </Notice>
      ) : null}

      {customer ? (
        <p className="mt-6 text-lg">
          E-mails de{' '}
          <Link
            href={`/admin/customers/${customer.id}`}
            className="font-medium underline underline-offset-4"
          >
            {customer.name}
          </Link>
          .{' '}
          <Link
            href={href({ customer: '' })}
            className="underline underline-offset-4"
          >
            Voir tous les e-mails
          </Link>
        </p>
      ) : null}
      <Form method="get" role="search" className="mt-6 flex items-end gap-2">
        {filter === 'all' ? null : (
          <input type="hidden" name="filter" value={filter} />
        )}
        {customer ? (
          <input type="hidden" name="customer" value={customer.id} />
        ) : null}
        <FormField
          controlId="email-search"
          label="Chercher un nom ou une adresse"
          className="min-w-0 flex-1"
        >
          <input
            // Suit l'adresse sans remonter le formulaire, qui perdrait le focus.
            key={q}
            id="email-search"
            name="q"
            type="search"
            defaultValue={q}
            autoComplete="off"
            className={formControlClass}
          />
        </FormField>
        <Button type="submit" size="lg" variant="outline">
          Chercher
        </Button>
      </Form>
      <FilterLinks
        label="Trier les e-mails"
        options={emailFilters}
        current={filter}
        href={key => href({ filter: key })}
      />

      <EmailList
        deliveries={deliveries}
        on={customer ? 'customer' : 'list'}
        className="mt-6"
      />
      <p role="status" className="sr-only">
        {totalCount > 1 ? `${totalCount} e-mails` : `${totalCount} e-mail`}
      </p>
      {deliveries.length ? null : (
        <EmptyState
          title={
            filter !== 'all' || q || customer
              ? 'Aucun e-mail ne correspond'
              : 'Aucun e-mail pour le moment'
          }
          className="mt-6"
        />
      )}
      <PageNav
        label="Pages des e-mails"
        page={page}
        totalPages={totalPages}
        href={target => href({ page: String(target) })}
      />

      <AdminSection title="En savoir plus">
        <div className={rowListClass}>
          <DisclosureRow label="Ce que le site envoie tout seul">
            <ul className="list-disc space-y-1.5 pb-5 pl-5">
              {sentByTheSite.map(message => (
                <li key={message}>{message}</li>
              ))}
            </ul>
          </DisclosureRow>
          <DisclosureRow label="Ce que veut dire « Parti »">
            <p className="pb-5 leading-relaxed">
              Le serveur d’envoi a accepté le message. Une adresse qui le refuse
              plus tard répond dans la boîte d’envoi de l’institut.
            </p>
          </DisclosureRow>
        </div>
      </AdminSection>
    </AdminPage>
  )
}

export default EmailsScreen
