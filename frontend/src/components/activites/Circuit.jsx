import { Check, X } from 'lucide-react'
import { t } from '../../lib/i18n.js'

const ETAPES = {
  parrain: 'Marraine / parrain',
  ade: 'ADE',
  responsable: 'Vie estudiantine',
  secretaire: 'Secrétariat général',
}

const ETATS = { fait: 'Accord donné', encours: 'Décision en cours', refuse: 'Refusée ici', suivant: 'À venir' }

export default function Circuit({ etapes }) {
  if (etapes.length === 0) return null
  return (
    <ol className="circuit" aria-label={t('Circuit de validation')}>
      {etapes.map(({ etape, etat }, index) => (
        <li key={etape} className={`circuit-step is-${etat}`} aria-current={etat === 'encours' ? 'step' : undefined}>
          <span className="circuit-dot" aria-hidden="true">
            {etat === 'fait' ? <Check size={13} strokeWidth={3} /> : etat === 'refuse' ? <X size={13} strokeWidth={3} /> : index + 1}
          </span>
          <span>
            <strong>{t(ETAPES[etape])}</strong>
            <small>{t(ETATS[etat])}</small>
          </span>
        </li>
      ))}
    </ol>
  )
}
