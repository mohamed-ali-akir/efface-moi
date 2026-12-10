import { describe, expect, it } from 'vitest'
import { dataStepSchema } from './schemas'

const base = { data_types: ['name'], self_published: false, has_account: false, processing_basis: 'unknown', marketing: false, identity_block: false, channel: 'manual', own_data_confirmed: true } as const

describe('dataStepSchema', () => {
  it('ignore un motif trop long resté dans le champ masqué (effacement)', () => {
    expect(dataStepSchema.safeParse({ ...base, kind: 'erasure', details: 'x'.repeat(2001) }).success).toBe(true)
  })

  it('limite le motif quand le champ est affiché (rectification)', () => {
    const result = dataStepSchema.safeParse({ ...base, kind: 'rectification', details: 'x'.repeat(2001) })
    expect(result.success).toBe(false)
    expect(result.error?.issues[0]?.message).toBe('2000 caractères maximum.')
  })
})
