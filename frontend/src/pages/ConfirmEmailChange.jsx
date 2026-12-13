import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import { api } from '../lib/api.js'
import { usePageTitle } from '../lib/usePageTitle.js'

/** Opened from the email sent to a new address. The user must be logged in to apply the change. */
export default function ConfirmEmailChange() {
  usePageTitle('Nouvelle adresse e-mail')
  const { token } = useParams()
  const { user, setUser } = useAuth()
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)
  const [done, setDone] = useState(false)

  const confirm = async () => {
    if (pending) return
    setPending(true)
    setError(null)
    try {
      setUser((await api.post(`/account/email/confirm/${token}`)).data)
      setDone(true)
    } catch (failure) {
      setError(failure.status === 403
        ? 'Ce lien est invalide, a expiré ou appartient à un autre compte. Refaites une demande depuis « Mon espace ».'
        : failure.message)
    } finally {
      setPending(false)
    }
  }

  return (
    <>
      <h1>{done ? 'Adresse modifiée' : 'Confirmez votre nouvelle adresse'}</h1>
      {!done && <p className="lead">Elle remplacera <strong>{user.email}</strong> pour vous connecter.</p>}
      <div className="stack">
        {done && <Alert tone="success">{`Votre adresse est maintenant ${user.email}.`}</Alert>}
        <Alert>{error}</Alert>
        {!done && !error && (
          <button type="button" className="button button-primary button-wide" onClick={confirm} aria-disabled={pending}>
            {pending ? 'Confirmation…' : 'Confirmer le changement'}
          </button>
        )}
        <Link to="/mon-espace" className={`button button-wide ${done || error ? 'button-primary' : 'button-outline'}`}>
          {done || error ? 'Ouvrir mon espace' : 'Garder mon adresse actuelle'}
        </Link>
      </div>
    </>
  )
}
