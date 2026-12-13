import { useState, type FormEvent } from 'react'
import { mandateUrl } from '../../api/beneficiaries'
import { Alert } from '../../components/ui/Alert'
import { Button } from '../../components/ui/Button'
import { InputField } from '../../components/ui/Field'
import { formatDate, todayIsoDate } from '../../lib/dates'
import { errorMessage } from '../../lib/errors'
import type { Beneficiary, Mandate } from '../../types/api'
import { useRevokeMandate, useUploadMandate } from './useBeneficiaries'

const STATE_LABELS: Record<Mandate['state'], string> = {
  valid: 'En vigueur',
  expired: 'Expiré',
  revoked: 'Révoqué',
  pending: 'Pas encore en vigueur',
}

/** Mandats de l'usager : téléverser le PDF signé, le consulter, le révoquer. */
export function MandatePanel({ beneficiary, canManage }: { beneficiary: Beneficiary; canManage: boolean }) {
  const upload = useUploadMandate(beneficiary.id)
  const revoke = useRevokeMandate(beneficiary.id)
  const [file, setFile] = useState<File | null>(null)
  const [signedOn, setSignedOn] = useState(todayIsoDate())
  const [expiresOn, setExpiresOn] = useState('')
  const [formKey, setFormKey] = useState(0)

  const submit = (event: FormEvent) => {
    event.preventDefault()
    if (file === null) return
    upload.mutate(
      { file, signed_on: signedOn, expires_on: expiresOn },
      {
        onSuccess: () => {
          setFile(null)
          setExpiresOn('')
          setFormKey((key) => key + 1) // vide le champ fichier
        },
      },
    )
  }

  return (
    <div className="space-y-4">
      {beneficiary.mandates.length === 0 ? (
        <p className="text-sm text-slate-600">Aucun mandat : sans mandat en vigueur, aucune lettre ni recherche n'est possible pour cet usager.</p>
      ) : (
        <ul className="divide-y divide-slate-100">
          {beneficiary.mandates.map((mandate) => (
            <li key={mandate.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
              <span>
                <a className="font-medium text-indigo-600 hover:underline" href={mandateUrl(beneficiary.id, mandate.id)}>
                  {mandate.original_name}
                </a>
                <span className="block text-xs text-slate-600">
                  Signé le {formatDate(mandate.signed_on)}, valable jusqu'au {formatDate(mandate.expires_on)} : {STATE_LABELS[mandate.state]}
                </span>
              </span>
              {canManage && mandate.state === 'valid' && (
                <Button
                  variant="secondary"
                  loading={revoke.isPending && revoke.variables === mandate.id}
                  onClick={() => {
                    if (window.confirm('Révoquer ce mandat ? Les envois et recherches pour cet usager seront bloqués.')) revoke.mutate(mandate.id)
                  }}
                >
                  Révoquer
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
      {revoke.isError && <Alert tone="error">{errorMessage(revoke.error)}</Alert>}

      {canManage && (
        <form key={formKey} onSubmit={submit} noValidate className="space-y-3 rounded-md bg-slate-50 p-3">
          <p className="text-sm font-medium text-slate-800">Ajouter un mandat signé (PDF, 5 Mo au plus)</p>
          <InputField
            label="Fichier PDF"
            type="file"
            accept="application/pdf"
            required
            onChange={(event) => setFile(event.currentTarget.files?.[0] ?? null)}
          />
          <div className="grid gap-3 sm:grid-cols-2">
            <InputField label="Signé le" type="date" required value={signedOn} max={todayIsoDate()} onChange={(event) => setSignedOn(event.currentTarget.value)} />
            <InputField label="Valable jusqu'au" type="date" required value={expiresOn} min={signedOn} onChange={(event) => setExpiresOn(event.currentTarget.value)} />
          </div>
          {upload.isError && <Alert tone="error">{errorMessage(upload.error)}</Alert>}
          <Button type="submit" loading={upload.isPending} disabled={file === null || expiresOn === ''}>
            Téléverser le mandat
          </Button>
        </form>
      )}
    </div>
  )
}
