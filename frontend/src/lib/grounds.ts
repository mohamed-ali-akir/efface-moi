import type { LegalGround, ProcessingBasis } from '../types/api'

/**
 * Motif d'effacement compatible avec la base légale déclarée.
 * Même règle que LegalAdvisor::incompatibleGrounds() côté serveur, qui refuse les autres (422).
 */
export function groundAllowed(ground: LegalGround, basis: ProcessingBasis, marketing: boolean): boolean {
  switch (ground) {
    case 'art17_1_b':
      return basis === 'consent'
    case 'art17_1_c':
      return basis === 'legitimate_interest' || basis === 'public_interest'
    case 'art17_1_c_prospection':
      return marketing
    default:
      return true
  }
}
