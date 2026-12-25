import { useState } from 'react'

const initiales = (personne) => `${personne?.prenom?.[0] ?? ''}${personne?.nom?.[0] ?? ''}`.toUpperCase()

export default function Avatar({ personne, className }) {
  const [echec, setEchec] = useState(null)
  const { photo } = personne

  return photo && photo !== echec
    ? <img className={`${className} avatar-photo`} src={photo} alt="" loading="lazy" onError={() => setEchec(photo)} />
    : <span className={className} aria-hidden="true">{initiales(personne)}</span>
}
