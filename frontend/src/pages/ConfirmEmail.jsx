import { useEffect, useState } from 'react'
import { Navigate } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import { TextField } from '../components/Field.jsx'
import SubmitButton from '../components/SubmitButton.jsx'
import { api, ApiError } from '../lib/api.js'
import { useForm } from '../lib/useForm.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { email, studentEmail } from '../lib/validation.js'
import { rich, t } from '../lib/i18n.js'

const mailFailure = (error) =>
  error.status >= 500
    ? new ApiError(t('L’e-mail n’a pas pu être envoyé. Réessayez dans quelques minutes.'), error.status)
    : error

function ChangeEmail({ onDone, onCancel }) {
  const { user, updateEmail, refresh } = useAuth()
  const isStudent = user.role === 'etudiant'
  const { field, handleSubmit, formError, pending } = useForm({
    initial: { email: user.email },
    rules: { email: isStudent ? studentEmail : email },
    onSubmit: async (form) => {
      try {
        await updateEmail(form.email.trim())
      } catch (error) {
        // The address may have been saved even though the email was not sent.
        if (error.status >= 500) await refresh()
        throw mailFailure(error)
      }
      onDone()
    },
  })

  return (
    <form onSubmit={handleSubmit} noValidate>
      <Alert>{formError}</Alert>
      <TextField
        label={isStudent ? t('Adresse e-mail étudiante') : t('Adresse e-mail')}
        type="email"
        autoComplete="email"
        maxLength={150}
        hint={isStudent ? 'prenom.nom-etu@etu.univh2c.ma' : undefined}
        {...field('email')}
      />
      <SubmitButton pending={pending} pendingLabel={t('Envoi…')}>{t('Enregistrer et renvoyer l’e-mail')}</SubmitButton>
      <button type="button" className="button button-quiet" onClick={onCancel}>{t('Annuler')}</button>
    </form>
  )
}

export default function ConfirmEmail() {
  usePageTitle(t('Confirmez votre adresse'))
  const { user, refresh, logout } = useAuth()
  const [editing, setEditing] = useState(false)
  const [notice, setNotice] = useState(null)
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  // The link may be opened in another tab or on a phone, so check again when the user comes back here.
  useEffect(() => {
    const onVisible = () => {
      if (document.visibilityState === 'visible') refresh()
    }
    document.addEventListener('visibilitychange', onVisible)
    window.addEventListener('focus', onVisible)
    return () => {
      document.removeEventListener('visibilitychange', onVisible)
      window.removeEventListener('focus', onVisible)
    }
  }, [refresh])

  if (user.email_verified) return <Navigate to="/tableau-de-bord" replace />

  const run = async (action) => {
    if (pending) return
    setPending(true)
    setNotice(null)
    setError(null)
    try {
      await action()
    } catch (failure) {
      setError(mailFailure(failure).message)
    } finally {
      setPending(false)
    }
  }

  const resend = async () => setNotice((await api.post('/email/resend')).message)

  return (
    <>
      <h1>{t('Confirmez votre adresse')}</h1>
      <p className="lead">
        {rich('Un e-mail de confirmation est envoyé à {adresse}. Ouvrez le lien qu’il contient pour activer votre compte. Pensez à vérifier vos courriers indésirables.', {
          adresse: <strong>{user.email}</strong>,
        })}
      </p>

      {editing ? (
        <ChangeEmail
          onCancel={() => setEditing(false)}
          onDone={() => {
            setEditing(false)
            setError(null)
            setNotice(t('Adresse modifiée. Un nouvel e-mail de confirmation vient de vous être envoyé.'))
          }}
        />
      ) : (
        <div className="stack">
          <Alert tone="success">{notice}</Alert>
          <Alert>{error}</Alert>
          <button
            type="button"
            className="button button-primary button-wide"
            onClick={() => run(resend)}
            aria-disabled={pending}
          >
            {t('Renvoyer l’e-mail')}
          </button>
          <button type="button" className="button button-outline button-wide" onClick={() => setEditing(true)}>
            {t('Corriger mon adresse')}
          </button>
        </div>
      )}

      <p className="switch">
        <button type="button" className="link-button" onClick={() => run(logout)}>{t('Se déconnecter')}</button>
      </p>
    </>
  )
}
