import { Camera, Trash2 } from 'lucide-react'
import { useRef, useState } from 'react'
import { api } from '../../lib/api.js'
import { t } from '../../lib/i18n.js'
import { preparerPhoto } from '../../lib/photo.js'
import { useForm } from '../../lib/useForm.js'
import { NIVEAUX_GROUPS, personName, phone, required } from '../../lib/validation.js'
import Alert from '../Alert.jsx'
import Avatar from '../Avatar.jsx'
import { SelectField, TextField } from '../Field.jsx'
import Modal from '../Modal.jsx'
import SubmitButton from '../SubmitButton.jsx'

/** An unchanged value is neither checked nor sent, so an old name never blocks a photo change. */
const ifChanged = (initial, rule) => (value) => (value === initial ? null : rule(value))

export default function ProfileModal({ user, onClose, onSaved }) {
  const fileRef = useRef(null)
  const [photo, setPhoto] = useState(user.photo)
  const [photoError, setPhotoError] = useState(null)
  const initial = { prenom: user.prenom, nom: user.nom, tel: user.tel ?? '', niveau: user.niveau ?? '' }

  const form = useForm({
    initial,
    rules: {
      prenom: ifChanged(initial.prenom, personName('Saisissez le prénom.')),
      nom: ifChanged(initial.nom, personName('Saisissez le nom.')),
      tel: ifChanged(initial.tel, phone),
      niveau: ifChanged(initial.niveau, required('Choisissez un niveau.')),
    },
    onSubmit: async (values) => {
      const changes = Object.fromEntries(Object.entries(values).filter(([name, value]) => value !== initial[name]))
      if (photo !== user.photo) changes.photo = photo
      if (Object.keys(changes).length === 0) {
        onClose()
        return
      }
      const { message } = await api.put(`/admin/users/${user.id}/profile`, changes)
      await onSaved(message)
    },
  })

  const pickPhoto = async (event) => {
    const [file] = event.target.files
    event.target.value = ''
    if (!file) return
    setPhotoError(null)
    try {
      setPhoto(await preparerPhoto(file))
    } catch (failure) {
      setPhotoError(failure.message)
    }
  }

  return (
    <Modal title={t('Modifier le profil — {nom}', { nom: `${user.prenom} ${user.nom}` })} onClose={onClose}>
      <form className="modal-form" onSubmit={form.handleSubmit} noValidate>
        <Alert>{form.formError ?? photoError}</Alert>
        <div className="photo-row">
          <Avatar personne={{ ...form.values, photo }} className="trombi-photo" />
          <div className="photo-actions">
            <input ref={fileRef} type="file" accept="image/*" hidden onChange={pickPhoto} aria-label={t('Photo de profil')} />
            <button type="button" className="button button-outline button-sm" disabled={form.pending} onClick={() => fileRef.current.click()}>
              <Camera size={16} aria-hidden="true" /> {photo ? t('Changer la photo') : t('Ajouter une photo')}
            </button>
            {photo && (
              <button type="button" className="button button-quiet button-sm" disabled={form.pending} onClick={() => setPhoto(null)}>
                <Trash2 size={16} aria-hidden="true" /> {t('Retirer')}
              </button>
            )}
          </div>
        </div>
        <div className="form-grid">
          <TextField label={t('Prénom')} maxLength={50} autoComplete="off" {...form.field('prenom')} />
          <TextField label={t('Nom')} maxLength={50} autoComplete="off" {...form.field('nom')} />
        </div>
        <TextField label={t('Téléphone')} type="tel" optional maxLength={20} autoComplete="off" {...form.field('tel')} />
        {user.role === 'etudiant' && (
          <SelectField label={t('Niveau')} placeholder={t('Choisir')} groups={NIVEAUX_GROUPS} {...form.field('niveau')} />
        )}
        <div className="modal-actions">
          <SubmitButton pending={form.pending} pendingLabel={t('Enregistrement…')}>{t('Enregistrer')}</SubmitButton>
          <button type="button" className="button button-quiet" onClick={onClose}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
  )
}
