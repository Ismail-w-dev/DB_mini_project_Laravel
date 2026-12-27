import { useState } from 'react'
import { api } from '../../lib/api.js'
import { t, tn } from '../../lib/i18n.js'
import Alert from '../Alert.jsx'
import Modal from '../Modal.jsx'
import { useToast } from '../useToast.js'

const GROUPS = [
  { statut: 'introuvable', title: 'À corriger dans le fichier' },
  { statut: 'homonyme', title: 'Plusieurs étudiants portent ce nom' },
  { statut: 'bloque', title: 'Adhésion impossible' },
  { statut: 'ajoute', title: 'Deviennent membres' },
  { statut: 'en_attente', title: 'Membres dès l’activation de leur compte' },
  { statut: 'deja', title: 'Déjà membres ou en attente' },
  { statut: 'doublon', title: 'Écrits deux fois' },
]

export default function MemberImportDialog({ club, onClose, onDone }) {
  const { notify } = useToast()
  const [file, setFile] = useState(null)
  const [preview, setPreview] = useState(null)
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)
  const useful = preview ? (preview.resume.ajoute ?? 0) + (preview.resume.en_attente ?? 0) : 0

  const send = async (chosen, apercu) => {
    const form = new FormData()
    form.append('file', chosen)
    form.append('apercu', apercu ? '1' : '0')
    setPending(true)
    setError(null)
    try {
      return await api.post(`/clubs/${club.id}/membres/import`, form)
    } catch (failure) {
      setError(failure.message)
      return null
    } finally {
      setPending(false)
    }
  }

  const choose = async (event) => {
    const chosen = event.target.files?.[0] ?? null
    setFile(chosen)
    setPreview(null)
    if (chosen) setPreview(await send(chosen, true))
  }

  const confirm = async () => {
    const done = await send(file, false)
    if (!done) return
    notify(done.message, 'success')
    await onDone()
  }

  return (
    <Modal
      title={t('Importer les inscriptions')}
      description={t('Le fichier Excel rempli par les étudiants au stand du club. Colonnes : Nom, Prénom et Apogée.')}
      onClose={onClose}
    >
      <div className="modal-form club-import">
        <Alert>{error}</Alert>
        <a href={`/api/clubs/${club.id}/membres/modele`} download>{t('Télécharger le fichier vide pour le stand')}</a>
        <input type="file" accept=".xlsx,.csv" onChange={choose} disabled={pending} aria-label={t('Fichier des inscriptions')} />
        {pending && !preview && <p className="field-hint" role="status">{t('Lecture du fichier…')}</p>}
        {preview && GROUPS.map(({ statut, title }) => {
          const lines = preview.lignes.filter((line) => line.statut === statut)
          if (lines.length === 0) return null
          return (
            <details key={statut} className={`import-group is-${statut}`} open={statut === 'introuvable' || statut === 'homonyme'}>
              <summary>{t(title)} <strong>{lines.length}</strong></summary>
              <ul>
                {lines.map((line) => (
                  <li key={line.ligne}>
                    <span>{line.nom}</span>
                    <small>{t('Ligne {ligne}', { ligne: line.ligne })}{line.detail && statut !== 'en_attente' ? `. ${line.detail}` : ''}</small>
                  </li>
                ))}
              </ul>
            </details>
          )
        })}
        <div className="modal-actions">
          <button type="button" className="button button-primary button-wide" disabled={!preview || useful === 0 || pending} onClick={confirm}>
            {preview && useful > 0 ? tn(useful, 'Ajouter {count} étudiant', 'Ajouter {count} étudiants') : t('Ajouter les étudiants')}
          </button>
          <button type="button" className="button button-quiet" onClick={onClose}>{t('Annuler')}</button>
        </div>
      </div>
    </Modal>
  )
}
