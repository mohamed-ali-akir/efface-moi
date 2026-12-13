import { Link } from 'react-router'
import { Alert } from '../../components/ui/Alert'
import { SelectField } from '../../components/ui/Field'
import { Spinner } from '../../components/ui/Spinner'
import { errorMessage } from '../../lib/errors'
import { useBeneficiaries } from './useBeneficiaries'

interface BeneficiaryPickerProps {
  value: number | null
  onChange: (id: number | null) => void
  label?: string
}

/**
 * Mode structure : choix de l'usager au nom duquel l'agent agit. Seuls les usagers sous mandat en vigueur sont
 * proposés (le serveur refuse les autres de toute façon).
 */
export function BeneficiaryPicker({ value, onChange, label = 'Usager concerné' }: BeneficiaryPickerProps) {
  const { data, isPending, isError, error } = useBeneficiaries()

  if (isPending) return <Spinner />
  if (isError) return <Alert tone="error">{errorMessage(error)}</Alert>

  const eligible = data.filter((beneficiary) => beneficiary.has_valid_mandate)
  if (eligible.length === 0) {
    return (
      <Alert tone="info">
        Aucun usager sous mandat en vigueur.{' '}
        <Link to="/beneficiaries" className="font-semibold text-indigo-600 hover:underline">
          Créez son dossier et téléversez son mandat
        </Link>{' '}
        d'abord.
      </Alert>
    )
  }

  return (
    <SelectField
      label={label}
      value={value === null ? '' : String(value)}
      onChange={(event) => onChange(event.currentTarget.value === '' ? null : Number(event.currentTarget.value))}
      options={[
        { value: '', label: 'Choisir un usager…' },
        ...eligible.map((beneficiary) => ({ value: String(beneficiary.id), label: `${beneficiary.first_name} ${beneficiary.last_name}` })),
      ]}
    />
  )
}
