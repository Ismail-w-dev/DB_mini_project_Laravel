import { t } from '../lib/i18n.js'

export const CONTACT_EMAIL = 'contact@enset-media.ac.ma'

export default function ContactHelp() {
  return (
    <p className="contact-help" role="note">
      {t('Si vous rencontrez un problème, veuillez nous contacter :')}{' '}
      <a href={`mailto:${CONTACT_EMAIL}`} dir="ltr">{CONTACT_EMAIL}</a>
    </p>
  )
}
