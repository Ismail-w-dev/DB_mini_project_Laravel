import { FileText } from 'lucide-react'
import { useState } from 'react'
import { useAuth } from '../../auth/useAuth.js'
import { api } from '../../lib/api.js'
import { formatFileSize } from '../../lib/format.js'
import { t } from '../../lib/i18n.js'
import Alert from '../Alert.jsx'
import Modal from '../Modal.jsx'
import TrombinoscopeBuilder from './TrombinoscopeBuilder.jsx'

const CATEGORIES = ['Scientifique', 'Culturel', 'Sportif', 'Social', 'Artistique', 'Entrepreneuriat']
const MAX_PDF_BYTES = 2 * 1024 * 1024

export default function ClubCreationDialog({ onClose, onCreated }) {
  const { user } = useAuth()
  const [nom, setNom] = useState('')
  const [categorie, setCategorie] = useState(CATEGORIES[0])
  const [emailClub, setEmailClub] = useState('')
  const [description, setDescription] = useState('')
  const [pdfFile, setPdfFile] = useState(null)
  const [members, setMembers] = useState(() => [{
    user_id: user.id,
    prenom: user.prenom,
    nom: user.nom,
    niveau: user.etudiant?.niveau ?? null,
    apogee: user.etudiant?.apogee ?? null,
    fonction: 'Président',
    photo: user.photo ?? null,
    uploadedPhoto: null,
  }])
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const handlePdfPick = (event) => {
    const [file] = event.target.files ?? []
    if (!file) {
      setPdfFile(null)
      return
    }
    if (!file.name.toLowerCase().endsWith('.pdf')) {
      setError(t('La demande doit être un fichier PDF valide de 2 Mo maximum.'))
      event.target.value = ''
      return
    }
    if (file.size > MAX_PDF_BYTES) {
      setError(t('Le fichier PDF dépasse la taille maximale de 2 Mo.'))
      event.target.value = ''
      return
    }
    setError(null)
    setPdfFile(file)
  }

  const submit = async (event) => {
    event.preventDefault()
    if (pending) return
    if (!pdfFile) {
      setError(t('Joignez la demande officielle au format PDF.'))
      return
    }
    if (members.some((m) => !m.uploadedPhoto && !m.photo)) {
      setError(t('Chaque membre du trombinoscope doit disposer d’une photo.'))
      return
    }

    const form = new FormData()
    form.append('nom', nom.trim())
    form.append('categorie', categorie)
    if (emailClub.trim()) form.append('email_club', emailClub.trim())
    form.append('description', description.trim())
    form.append('demande_pdf', pdfFile)
    form.append('trombinoscope', JSON.stringify(members.map((m) => ({
      user_id: m.user_id,
      fonction: m.fonction.trim(),
      photo: m.uploadedPhoto ?? undefined,
    }))))

    setPending(true)
    setError(null)
    try {
      const res = await api.post('/club-requests', form)
      await onCreated(res)
    } catch (failure) {
      setError(failure.message)
      setPending(false)
    }
  }

  return (
    <Modal
      title={t('Demander la création d’un club')}
      description={t('Déposez votre demande officielle (PDF) accompagnée du trombinoscope complet du bureau fondateur. L’administration examinera votre dossier.')}
      onClose={onClose}
    >
      <form className="modal-form club-request-form" onSubmit={submit} noValidate>
        <Alert>{error}</Alert>

        <div className="form-grid">
          <div className="field">
            <label htmlFor="req-club-nom">{t('Nom du club')}</label>
            <input id="req-club-nom" type="text" maxLength={100} value={nom} onChange={(e) => setNom(e.target.value)} required />
          </div>
          <div className="field">
            <label htmlFor="req-club-cat">{t('Catégorie')}</label>
            <select id="req-club-cat" value={categorie} onChange={(e) => setCategorie(e.target.value)}>
              {CATEGORIES.map((c) => <option key={c} value={c}>{t(c)}</option>)}
            </select>
          </div>
        </div>

        <div className="field">
          <label htmlFor="req-club-email">{t('Adresse e-mail du club')} <span className="optional">{t('(facultatif)')}</span></label>
          <input id="req-club-email" type="email" maxLength={150} value={emailClub} onChange={(e) => setEmailClub(e.target.value)} placeholder="club@enset-media.ac.ma" />
        </div>

        <div className="field">
          <label htmlFor="req-club-desc">{t('Idée, objectifs et fonction du club')}</label>
          <textarea
            id="req-club-desc"
            rows="4"
            maxLength={3000}
            value={description}
            onChange={(e) => setDescription(e.target.value)}
            placeholder={t('Présentez la mission du club, les activités envisagées et l’apport pour les étudiants…')}
            required
          />
        </div>

        <div className="field">
          <label htmlFor="req-club-pdf">{t('Demande officielle de création (PDF)')}</label>
          <input id="req-club-pdf" type="file" accept=".pdf,application/pdf" onChange={handlePdfPick} disabled={pending} />
          <p className="field-hint">{t('Document PDF complet (présentation, idée, bureau, fonction) — 2 Mo maximum.')}</p>
          {pdfFile && (
            <p className="club-pdf-chip">
              <FileText size={15} aria-hidden="true" /> <bdi>{pdfFile.name}</bdi> ({formatFileSize(pdfFile.size)})
            </p>
          )}
        </div>

        <TrombinoscopeBuilder
          members={members}
          onChange={setMembers}
          candidatesEndpoint="/club-requests/candidates"
          lockedPresidentId={user.id}
        />

        <div className="modal-actions">
          <button
            type="submit"
            className="button button-primary button-wide"
            disabled={pending || nom.trim().length < 3 || description.trim().length < 20 || !pdfFile}
          >
            {pending ? t('Envoi en cours…') : t('Envoyer la demande à l’administration')}
          </button>
          <button type="button" className="button button-quiet" onClick={onClose} disabled={pending}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
  )
}
