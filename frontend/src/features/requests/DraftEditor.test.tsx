import { screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import * as authApi from '../../api/auth'
import * as requestsApi from '../../api/requests'
import { makeRequest, renderWithProviders } from '../../test/utils'
import { DraftEditor } from './DraftEditor'

vi.mock('../../api/auth')
vi.mock('../../api/requests')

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
})
