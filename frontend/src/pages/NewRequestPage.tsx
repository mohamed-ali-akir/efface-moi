import { PageHeader } from '../components/ui/PageHeader'
import { NewRequestWizard } from '../features/requests/wizard/NewRequestWizard'

export function NewRequestPage() {
  return (
    <>
      <PageHeader
        title="Nouvelle demande"
        description="Exercez vos droits sur des données personnelles publiées sur un site : effacement, accès, rectification ou limitation (RGPD, art. 15 à 21)."
      />
      <NewRequestWizard />
    </>
  )
}
