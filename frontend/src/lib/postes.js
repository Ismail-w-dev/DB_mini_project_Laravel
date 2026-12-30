const sansAccents = (texte) => texte.normalize('NFD').replace(/\p{M}/gu, '')

export function estPresident(fonction) {
  const cle = sansAccents(String(fonction ?? ''))
    .replace(/[’‘]/g, "'")
    .replace(/\s+/g, ' ')
    .trim()
    .toLowerCase()
    .replace(/\s*\(e\)|[.·/-]e$/, '')
    .replace(/\s+(du|de la|de l'|de|d')\s*(club|bureau|ade|association)\b.*$/, '')
  return cle === 'president' || cle === 'presidente'
}

export const postesOuverts = (user) => (user?.postes ?? []).filter((poste) => poste.ouvert)

export function postePrincipal(user) {
  const ouverts = postesOuverts(user)
  return ouverts.find((poste) => poste.president) ?? ouverts[0] ?? null
}
