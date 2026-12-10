import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as accountApi from '../../api/account'
import * as authApi from '../../api/auth'
import * as metaApi from '../../api/meta'
import { renderWithProviders } from '../../test/utils'
import type { Profile, User } from '../../types/api'
import { useUser } from '../auth/useAuth'
import { ProfileForm } from './ProfileForm'

vi.mock('../../api/account')
vi.mock('../../api/auth')
vi.mock('../../api/meta')

const profile: Profile = { first_name: 'Camille', last_name: 'Martin', postal_address: null, phone: null, auto_scan: false }
const user: User = { id: 1, name: 'Camille Martin', email: 'c@test', email_verified: true, role: 'agent', google_email: null }

/** Le nom du compte, tel que l'en-tête de l'application l'affiche (Layout). */
function HeaderName() {
  const { data } = useUser()
  return <p data-testid="header-name">{data?.name}</p>
}

beforeEach(() => {
  vi.mocked(accountApi.fetchProfile).mockResolvedValue(profile)
  vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, mode: 'particulier', registration_open: true })
})

describe('Formulaire du profil', () => {
  it('enregistre le profil et met à jour le nom affiché dans l\'en-tête', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValueOnce(user).mockResolvedValue({ ...user, name: 'Camille Durand' })
    vi.mocked(accountApi.updateProfile).mockResolvedValue({ ...profile, last_name: 'Durand' })
    const ui = userEvent.setup()
    renderWithProviders(
      <>
        <HeaderName />
        <ProfileForm />
      </>,
    )

    expect(await screen.findByText('Camille Martin')).toHaveAttribute('data-testid', 'header-name')
    const lastName = await screen.findByLabelText('Nom')
    await ui.clear(lastName)
    await ui.type(lastName, 'Durand')
    await ui.click(screen.getByRole('button', { name: 'Enregistrer' }))

    expect(await screen.findByText('Profil enregistré.')).toBeInTheDocument()
    expect(vi.mocked(accountApi.updateProfile).mock.calls[0][0]).toMatchObject({ first_name: 'Camille', last_name: 'Durand' })
    expect(await screen.findByText('Camille Durand')).toHaveAttribute('data-testid', 'header-name')
  })

  it('n\'affiche pas de bouton d\'enregistrement en démo', async () => {
    vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: true, mode: 'particulier', registration_open: false })
    renderWithProviders(<ProfileForm />)

    expect(await screen.findByText(/ne se modifie pas dans la démo/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Enregistrer' })).not.toBeInTheDocument()
  })
})
