import { Notice } from '@/components/admin/admin-page'

export interface PublicationStatusValue {
  state: 'up-to-date' | 'pending' | 'stalled'
}

/**
 * Les pages publiques sont prérendues : une modification du catalogue n'y
 * apparaît qu'après la mise en ligne automatique, quelques minutes plus tard.
 * Quand tout est en ligne, il n'y a rien à dire.
 */
export const PublicationStatus = ({
  status,
}: Readonly<{ status?: PublicationStatusValue }>) =>
  status?.state === 'pending' ? (
    <Notice tone="info" role="status" className="mt-5">
      Vos changements sont enregistrés. Le site les montrera dans quelques
      minutes.
    </Notice>
  ) : status?.state === 'stalled' ? (
    <Notice tone="warning" className="mt-5">
      Vos changements sont enregistrés, mais le site tarde à les montrer.
      Prévenez Noé s’ils n’y sont pas dans une heure.
    </Notice>
  ) : null
