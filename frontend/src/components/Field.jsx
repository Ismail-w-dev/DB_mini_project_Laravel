import { Eye, EyeOff } from 'lucide-react'
import { useId, useState } from 'react'
import { t } from '../lib/i18n.js'

function FieldFrame({ id, label, optional, hint, error, children }) {
  return (
    <div className={error ? 'field has-error' : 'field'}>
      <label htmlFor={id}>
        {label}
        {optional && <span className="optional">{' '}{t('(facultatif)')}</span>}
      </label>
      {children}
      {error ? (
        <p className="field-error" id={`${id}-note`}>{error}</p>
      ) : (
        hint && <p className="field-hint" id={`${id}-note`}>{hint}</p>
      )}
    </div>
  )
}

const describe = (id, error, hint) => ({
  id,
  'aria-invalid': error ? true : undefined,
  'aria-describedby': error || hint ? `${id}-note` : undefined,
})

export function TextField({ label, optional, hint, error, ...input }) {
  const id = useId()
  return (
    <FieldFrame {...{ id, label, optional, hint, error }}>
      <input type="text" {...input} {...describe(id, error, hint)} />
    </FieldFrame>
  )
}

export function SelectField({ label, options = [], groups, placeholder, error, ...select }) {
  const id = useId()
  return (
    <FieldFrame {...{ id, label, error }}>
      <select {...select} {...describe(id, error)}>
        <option value="" disabled>{placeholder}</option>
        {groups
          ? groups.map((group) => (
              <optgroup key={group.label} label={t(group.label)}>
                {group.options.map((option) => (
                  <option key={option.value} value={option.value}>{option.label}</option>
                ))}
              </optgroup>
            ))
          : options.map((option) => {
              const value = typeof option === 'object' ? option.value : option
              const text = typeof option === 'object' ? option.label : t(option)
              return <option key={value} value={value}>{text}</option>
            })}
      </select>
    </FieldFrame>
  )
}

export function PasswordField({ label, hint, error, ...input }) {
  const id = useId()
  const [visible, setVisible] = useState(false)
  const Icon = visible ? EyeOff : Eye
  return (
    <FieldFrame {...{ id, label, hint, error }}>
      <div className="password">
        <input {...input} type={visible ? 'text' : 'password'} {...describe(id, error, hint)} />
        <button
          type="button"
          onClick={() => setVisible(!visible)}
          aria-label={visible ? t('Masquer le mot de passe') : t('Afficher le mot de passe')}
        >
          <Icon size={20} aria-hidden="true" />
        </button>
      </div>
    </FieldFrame>
  )
}
