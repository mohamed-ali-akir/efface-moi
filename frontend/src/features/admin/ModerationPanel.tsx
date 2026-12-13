import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState, type FormEvent } from 'react'
import { fetchPendingOrganizations, rejectOrganization, verifyOrganization, type VerifyContactInput } from '../../api/admin'
import { Alert } from '../../components/ui/Alert'
import { Button } from '../../components/ui/Button'
import { Card } from '../../components/ui/Card'
import { InputField } from '../../components/ui/Field'
import { Spinner } from '../../components/ui/Spinner'
import { errorMessage } from '../../lib/errors'
import type { Organization } from '../../types/api'

/**
 * Contacts d'organismes saisis par les agents : l'admin les contrôle sur le site officiel de l'organisme, note la page
 * où il les a relevés, puis valide (envoi automatique permis) ou rejette (contact effacé).
 */
export function ModerationPanel() {
  const pending = useQuery({ queryKey: ['admin-moderation'], queryFn: fetchPendingOrganizations })

  return (
    <Card title={`Contacts d'organismes à vérifier (${pending.data?.length ?? 0})`}>
      {pending.isPending && <Spinner />}
      {pending.isError && <Alert tone="error">{errorMessage(pending.error)}</Alert>}
      {pending.data?.length === 0 && <p className="text-sm text-slate-700">Aucun contact en attente.</p>}
      <div className="space-y-4">
        {pending.data?.map((organization) => <PendingContact key={organization.id} organization={organization} />)}
      </div>
    </Card>
  )
}

function PendingContact({ organization }: { organization: Organization }) {
  const queryClient = useQueryClient()
  const done = () => {
    void queryClient.invalidateQueries({ queryKey: ['admin-moderation'] })
    void queryClient.invalidateQueries({ queryKey: ['organizations'] })
  }
  const verify = useMutation({ mutationFn: (input: VerifyContactInput) => verifyOrganization(organization.id, input), onSuccess: done })
  const reject = useMutation({ mutationFn: () => rejectOrganization(organization.id), onSuccess: done })
  const [email, setEmail] = useState(organization.privacy_email ?? '')
  const [form, setForm] = useState(organization.privacy_form_url ?? '')
  const [source, setSource] = useState('')

  const submit = (event: FormEvent) => {
    event.preventDefault()
    verify.mutate({ privacy_email: email.trim() || null, privacy_form_url: form.trim() || null, dpo_name: organization.dpo_name, contact_source_url: source.trim() })
  }

  return (
    <form onSubmit={submit} noValidate className="space-y-3 rounded-md bg-slate-50 p-3 text-sm" aria-label={`Contact de ${organization.name}`}>
      <p className="font-medium text-slate-900">
        {organization.name} <span className="font-normal text-slate-500">({organization.domain})</span>
      </p>
      <div className="grid gap-3 sm:grid-cols-2">
        <InputField label="E-mail de contact RGPD" type="email" value={email} onChange={(e) => setEmail(e.currentTarget.value)} />
        <InputField label="Formulaire de contact (adresse)" type="url" value={form} onChange={(e) => setForm(e.currentTarget.value)} />
      </div>
      <InputField
        label="Page officielle où vous avez relevé ce contact"
        type="url"
        value={source}
        hint="Exemple : la politique de confidentialité du site de l'organisme."
        onChange={(e) => setSource(e.currentTarget.value)}
      />
      {(verify.isError || reject.isError) && <Alert tone="error">{errorMessage(verify.error ?? reject.error)}</Alert>}
      <div className="flex gap-2">
        <Button type="submit" loading={verify.isPending} disabled={source.trim() === '' || (email.trim() === '' && form.trim() === '')}>
          Valider le contact
        </Button>
        <Button variant="secondary" loading={reject.isPending} onClick={() => reject.mutate()}>
          Rejeter
        </Button>
      </div>
    </form>
  )
}
