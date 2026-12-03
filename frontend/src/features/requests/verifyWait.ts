import { useEffect, useState } from 'react'

/**
 * Au-delà de ce délai, on considère que le worker n'a pas traité le travail lancé à la main
 * (vérification d'effacement ou envoi Gmail).
 */
export const WAIT_TIMEOUT_MS = 120_000

/** Vérification lancée à la main : nombre de contrôles à ce moment-là et heure du lancement. */
export interface VerifyStart {
  checksBefore: number
  at: number
}

/** Envoi Gmail lancé : nombre d'échecs d'envoi déjà dans l'historique et heure du lancement. */
export interface SendStart {
  failuresBefore: number
  at: number
}

/**
 * Renvoie true une fois le délai dépassé pour CE lancement.
 * Sans minuterie, la page restait sur « Vérification en cours… » ou « Envoi en cours… » : la relecture
 * s'arrête au bout de 2 minutes, et plus rien ne redessinait l'écran si le worker était arrêté.
 */
export function useWaitTimedOut(started: { at: number } | null): boolean {
  const [timedOutAt, setTimedOutAt] = useState<number | null>(null)

  useEffect(() => {
    if (started === null) return
    const timer = setTimeout(() => setTimedOutAt(started.at), Math.max(0, started.at + WAIT_TIMEOUT_MS - Date.now()))
    return () => clearTimeout(timer)
  }, [started])

  return started !== null && timedOutAt === started.at
}
