import { Fragment, useSyncExternalStore } from 'react'
import { getLocale, subscribeLocale } from '../lib/i18n.js'

export default function LocaleBoundary({ children }) {
  const locale = useSyncExternalStore(subscribeLocale, getLocale)
  return <Fragment key={locale}>{children}</Fragment>
}
