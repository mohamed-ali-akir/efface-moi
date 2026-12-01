import { act, renderHook } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useVerifyTimedOut, VERIFY_TIMEOUT_MS, type VerifyStart } from './verifyWait'

beforeEach(() => vi.useFakeTimers())
afterEach(() => vi.useRealTimers())

describe('Attente d\'une vérification lancée à la main', () => {
  it('passe à « sans réponse » une fois le délai écoulé, même si rien ne redessine la page', () => {
    const started: VerifyStart = { checksBefore: 0, at: Date.now() }
    const { result } = renderHook(() => useVerifyTimedOut(started))

    expect(result.current).toBe(false)
    act(() => vi.advanceTimersByTime(VERIFY_TIMEOUT_MS - 1))
    expect(result.current).toBe(false)
    act(() => vi.advanceTimersByTime(1))
    expect(result.current).toBe(true)
  })

  it('repart de zéro quand une nouvelle vérification est lancée', () => {
    const first: VerifyStart = { checksBefore: 0, at: Date.now() }
    const { result, rerender } = renderHook(({ started }) => useVerifyTimedOut(started), { initialProps: { started: first } })
    act(() => vi.advanceTimersByTime(VERIFY_TIMEOUT_MS))
    expect(result.current).toBe(true)

    rerender({ started: { checksBefore: 0, at: Date.now() } })
    expect(result.current).toBe(false)
  })

  it('rien en attente : jamais « sans réponse »', () => {
    const { result } = renderHook(() => useVerifyTimedOut(null))
    act(() => vi.advanceTimersByTime(VERIFY_TIMEOUT_MS * 2))
    expect(result.current).toBe(false)
  })
})
