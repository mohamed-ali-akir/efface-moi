import { useQuery } from '@tanstack/react-query'
import { fetchLegal } from '../../api/legal'

/** Documents légaux de la structure ; enabled=false hors mode structure (l'API répond 404). */
export function useLegal(enabled: boolean) {
  return useQuery({ queryKey: ['legal'], queryFn: fetchLegal, staleTime: Infinity, retry: 1, enabled })
}

const COUNTRIES: Record<string, string> = {
  FR: 'France', DE: 'Allemagne', BE: 'Belgique', NL: 'Pays-Bas', IE: 'Irlande', ES: 'Espagne', IT: 'Italie',
  LU: 'Luxembourg', CH: 'Suisse', GB: 'Royaume-Uni', US: 'États-Unis', CA: 'Canada',
}

export function countryName(code: string): string {
  return COUNTRIES[code] ?? code
}
