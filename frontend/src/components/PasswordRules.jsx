import { Check } from 'lucide-react'
import { PASSWORD_RULES } from '../lib/validation.js'

export default function PasswordRules({ value }) {
  return (
    <ul className="password-rules" aria-label="Le mot de passe doit contenir">
      {PASSWORD_RULES.map((rule) => {
        const met = rule.test(value)
        return (
          <li key={rule.label} className={met ? 'met' : undefined}>
            <Check size={14} strokeWidth={3} aria-hidden="true" />
            {rule.label}
            {met && <span className="sr-only"> : respecté</span>}
          </li>
        )
      })}
    </ul>
  )
}
