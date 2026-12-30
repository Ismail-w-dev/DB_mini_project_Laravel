export const STATUTS = {
  en_attente: 'En attente',
  validee: 'Validée',
  refusee: 'Refusée',
  realisee: 'Réalisée',
  archivee: 'Archivée',
  annulee: 'Annulée',
}

const ACTIONS_ATTENDUES = ['decider', 'resoumettre', 'realiser']

export const aTraiter = (activite) =>
  ACTIONS_ATTENDUES.some((action) => activite.actions?.includes(action))
  || Boolean(activite.compte_rendu_attendu && activite.actions?.includes('compte_rendu'))

export function etapesDe(activite) {
  if (!activite.etape || !['en_attente', 'refusee'].includes(activite.statut)) return []
  const circuit = activite.is_ade || !activite.circuit
    ? ['responsable']
    : ['parrain', 'ade', 'responsable']
  if (activite.etape === 'secretaire') circuit.push('secretaire')
  const position = circuit.indexOf(activite.etape)
  return circuit.map((etape, index) => ({
    etape,
    etat: index < position ? 'fait' : index > position ? 'suivant' : activite.statut === 'refusee' ? 'refuse' : 'encours',
  }))
}

export const estPlein = (organisateur) => (
  Boolean(organisateur)
  && !organisateur.blocage
  && (organisateur.en_attente ?? 0) >= (organisateur.limite_en_attente ?? 3)
)
