import { formatDateTime } from '../../lib/dates'
import type { EventType, RequestEvent } from '../../types/api'

const DOT_COLORS: Partial<Record<EventType, string>> = {
  sent: 'bg-blue-500',
  send_failed: 'bg-red-500',
  alert_failed: 'bg-red-500',
  overdue: 'bg-amber-500',
  response_accepted: 'bg-green-500',
  response_refused: 'bg-red-500',
  complaint_generated: 'bg-purple-500',
}

/** Explication d'un échec d'envoi, selon la raison enregistrée par SendErasureRequestJob. */
const SEND_FAILURE_MESSAGES: Record<string, string> = {
  google_disconnected: 'L\'accès à Gmail a été retiré : reconnectez Gmail dans les paramètres.',
  gmail_error: 'Gmail n\'a pas pu envoyer le message. Réessayez plus tard.',
  smtp_error: 'Envoi échoué : le serveur d\'envoi de la structure n\'a pas accepté le message après plusieurs essais. Réessayez plus tard.',
  smtp_rejected:
    'Envoi refusé définitivement par le serveur d\'envoi (adresse de l\'organisme inexistante ou message refusé). Vérifiez l\'adresse de l\'organisme avant de réessayer.',
  uncertain:
    'L\'envoi a été interrompu : Gmail a peut-être quand même envoyé la lettre. Vérifiez vos messages envoyés dans Gmail avant de réessayer, pour ne pas l\'envoyer deux fois.',
}

/** Frise de l'historique de la demande (événements horodatés, jamais modifiés). */
export function Timeline({ events }: { events: RequestEvent[] }) {
  return (
    <ol className="relative space-y-4 border-l border-slate-200 pl-5">
      {events.map((event) => {
        const note = typeof event.payload.note === 'string' ? event.payload.note : null
        return (
          <li key={event.id} className="relative">
            <span className={`absolute top-1.5 -left-[25px] size-2.5 rounded-full ring-4 ring-white ${DOT_COLORS[event.type] ?? 'bg-slate-400'}`} aria-hidden />
            <p className="text-sm font-medium text-slate-900">{event.label}</p>
            <p className="text-xs text-slate-500">
              <time dateTime={event.occurred_at}>{formatDateTime(event.occurred_at)}</time>
              {event.payload.channel === 'manual' && ' · envoi par vos soins'}
              {event.payload.channel === 'gmail' && ' · via Gmail'}
              {event.payload.simulated === true && ' · envoi simulé (démo) : aucun e-mail n\'est parti'}
            </p>
            {event.type === 'send_failed' && (
              <p className="text-xs text-red-700">
                {SEND_FAILURE_MESSAGES[String(event.payload.reason)] ?? SEND_FAILURE_MESSAGES.gmail_error}
                {event.payload.reason === 'smtp_rejected' && typeof event.payload.smtp_code === 'number' && ` (code SMTP ${event.payload.smtp_code})`}
              </p>
            )}
            {note && <p className="mt-1 text-sm whitespace-pre-line text-slate-700">{note}</p>}
          </li>
        )
      })}
    </ol>
  )
}
