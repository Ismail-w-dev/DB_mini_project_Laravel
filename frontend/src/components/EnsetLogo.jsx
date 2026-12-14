import logoDark from '../assets/enset-logo-dark.png'
import logoLight from '../assets/enset-logo.png'
import markDark from '../assets/enset-mark-dark.png'
import markLight from '../assets/enset-mark.png'

/**
 * ENSET Mohammedia brand logo that automatically switches between light and dark artwork
 * via CSS `:root[data-theme='dark']` with zero flicker.
 */
export default function EnsetLogo({ variant = 'full', alt = '', width, height, className = '' }) {
  const lightSrc = variant === 'mark' ? markLight : logoLight
  const darkSrc = variant === 'mark' ? markDark : logoDark
  const extra = className ? ` ${className}` : ''

  return (
    <>
      <img src={lightSrc} alt={alt} width={width} height={height} className={`brand-logo-light${extra}`} />
      <img src={darkSrc} alt={alt} width={width} height={height} className={`brand-logo-dark${extra}`} />
    </>
  )
}
