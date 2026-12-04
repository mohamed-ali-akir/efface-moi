import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { act, renderHook, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import type { ReactNode } from 'react'
import { Route, Routes } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as authApi from '../../api/auth'
import * as metaApi from '../../api/meta'
import { LoginPage } from '../../pages/LoginPage'
import { renderWithProviders } from '../../test/utils'
import type { User } from '../../types/api'
import { RequireAuth } from './RouteGuards'
import { USER_KEY, useLogin } from './useAuth'

vi.mock('../../api/auth')
vi.mock('../../api/meta')

const camille: User = { id: 2, name: 'Camille', email: 'camille@test', email_verified: true, google_email: null }

beforeEach(() => {
  vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, demo_credentials: null })
})

describe('Session', () => {
  it('la connexion vide le cache du compte précédent', async () => {
    const queryClient = new QueryClient()
    queryClient.setQueryData(['requests', 'list'], [{ id: 99, subject: 'Demande du compte précédent' }])
    vi.mocked(authApi.login).mockResolvedValue(camille)
    const wrapper = ({ children }: { children: ReactNode }) => <QueryClientProvider client={queryClient}>{children}</QueryClientProvider>
    const { result } = renderHook(() => useLogin(), { wrapper })

    await act(() => result.current.mutateAsync({ email: camille.email, password: 'secret-de-test' }))

    expect(queryClient.getQueryData(['requests', 'list'])).toBeUndefined()
    expect(queryClient.getQueryData(USER_KEY)).toEqual(camille)
  })

  it('session illisible (erreur serveur) : message et bouton Réessayer, pas un chargement sans fin', async () => {
    vi.mocked(authApi.fetchUser).mockRejectedValue(new Error('Erreur 500'))
    renderWithProviders(
      <Routes>
        <Route element={<RequireAuth />}>
          <Route path="/" element={<p>Tableau de bord</p>} />
        </Route>
      </Routes>,
    )

    expect(await screen.findByText('Impossible de vérifier votre session')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Réessayer' })).toBeInTheDocument()
    expect(screen.queryByText('Tableau de bord')).not.toBeInTheDocument()
  })

  it('l\'erreur de connexion disparaît quand une erreur de saisie la remplace', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue(null)
    vi.mocked(authApi.login).mockRejectedValue(new Error('refus'))
    const user = userEvent.setup()
    renderWithProviders(<LoginPage />, { route: '/login' })

    await user.type(screen.getByLabelText('Adresse e-mail'), 'camille@example.test')
    await user.type(screen.getByLabelText('Mot de passe'), 'mauvais')
    await user.click(screen.getByRole('button', { name: 'Se connecter' }))
    expect(await screen.findByText('Une erreur inattendue est survenue.')).toBeInTheDocument()

    // Mot de passe vidé (l'e-mail reste valide) : l'ancienne condition ne regardait que l'e-mail.
    await user.clear(screen.getByLabelText('Mot de passe'))
    await user.click(screen.getByRole('button', { name: 'Se connecter' }))

    expect(await screen.findByLabelText('Mot de passe')).toHaveAttribute('aria-invalid', 'true')
    expect(screen.queryByText('Une erreur inattendue est survenue.')).not.toBeInTheDocument()
  })

  it('démo : l\'échec de la connexion s\'affiche même après une saisie incomplète', async () => {
    vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: true, demo_credentials: { email: 'demo@example.test', password: 'demo' } })
    vi.mocked(authApi.fetchUser).mockResolvedValue(null)
    vi.mocked(authApi.login).mockRejectedValue(new Error('refus'))
    const user = userEvent.setup()
    renderWithProviders(<LoginPage />, { route: '/login' })

    await user.click(screen.getByRole('button', { name: 'Se connecter' }))
    expect(await screen.findByLabelText('Adresse e-mail')).toHaveAttribute('aria-invalid', 'true')

    await user.click(await screen.findByRole('button', { name: 'Essayer la démo' }))

    expect(await screen.findByText('Une erreur inattendue est survenue.')).toBeInTheDocument()
  })
})
