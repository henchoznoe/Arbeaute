import { useEffect, useState } from 'react'
import { Button } from '@/components/ui/button'
import { RECORDING_CHOICE_EVENT, startAnalytics } from '@/lib/analytics'

/** Rouvre la demande d'accord ; absent quand rien n'est mesuré. */
export const RecordingChoiceButton = ({
  className,
}: Readonly<{ className?: string }>) => {
  const [running, setRunning] = useState(false)

  useEffect(() => {
    void startAnalytics().then(setRunning)
  }, [])

  if (!running) return null

  return (
    <Button
      type="button"
      variant="link"
      onClick={() => window.dispatchEvent(new Event(RECORDING_CHOICE_EVENT))}
      className={className}
    >
      Enregistrement des visites
    </Button>
  )
}
