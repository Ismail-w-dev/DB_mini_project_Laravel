import { Outlet } from 'react-router'
import AppHeader from './AppHeader.jsx'

/** Shared layout for signed-in pages so AppHeader (and its announcement banner) stays mounted across navigation. */
export default function AppLayout() {
  return (
    <>
      <AppHeader />
      <Outlet />
    </>
  )
}
