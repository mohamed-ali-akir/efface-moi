import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { AxiosError, AxiosHeaders } from 'axios'
import { Route, Routes } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as authApi from '../api/auth'
import * as metaApi from '../api/meta'
import { renderWithProviders } from '../test/utils'
import { InvitationPage } from './InvitationPage'
import { LoginPage } from './LoginPage'

vi.mock('../api/auth')
vi.mock('../api/meta')

function httpError(status: number) {
  const headers = new AxiosHeaders()
  return new AxiosError('erreur', 'ERR', { headers }, null, { status, statusText: '', headers, config: { headers }, data: {} })
}

function renderInvitation() {
  return renderWithProviders(
    <Routes>
      <Route path="/invitations/:token" element={<InvitationPage />} />
      <Route path="/" element={<p>Accueil</p>} />
    </Routes>,
    { route: '/invitations/jeton-de-test' },
  )
}

beforeEach(() => {
  vi.mocked(authApi.fetchUser).mockResolvedValue(null)
})

describe("Invitation d'un agent", () => {
  it('crée le compte depuis le lien, sans demander l\'adresse', async () => {
    vi.mocked(authApi.fetchInvitation).mockResolvedValue({ email: 'agent@exemple.test', role: 'agent', expires_at: '2026-12-17T10:00:00+00:00' })
    vi.mocked(authApi.acceptInvitation).mockResolvedValue({ id: 2, name: 'Camille Martin', email: 'agent@exemple.test', email_verified: true, role: 'agent', google_email: null })
    const user = userEvent.setup()
    renderInvitation()

    expect(await screen.findByText('agent@exemple.test')).toBeInTheDocument()
    expect(screen.queryByLabelText('Adresse e-mail')).not.toBeInTheDocument()
    await user.type(screen.getByLabelText('Prénom'), 'Camille')
    await user.type(screen.getByLabelText('Nom'), 'Martin')
    await user.type(screen.getByLabelText('Mot de passe'), 'un-mot-de-passe-solide')
    await user.type(screen.getByLabelText('Confirmer le mot de passe'), 'un-mot-de-passe-solide')
    await user.click(screen.getByRole('button', { name: 'Créer mon compte' }))

    expect(authApi.acceptInvitation).toHaveBeenCalledWith('jeton-de-test', {
      first_name: 'Camille',
      last_name: 'Martin',
      password: 'un-mot-de-passe-solide',
      password_confirmation: 'un-mot-de-passe-solide',
    })
    expect(await screen.findByText('Accueil')).toBeInTheDocument()
  })

  it('explique qu\'un lien expiré doit être redemandé', async () => {
    vi.mocked(authApi.fetchInvitation).mockRejectedValue(httpError(410))
    renderInvitation()

    expect(await screen.findByText(/Cette invitation a expiré/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Créer mon compte' })).not.toBeInTheDocument()
  })

  it('refuse un lien inconnu ou déjà utilisé', async () => {
    vi.mocked(authApi.fetchInvitation).mockRejectedValue(httpError(404))
    renderInvitation()

    expect(await screen.findByText(/inconnu ou a déjà servi/)).toBeInTheDocument()
  })

  it('cache le lien d\'inscription en mode structure', async () => {
    vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, mode: 'structure', registration_open: false })
    renderWithProviders(<LoginPage />, { route: '/login' })

    expect(await screen.findByText(/Demandez une invitation/)).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Créer un compte' })).not.toBeInTheDocument()
  })
})
