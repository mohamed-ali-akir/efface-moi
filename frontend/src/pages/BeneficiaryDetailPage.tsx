import { Link, useNavigate, useParams } from 'react-router'
import { beneficiaryExportUrl } from '../api/beneficiaries'
import { Alert } from '../components/ui/Alert'
import { Button } from '../components/ui/Button'
import { buttonClasses } from '../components/ui/buttonClasses'
import { Card } from '../components/ui/Card'
import { PageHeader } from '../components/ui/PageHeader'
import { Spinner } from '../components/ui/Spinner'
import { BeneficiaryForm } from '../features/beneficiaries/BeneficiaryForm'
import { MandatePanel } from '../features/beneficiaries/MandatePanel'
import { useBeneficiary, useDeleteBeneficiary, useUpdateBeneficiary } from '../features/beneficiaries/useBeneficiaries'
import { errorMessage } from '../lib/errors'

/** Dossier d'un usager : identité, mandats, et départ d'une demande ou d'une recherche à son nom. */
export function BeneficiaryDetailPage() {
  const id = Number(useParams().id)
  const navigate = useNavigate()
  const { data: beneficiary, isPending, isError, error } = useBeneficiary(id)
  const update = useUpdateBeneficiary(id)
  const remove = useDeleteBeneficiary()

  if (isPending) return <Spinner />
  if (isError) return <Alert tone="error">{errorMessage(error)}</Alert>

  const name = `${beneficiary.first_name} ${beneficiary.last_name}`
  const canAct = beneficiary.can_manage && beneficiary.has_valid_mandate

  return (
    <>
      <PageHeader
        title={name}
        description={beneficiary.can_manage ? undefined : 'Consultation seulement : seul l\'agent qui suit cet usager modifie son dossier.'}
        actions={
          canAct && (
            <div className="flex flex-wrap gap-2">
              <Link to={`/requests/new?beneficiary=${beneficiary.id}`} className={buttonClasses('primary')}>
                Nouvelle demande
              </Link>
              <Link to={`/scanner?beneficiary=${beneficiary.id}`} className={buttonClasses('secondary')}>
                Rechercher ses données
              </Link>
            </div>
          )
        }
      />

      <div className="space-y-6">
        {beneficiary.can_manage && !beneficiary.has_valid_mandate && (
          <Alert tone="info">Téléversez le mandat signé de l'usager : sans lui, aucune lettre ni recherche n'est possible.</Alert>
        )}

        <Card title="Mandats">
          <MandatePanel beneficiary={beneficiary} canManage={beneficiary.can_manage} />
        </Card>

        {beneficiary.can_manage && (
          <Card title="Identité">
            <BeneficiaryForm
              key={beneficiary.id}
              initial={beneficiary}
              submitLabel="Enregistrer"
              pending={update.isPending}
              error={update.error}
              onSubmit={(input, setServerErrors) => update.mutate(input, { onError: setServerErrors })}
            />
            {update.isSuccess && <p className="mt-2 text-sm text-emerald-700">Dossier enregistré.</p>}
          </Card>
        )}

        <Card title="Données de l'usager">
          <div className="flex flex-wrap gap-2">
            <a href={beneficiaryExportUrl(beneficiary.id)} className={buttonClasses('secondary')}>
              Exporter son dossier (JSON)
            </a>
            {beneficiary.can_manage && (
              <Button
                variant="danger"
                loading={remove.isPending}
                onClick={() => {
                  if (window.confirm(`Effacer définitivement le dossier de ${name} (mandats et demandes compris) ?`)) {
                    remove.mutate(beneficiary.id, { onSuccess: () => navigate('/beneficiaries') })
                  }
                }}
              >
                Effacer le dossier
              </Button>
            )}
          </div>
          {remove.isError && <Alert tone="error">{errorMessage(remove.error)}</Alert>}
        </Card>
      </div>
    </>
  )
}
