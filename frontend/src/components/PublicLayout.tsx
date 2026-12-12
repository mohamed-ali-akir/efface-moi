import { Suspense } from 'react'
import { Link, Outlet } from 'react-router'
import { useUser } from '../features/auth/useAuth'
import { useIsDemo } from '../features/meta/useMeta'
import { DemoBanner } from './DemoBanner'
import { Layout } from './Layout'
import { LegalDisclaimer } from './LegalDisclaimer'
import { Spinner } from './ui/Spinner'

/**
 * Pages lisibles SANS compte (« Ce que nous faisons de vos données ») : le formulaire d'inscription
 * y renvoie, il faut donc pouvoir les lire avant de créer son compte.
 * Connecté : la mise en page habituelle, avec le menu. Sinon : une page simple, avec un lien de retour.
 */
export function PublicLayout() {
  const { data: user, isPending } = useUser()
  const isDemo = useIsDemo()

  if (isPending) return <Spinner />
  if (user) return <Layout />

  return (
    <div className="flex min-h-screen flex-col">
      <DemoBanner />
      <header className="border-b border-slate-200 bg-white">
        <div className="mx-auto flex max-w-5xl items-center justify-between gap-3 px-4 py-3">
          <span className="font-bold text-indigo-700">Efface-moi</span>
          <nav className="flex gap-4 text-sm font-medium" aria-label="Navigation principale">
            <Link to="/login" className="text-indigo-600 hover:underline">Se connecter</Link>
            {/* Inscription fermée en démo (403) : le lien menait à une page qui le dit seulement. */}
            {!isDemo && <Link to="/register" className="text-indigo-600 hover:underline">Créer un compte</Link>}
          </nav>
        </div>
      </header>

      <main className="mx-auto w-full max-w-5xl flex-1 px-4 py-6 sm:py-8">
        <Suspense fallback={<Spinner />}>
          <Outlet />
        </Suspense>
      </main>

      <footer className="border-t border-slate-200 bg-white">
        <div className="mx-auto max-w-5xl px-4 py-4">
          <LegalDisclaimer compact />
          <nav className="mt-2 flex gap-4 text-xs" aria-label="Informations légales">
            <Link to="/mentions-legales" className="text-slate-600 hover:underline">Mentions légales</Link>
            <Link to="/privacy" className="text-slate-600 hover:underline">Données personnelles</Link>
          </nav>
        </div>
      </footer>
    </div>
  )
}
