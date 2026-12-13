import { useForm } from 'react-hook-form'
import { Alert } from '../../components/ui/Alert'
import { Button } from '../../components/ui/Button'
import { InputField, TextareaField } from '../../components/ui/Field'
import type { BeneficiaryInput } from '../../api/beneficiaries'
import { applyServerErrors, errorMessage } from '../../lib/errors'
import type { Beneficiary } from '../../types/api'

interface FormValues {
  first_name: string
  last_name: string
  email: string
  postal_address: string
  phone: string
}

interface BeneficiaryFormProps {
  initial?: Beneficiary
  submitLabel: string
  pending: boolean
  error: unknown
  onSubmit: (input: BeneficiaryInput, setServerErrors: (error: unknown) => void) => void
}

/** Identité de l'usager : c'est elle que portent la lettre et la recherche (champs vides envoyés comme absents). */
export function BeneficiaryForm({ initial, submitLabel, pending, error, onSubmit }: BeneficiaryFormProps) {
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm<FormValues>({
    defaultValues: {
      first_name: initial?.first_name ?? '',
      last_name: initial?.last_name ?? '',
      email: initial?.email ?? '',
      postal_address: initial?.postal_address ?? '',
      phone: initial?.phone ?? '',
    },
  })

  const submit = (values: FormValues) =>
    onSubmit(
      {
        first_name: values.first_name.trim(),
        last_name: values.last_name.trim(),
        email: values.email.trim() || null,
        postal_address: values.postal_address.trim() || null,
        phone: values.phone.trim() || null,
      },
      (serverError) => applyServerErrors(serverError, setError),
    )

  const required = { required: 'Champ obligatoire.' }

  return (
    <form onSubmit={handleSubmit(submit)} noValidate className="space-y-4">
      <div className="grid gap-4 sm:grid-cols-2">
        <InputField label="Prénom" autoComplete="off" error={errors.first_name?.message} {...register('first_name', required)} />
        <InputField label="Nom" autoComplete="off" error={errors.last_name?.message} {...register('last_name', required)} />
        <InputField label="Adresse e-mail (facultatif)" type="email" autoComplete="off" error={errors.email?.message} {...register('email')} />
        <InputField label="Téléphone (facultatif)" autoComplete="off" error={errors.phone?.message} {...register('phone')} />
      </div>
      <TextareaField label="Adresse postale (facultatif)" rows={2} error={errors.postal_address?.message} {...register('postal_address')} />
      {error != null && Object.keys(errors).length === 0 && <Alert tone="error">{errorMessage(error)}</Alert>}
      <Button type="submit" loading={pending}>
        {submitLabel}
      </Button>
    </form>
  )
}
