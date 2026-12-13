import { useState } from 'react'
import { Link, useNavigate } from 'react-router'
import { Alert } from '../components/ui/Alert'
import { Button } from '../components/ui/Button'
import { Card } from '../components/ui/Card'
import { PageHeader } from '../components/ui/PageHeader'
import { Spinner } from '../components/ui/Spinner'
import { BeneficiaryForm } from '../features/beneficiaries/BeneficiaryForm'
import { useBeneficiaries, useCreateBeneficiary } from '../features/beneficiaries/useBeneficiaries'
import { errorMessage } from '../lib/errors'

/** Mode structure : les usagers suivis par l'agent (tous ceux de l'instance pour un admin, en lecture). */
export function BeneficiariesPage() {
  const navigate = useNavigate()
  const beneficiaries = useBeneficiaries()
  const create = useCreateBeneficiary()
  const [adding, setAdding] = useState(false)

  return (
    <>
      <PageHeader
        title="Usagers"
        description="Chaque demande et chaque recherche se font au nom d'un usager, sous mandat signé en vigueur."
        actions={!adding && <Button onClick={() => setAdding(true)}>Nouvel usager</Button>}
      />

      <div className="space-y-6">
        {adding && (
          <Card title="Nouvel usager">
            <BeneficiaryForm
              submitLabel="Créer le dossier"
              pending={create.isPending}
              error={create.error}
              onSubmit={(input, setServerErrors) =>
                create.mutate(input, {
                  // Étape suivante : téléverser son mandat, sur la page du dossier.
                  onSuccess: (beneficiary) => navigate(`/beneficiaries/${beneficiary.id}`),
                  onError: setServerErrors,
                })
              }
            />
          </Card>
        )}

        {beneficiaries.isPending && <Spinner />}
        {beneficiaries.isError && <Alert tone="error">{errorMessage(beneficiaries.error)}</Alert>}
        {beneficiaries.data?.length === 0 && !adding && <p className="text-sm text-slate-600">Aucun usager pour l'instant.</p>}
        {beneficiaries.data && beneficiaries.data.length > 0 && (
          <Card>
            <ul className="divide-y divide-slate-100">
              {beneficiaries.data.map((beneficiary) => (
                <li key={beneficiary.id} className="flex items-center justify-between gap-2 py-2 text-sm">
                  <Link to={`/beneficiaries/${beneficiary.id}`} className="font-medium text-indigo-600 hover:underline">
                    {beneficiary.first_name} {beneficiary.last_name}
                  </Link>
                  <span className={beneficiary.has_valid_mandate ? 'text-emerald-700' : 'text-amber-700'}>
                    {beneficiary.has_valid_mandate ? 'Mandat en vigueur' : 'Pas de mandat en vigueur'}
                  </span>
                </li>
              ))}
            </ul>
          </Card>
        )}
      </div>
    </>
  )
}
