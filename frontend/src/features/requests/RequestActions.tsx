import { useState } from 'react'
import { useNavigate } from 'react-router'
import { complaintPdfUrl } from '../../api/requests'
import { Alert } from '../../components/ui/Alert'
import { Button } from '../../components/ui/Button'
import { buttonClasses } from '../../components/ui/buttonClasses'
import { Card } from '../../components/ui/Card'
import { InputField, TextareaField } from '../../components/ui/Field'
import { copyText } from '../../lib/clipboard'
import { formatDate, todayIsoDate } from '../../lib/dates'
import { errorMessage } from '../../lib/errors'
import type { ErasureRequestDetail } from '../../types/api'
import { ResponseForm } from './ResponseForm'
import { useCloseRequest, useDeleteRequest, usePrepareComplaint, useRecordReception, useSendReminder } from './useRequests'

/**
 * Actions disponibles selon le statut. La liste vient du back (available_actions) :
 * le front n'a pas à connaître la machine à états, il affiche seulement les bons boutons.
 */
export function RequestActions({ request }: { request: ErasureRequestDetail }) {
  const navigate = useNavigate()
  const reminder = useSendReminder(request.id)
  const complaint = usePrepareComplaint(request.id)
  const close = useCloseRequest(request.id)
  const remove = useDeleteRequest(request.id)
  const reception = useRecordReception(request.id)
  const [receivedAt, setReceivedAt] = useState('')
  // null : pas encore copiée ; false : le navigateur a refusé la copie.
  const [reminderCopied, setReminderCopied] = useState<boolean | null>(null)

  const can = (action: ErasureRequestDetail['available_actions'][number]) => request.available_actions.includes(action)
  const error = reception.error ?? reminder.error ?? complaint.error ?? close.error ?? remove.error
  // Dernière relance déjà partie : affichée pour ne pas en renvoyer une sans le savoir.
  const lastReminderAt = request.events
    .filter((e) => e.type === 'reminder_sent')
    .reduce<string | null>((latest, e) => (latest === null || e.occurred_at > latest ? e.occurred_at : latest), null)

  const confirmDelete = () => {
    if (window.confirm('Supprimer définitivement cette demande et son historique ?')) {
      remove.mutate(undefined, { onSuccess: () => navigate('/', { replace: true }) })
    }
  }

  return (
    <div className="space-y-6">
      {error && <Alert tone="error">{errorMessage(error)}</Alert>}

      {can('record_reception') && (
        <Card title="Date de réception du courrier">
          <p className="mb-3 text-sm text-slate-700">
            Le délai d'un mois accordé à l'organisme court à compter de la réception de votre courrier. Saisissez la date
            figurant sur l'accusé de réception pour que l'application suive ce délai.
          </p>
          <div className="flex flex-wrap items-end gap-3">
            <div className="w-48">
              <InputField
                label="Reçu le"
                type="date"
                min={request.sent_at?.slice(0, 10)}
                max={todayIsoDate()}
                value={receivedAt}
                onChange={(e) => setReceivedAt(e.target.value)}
              />
            </div>
            <Button disabled={!receivedAt} loading={reception.isPending} onClick={() => reception.mutate(receivedAt)}>
              Enregistrer la date de réception
            </Button>
          </div>
        </Card>
      )}

      {can('reminder') && (
        <Card title="Relancer l'organisme">
          <p className="mb-3 text-sm text-slate-700">
            Le délai légal est dépassé. Une relance rappelle ses obligations à l'organisme avant de saisir la CNIL.
          </p>
          {lastReminderAt && <p className="mb-3 text-sm text-slate-700">Dernière relance le {formatDate(lastReminderAt)}.</p>}
          {/* Après le clic, le bouton laisse place à un message : un second clic enverrait une seconde relance. */}
          {reminder.isSuccess ? (
            <Alert tone="success">
              {request.channel === 'gmail'
                ? 'Relance confiée à Gmail : elle part dans quelques instants et apparaîtra dans l\'historique.'
                : 'Relance notée dans l\'historique.'}
            </Alert>
          ) : request.channel === 'gmail' ? (
            <Button loading={reminder.isPending} onClick={() => reminder.mutate()}>
              Envoyer la relance depuis Gmail
            </Button>
          ) : (
            request.reminder && (
              <div className="space-y-3">
                <TextareaField label={`Texte de la relance — objet : ${request.reminder.subject}`} rows={12} readOnly value={request.reminder.body} />
                <div className="flex flex-wrap gap-2">
                  <Button
                    variant="secondary"
                    onClick={async () => setReminderCopied(await copyText(`${request.reminder!.subject}\n\n${request.reminder!.body}`))}
                  >
                    {reminderCopied ? 'Relance copiée' : 'Copier la relance'}
                  </Button>
                  <Button loading={reminder.isPending} onClick={() => reminder.mutate()}>
                    J'ai envoyé la relance
                  </Button>
                </div>
                {reminderCopied === false && (
                  <p className="text-sm text-amber-800">Copie impossible dans ce navigateur : sélectionnez le texte ci-dessus.</p>
                )}
              </div>
            )
          )}
        </Card>
      )}

      {can('respond') && (
        <Card title="J'ai reçu une réponse">
          <ResponseForm request={request} />
        </Card>
      )}

      {can('complaint') && (
        <Card title="Saisir la CNIL">
          <p className="mb-3 text-sm text-slate-700">
            En cas de refus, d'absence de réponse, ou si vos données restent en ligne malgré l'acceptation, vous pouvez déposer
            une réclamation auprès de la CNIL (art. 77 du RGPD).
            L'application prépare un dossier PDF récapitulant votre demande et son historique.
          </p>
          <Button loading={complaint.isPending} onClick={() => complaint.mutate()}>
            Préparer la plainte CNIL
          </Button>
        </Card>
      )}

      {can('download_complaint') && (
        <Card title="Dossier de plainte">
          <p className="mb-3 text-sm text-slate-700">
            Téléchargez le dossier, puis déposez votre réclamation vous-même sur le site de la CNIL (www.cnil.fr) en le joignant.
          </p>
          {/* Lien classique : c'est le navigateur qui télécharge le fichier. */}
          <a href={complaintPdfUrl(request.id)} className={buttonClasses('primary')}>
            Télécharger le dossier PDF
          </a>
        </Card>
      )}

      <div className="flex flex-wrap gap-2">
        {can('close') && (
          <Button variant="secondary" loading={close.isPending} onClick={() => close.mutate()}>
            Clôturer la demande
          </Button>
        )}
        {can('delete') && (
          <Button variant="danger" loading={remove.isPending} onClick={confirmDelete}>
            Supprimer la demande
          </Button>
        )}
      </div>
    </div>
  )
}
