import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as adminApi from '../../api/admin'
import { makeOrganization, renderWithProviders } from '../../test/utils'
import { ModerationPanel } from './ModerationPanel'
import { TeamPanel } from './TeamPanel'

vi.mock('../../api/admin', async (importOriginal) => ({
  ...(await importOriginal<typeof import('../../api/admin')>()),
  fetchTeam: vi.fn(),
  inviteMember: vi.fn(),
  setMemberActive: vi.fn(),
  setMemberRole: vi.fn(),
  fetchPendingOrganizations: vi.fn(),
  verifyOrganization: vi.fn(),
  rejectOrganization: vi.fn(),
}))

const admin = { id: 1, name: 'Alix Admin', email: 'alix@asso.test', role: 'admin' as const, active: true, deactivated_at: null, anonymized: false }
const camille = { id: 2, name: 'Camille Agent', email: 'camille@asso.test', role: 'agent' as const, active: true, deactivated_at: null, anonymized: false }
const ancien = { id: 3, name: 'Agent anonymisé n° 3', email: 'anonyme-3@invalid.invalid', role: 'agent' as const, active: false, deactivated_at: '2026-01-01T00:00:00Z', anonymized: true }

beforeEach(() => {
  vi.mocked(adminApi.fetchTeam).mockResolvedValue([admin, camille, ancien])
})

describe('Comptes de l\'équipe (admin)', () => {
  it('invite une personne avec son rôle', async () => {
    const user = userEvent.setup()
    vi.mocked(adminApi.inviteMember).mockResolvedValue()
    renderWithProviders(<TeamPanel currentUserId={1} />)

    await user.type(screen.getByLabelText('Inviter une personne (adresse e-mail)'), 'Nouvel.Agent@Asso.test ')
    await user.click(screen.getByRole('button', { name: "Envoyer l'invitation" }))

    await waitFor(() => expect(adminApi.inviteMember).toHaveBeenCalledWith({ email: 'nouvel.agent@asso.test', role: 'agent' }))
    expect(await screen.findByText(/Invitation envoyée/)).toBeInTheDocument()
  })

  it('désactive un agent ; aucune action sur son propre compte ni sur un compte anonymisé', async () => {
    const user = userEvent.setup()
    vi.mocked(adminApi.setMemberActive).mockResolvedValue({ ...camille, active: false })
    renderWithProviders(<TeamPanel currentUserId={1} />)

    await user.click(await screen.findByRole('button', { name: 'Désactiver : Camille Agent' }))

    await waitFor(() => expect(adminApi.setMemberActive).toHaveBeenCalledWith(2, false))
    expect(screen.queryByRole('button', { name: /Alix Admin/ })).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /anonymisé/ })).not.toBeInTheDocument()
    expect(screen.getByText('Anonymisé')).toBeInTheDocument()
  })

  it('affiche le refus du serveur (dernier admin actif)', async () => {
    const user = userEvent.setup()
    vi.mocked(adminApi.fetchTeam).mockResolvedValue([admin, { ...camille, role: 'admin' }])
    vi.mocked(adminApi.setMemberRole).mockRejectedValue(new Error('Il faut au moins un administrateur actif.'))
    renderWithProviders(<TeamPanel currentUserId={1} />)

    await user.click(await screen.findByRole('button', { name: 'Passer agent : Camille Agent' }))

    expect(await screen.findByRole('alert')).toBeInTheDocument()
  })
})

describe('Contacts d\'organismes à vérifier (admin)', () => {
  const pending = makeOrganization({ id: 9, name: 'Annuaire Ajouté', domain: 'ajoute.test', privacy_email: 'dpo@ajoute.test', verified: false, user_created: true })

  it('valide un contact avec la page officielle où il a été relevé', async () => {
    const user = userEvent.setup()
    vi.mocked(adminApi.fetchPendingOrganizations).mockResolvedValue([pending])
    vi.mocked(adminApi.verifyOrganization).mockResolvedValue({ ...pending, verified: true })
    renderWithProviders(<ModerationPanel />)

    const button = await screen.findByRole('button', { name: 'Valider le contact' })
    expect(button).toBeDisabled()
    await user.type(screen.getByLabelText('Page officielle où vous avez relevé ce contact'), 'https://ajoute.test/confidentialite')
    await user.click(button)

    await waitFor(() =>
      expect(adminApi.verifyOrganization).toHaveBeenCalledWith(9, {
        privacy_email: 'dpo@ajoute.test',
        privacy_form_url: null,
        dpo_name: null,
        contact_source_url: 'https://ajoute.test/confidentialite',
      }),
    )
  })

  it('rejette un contact', async () => {
    const user = userEvent.setup()
    vi.mocked(adminApi.fetchPendingOrganizations).mockResolvedValue([pending])
    vi.mocked(adminApi.rejectOrganization).mockResolvedValue({ ...pending, privacy_email: null })
    renderWithProviders(<ModerationPanel />)

    await user.click(await screen.findByRole('button', { name: 'Rejeter' }))

    await waitFor(() => expect(adminApi.rejectOrganization).toHaveBeenCalledWith(9))
  })

  it('aucun contact en attente : la page le dit', async () => {
    vi.mocked(adminApi.fetchPendingOrganizations).mockResolvedValue([])
    renderWithProviders(<ModerationPanel />)

    expect(await screen.findByText('Aucun contact en attente.')).toBeInTheDocument()
  })
})
