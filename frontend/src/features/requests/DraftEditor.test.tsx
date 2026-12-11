import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import * as authApi from '../../api/auth'
import * as metaApi from '../../api/meta'
import * as requestsApi from '../../api/requests'
import { makeRequest, renderWithProviders } from '../../test/utils'
import { DraftEditor } from './DraftEditor'

vi.mock('../../api/auth')
vi.mock('../../api/requests')
vi.mock('../../api/meta')

describe('Éditeur de brouillon', () => {
  it('dit pourquoi une lettre sans objet n\'est pas enregistrée, au lieu de ne rien faire', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue(null)
    const user = userEvent.setup()
    renderWithProviders(<DraftEditor request={makeRequest()} onSent={() => {}} />)

    await user.clear(screen.getByLabelText('Objet'))
    await user.click(screen.getByRole('button', { name: 'Enregistrer les modifications' }))

    expect(await screen.findByText('L\'objet est obligatoire.')).toBeInTheDocument()
    expect(requestsApi.updateRequest).not.toHaveBeenCalled()
  })

  it('transmet le nombre d\'échecs d\'AVANT l\'envoi, même si la réponse contient déjà le nouvel échec', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue({ id: 1, name: 'Camille', email: 'c@test', email_verified: true, role: 'agent', google_email: 'c@gmail.test' })
    const failure = { id: 7, type: 'send_failed' as const, label: 'Échec', payload: {}, occurred_at: '2026-10-10T08:00:00+00:00' }
    vi.mocked(requestsApi.sendRequest).mockResolvedValue(makeRequest({ events: [failure] }))
    const onSent = vi.fn()
    const user = userEvent.setup()
    renderWithProviders(<DraftEditor request={makeRequest()} onSent={onSent} />)

    await user.click(await screen.findByRole('button', { name: 'Envoyer depuis Gmail' }))

    await vi.waitFor(() => expect(onSent).toHaveBeenCalledWith(expect.objectContaining({ id: 42 }), 0))
  })
  it('par le SMTP de l\'instance : annonce l\'adresse de la structure et envoie sans compte Gmail', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue({ id: 1, name: 'Camille', email: 'c@test', email_verified: true, role: 'agent', google_email: null })
    vi.mocked(metaApi.fetchMeta).mockResolvedValue({
      demo: false,
      mode: 'structure',
      registration_open: false,
      sender: { channel: 'smtp', address: 'contact@asso-exemple.test' },
    })
    renderWithProviders(<DraftEditor request={makeRequest()} onSent={() => {}} />)

    expect(await screen.findByText('contact@asso-exemple.test')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Envoyer par e-mail' })).toBeEnabled()
    expect(screen.queryByText(/Connectez votre compte Gmail/)).not.toBeInTheDocument()
  })
})
