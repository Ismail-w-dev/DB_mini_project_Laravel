import { useState } from 'react'
import Alert from './Alert.jsx'
import Modal from './Modal.jsx'
import { api } from '../lib/api.js'
import { t } from '../lib/i18n.js'

const CATEGORIES = ['Scientifique', 'Culturel', 'Sportif', 'Social', 'Artistique', 'Entrepreneuriat']

/** Create or edit a club. Staff also pick the sponsor when creating; a sponsor who creates a club becomes its sponsor. */
export default function ClubForm({ club, sponsors, onClose, onSaved }) {
  const editing = Boolean(club)
  const [values, setValues] = useState({
    nom: club?.nom ?? '',
    categorie: club?.categorie ?? '',
    email_club: club?.email_club ?? '',
    date_creation: club?.date_creation ?? new Date().toISOString().slice(0, 10),
    id_parrain: '',
  })
  const [errors, setErrors] = useState({})
  const [error, setError] = useState(null)
  const [pending, setPending] = useState(false)

  const set = (name) => (event) => setValues((prev) => ({ ...prev, [name]: event.target.value }))

  const submit = async (event) => {
    event.preventDefault()
    if (pending) return
    setPending(true)
    setError(null)
    setErrors({})
    try {
      const body = { ...values }
      if (editing || !sponsors) delete body.id_parrain
      const result = editing ? await api.put(`/clubs/${club.id}`, body) : await api.post('/clubs', body)
      await onSaved(result)
    } catch (failure) {
      if (failure.status === 422) setErrors(failure.errors)
      setError(failure.message)
    } finally {
      setPending(false)
    }
  }

  const field = (name, label, input, hint) => (
    <div className={errors[name] ? 'field has-error' : 'field'}>
      <label htmlFor={`club-${name}`}>{label}</label>
      {input}
      {errors[name] ? <p className="field-error">{errors[name]}</p> : hint && <p className="field-hint">{hint}</p>}
    </div>
  )

  return (
    <Modal
      title={editing ? t('Modifier le club') : t('Créer un club')}
      description={editing ? undefined : t('Un club n’a pas de compte : il est géré depuis les comptes de sa marraine ou de son parrain et de ses membres.')}
      onClose={onClose}
    >
      <form className="modal-form" onSubmit={submit} noValidate>
        <Alert>{error}</Alert>
        {field('nom', t('Nom du club'), <input id="club-nom" value={values.nom} onChange={set('nom')} maxLength={100} />)}
        {field('categorie', t('Catégorie'), (
          <>
            <input id="club-categorie" list="club-categories" value={values.categorie} onChange={set('categorie')} maxLength={50} />
            <datalist id="club-categories">{CATEGORIES.map((c) => <option key={c} value={c} label={t(c)} />)}</datalist>
          </>
        ))}
        {field('email_club', t('E-mail du club'), <input id="club-email_club" type="email" value={values.email_club} onChange={set('email_club')} maxLength={150} />)}
        {field('date_creation', t('Date de création'), <input id="club-date_creation" type="date" value={values.date_creation} max={new Date().toISOString().slice(0, 10)} onChange={set('date_creation')} />)}
        {!editing && sponsors && field('id_parrain', t('Marraine / parrain'), (
          <select id="club-id_parrain" value={values.id_parrain} onChange={set('id_parrain')}>
            <option value="" disabled>{t('Choisir…')}</option>
            {sponsors.map((s) => <option key={s.id} value={s.id}>{s.prenom} {s.nom}{s.departement ? ` — ${s.departement}` : ''}</option>)}
          </select>
        ))}
        <div className="modal-actions">
          <button type="submit" className="button button-primary button-wide" disabled={pending}>
            {pending ? t('Enregistrement…') : editing ? t('Enregistrer') : t('Créer le club')}
          </button>
          <button type="button" className="button button-quiet" onClick={onClose}>{t('Annuler')}</button>
        </div>
      </form>
    </Modal>
  )
}
