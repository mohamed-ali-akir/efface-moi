import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Route, Routes } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as accountApi from '../api/account'
import * as authApi from '../api/auth'
import * as metaApi from '../api/meta'
import { AuthLayout } from '../features/auth/AuthLayout'
import { GmailConnection } from '../features/settings/GmailConnection'
import { ProfileForm } from '../features/settings/ProfileForm'
import { ForgotPasswordPage } from '../pages/ForgotPasswordPage'
import { NotFoundPage } from '../pages/NotFoundPage'
import { renderWithProviders } from '../test/utils'
import type { User } from '../types/api'
import { Layout } from './Layout'
import { PublicLayout } from './PublicLayout'
import { InputField } from './ui/Field'

vi.mock('../api/account')
vi.mock('../api/auth')
vi.mock('../api/meta')

const camille: User = { id: 1, name: 'Camille', email: 'camille@example.test', email_verified: false, google_email: null }

function demo(on: boolean) {
  vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: on, demo_credentials: on ? { email: 'demo@example.test', password: 'demo' } : null })
}

beforeEach(() => {
  demo(false)
  vi.mocked(authApi.fetchUser).mockResolvedValue(null)
})

describe('Démo : pas de formulaire voué au refus', () => {
  it('mot de passe oublié : message au lieu du formulaire', async () => {
    demo(true)
    renderWithProviders(<ForgotPasswordPage />, { route: '/forgot-password' })

    expect(await screen.findByText(/désactivée dans la démo/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Envoyer le lien' })).not.toBeInTheDocument()
  })

  it('pages publiques : pas de lien « Créer un compte »', async () => {
    demo(true)
    renderWithProviders(
      <Routes>
        <Route element={<PublicLayout />}>
          <Route path="/" element={<p>Vos données</p>} />
        </Route>
      </Routes>,
    )

    expect(await screen.findByText('Vos données')).toBeInTheDocument()
    await vi.waitFor(() => expect(metaApi.fetchMeta).toHaveBeenCalled())
    await vi.waitFor(() => expect(screen.queryByRole('link', { name: 'Créer un compte' })).not.toBeInTheDocument())
  })

  it('profil : champs désactivés', async () => {
    demo(true)
    vi.mocked(accountApi.fetchProfile).mockResolvedValue({ first_name: 'Camille', last_name: 'Martin', postal_address: null, phone: null, auto_scan: false })
    renderWithProviders(<ProfileForm />)

    const prenom = await screen.findByLabelText('Prénom')
    await vi.waitFor(() => expect(prenom).toBeDisabled())
  })
})

describe('Erreurs signalées au lieu d\'un clic sans effet', () => {
  it('déconnexion et renvoi du lien refusés : message affiché', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue(camille)
    vi.mocked(authApi.logout).mockRejectedValue(new Error('refus'))
    vi.mocked(authApi.resendVerificationEmail).mockRejectedValue(new Error('refus'))
    const user = userEvent.setup()
    renderWithProviders(
      <Routes>
        <Route element={<Layout />}>
          <Route path="/" element={<p>Accueil</p>} />
        </Route>
      </Routes>,
    )

    await user.click(await screen.findByRole('button', { name: 'Se déconnecter' }))
    expect(await screen.findByText(/La déconnexion a échoué/)).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: 'Renvoyer le lien' }))
    expect(await screen.findByText(/Le lien n'a pas pu être renvoyé/)).toBeInTheDocument()
  })

  it('Gmail déconnecté : le message « Gmail est connecté » du retour de Google disparaît', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValueOnce({ ...camille, email_verified: true, google_email: 'camille@gmail.test' }).mockResolvedValue({ ...camille, email_verified: true })
    vi.mocked(accountApi.disconnectGoogle).mockResolvedValue(undefined)
    const user = userEvent.setup()
    renderWithProviders(<GmailConnection />, { route: '/settings?google=connected' })

    expect(await screen.findByText('Gmail est connecté.')).toBeInTheDocument()
    await user.click(await screen.findByRole('button', { name: 'Déconnecter Gmail' }))

    expect(await screen.findByRole('link', { name: 'Connecter Gmail' })).toBeInTheDocument()
    expect(screen.queryByText('Gmail est connecté.')).not.toBeInTheDocument()
  })
})

describe('Accessibilité', () => {
  it('l\'aide d\'un champ est reliée au champ', () => {
    renderWithProviders(<InputField label="Adresse de la page" hint="Copiez l'adresse complète." />)

    expect(screen.getByLabelText('Adresse de la page')).toHaveAccessibleDescription("Copiez l'adresse complète.")
  })

  it('pages de connexion et 404 : un repère <main>', async () => {
    const { unmount } = renderWithProviders(
      <AuthLayout title="Connexion" footer={null}>
        <p>Formulaire</p>
      </AuthLayout>,
    )
    expect(screen.getByRole('main')).toHaveTextContent('Formulaire')
    unmount()

    renderWithProviders(<NotFoundPage />)
    expect(screen.getByRole('main')).toHaveTextContent('Page introuvable')
  })
})
