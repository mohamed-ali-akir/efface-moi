import { describe, expect, it } from 'vitest'

/*
 * Un exemple affiché à l'écran ne doit pas pointer vers le site de quelqu'un :
 * seuls les domaines réservés à cet usage (RFC 2606 et RFC 6761) sont admis
 * dans les attributs placeholder des composants.
 */
const sources = import.meta.glob<string>(['./**/*.tsx', '!./**/*.test.tsx'], { query: '?raw', import: 'default', eager: true })

const RESERVED = /(^|\.)(example\.(com|net|org)|[a-z0-9-]+\.(test|example|invalid|localhost))$/i

function domainsInPlaceholders(source: string): string[] {
  return [...source.matchAll(/placeholder="([^"]*)"/g)].flatMap(([, text]) =>
    [...text.matchAll(/(?:[a-z0-9-]+\.)+[a-z]{2,}/gi)].map(([domain]) => domain),
  )
}

describe('Exemples de saisie', () => {
  it('lit bien les sources des composants', () => {
    expect(Object.keys(sources).length).toBeGreaterThan(0)
    expect(domainsInPlaceholders('placeholder="https://www.site.fr/page"')).toEqual(['www.site.fr'])
  })

  it.each(Object.entries(sources))("%s n'utilise que des domaines réservés", (_, source) => {
    for (const domain of domainsInPlaceholders(source)) {
      expect(domain, domain).toMatch(RESERVED)
    }
  })
})
