import { useState } from 'react'
import { Link } from 'react-router'
import Alert from '../components/Alert.jsx'
import { TextField } from '../components/Field.jsx'
import SubmitButton from '../components/SubmitButton.jsx'
import { api } from '../lib/api.js'
import { useForm } from '../lib/useForm.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { email } from '../lib/validation.js'
import { t } from '../lib/i18n.js'

export default function ForgotPassword() {
  usePageTitle(t('Mot de passe oublié'))
  const [sentMessage, setSentMessage] = useState(null)

  const { field, handleSubmit, formError, pending } = useForm({
    initial: { email: '' },
    rules: { email },
    onSubmit: async (form) => {
      const { message } = await api.post('/forgot-password', { email: form.email.trim() })
      setSentMessage(message)
    },
  })

  return (
    <>
      <h1>{t('Mot de passe oublié')}</h1>
      {sentMessage ? (
        <>
          <Alert tone="success">{sentMessage}</Alert>
          <p className="after-alert">{t('Pensez à vérifier vos courriers indésirables.')}</p>
        </>
      ) : (
        <>
          <p className="lead">{t('Indiquez votre adresse e-mail pour recevoir un lien de réinitialisation.')}</p>
          <form onSubmit={handleSubmit} noValidate>
            <Alert>{formError}</Alert>
            <TextField label={t('Adresse e-mail')} type="email" autoComplete="username" {...field('email')} />
            <SubmitButton pending={pending} pendingLabel={t('Envoi…')}>{t('Envoyer le lien')}</SubmitButton>
          </form>
        </>
      )}
      <p className="switch"><Link to="/connexion">{t('Revenir à la connexion')}</Link></p>
    </>
  )
}
