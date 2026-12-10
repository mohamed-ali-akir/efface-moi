import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as authApi from '../api/auth'
import * as metaApi from '../api/meta'
import { renderWithProviders } from '../test/utils'
import { LoginPage } from './LoginPage'

vi.mock('../api/auth')
vi.mock('../api/meta')

beforeEach(() => {
  vi.mocked(authApi.fetchUser).mockResolvedValue(null)
})

describe('Connexion et mode démo', () => {
  it('hors démo : liens d\'inscription et de mot de passe oublié, pas de bandeau', async () => {
    vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, mode: 'particulier', registration_open: true })
    renderWithProviders(<LoginPage />, { route: '/login' })

    expect(await screen.findByRole('link', { name: 'Créer un compte' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Mot de passe oublié ?' })).toBeInTheDocument()
    expect(screen.queryByRole('note')).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Essayer la démo' })).not.toBeInTheDocument()
  })

  it('en démo : bandeau et entrée en un clic, sans identifiants ni formulaire', async () => {
    vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: true, mode: 'particulier', registration_open: false })
    vi.mocked(authApi.enterDemo).mockResolvedValue({ id: 1, name: 'Camille Démo', email: 'demo@example.test', email_verified: true, role: 'agent', google_email: null })
    const user = userEvent.setup()
    renderWithProviders(<LoginPage />, { route: '/login' })

    await user.click(await screen.findByRole('button', { name: 'Essayer la démo' }))

    expect(authApi.enterDemo).toHaveBeenCalledOnce()
    expect(authApi.login).not.toHaveBeenCalled()
    expect(screen.getByRole('note')).toHaveTextContent(/Mode démo/)
    expect(screen.queryByText(/demo-efface-moi|mot de passe :/i)).not.toBeInTheDocument()
    expect(screen.queryByLabelText('Mot de passe')).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Créer un compte' })).not.toBeInTheDocument()
    expect(screen.queryByRole('link', { name: 'Mot de passe oublié ?' })).not.toBeInTheDocument()
  })

  it('en démo : un refus (trop de tentatives) s\'affiche', async () => {
    vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: true, mode: 'particulier', registration_open: false })
    vi.mocked(authApi.enterDemo).mockRejectedValue(new Error('refus'))
    const user = userEvent.setup()
    renderWithProviders(<LoginPage />, { route: '/login' })

    await user.click(await screen.findByRole('button', { name: 'Essayer la démo' }))

    expect(await screen.findByText('Une erreur inattendue est survenue.')).toBeInTheDocument()
  })
})
