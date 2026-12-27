import { useEffect, useState } from 'react'
import { Link, useLocation, useNavigate, useParams } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import ActivationSteps from '../components/ActivationSteps.jsx'
import Alert from '../components/Alert.jsx'
import ContactHelp from '../components/ContactHelp.jsx'
import { PasswordField } from '../components/Field.jsx'
import PasswordRules from '../components/PasswordRules.jsx'
import SubmitButton from '../components/SubmitButton.jsx'
import { useToast } from '../components/useToast.js'
import { api } from '../lib/api.js'
import { t } from '../lib/i18n.js'
import { useForm } from '../lib/useForm.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { newPassword } from '../lib/validation.js'

function PasswordStep({ path, student }) {
  const { setUser } = useAuth()
  const { notify } = useToast()
  const navigate = useNavigate()

  const { values, field, handleSubmit, formError, pending } = useForm({
    initial: { password: '' },
    rules: { password: (value) => newPassword(value, student) },
    onSubmit: async ({ password }) => {
      const { data } = await api.post(path, { password })
      setUser(data)
      notify(t('Bienvenue ! Votre compte est actif.'), 'success')
      navigate('/tableau-de-bord', { replace: true })
    },
  })

  return (
    <>
      <ActivationSteps current={2} />
      <h1>{t('Bienvenue, {prenom}', { prenom: student.prenom })}</h1>
      <p className="lead">{t('Choisissez votre mot de passe et votre compte est prêt.')}</p>

      <form onSubmit={handleSubmit} noValidate>
        <Alert>{formError}</Alert>
        <input type="email" name="username" autoComplete="username" value={student.email} readOnly hidden />
        <div>
          <PasswordField label={t('Mot de passe')} autoComplete="new-password" maxLength={72} autoFocus {...field('password')} />
          <PasswordRules value={values.password} />
        </div>
        <SubmitButton pending={pending} pendingLabel={t('Activation…')}>{t('Activer mon compte')}</SubmitButton>
      </form>
    </>
  )
}

export default function ActivateAccount() {
  usePageTitle(t('Activer mon compte'))
  const { id, hash } = useParams()
  const { search } = useLocation()
  const path = `/activation/${id}/${hash}${search}`
  const [student, setStudent] = useState(null)
  const [failure, setFailure] = useState(null)

  useEffect(() => {
    let ignore = false
    api
      .get(path)
      .then(({ data }) => {
        if (!ignore) setStudent(data)
      })
      .catch((error) => {
        if (!ignore) setFailure(error)
      })
    return () => {
      ignore = true
    }
  }, [path])

  if (failure) {
    const active = failure.status === 409
    const invalid = failure.status === 403 || failure.status === 404
    return (
      <>
        <h1>{active ? t('Compte déjà actif') : t('Activation impossible')}</h1>
        <div className="stack">
          <Alert tone={active ? 'success' : 'error'}>
            {invalid ? t('Ce lien est invalide ou a expiré.') : failure.message}
          </Alert>
          {active ? (
            <Link to="/connexion" className="button button-primary button-wide">{t('Se connecter')}</Link>
          ) : (
            <Link to="/inscription" className="button button-primary button-wide">{t('Demander un nouveau lien')}</Link>
          )}
        </div>
        {!active && <ContactHelp />}
      </>
    )
  }

  if (!student) {
    return (
      <div role="status">
        <h1>{t('Ouverture de votre lien…')}</h1>
        <p className="lead">{t('Nous vérifions votre lien.')}</p>
      </div>
    )
  }

  return <PasswordStep path={path} student={student} />
}
