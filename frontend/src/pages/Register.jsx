import { Link, useLocation } from 'react-router'
import { useAuth } from '../auth/useAuth.js'
import Alert from '../components/Alert.jsx'
import { PasswordField, SelectField, TextField } from '../components/Field.jsx'
import PasswordRules from '../components/PasswordRules.jsx'
import SubmitButton from '../components/SubmitButton.jsx'
import { useToast } from '../components/useToast.js'
import { useForm } from '../lib/useForm.js'
import { usePageTitle } from '../lib/usePageTitle.js'
import {
  apogee,
  newPassword,
  NIVEAUX,
  personName,
  phone,
  required,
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
      prenom: '', nom: '', apogee: '', niveau: '', email: '', tel: '', password: '', password_confirmation: '',
    },
    rules: {
      prenom: personName(t('Saisissez votre prénom.')),
      nom: personName(t('Saisissez votre nom.')),
      apogee,
      niveau: required(t('Choisissez votre niveau.')),
      email: studentEmail,
      tel: phone,
      password: newPassword,
      password_confirmation: samePassword,
    },
    onSubmit: async (form) => {
      await register({ ...form, email: form.email.trim(), apogee: form.apogee.trim() })
      notify(t('Bienvenue ! Votre compte étudiant a été créé.'), 'success')
    },
  })

  return (
    <>
      <h1>{t('Créer un compte étudiant')}</h1>
      <p className="lead">{t('Munissez-vous de votre numéro Apogée pour vous inscrire.')}</p>

      <form onSubmit={handleSubmit} noValidate>
        <Alert>{formError}</Alert>
        <div className="form-grid">
          <TextField label={t('Prénom')} autoComplete="given-name" maxLength={100} {...field('prenom')} />
          <TextField label={t('Nom')} autoComplete="family-name" maxLength={100} {...field('nom')} />
          <TextField label={t('Numéro Apogée')} inputMode="numeric" autoComplete="off" maxLength={12} {...field('apogee')} />
          <SelectField label={t('Niveau')} placeholder={t('Choisir')} options={NIVEAUX} {...field('niveau')} />
        </div>
        <TextField
          label={t('Adresse e-mail étudiante')}
          type="email"
          autoComplete="username"
          maxLength={150}
          hint="prenom.nom-etu@etu.univh2c.ma"
          {...field('email')}
        />
        <TextField label={t('Téléphone')} optional type="tel" autoComplete="tel" maxLength={20} {...field('tel')} />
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
