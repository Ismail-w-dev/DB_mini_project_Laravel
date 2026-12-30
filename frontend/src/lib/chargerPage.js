import { lazy } from 'react'

const CLE = 'enset-rechargement'

export default function chargerPage(importer) {
  return lazy(async () => {
    try {
      const page = await importer()
      window.sessionStorage.removeItem(CLE)
      return page
    } catch (error) {
      if (window.sessionStorage.getItem(CLE)) throw error
      window.sessionStorage.setItem(CLE, '1')
      window.location.reload()
      return new Promise(() => {})
    }
  })
}
