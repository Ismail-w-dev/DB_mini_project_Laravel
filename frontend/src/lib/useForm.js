import { useState } from 'react'

/**
 * Form state with validation on blur and on submit, and Laravel's errors shown on their fields.
 * `rules` maps a field name to (value, values) => error message or null.
 */
export function useForm({ initial, rules, onSubmit }) {
  const [values, setValues] = useState(initial)
  const [errors, setErrors] = useState({})
  const [formError, setFormError] = useState(null)
  const [pending, setPending] = useState(false)

  const check = (name, all) => rules[name]?.(all[name], all) ?? null

  const field = (name) => ({
    name,
    value: values[name],
    error: errors[name],
    onChange: (event) => {
      const next = { ...values, [name]: event.target.value }
      setValues(next)
      // Once a field shows an error, update it while the user types.
      if (errors[name]) setErrors({ ...errors, [name]: check(name, next) })
    },
    onBlur: () => {
      if (values[name]) setErrors({ ...errors, [name]: check(name, values) })
    },
  })

  const setValue = (name, value) => setValues({ ...values, [name]: value })

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (pending) return
    const form = event.currentTarget

    const showErrors = (found) => {
      setErrors(found)
      const first = Object.keys(initial).find((name) => found[name])
      if (first) form.elements[first]?.focus()
    }

    setFormError(null)
    const found = Object.fromEntries(Object.keys(initial).map((name) => [name, check(name, values)]))
    if (Object.values(found).some(Boolean)) {
      showErrors(found)
      return
    }

    setPending(true)
    try {
      await onSubmit(values)
    } catch (error) {
      const belongsToField = error.status === 422 && Object.keys(error.errors).some((name) => rules[name])
      if (belongsToField) showErrors(error.errors)
      else setFormError(error.message)
    } finally {
      setPending(false)
    }
  }

  return { values, field, setValue, handleSubmit, formError, pending }
}
