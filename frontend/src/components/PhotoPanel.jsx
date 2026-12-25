import { Camera, Trash2 } from 'lucide-react'
import { useRef, useState } from 'react'
import { useAuth } from '../auth/useAuth.js'
import { api } from '../lib/api.js'
import { t } from '../lib/i18n.js'
import { preparerPhoto } from '../lib/photo.js'
import Avatar from './Avatar.jsx'
import { useToast } from './useToast.js'

export default function PhotoPanel({ disabled }) {
  const { user, setUser } = useAuth()
  const { notify } = useToast()
  const champ = useRef(null)
  const [pending, setPending] = useState(false)

  const executer = async (action, message) => {
    setPending(true)
    try {
      setUser((await action()).data)
      notify(message)
    } catch (error) {
      notify(error.message, 'error')
    } finally {
      setPending(false)
    }
  }

  const envoyer = (event) => {
    const [fichier] = event.target.files
    event.target.value = ''
    if (fichier) executer(async () => api.put('/account/photo', { photo: await preparerPhoto(fichier) }), t('Photo enregistrée.'))
  }

  return (
    <section className="panel theme-panel" aria-labelledby="photo-title">
      <h2 id="photo-title">{t('Photo de profil')}</h2>
      <p className="panel-sub">
        {user.is_demo
          ? t('Les comptes de démonstration ne peuvent pas être modifiés.')
          : t('Elle apparaît dans les trombinoscopes. Vous pouvez la retirer à tout moment.')}
      </p>
      <div className="photo-row">
        <Avatar personne={user} className="trombi-photo" />
        {!user.is_demo && (
          <div className="photo-actions">
            <input ref={champ} type="file" accept="image/*" hidden onChange={envoyer} aria-label={t('Photo de profil')} />
            <button type="button" className="button button-outline button-sm" disabled={pending || disabled} onClick={() => champ.current.click()}>
              <Camera size={16} aria-hidden="true" /> {user.photo ? t('Changer la photo') : t('Ajouter une photo')}
            </button>
            {user.photo && (
              <button type="button" className="button button-quiet button-sm" disabled={pending || disabled} onClick={() => executer(() => api.delete('/account/photo'), t('Photo retirée.'))}>
                <Trash2 size={16} aria-hidden="true" /> {t('Retirer')}
              </button>
            )}
          </div>
        )}
      </div>
    </section>
  )
}
