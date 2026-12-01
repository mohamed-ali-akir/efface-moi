import { useEffect, useState } from 'react'

/** Au-delà de ce délai, on considère que le worker n'a pas traité la vérification lancée à la main. */
export const VERIFY_TIMEOUT_MS = 120_000

/** Vérification lancée à la main : nombre de contrôles à ce moment-là et heure du lancement. */
export interface VerifyStart {
  checksBefore: number
  at: number
}

/**
 * Renvoie true une fois le délai dépassé pour CE lancement.
 * Sans minuterie, la page restait sur « Vérification en cours… », bouton bloqué : la relecture
 * s'arrête au bout de 2 minutes, et plus rien ne redessinait l'écran si le worker était arrêté.
 */
export function useVerifyTimedOut(started: VerifyStart | null): boolean {
  const [timedOutAt, setTimedOutAt] = useState<number | null>(null)

  useEffect(() => {
    if (started === null) return
    const timer = setTimeout(() => setTimedOutAt(started.at), Math.max(0, started.at + VERIFY_TIMEOUT_MS - Date.now()))
    return () => clearTimeout(timer)
  }, [started])

  return started !== null && timedOutAt === started.at
}
