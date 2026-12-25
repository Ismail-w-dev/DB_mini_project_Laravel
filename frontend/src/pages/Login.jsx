import { useEffect } from 'react'
import { Link, useLocation } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import { PasswordField, TextField } from '../components/Field.jsx'
import SubmitButton from '../components/SubmitButton.jsx'
import { ApiError, warmSession } from '../lib/api.js'
import { useForm } from '../lib/useForm.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { email, required } from '../lib/validation.js'
import { t } from '../lib/i18n.js'

export default function Login() {
  usePageTitle(t('Connexion'))
  const { login } = useAuth()
  const location = useLocation()

  useEffect(() => {
    warmSession()
  }, [])

  const { values, field, setValue, handleSubmit, formError, pending } = useForm({
    initial: { email: location.state?.email ?? '', password: '', remember: false },
    rules: { email, password: required(t('Saisissez votre mot de passe.')) },
    onSubmit: async (form) => {
      try {
        await login({ ...form, email: form.email.trim() })
      } catch (error) {
        // Wrong credentials concern both fields, so show the message above the form.
        throw new ApiError(error.message, error.status)
      }
    },
  })

  return (
    <>
      <h1>{t('Connexion')}</h1>
      <p className="lead">{t('Accédez à votre espace avec votre adresse e-mail.')}</p>

      <form onSubmit={handleSubmit} noValidate>
        {!formError && <Alert tone="success">{location.state?.notice}</Alert>}
        <Alert>{formError}</Alert>
        <TextField label={t('Adresse e-mail')} type="email" autoComplete="username" {...field('email')} />
        <PasswordField label={t('Mot de passe')} autoComplete="current-password" {...field('password')} />
        <div className="form-row">
          <label className="checkbox">
            <input
              type="checkbox"
              name="remember"
              checked={values.remember}
              onChange={(event) => setValue('remember', event.target.checked)}
            />
            {t('Rester connecté')}
          </label>
          <Link to="/mot-de-passe-oublie">{t('Mot de passe oublié ?')}</Link>
        </div>
        <SubmitButton pending={pending} pendingLabel={t('Connexion…')}>{t('Se connecter')}</SubmitButton>
      </form>

      <p className="switch">
        {t('Pas encore de compte ?')}{' '}<Link to="/inscription" state={location.state}>{t('Créer un compte étudiant')}</Link>
      </p>
    </>
  )
}
