import { describe, expect, it } from 'vitest'
import { groundAllowed } from './grounds'

describe('groundAllowed', () => {
  it('ne propose le retrait du consentement que pour le consentement', () => {
    expect(groundAllowed('art17_1_b', 'consent', false)).toBe(true)
    expect(groundAllowed('art17_1_b', 'contract', false)).toBe(false)
    expect(groundAllowed('art17_1_b', 'unknown', false)).toBe(false)
  })

  it("ne propose l'opposition de l'art. 21.1 que pour l'intérêt légitime ou public", () => {
    expect(groundAllowed('art17_1_c', 'legitimate_interest', false)).toBe(true)
    expect(groundAllowed('art17_1_c', 'public_interest', false)).toBe(true)
    expect(groundAllowed('art17_1_c', 'consent', false)).toBe(false)
    expect(groundAllowed('art17_1_c', 'unknown', false)).toBe(false)
  })

  it("ne propose l'opposition à la prospection que si elle est déclarée", () => {
    expect(groundAllowed('art17_1_c_prospection', 'unknown', true)).toBe(true)
    expect(groundAllowed('art17_1_c_prospection', 'legitimate_interest', false)).toBe(false)
  })

  it('laisse les autres motifs toujours disponibles', () => {
    expect(groundAllowed('art17_1_a', 'unknown', false)).toBe(true)
    expect(groundAllowed('art17_1_d', 'contract', false)).toBe(true)
  })
})
