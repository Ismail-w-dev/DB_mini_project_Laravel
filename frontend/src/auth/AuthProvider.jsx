import { useCallback, useEffect, useState } from 'react'
import { api, setUnauthorizedHandler } from '../lib/api.js'
import { setLocale } from '../lib/i18n.js'
import { AuthContext } from './useAuth.js'

export default function AuthProvider({ children }) {
  const [user, setUser] = useState(null)
  const [loading, setLoading] = useState(true)

  const refresh = useCallback(
    () =>
      api
        .get('/user')
        .then(({ data }) => setUser(data))
        .catch((error) => {
          // Keep the current user if the server is only unreachable.
          if (error.status === 401) setUser(null)
        }),
    [],
  )

  useEffect(() => {
    setUnauthorizedHandler(() => setUser(null))
    return () => setUnauthorizedHandler(null)
  }, [])

  useEffect(() => {
    refresh().finally(() => setLoading(false))
  }, [refresh])

  const locale = user?.locale
  const visiteur = !loading && !user
  useEffect(() => {
    if (locale) setLocale(locale).catch(() => {})
    else if (visiteur) setLocale('fr')
  }, [locale, visiteur])

  const login = async (credentials) => setUser((await api.post('/login', credentials)).data)

  const register = async (details) => setUser((await api.post('/register', details)).data)

  const updateEmail = async (email) => setUser((await api.put('/email', { email })).data)

  const logout = async () => {
    try {
      await api.post('/logout')
    } catch (error) {
      // 401: the session had already ended, so the user is logged out anyway.
      if (error.status !== 401) throw error
    }
    setUser(null)
  }

  return (
    <AuthContext value={{ user, setUser, loading, login, register, updateEmail, refresh, logout }}>{children}</AuthContext>
  )
}
