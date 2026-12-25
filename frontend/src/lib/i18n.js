import { createElement, Fragment } from 'react'

const STORAGE_KEY = 'enset-locale'

export const LOCALES = [
  { id: 'fr', label: 'Français', tag: 'fr-FR', dir: 'ltr' },
  { id: 'en', label: 'English', tag: 'en-GB', dir: 'ltr' },
  { id: 'ar', label: 'العربية', tag: 'ar-MA', dir: 'rtl' },
]

const loaders = {
  fr: async () => ({}),
  en: async () => (await import('../locales/en.json')).default,
  ar: async () => (await import('../locales/ar.json')).default,
}

const listeners = new Set()
let current = LOCALES[0]
let messages = {}
let requested = 'fr'

const find = (id) => LOCALES.find((locale) => locale.id === id)

export const getLocale = () => current.id
export const localeTag = () => current.tag

export function subscribeLocale(listener) {
  listeners.add(listener)
  return () => listeners.delete(listener)
}

function savedLocale() {
  try {
    return window.localStorage.getItem(STORAGE_KEY)
  } catch {
    return null
  }
}

export async function setLocale(id) {
  const next = find(id)
  if (!next) return
  requested = next.id
  const loaded = next.id === current.id ? messages : await loaders[next.id]()
  if (requested !== next.id) return
  messages = loaded
  try {
    window.localStorage.setItem(STORAGE_KEY, next.id)
  } catch {
    requested = next.id
  }
  document.documentElement.lang = next.id
  document.documentElement.dir = next.dir
  if (next.id === current.id) return
  current = next
  listeners.forEach((listener) => listener())
}

export async function initLocale() {
  const saved = savedLocale()
  if (!saved || saved === 'fr') return
  try {
    await setLocale(saved)
  } catch {
    requested = 'fr'
  }
}

const fill = (text, params) =>
  params ? text.replace(/\{(\w+)\}/g, (match, name) => (name in params ? String(params[name] ?? '') : match)) : text

export function t(key, params) {
  const entry = messages[key]
  return fill(typeof entry === 'string' ? entry : key, params)
}

export function tn(count, one, many, params) {
  const values = { count: new Intl.NumberFormat(current.tag).format(count), ...params }
  const entry = messages[many]
  let text
  if (entry && typeof entry === 'object') text = entry[new Intl.PluralRules(current.tag).select(count)] ?? entry.other
  else if (current.id === 'en') text = count === 1 ? messages[one] ?? one : entry ?? many
  else text = count > 1 ? entry ?? many : messages[one] ?? one
  return fill(text.replace('{count} ', '{count}\u00a0'), values)
}

export function rich(key, nodes) {
  return t(key)
    .split(/(\{\w+\})/)
    .map((part, index) => {
      const name = part.match(/^\{(\w+)\}$/)?.[1]
      return createElement(Fragment, { key: index }, name && name in nodes ? nodes[name] : part)
    })
}
