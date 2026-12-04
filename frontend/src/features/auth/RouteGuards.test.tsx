import { screen } from '@testing-library/react'
import { Route, Routes, useLocation } from 'react-router'
import { describe, expect, it, vi } from 'vitest'
import * as authApi from '../../api/auth'
import { renderWithProviders } from '../../test/utils'
import { RequireAuth } from './RouteGuards'

vi.mock('../../api/auth')

/** Page de connexion factice : affiche la page à rouvrir après la connexion. */
function LoginStub() {
  const state = useLocation().state as { from?: string } | null
  return <p>Retour vers : {state?.from}</p>
}

describe('RequireAuth', () => {
  it('garde les paramètres de la page demandée pour y revenir après la connexion', async () => {
    vi.mocked(authApi.fetchUser).mockResolvedValue(null)
    renderWithProviders(
      <Routes>
        <Route element={<RequireAuth />}>
          <Route path="/requests/new" element={<p>Assistant</p>} />
        </Route>
        <Route path="/login" element={<LoginStub />} />
      </Routes>,
      { route: '/requests/new?url=https%3A%2F%2Fannuaire.test%2Fcamille' },
    )

    expect(await screen.findByText('Retour vers : /requests/new?url=https%3A%2F%2Fannuaire.test%2Fcamille')).toBeInTheDocument()
  })
})
