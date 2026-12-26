import { ShieldCheck, UserRoundCheck } from 'lucide-react'
import { Link, useLocation } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import { PasswordField, TextField } from '../components/Field.jsx'
import PasswordRules from '../components/PasswordRules.jsx'
import SubmitButton from '../components/SubmitButton.jsx'
import { useToast } from '../components/useToast.js'
import { useForm } from '../lib/useForm.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import {
  deriveNamesFromEmail,
  newPassword,
  phone,
  samePassword,
  studentEmail,
} from '../lib/validation.js'
import { t } from '../lib/i18n.js'

export default function Register() {
  usePageTitle(t('Créer un compte'))
  const { register } = useAuth()
  const { notify } = useToast()
  const location = useLocation()

  const { values, field, handleSubmit, formError, pending } = useForm({
    initial: {
      email: '', tel: '', password: '', password_confirmation: '',
    },
    rules: {
      email: studentEmail,
      tel: phone,
      password: newPassword,
      password_confirmation: samePassword,
    },
    onSubmit: async (form) => {
      await register({ ...form, email: form.email.trim().toLowerCase() })
      notify(t('Bienvenue ! Votre compte étudiant a été créé.'), 'success')
    },
  })

  const derived = !studentEmail(values.email) ? deriveNamesFromEmail(values.email) : null

  return (
    <>
      <h1>{t('Créer un compte étudiant')}</h1>
      <p className="lead">{t('Inscrivez-vous avec votre adresse e-mail institutionnelle ENSET Mohammedia. Votre nom, prénom, numéro Apogée et niveau sont récupérés automatiquement depuis la liste officielle de la scolarité.')}</p>

      <form onSubmit={handleSubmit} noValidate>
        <Alert>{formError}</Alert>
        <div className="info-banner" role="note">
          <ShieldCheck size={16} aria-hidden="true" />
          <span>{t('Seuls les étudiants inscrits sur la liste officielle de la scolarité ENSET Mohammedia peuvent créer un compte.')}</span>
        </div>
        <TextField
          label={t('Adresse e-mail étudiante')}
          type="email"
          autoComplete="username"
          maxLength={150}
          hint="prenom.nom-etu@etu.univh2c.ma"
          {...field('email')}
        />
        {derived && (
          <div className="info-banner" role="status">
            <UserRoundCheck size={16} aria-hidden="true" />
            <span>{t('Identité détectée : {prenom} {nom}', { prenom: derived.prenom, nom: derived.nom })}</span>
          </div>
        )}
        <TextField
          label={t('Téléphone')}
          optional
          type="tel"
          autoComplete="tel"
          maxLength={20}
          placeholder="06 12 34 56 78"
          hint={t('Numéro marocain (05, 06, 07 ou +212).')}
          {...field('tel')}
        />
        <div>
          <PasswordField label={t('Mot de passe')} autoComplete="new-password" maxLength={72} {...field('password')} />
          <PasswordRules value={values.password} />
        </div>
        <PasswordField
          label={t('Confirmer le mot de passe')}
          autoComplete="new-password"
          maxLength={72}
          {...field('password_confirmation')}
        />
        <SubmitButton pending={pending} pendingLabel={t('Création du compte…')}>{t('Créer mon compte')}</SubmitButton>
      </form>

      <p className="switch">
        {t('Déjà inscrit ?')}{' '}<Link to="/connexion" state={location.state}>{t('Se connecter')}</Link>
      </p>
    </>
  )
}
