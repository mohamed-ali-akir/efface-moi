import { screen } from '@testing-library/react'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as authApi from './api/auth'
import * as metaApi from './api/meta'
import { App } from './App'
import { renderWithProviders } from './test/utils'

vi.mock('./api/auth')
vi.mock('./api/meta')

beforeEach(() => {
  vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, mode: 'particulier', registration_open: true })
})

describe('Page « Ce que nous faisons de vos données »', () => {
  it('se lit sans compte : le formulaire d\'inscription y renvoie', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue(null)
    renderWithProviders(<App />, { route: '/privacy' })

    expect(await screen.findByRole('heading', { name: 'Ce que nous faisons de vos données' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Créer un compte' })).toHaveAttribute('href', '/register')
    // Pas de menu de l'espace connecté pour un visiteur.
    expect(screen.queryByRole('link', { name: 'Tableau de bord' })).not.toBeInTheDocument()
  })

  it('décrit le scanner, ses destinataires et les vraies durées de conservation', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue(null)
    renderWithProviders(<App />, { route: '/privacy' })

    expect(await screen.findByRole('heading', { name: 'La recherche de vos données en ligne' })).toBeInTheDocument()
    expect(screen.getByText(/API Recherche d'entreprises/)).toBeInTheDocument()
    expect(screen.getByText(/supprimés 6 mois après votre décision/)).toBeInTheDocument()
    expect(screen.getByText(/Historique des recherches : supprimé 12 mois/)).toBeInTheDocument()
  })

  it('garde le menu habituel pour un utilisateur connecté', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue({ id: 1, name: 'Camille Martin', email: 'camille@exemple.test', email_verified: true, role: 'agent', google_email: null })
    renderWithProviders(<App />, { route: '/privacy' })

    expect(await screen.findByRole('heading', { name: 'Ce que nous faisons de vos données' })).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Tableau de bord' })).toBeInTheDocument()
  })

  it('une page privée renvoie toujours un visiteur vers la connexion', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue(null)
    renderWithProviders(<App />, { route: '/settings' })

    expect(await screen.findByRole('heading', { name: 'Connexion' })).toBeInTheDocument()
  })
})
