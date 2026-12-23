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

export default function Register() {
  usePageTitle('Créer un compte')
  const { register } = useAuth()
  const { notify } = useToast()
  const location = useLocation()

  const { values, field, handleSubmit, formError, pending } = useForm({
    initial: {
      prenom: '', nom: '', apogee: '', niveau: '', email: '', tel: '', password: '', password_confirmation: '',
    },
    rules: {
      prenom: personName('Saisissez votre prénom.'),
      nom: personName('Saisissez votre nom.'),
      apogee,
      niveau: required('Choisissez votre niveau.'),
      email: studentEmail,
      tel: phone,
      password: newPassword,
      password_confirmation: samePassword,
    },
    onSubmit: async (form) => {
<<<<<<< HEAD
      await register({ ...form, email: form.email.trim(), apogee: form.apogee.trim() })
      notify('Bienvenue ! Votre compte étudiant a été créé.', 'success')
=======
      const clean = { ...form, prenom: form.prenom.trim(), nom: form.nom.trim(), email: form.email.trim(), apogee: form.apogee.trim() }
      await register(clean)
      // Showing the saved name lets the person spot a browser autofill mistake at once.
      notify(`Bienvenue ${clean.prenom} ${clean.nom} ! Votre compte étudiant a été créé.`, 'success')
>>>>>>> 4d04360 (club workflow)
    },
  })

  return (
    <>
      <h1>Créer un compte étudiant</h1>
      <p className="lead">Munissez-vous de votre numéro Apogée pour vous inscrire.</p>

      <form onSubmit={handleSubmit} noValidate>
        <Alert>{formError}</Alert>
        <div className="form-grid">
<<<<<<< HEAD
          <TextField label="Prénom" autoComplete="given-name" maxLength={100} {...field('prenom')} />
          <TextField label="Nom" autoComplete="family-name" maxLength={100} {...field('nom')} />
=======
          <TextField label="Prénom" autoComplete="off" maxLength={100} {...field('prenom')} />
          <TextField label="Nom" autoComplete="off" maxLength={100} {...field('nom')} />
>>>>>>> 4d04360 (club workflow)
          <TextField label="Numéro Apogée" inputMode="numeric" autoComplete="off" maxLength={12} {...field('apogee')} />
          <SelectField label="Niveau" placeholder="Choisir" options={NIVEAUX} {...field('niveau')} />
        </div>
        <TextField
          label="Adresse e-mail étudiante"
          type="email"
          autoComplete="username"
          maxLength={150}
          hint="prenom.nom-etu@etu.univh2c.ma"
          {...field('email')}
        />
<<<<<<< HEAD
        <TextField label="Téléphone" optional type="tel" autoComplete="tel" maxLength={20} {...field('tel')} />
=======
        <TextField label="Téléphone" optional type="tel" autoComplete="off" maxLength={20} {...field('tel')} />
>>>>>>> 4d04360 (club workflow)
        <div>
          <PasswordField label="Mot de passe" autoComplete="new-password" maxLength={72} {...field('password')} />
          <PasswordRules value={values.password} />
        </div>
        <PasswordField
          label="Confirmer le mot de passe"
          autoComplete="new-password"
          maxLength={72}
          {...field('password_confirmation')}
        />
        <SubmitButton pending={pending} pendingLabel="Création du compte…">Créer mon compte</SubmitButton>
      </form>

      <p className="switch">
        Déjà inscrit ? <Link to="/connexion" state={location.state}>Se connecter</Link>
      </p>
    </>
  )
}
