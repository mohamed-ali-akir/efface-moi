/**
 * Copie un texte dans le presse-papiers. Renvoie false si le navigateur refuse : page servie en http
 * (navigator.clipboard absent), permission refusée… Sans ce garde-fou, le bouton ne faisait rien et
 * l'erreur restait silencieuse : l'appelant affiche alors de quoi copier à la main.
 */
export async function copyText(text: string): Promise<boolean> {
  try {
    await navigator.clipboard.writeText(text)
    return true
  } catch {
    return false
  }
}
