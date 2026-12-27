import { NIVEAUX_GROUPS } from './validation.js'

export const filiereOf = (niveau) => niveau.replace(/\d$/, '')

export const FILIERES = NIVEAUX_GROUPS.map((group) => ({
  cycle: group.label,
  filieres: [...new Set(group.options.map((option) => filiereOf(option.value)))].map((code) => {
    const options = group.options.filter((option) => filiereOf(option.value) === code)
    return {
      code,
      name: options[0].label.replace(/^.+? — /, '').replace(/ \([^)]*\)$/, ''),
      niveaux: options.map((option) => option.value),
    }
  }),
}))

export const findFiliere = (code) => FILIERES.flatMap((group) => group.filieres).find((filiere) => filiere.code === code)
