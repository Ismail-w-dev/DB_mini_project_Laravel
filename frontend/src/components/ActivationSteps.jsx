import { Check } from 'lucide-react'
import { t } from '../lib/i18n.js'

const STEPS = ['Adresse', 'E-mail', 'Mot de passe']

export default function ActivationSteps({ current }) {
  return (
    <ol className="activation-steps" aria-label={t('Étapes de l’activation')}>
      {STEPS.map((label, index) => {
        const done = index < current
        const active = index === current
        return (
          <li
            key={label}
            className={`step${done ? ' is-done' : ''}${active ? ' is-current' : ''}`}
            aria-current={active ? 'step' : undefined}
          >
            <span className="step-dot" aria-hidden="true">{done ? <Check size={13} strokeWidth={3} /> : index + 1}</span>
            {t(label)}
          </li>
        )
      })}
    </ol>
  )
}
