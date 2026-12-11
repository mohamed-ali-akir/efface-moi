import { useEffect, useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link } from 'react-router'
import { LegalDisclaimer } from '../../components/LegalDisclaimer'
import { Alert } from '../../components/ui/Alert'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { Checkbox, InputField, SelectField, TextareaField } from '../../components/ui/Field'
import { gmailPossible } from '../../lib/channels'
import { copyText } from '../../lib/clipboard'
import { todayIsoDate } from '../../lib/dates'
import { errorMessage } from '../../lib/errors'
import { groundAllowed } from '../../lib/grounds'
import { LEGAL_GROUNDS, LEGAL_GROUND_LABELS, SEND_METHODS, SEND_METHOD_LABELS } from '../../lib/labels'
import type { ErasureRequestDetail, LegalGround, SendMethod } from '../../types/api'
import { useUser } from '../auth/useAuth'
import { useMeta } from '../meta/useMeta'
import { countSendFailures } from './sending'
import { useMarkSent, useSendRequest, useUpdateRequest } from './useRequests'

interface DraftEditorProps {
  request: ErasureRequestDetail
  /**
   * Appelé après l'envoi Gmail (mis en file) ou la confirmation d'un envoi manuel, avec le nombre
   * d'échecs d'envoi présents AVANT le clic : la réponse du serveur peut déjà contenir l'échec du
   * worker (file rapide), qui passait alors pour un échec ancien et laissait « Envoi en cours » 2 minutes.
   */
  onSent: (request: ErasureRequestDetail, failuresBefore: number) => void
}

interface LetterValues {
  subject: string
  body: string
}

/** Aperçu modifiable de la lettre, avertissements juridiques et envoi d'un brouillon. */
export function DraftEditor({ request, onSent }: DraftEditorProps) {
  const { data: user } = useUser()
  const meta = useMeta()
  const update = useUpdateRequest(request.id)
  const send = useSendRequest(request.id)
  const markSent = useMarkSent(request.id)

  // Échecs comptés au moment du clic, avant la réponse du serveur (voir onSent).
  const sendWith = <V,>(
    mutate: (variables: V, options: { onSuccess: (sent: ErasureRequestDetail) => void }) => void,
    variables: V,
  ) => {
    const failuresBefore = countSendFailures(request)
    mutate(variables, { onSuccess: (sent) => onSent(sent, failuresBefore) })
  }

  const [grounds, setGrounds] = useState<LegalGround[]>(request.legal_grounds)
  const [details, setDetails] = useState(request.details ?? '')
  const isErasure = request.kind === 'erasure'
  const hasDetails = request.kind === 'rectification' || request.kind === 'restriction'
  const [sentAt, setSentAt] = useState(todayIsoDate())
  const [sendMethod, setSendMethod] = useState<SendMethod>('form')
  // null : pas encore copié ; false : le navigateur a refusé la copie.
  const [copied, setCopied] = useState<boolean | null>(null)

  const {
    register,
    handleSubmit,
    reset,
    getValues,
    formState: { isDirty, errors },
  } = useForm<LetterValues>({ defaultValues: { subject: request.subject, body: request.body } })

  /*
   * useEffect : code à exécuter APRÈS l'affichage, quand une dépendance change.
   * Ici : si la lettre a été régénérée côté serveur, on recharge le formulaire avec le nouveau texte.
   * Le tableau [request.subject, request.body, reset] liste ces dépendances.
   */
  useEffect(() => {
    reset({ subject: request.subject, body: request.body })
  }, [request.subject, request.body, reset])

  const toggleGround = (ground: LegalGround) =>
    setGrounds((current) => (current.includes(ground) ? current.filter((g) => g !== ground) : [...current, ground]))

  const regenerate = () => {
    if (isDirty && !window.confirm('Régénérer la lettre remplacera vos modifications. Continuer ?')) return
    // Seuls les champs propres au droit exercé sont envoyés (le serveur refuse les autres).
    update.mutate(isErasure ? { legal_grounds: grounds, regenerate_letter: true } : { details, regenerate_letter: true })
  }

  const copyLetter = async () => {
    const { subject, body } = getValues()
    setCopied(await copyText(`${subject}\n\n${body}`))
  }

  const organization = request.organization
  // SMTP de l'instance : la lettre part de l'adresse de la structure, aucun compte Gmail à relier.
  const smtp = meta.data?.sender?.channel === 'smtp'
  const senderAddress = smtp ? meta.data?.sender?.address : user?.google_email
  const gmailReady = user?.email_verified && (smtp || user.google_email)
  const actionError = update.error ?? send.error ?? markSent.error

  return (
    <div className="space-y-6">
      {request.warnings.length > 0 && (
        <div className="space-y-2">
          {request.warnings.map((warning) => (
            <Alert key={warning.code} tone="warning">
              {warning.message}
            </Alert>
          ))}
          {organization.privacy_form_url && organization.category === 'search_engine' && (
            <p className="text-sm">
              Formulaire de déréférencement :{' '}
              <a href={organization.privacy_form_url} target="_blank" rel="noreferrer" className="text-indigo-600 underline">
                {organization.privacy_form_url}
              </a>
            </p>
          )}
        </div>
      )}
      <LegalDisclaimer />

      {isErasure && (
        <Card title="Fondements juridiques">
          <div className="grid gap-2 sm:grid-cols-2">
            {LEGAL_GROUNDS.filter((ground) => groundAllowed(ground, request.processing_basis, request.marketing)).map((ground) => (
              <Checkbox key={ground} label={LEGAL_GROUND_LABELS[ground]} checked={grounds.includes(ground)} onChange={() => toggleGround(ground)} />
            ))}
          </div>
          <div className="mt-3">
            <Button variant="secondary" onClick={regenerate} loading={update.isPending} disabled={grounds.length === 0}>
              Régénérer la lettre avec ces fondements
            </Button>
          </div>
        </Card>
      )}

      {hasDetails && (
        <Card title={request.kind === 'rectification' ? 'Correction demandée' : 'Motif de la limitation'}>
          <TextareaField label="Texte repris dans la lettre" rows={3} value={details} onChange={(e) => setDetails(e.target.value)} />
          <div className="mt-3">
            <Button variant="secondary" onClick={regenerate} loading={update.isPending} disabled={details.trim() === ''}>
              Régénérer la lettre
            </Button>
          </div>
        </Card>
      )}

      <Card title="Votre lettre">
        <form onSubmit={handleSubmit((values) => update.mutate(values))} className="space-y-4">
          <InputField label="Objet" error={errors.subject && "L'objet est obligatoire."} {...register('subject', { required: true })} />
          <TextareaField label="Texte" rows={22} error={errors.body && 'Le texte est obligatoire.'} {...register('body', { required: true })} />
          <div className="flex flex-wrap gap-2">
            <Button type="submit" variant="secondary" disabled={!isDirty} loading={update.isPending}>
              Enregistrer les modifications
            </Button>
            <Button variant="ghost" onClick={copyLetter}>
              {copied ? 'Lettre copiée' : 'Copier la lettre'}
            </Button>
          </div>
          {copied === false && <p className="text-sm text-amber-800">Copie impossible dans ce navigateur : sélectionnez le texte ci-dessus.</p>}
        </form>
      </Card>

      <Card title="Envoi">
        {actionError && (
          <div className="mb-4">
            <Alert tone="error">{errorMessage(actionError)}</Alert>
          </div>
        )}
        {isDirty && <p className="mb-3 text-sm text-amber-800">Enregistrez vos modifications avant d'envoyer.</p>}

        {request.channel === 'gmail' ? (
          <div className="space-y-3 text-sm">
            <p>
              La lettre sera envoyée depuis <strong>{senderAddress ?? 'votre adresse Gmail'}</strong> à{' '}
              <strong>{organization.privacy_email}</strong>. Le délai légal d'un mois commencera à courir.
            </p>
            {!user?.email_verified && <Alert tone="warning">Vérifiez d'abord votre adresse e-mail (lien reçu à l'inscription).</Alert>}
            {user?.email_verified && !smtp && !user.google_email && (
              <Alert tone="warning">
                Connectez votre compte Gmail dans les <Link to="/settings" className="font-semibold underline">paramètres</Link>.
              </Alert>
            )}
            <div className="flex flex-wrap gap-2">
              <Button disabled={!gmailReady || isDirty} loading={send.isPending} onClick={() => sendWith(send.mutate, undefined)}>
                {smtp ? 'Envoyer par e-mail' : 'Envoyer depuis Gmail'}
              </Button>
              <Button variant="ghost" loading={update.isPending} onClick={() => update.mutate({ channel: 'manual' })}>
                Je préfère l'envoyer moi-même
              </Button>
            </div>
          </div>
        ) : (
          <div className="space-y-3 text-sm">
            <p>Envoyez la lettre vous-même, puis confirmez l'envoi ici pour que l'application suive le délai légal.</p>
            <ul className="list-disc space-y-1 pl-5 text-slate-700">
              {organization.privacy_form_url && (
                <li>
                  Formulaire :{' '}
                  <a href={organization.privacy_form_url} target="_blank" rel="noreferrer" className="break-all text-indigo-600 underline">
                    {organization.privacy_form_url}
                  </a>
                </li>
              )}
              {organization.privacy_email && <li>E-mail : {organization.privacy_email}</li>}
              {!organization.privacy_form_url && !organization.privacy_email && (
                <li>Cherchez le contact « données personnelles » dans la politique de confidentialité ou les mentions légales du site.</li>
              )}
              <li>Par courrier : de préférence en recommandé avec accusé de réception, pour garder une preuve.</li>
            </ul>
            <div className="flex flex-wrap items-end gap-3">
              <div className="w-48">
                <InputField label="Date d'envoi" type="date" max={todayIsoDate()} value={sentAt} onChange={(e) => setSentAt(e.target.value)} />
              </div>
              <div className="w-48">
                <SelectField
                  label="Envoyée par"
                  value={sendMethod}
                  onChange={(e) => setSendMethod(e.target.value as SendMethod)}
                  options={SEND_METHODS.map((value) => ({ value, label: SEND_METHOD_LABELS[value] }))}
                />
              </div>
              <Button disabled={isDirty || !sentAt} loading={markSent.isPending} onClick={() => sendWith(markSent.mutate, { sentAt, sendMethod })}>
                J'ai envoyé ma demande
              </Button>
              {gmailReady && gmailPossible(organization) && (
                <Button variant="ghost" loading={update.isPending} onClick={() => update.mutate({ channel: 'gmail' })}>
                  {smtp ? 'Envoyer plutôt par e-mail' : 'Envoyer plutôt depuis Gmail'}
                </Button>
              )}
            </div>
            {sendMethod === 'post' && (
              <p className="text-xs text-slate-500">
                Le délai d'un mois court à compter de la réception : saisissez ensuite la date de l'accusé de réception.
              </p>
            )}
          </div>
        )}
      </Card>
    </div>
  )
}
