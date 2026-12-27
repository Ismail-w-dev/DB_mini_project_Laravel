import { Search } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { api } from '../../lib/api.js'
import { formatDateTime, formatFileSize, formatLongDate } from '../../lib/format.js'
import { t, tn } from '../../lib/i18n.js'
import Alert from '../Alert.jsx'
import Modal from '../Modal.jsx'
import { useToast } from '../useToast.js'
import Register from './Register.jsx'

function describe({ resume, type }) {
  const parts = [tn(resume.nouveaux, '{count} nouvel étudiant', '{count} nouveaux étudiants')]
  if (type === 'nouvelle_annee') {
    parts.push(
      tn(resume.comptes_gardes, '{count} compte gardé', '{count} comptes gardés'),
      tn(resume.comptes_archives, '{count} compte archivé', '{count} comptes archivés'),
    )
  }
  return parts.join(', ')
}

export default function ArchivesPanel({ onChanged }) {
  const { notify } = useToast()
  const [data, setData] = useState(null)
  const [query, setQuery] = useState('')
  const [error, setError] = useState(null)
  const [undoing, setUndoing] = useState(null)
  const [pending, setPending] = useState(false)

  const load = useCallback(() => api.get(`/admin/archives?q=${encodeURIComponent(query.trim())}`), [query])

  useEffect(() => {
    let ignore = false
    const timer = setTimeout(() => {
      load()
        .then((result) => {
          if (ignore) return
          setData(result)
          setError(null)
        })
        .catch((failure) => {
          if (!ignore) setError(failure.message)
        })
    }, query ? 250 : 0)
    return () => {
      ignore = true
      clearTimeout(timer)
    }
  }, [load, query])

  const run = async (path) => {
    setPending(true)
    try {
      const { message } = await api.post(path)
      notify(message, 'success')
      setUndoing(null)
      setData(await load())
      await onChanged()
    } catch (failure) {
      notify(failure.message, 'error')
    } finally {
      setPending(false)
    }
  }

  return (
    <section aria-labelledby="gc-archives">
      <div className="gc-head">
        <h2 id="gc-archives">{t('Archives')}</h2>
      </div>
      <Alert>{error}</Alert>
      {!data ? !error && <p className="gc-empty">{t('Chargement…')}</p> : (
        <>
          <section className="journal-day">
            <h3>{t('Sauvegardes avant import')}</h3>
            {data.sauvegardes.length === 0 ? (
              <p className="gc-empty">{t('La première sauvegarde sera faite au prochain import.')}</p>
            ) : (
              <ul className="backup-list">
                {data.sauvegardes.map((backup) => (
                  <li key={backup.id}>
                    <div>
                      <strong>{backup.type === 'nouvelle_annee' ? t('Nouvelle année {annee}', { annee: backup.annee }) : t('Liste complétée, {annee}', { annee: backup.annee })}</strong>
                      <p>{describe(backup)}</p>
                      <p>{formatDateTime(backup.created_at)}{backup.auteur && `, ${backup.auteur}`}</p>
                    </div>
                    <div className="reg-actions">
                      <a className="button button-outline button-sm" href={`/api/admin/archives/sauvegardes/${backup.id}`} download>
                        {t('Télécharger ({taille})', { taille: formatFileSize(backup.octets) })}
                      </a>
                      {backup.restored_at && <span className="gc-flag">{t('Import annulé')}</span>}
                      {backup.restaurable && (
                        <button type="button" className="button button-danger-outline button-sm" onClick={() => setUndoing(backup)}>{t('Annuler cet import')}</button>
                      )}
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </section>

          <div className="gc-head archives-head">
            <h3>{tn(data.total, '{count} étudiant archivé', '{count} étudiants archivés')}</h3>
            <div className="dash-search">
              <Search size={16} aria-hidden="true" />
              <input type="search" value={query} onChange={(event) => setQuery(event.target.value)} placeholder={t('Nom, e-mail ou Apogée')} aria-label={t('Rechercher dans les archives')} />
            </div>
          </div>
          <Register
            rows={data.etudiants}
            empty={t('Aucun étudiant archivé.')}
            sortName={(row) => row.nom}
            renderName={(row) => <><strong>{row.nom}</strong> {row.prenom}</>}
            renderFacts={(row) => row.niveau ?? t('Non renseigné')}
            renderDetails={(row) => (
              <>
                <dl>
                  <div><dt>{t('Adresse e-mail')}</dt><dd>{row.email}</dd></div>
                  <div><dt>{t('Apogée')}</dt><dd>{row.apogee}</dd></div>
                  <div><dt>{t('Archivé le')}</dt><dd>{formatLongDate(row.archived_at)}</dd></div>
                </dl>
                <div className="reg-actions">
                  <button type="button" className="button button-primary button-sm" disabled={pending} onClick={() => run(`/admin/archives/etudiants/${row.id}/retour`)}>{t('Faire revenir ce compte')}</button>
                </div>
              </>
            )}
          />
        </>
      )}

      {undoing && (
        <Modal
          title={t('Annuler cet import ?')}
          description={t('La liste, les niveaux, les clubs, les bureaux et les comptes archivés reviennent comme avant. Les comptes activés depuis sont gardés.')}
          onClose={() => setUndoing(null)}
        >
          <div className="modal-actions">
            <button type="button" className="button button-danger button-wide" disabled={pending} onClick={() => run(`/admin/archives/sauvegardes/${undoing.id}/annulation`)}>
              {pending ? t('En cours…') : t('Annuler l’import')}
            </button>
            <button type="button" className="button button-quiet" onClick={() => setUndoing(null)}>{t('Fermer')}</button>
          </div>
        </Modal>
      )}
    </section>
  )
}
