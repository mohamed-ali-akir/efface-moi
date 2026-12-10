import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import * as accountApi from '../../api/account'
import * as metaApi from '../../api/meta'
import { renderWithProviders } from '../../test/utils'
import { DeleteAccount } from './DeleteAccount'

vi.mock('../../api/account')
vi.mock('../../api/meta')

beforeEach(() => {
  vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: false, mode: 'particulier', registration_open: true })
  vi.mocked(accountApi.deleteAccount).mockResolvedValue()
})

afterEach(() => {
  vi.restoreAllMocks()
})

async function submitWithPassword(password: string) {
  const user = userEvent.setup()
  renderWithProviders(<DeleteAccount />, { route: '/settings' })
  const button = screen.getByRole('button', { name: 'Supprimer mon compte' })
  expect(button).toBeDisabled() // sans mot de passe, rien à envoyer
  await user.type(screen.getByLabelText('Confirmez avec votre mot de passe'), password)
  await user.click(button)
}

describe('Suppression du compte', () => {
  it('ne supprime rien si la confirmation est annulée', async () => {
    vi.spyOn(window, 'confirm').mockReturnValue(false)

    await submitWithPassword('mon-mot-de-passe')

    expect(window.confirm).toHaveBeenCalled()
    expect(accountApi.deleteAccount).not.toHaveBeenCalled()
  })

  it('supprime le compte avec le mot de passe saisi après confirmation', async () => {
    vi.spyOn(window, 'confirm').mockReturnValue(true)

    await submitWithPassword('mon-mot-de-passe')

    expect(accountApi.deleteAccount).toHaveBeenCalledWith('mon-mot-de-passe')
  })

  it('est désactivée dans la démo', async () => {
    vi.mocked(metaApi.fetchMeta).mockResolvedValue({ demo: true, mode: 'particulier', registration_open: false })
    renderWithProviders(<DeleteAccount />, { route: '/settings' })

    expect(await screen.findByText(/désactivée dans la démo/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Supprimer mon compte' })).not.toBeInTheDocument()
  })
})
