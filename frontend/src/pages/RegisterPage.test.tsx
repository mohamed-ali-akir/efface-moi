import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { AxiosError, AxiosHeaders } from 'axios'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as authApi from '../api/auth'
import * as metaApi from '../api/meta'
import { renderWithProviders } from '../test/utils'
import { RegisterPage } from './RegisterPage'

vi.mock('../api/auth')
vi.mock('../api/meta')

beforeEach(() => {
  vi.mocked(authApi.fetchUser).mockResolvedValue(null)
  vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, demo_credentials: null })
})

async function fill(password: string, confirmation: string) {
  const user = userEvent.setup()
  await user.type(screen.getByLabelText('Prénom'), 'Camille')
  await user.type(screen.getByLabelText('Nom'), 'Martin')
  await user.type(screen.getByLabelText('Adresse e-mail'), 'camille@exemple.test')
  await user.type(screen.getByLabelText('Mot de passe'), password)
  await user.type(screen.getByLabelText('Confirmer le mot de passe'), confirmation)
  await user.click(screen.getByRole('button', { name: 'Créer mon compte' }))
}

describe('Inscription', () => {
  it('vérifie le formulaire avant tout appel au serveur', async () => {
    renderWithProviders(<RegisterPage />, { route: '/register' })

    await fill('court', 'autre')

    // L'indice « 10 caractères minimum. » laisse sa place au message d'erreur, annoncé (role="alert").
    expect(await screen.findByText('10 caractères minimum.')).toHaveAttribute('role', 'alert')
    expect(screen.getByText('Les mots de passe ne correspondent pas.')).toBeInTheDocument()
    expect(authApi.register).not.toHaveBeenCalled()
  })

  it('affiche sous le champ le refus du serveur (mot de passe présent dans une fuite)', async () => {
    const message = 'Ce mot de passe apparaît dans une fuite de données connue. Choisissez-en un autre.'
    vi.mocked(authApi.register).mockRejectedValue(
      new AxiosError('422', 'ERR_BAD_REQUEST', undefined, undefined, {
        status: 422,
        statusText: 'Unprocessable',
        headers: {},
        config: { headers: new AxiosHeaders() },
        data: { message, errors: { password: [message] } },
      }),
    )
    renderWithProviders(<RegisterPage />, { route: '/register' })

    await fill('motdepasse12', 'motdepasse12')

    expect(await screen.findByText(message)).toBeInTheDocument()
    expect(screen.getByLabelText('Mot de passe')).toHaveAttribute('aria-invalid', 'true')
    expect(vi.mocked(authApi.register).mock.calls[0][0]).toMatchObject({ email: 'camille@exemple.test', first_name: 'Camille' })
  })

  it('en démo, n\'affiche pas le formulaire (le serveur refuse l\'inscription)', async () => {
    vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: true, demo_credentials: { email: 'demo@example.test', password: 'demo-efface-moi' } })
    renderWithProviders(<RegisterPage />, { route: '/register' })

    expect(await screen.findByText('L\'inscription est désactivée dans la démo.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Créer mon compte' })).not.toBeInTheDocument()
    expect(authApi.register).not.toHaveBeenCalled()
  })

  it('renvoie vers la page de confidentialité, lisible sans compte', () => {
    renderWithProviders(<RegisterPage />, { route: '/register' })

    expect(screen.getByRole('link', { name: 'Ce que nous faisons de vos données' })).toHaveAttribute('href', '/privacy')
  })
})
