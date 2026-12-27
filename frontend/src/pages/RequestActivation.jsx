import { MailCheck } from 'lucide-react'
import { useEffect, useState } from 'react'
import { Link, useLocation } from 'react-router'
import ActivationSteps from '../components/ActivationSteps.jsx'
import Alert from '../components/Alert.jsx'
import ContactHelp from '../components/ContactHelp.jsx'
import { TextField } from '../components/Field.jsx'
import SubmitButton from '../components/SubmitButton.jsx'
import { api } from '../lib/api.js'
import { rich, t } from '../lib/i18n.js'
import { useForm } from '../lib/useForm.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import { studentAddress } from '../lib/validation.js'

const RESEND_SECONDS = 30

function LinkSent({ email, onChange }) {
  const [wait, setWait] = useState(RESEND_SECONDS)
  const [pending, setPending] = useState(false)
  const [notice, setNotice] = useState(null)
  const [error, setError] = useState(null)
  const waiting = wait > 0

  useEffect(() => {
    if (!waiting) return undefined
    const timer = setInterval(() => setWait((seconds) => Math.max(0, seconds - 1)), 1000)
    return () => clearInterval(timer)
  }, [waiting])

  const resend = async () => {
    setPending(true)
    setNotice(null)
    setError(null)
    try {
      await api.post('/activation', { email })
      setNotice(t('Nouvel e-mail demandé.'))
      setWait(RESEND_SECONDS)
    } catch (failure) {
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  return (
    <>
      <ActivationSteps current={1} />
      <span className="auth-icon"><MailCheck size={26} aria-hidden="true" /></span>
      <h1>{t('Regardez votre boîte mail')}</h1>
      <p className="lead" role="status">
        {rich('Si {adresse} est reconnue, un lien d’activation vient d’y être envoyé. Il reste valable 60 minutes. Pensez à vérifier vos courriers indésirables.', {
          adresse: <strong>{email}</strong>,
        })}
      </p>
      <div className="stack">
        <Alert tone="success">{notice}</Alert>
        <Alert>{error}</Alert>
        <button type="button" className="button button-outline button-wide" onClick={resend} disabled={waiting || pending}>
          {waiting ? t('Renvoyer l’e-mail dans {secondes} s', { secondes: wait }) : t('Renvoyer l’e-mail')}
        </button>
        <button type="button" className="button button-quiet" onClick={onChange}>{t('Utiliser une autre adresse')}</button>
      </div>
      <ContactHelp />
    </>
  )
}

export default function RequestActivation() {
  usePageTitle(t('Activer mon compte'))
  const location = useLocation()
  const [sentTo, setSentTo] = useState(null)

  const { field, handleSubmit, formError, pending } = useForm({
    initial: { email: '' },
    rules: { email: studentAddress },
    onSubmit: async ({ email }) => {
      const address = email.trim().toLowerCase()
      await api.post('/activation', { email: address })
      setSentTo(address)
    },
  })

  const emailField = field('email')

  if (sentTo) return <LinkSent email={sentTo} onChange={() => setSentTo(null)} />

  return (
    <>
      <ActivationSteps current={0} />
      <h1>{t('Activer mon compte')}</h1>
      <p className="lead">{t('Entrez votre adresse étudiante pour recevoir votre lien d’activation.')}</p>

      <form onSubmit={handleSubmit} noValidate>
        <Alert>{formError}</Alert>
        <TextField
          label={t('Adresse e-mail étudiante')}
          type="email"
          autoComplete="username"
          maxLength={150}
          placeholder="prenom.nom-etu@etu.univh2c.ma"
          {...emailField}
        />
        <SubmitButton pending={pending} pendingLabel={t('Envoi…')}>{t('Recevoir mon lien')}</SubmitButton>
      </form>

      {(emailField.error || formError) && <ContactHelp />}

      <p className="switch">
        {t('Compte déjà actif ?')}{' '}<Link to="/connexion" state={location.state}>{t('Se connecter')}</Link>
      </p>
    </>
  )
}
