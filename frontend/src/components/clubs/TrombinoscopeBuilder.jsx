import { Camera, Search, Trash2, UserPlus } from 'lucide-react'
import { useEffect, useState } from 'react'
import { api } from '../../lib/api.js'
import { t } from '../../lib/i18n.js'
import { preparerPhoto } from '../../lib/photo.js'
import { canPreside } from '../../lib/validation.js'
import Alert from '../Alert.jsx'
import Avatar from '../Avatar.jsx'

const OFFICES = ['Président', 'Vice-président', 'Secrétaire général', 'Trésorier', 'Chargé de communication']

const isPresidentRole = (value) => ['président', 'présidente', 'president', 'presidente'].includes((value ?? '').trim().toLowerCase())

export default function TrombinoscopeBuilder({
  members,
  onChange,
  candidatesEndpoint,
  lockedPresidentId = null,
}) {
  const [query, setQuery] = useState('')
  const [results, setResults] = useState([])
  const [searching, setSearching] = useState(false)
  const [photoError, setPhotoError] = useState(null)

  const selectedIds = new Set(members.map((m) => m.user_id))

  const cleanQuery = query.trim()
  const visibleResults = cleanQuery.length >= 2 ? results : []

  useEffect(() => {
    if (cleanQuery.length < 2) {
      return undefined
    }
    let ignore = false
    const timer = setTimeout(() => {
      setSearching(true)
      api.get(`${candidatesEndpoint}?q=${encodeURIComponent(cleanQuery)}`)
        .then((res) => {
          if (!ignore) setResults(res.data ?? [])
        })
        .catch(() => {
          if (!ignore) setResults([])
        })
        .finally(() => {
          if (!ignore) setSearching(false)
        })
    }, 250)
    return () => {
      ignore = true
      clearTimeout(timer)
    }
  }, [candidatesEndpoint, cleanQuery])

  const addCandidate = (student) => {
    if (selectedIds.has(student.id) || !student.eligible_bureau) return
    const usedRoles = new Set(members.map((m) => m.fonction.trim().toLowerCase()))
    const suggested = OFFICES.find((role) => {
      if (usedRoles.has(role.toLowerCase())) return false
      if (isPresidentRole(role) && !student.eligible_president) return false
      return true
    }) ?? 'Membre du bureau'

    onChange([
      ...members,
      {
        user_id: student.id,
        prenom: student.prenom,
        nom: student.nom,
        niveau: student.niveau,
        apogee: student.apogee,
        fonction: suggested,
        photo: student.photo ?? null,
        uploadedPhoto: null,
      },
    ])
    setQuery('')
    setResults([])
  }

  const updateMember = (userId, patch) => {
    onChange(members.map((m) => (m.user_id === userId ? { ...m, ...patch } : m)))
  }

  const removeMember = (userId) => {
    if (userId === lockedPresidentId) return
    onChange(members.filter((m) => m.user_id !== userId))
  }

  const pickPhoto = async (userId, event) => {
    const [file] = event.target.files ?? []
    event.target.value = ''
    if (!file) return
    setPhotoError(null)
    try {
      const dataUrl = await preparerPhoto(file)
      updateMember(userId, { uploadedPhoto: dataUrl, photo: dataUrl })
    } catch (failure) {
      setPhotoError(failure.message)
    }
  }

  return (
    <div className="trombi-builder">
      <div className="trombi-builder-head">
        <h3>{t('Trombinoscope du bureau')}</h3>
        <p className="field-hint">
          {t('Ajoutez les membres du bureau avec leur photo, nom, prénom, niveau et fonction. Le président doit être en 2e année du cycle d’ingénieur.')}
        </p>
      </div>

      <Alert>{photoError}</Alert>

      <div className="club-search">
        <Search size={16} aria-hidden="true" />
        <input
          type="search"
          value={query}
          onChange={(event) => setQuery(event.target.value)}
          placeholder={t('Rechercher un étudiant (nom, e-mail ou Apogée)…')}
          aria-label={t('Rechercher un étudiant pour le trombinoscope')}
        />
      </div>

      {searching && <p className="field-hint">{t('Recherche…')}</p>}

      {!searching && visibleResults.length > 0 && (
        <ul className="club-rows trombi-candidates">
          {visibleResults.map((student) => {
            const already = selectedIds.has(student.id)
            return (
              <li key={student.id}>
                <span className="trombi-candidate-info">
                  <Avatar personne={student} className="trombi-mini-avatar" />
                  <span>
                    <strong>{student.prenom} {student.nom}</strong>
                    <small>{[student.niveau, student.apogee].filter(Boolean).join(' · ')}</small>
                    {!student.eligible_bureau && student.ineligible_reason && (
                      <small className="badge badge-warn">{student.ineligible_reason}</small>
                    )}
                  </span>
                </span>
                <button
                  type="button"
                  className="button button-outline button-sm"
                  disabled={already || !student.eligible_bureau}
                  onClick={() => addCandidate(student)}
                >
                  <UserPlus size={14} aria-hidden="true" />{' '}
                  {already ? t('Ajouté') : t('Ajouter')}
                </button>
              </li>
            )
          })}
        </ul>
      )}

      <datalist id="trombi-offices-list">
        {OFFICES.map((role) => <option key={role} value={role} label={t(role)} />)}
      </datalist>

      {members.length === 0 ? (
        <p className="chart-empty">{t('Aucun membre dans le trombinoscope pour le moment.')}</p>
      ) : (
        <ul className="trombi-builder-grid">
          {members.map((member) => {
            const isLocked = member.user_id === lockedPresidentId
            const hasPhoto = Boolean(member.uploadedPhoto || member.photo)
            const badPresident = isPresidentRole(member.fonction) && !canPreside(member.niveau)
            const inputId = `trombi-photo-${member.user_id}`
            return (
              <li key={member.user_id} className="trombi-builder-card">
                <div className="trombi-builder-photo-wrap">
                  <Avatar personne={{ ...member, photo: member.uploadedPhoto || member.photo }} className="trombi-photo" />
                  <input
                    id={inputId}
                    type="file"
                    accept="image/*"
                    hidden
                    onChange={(event) => pickPhoto(member.user_id, event)}
                  />
                  <label htmlFor={inputId} className="button button-outline button-sm trombi-photo-btn">
                    <Camera size={14} aria-hidden="true" />{' '}
                    {hasPhoto ? t('Changer la photo') : t('Ajouter une photo')}
                  </label>
                  {!hasPhoto && <span className="badge badge-warn">{t('Photo requise')}</span>}
                </div>

                <div className="trombi-builder-meta">
                  <strong>{member.prenom} {member.nom}</strong>
                  <small>{[member.niveau ?? t('Non renseigné'), member.apogee].filter(Boolean).join(' · ')}</small>

                  <div className="field">
                    <label htmlFor={`role-${member.user_id}`}>{t('Fonction')}</label>
                    <input
                      id={`role-${member.user_id}`}
                      type="text"
                      list="trombi-offices-list"
                      maxLength={50}
                      value={member.fonction}
                      readOnly={isLocked}
                      onChange={(event) => updateMember(member.user_id, { fonction: event.target.value })}
                    />
                    {badPresident && (
                      <p className="field-error">{t('Le président d’un club doit être en 2e année du cycle d’ingénieur.')}</p>
                    )}
                  </div>

                  {!isLocked && (
                    <button
                      type="button"
                      className="button button-quiet button-sm"
                      onClick={() => removeMember(member.user_id)}
                    >
                      <Trash2 size={14} aria-hidden="true" />{' '}{t('Retirer')}
                    </button>
                  )}
                </div>
              </li>
            )
          })}
        </ul>
      )}
    </div>
  )
}
