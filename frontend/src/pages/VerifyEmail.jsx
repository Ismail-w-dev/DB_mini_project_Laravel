import { useEffect, useState } from 'react'
import { Link, useLocation, useParams } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import { api } from '../lib/api.js'
import { usePageTitle } from '../lib/usePageTitle.js'

/** Opened from the confirmation email. The query string carries Laravel's signature. */
export default function VerifyEmail() {
  usePageTitle('Confirmation de l’adresse')
  const { id, hash } = useParams()
  const { search } = useLocation()
  const { user, refresh } = useAuth()
  const [result, setResult] = useState(null)

  useEffect(() => {
    let active = true
    api
      .post(`/email/verify/${id}/${hash}${search}`)
      .then(async ({ message }) => {
        await refresh()
        if (active) setResult({ ok: true, message })
      })
      .catch((error) => {
        const message = error.status === 403 ? 'Ce lien de confirmation est invalide ou a expiré.' : error.message
        if (active) setResult({ ok: false, message })
      })
    return () => {
      active = false
    }
  }, [id, hash, search, refresh])

  if (!result) {
    return (
      <div role="status">
        <h1>Confirmation en cours…</h1>
        <p className="lead">Nous vérifions votre lien.</p>
      </div>
    )
  }

  return (
    <>
      <h1>{result.ok ? 'Adresse confirmée' : 'Confirmation impossible'}</h1>
      <div className="stack">
        <Alert tone={result.ok ? 'success' : 'error'}>{result.message}</Alert>
        {result.ok ? (
          <Link to="/tableau-de-bord" className="button button-primary button-wide">
            {user ? (user.is_administration ? 'Ouvrir l’Espace Administration' : 'Ouvrir mon tableau de bord') : 'Se connecter'}
          </Link>
        ) : (
          <Link to="/confirmer-email" className="button button-primary button-wide">
            {user ? 'Demander un nouveau lien' : 'Se connecter pour recevoir un nouveau lien'}
          </Link>
        )}
      </div>
    </>
  )
}
