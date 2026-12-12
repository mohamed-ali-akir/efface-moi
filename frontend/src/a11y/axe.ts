import axe from 'axe-core'

/**
 * Violations `axe` des règles WCAG 2.1 A et AA, sur un rendu jsdom. Le contraste est exclu : jsdom ne calcule pas
 * les styles (Tailwind) et la règle donnerait des résultats faux.
 */
export async function axeViolations(container: Element): Promise<string[]> {
  const results = await axe.run(container, {
    runOnly: { type: 'tag', values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'] },
    rules: { 'color-contrast': { enabled: false } },
  })
  return results.violations.map((v) => `${v.id} : ${v.help} (${v.nodes.map((n) => n.target.join(' ')).join(', ')})`)
}
