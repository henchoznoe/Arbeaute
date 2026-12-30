import posthog from 'posthog-js'
import { isTeamDevice } from '.'
import { cleanEvent, cleanOwnUrl, cleanUrl, pageRule } from './rules'

type RecordingChoice = 'pending' | 'granted' | 'denied'

export const recordsCurrentPage = (): boolean =>
  pageRule(new URL(window.location.href), isTeamDevice()).record

export const start = (token: string): void => {
  posthog.init(token, {
    api_host: 'https://eu.i.posthog.com',
    ui_host: 'https://eu.posthog.com',
    defaults: '2026-08-30',
    // Ensemble : sans réponse ou après un refus, on compte sans rien poser.
    cookieless_mode: 'on_reject',
    opt_out_capturing_by_default: true,
    person_profiles: 'never',
    autocapture: { dom_event_allowlist: ['click', 'submit'] },
    capture_heatmaps: true,
    capture_dead_clicks: true,
    capture_exceptions: true,
    capture_performance: false,
    enable_recording_console_log: false,
    disable_surveys: true,
    advanced_disable_feature_flags: true,
    disable_session_recording: !recordsCurrentPage(),
    session_recording: {
      maskAllInputs: true,
      // Un lien « #… » y est noté avec l'adresse complète de la page.
      maskAttributeFn: (_name, value) =>
        cleanOwnUrl(value, window.location.origin),
      maskCapturedNetworkRequestFn: request => ({
        ...request,
        name: request.name && cleanUrl(request.name),
      }),
    },
    before_send: event =>
      event && cleanEvent(event, window.location.href, isTeamDevice()),
  })
}

export const capture = (
  name: string,
  details: object | undefined,
  timestamp: Date,
  url: string,
): void => {
  posthog.capture(name, { ...details, $current_url: url }, { timestamp })
}

export const captureError = (error: unknown, url: string): void => {
  posthog.captureException(error, { $current_url: url })
}

export const captureApiFailure = (
  method: string,
  path: string,
  status: number,
  url: string,
): void => {
  const failure = new Error(
    `${method} ${cleanUrl(path).split('?')[0]} : ${status}`,
  )
  failure.name = 'PanneApi'
  captureError(failure, url)
}

export const recordingChoice = (): RecordingChoice =>
  posthog.get_explicit_consent_status()

/** Rien ne s'enregistre sans accord, ni hors des pages permises. */
export const followPage = (): void => {
  if (recordingChoice() === 'granted' && recordsCurrentPage())
    posthog.startSessionRecording()
  else posthog.stopSessionRecording()
}

export const chooseRecording = (accepted: boolean): void => {
  if (accepted) posthog.opt_in_capturing()
  else posthog.opt_out_capturing()
  followPage()
}
