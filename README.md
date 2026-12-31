# Vie étudiante ENSET

Platform for managing extracurricular activities at ENSET Mohammedia: clubs, the ADE, activities, room bookings and their validation by the Responsable de la Vie Estudiantine. Built for the SGBDR project (Cycle d'Ingénieur, Pr N. Benmoussa).

**Live:** [bd-mini-project-laravel.vercel.app](https://bd-mini-project-laravel.vercel.app) · demo accounts [below](#demo-data)

![Dashboard of the Responsable Vie Estudiantine](docs/screenshots/dashboard.png)

## Features

Done:

- [x] Account activation from the official scolarité list, login, password reset
- [x] "Mon espace": member card and contact details
- [x] Role-based dashboard (`/tableau-de-bord`): activities carried out, pending validations, upcoming activities, room bookings, members, budget planned vs spent, charts per month, status, club and room
- [x] Demo data for testing every role
- [x] Clubs, members, bureaux and mandats per academic year
- [x] Yearly renewal of the bureaux: outgoing president, new trombinoscope, approval, consultants, automatic archiving
- [x] Site in French, English and Arabic (right to left), chosen in "Mon espace"
- [x] Activity workflow: propose with a PDF request, approval by the sponsor, the ADE, Student Life and, when it forwards the request, the General Secretary, submit again, carry out with the actual cost, cancel, archive
- [x] Student registration and attendance (`participer`)
- [x] Room bookings: availability, requests, overlap checks, accept / refuse / cancel
- [x] Calendar of activities and booked rooms (month or list, filters by club, ADE, room and status)
- [x] ADE of the year and trombinoscopes of the ADE and the clubs
- [x] Posters, participant lists, activity and club reports to print or save as PDF, with the ADE's opinion on posters

How each new module works: [docs/modules.md](docs/modules.md) (in French).

## Tech stack

| Part | Technology |
|---|---|
| API | Laravel 13 (PHP 8.4), Sanctum session login |
| Front end | React 19, React Router, Vite (`frontend/`) |
| Database | PostgreSQL on Supabase |
| Hosting | Vercel, one Docker container (FrankenPHP) |

## Project structure

```
app/
  Enums/                 status values (activite, reservation)
  Http/Controllers/      Auth/*, DashboardController
  Models/                User, Etudiant
  Services/              DashboardService (all dashboard queries)
database/
  migrations/            Laravel tables + users (renamed from utilisateur, with locale)
  seeders/DemoSeeder.php demo data
frontend/src/
  pages/                 Home, Login, RequestActivation, ActivateAccount, Account, Dashboard…
  components/            AppHeader, Charts, forms
routes/api.php           the JSON API (/api/...)
routes/web.php           serves the React app for every page URL
Dockerfile               builds the React app + Laravel into one image
```

## Database backup and availability

See [backup design and exam walkthrough](docs/README-backup.md), [setup and recovery](docs/standby.md), and the [audit report](docs/Backup-Audit.pdf). The optional standby keeps existing sessions in read-only mode during a short primary outage. Separate encrypted public-schema archives support recovery after accidental deletion. Run `bash tests/standby/run.sh` to practise locally and `php artisan standby:check --deep` to verify a configured standby.

## Run locally

Needs PHP 8.4, Composer and Node.js 22.

```bash
composer install && cp .env.example .env && php artisan key:generate   # then fill the DB_ lines
php artisan serve                     # API on http://localhost:8000
cd frontend && npm install && npm run dev   # app on http://localhost:5173 (forwards /api to Laravel)
```

PHP accepts uploads of 2 MB by default: set `upload_max_filesize = 3M` in your `php.ini` to send 3 MB PDFs locally.

Get the `DB_` values from Supabase → your project → **Connect** (ask to be invited to the organization). Never commit `.env` or share it in chat.

Your local app uses the **same database as the live site**: tell the team before running `php artisan migrate` or a seeder.

## Team workflow

1. Start each feature from an up-to-date `main`: `git switch main`, `git pull`, `git switch -c feature/<name>`.
2. Push the branch and open a pull request.
3. **Ismail merges it with "Create a merge commit".** The Vercel project is on a free account, which only deploys commits authored by its owner; squash and rebase merges keep the original author and their deploy is blocked.
4. Delete the branch once merged.

Always use the short URL above. Login only works on it, not on the long `…-me-9c95.vercel.app` deployment links.

## Deployment (one container: React app + API on the same URL)

The `Dockerfile` builds `frontend/` into `public/spa`, and `routes/web.php` returns `public/spa/index.html` for every page URL, so the site and `/api` share one origin and Sanctum's session cookie works without CORS. `/api`, `/sanctum` and `/up` stay Laravel routes.

Environment variables on the host (Vercel, Render…), besides the `DB_` ones and `APP_KEY`:

| Variable | Value |
|---|---|
| `APP_URL` | the public URL, e.g. `https://your-app.vercel.app` (Sanctum trusts this domain for logins) |
| `FRONTEND_URL` | the same URL (used in confirmation and password e-mails) |
| `SESSION_SECURE_COOKIE` | `true` |
| `SESSION_DRIVER` | `cookie` (encrypted HttpOnly cookie — avoids extra database round-trips on every request; do **not** override to `database` on Vercel) |
| `CACHE_STORE` | `file` (keeps high-frequency rate limits off PostgreSQL; email-change tokens & cooldowns still use `persistent_store=database` or `redis`) |
| `DB_STORAGE_LIMIT_MB` | `500` (size of the Supabase free plan. Chat attachments stop at 75 %, official PDFs at 90 %) |
| `DB_CONNECT_TIMEOUT` | `5` (seconds — fails fast and retries instead of hanging on transient network/pooler stalls) |

`SESSION_DRIVER=cookie` and `CACHE_STORE=file` keep logins and rate limiters fast across serverless requests without hitting PostgreSQL on every page load, while `vercel.json` pins the container to `dub1` (`eu-west-1`) next to Supabase.

To check a production build locally: `cd frontend && npm run build`, then `php artisan serve` and open http://localhost:8000.

## Languages

The French text is the key, on both sides. A text without translation stays in French.

- React: `t('Texte')`, `tn(count, one, many)` and `rich()` from `frontend/src/lib/i18n.js`, translations in `frontend/src/locales/en.json` and `ar.json`
- Laravel: `__('Texte')`, translations in `lang/en.json`, `lang/ar.json` and the `lang/<locale>/` folders
- The choice is saved in `users.locale` and in the browser. The app sends it in the `X-Locale` header, so API messages follow it. Notifications use the language of each recipient.

French is the default, and the public pages are always in French.

Run `php artisan migrate` once to add `users.locale` and the `user_photos` table (profile photos).

## Student accounts

Students do not sign up. The school already knows them, so they activate their account.

1. The administration imports the scolarité list (`email`, `apogee`, `niveau`, and optionally `nom`, `prenom`). Without names, they are derived from the address.
2. The student enters their student address on `/inscription`. The answer is always the same, so nobody can find out who is on the list.
3. The e-mailed link (valid 60 minutes) opens `/activer-compte/...`. The student chooses a password and the account is created, already confirmed. Nothing else is asked.
4. If it does not work, the page shows the school's contact address (`CONTACT_EMAIL` in `frontend/src/components/ContactHelp.jsx`). The administration then adds the student by hand ("Ajouter un étudiant") or imports a new list, and the student can activate the account right away.

Students cannot edit their name: the administration corrects it in the list. An account created by the old sign-up and never confirmed can be activated the same way, which replaces its password.

Run once after updating: `php artisan migrate`, then `php artisan cache:clear`.

Code: `app/Services/Accounts/ActivationService.php`, `app/Http/Controllers/Auth/ActivationController.php`.

## New academic year

"Liste de la scolarité" > "Importer une liste" offers two choices:

- **Des étudiants à ajouter:** adds or updates the students in the file. Nothing else changes.
- **La liste complète d'une nouvelle année:** starts the year. A preview shows the numbers first.
  - Students in both lists keep their account and password, and their level is updated. They are matched by Apogée, then by e-mail.
  - New students join the list and activate their account.
  - Students missing from the file are archived: they cannot sign in and no longer appear, except in past bureaux.
  - Club memberships are reset and current bureaux are closed. Past bureaux stay in the history.

A backup is made before every import, compressed and split into parts of 500 rows (`year_backups`, `year_backup_parts`). About 0.7 MB for 5,000 students. Passwords are not copied in it. The "Archives" tab downloads a backup as a zip, undoes the last import, or brings one student back.

Bureau rules: no last-year student (3rd year or Master 2) in a bureau or the ADE, a missing level is refused, and the president of a club or of the ADE must be in 2nd year of the engineering cycle. An import removes anyone who no longer qualifies.

Code: `app/Services/Roster/`, `app/Services/Clubs/BureauRules.php`.

## Club members

A president, vice-president or general secretary (or the sponsor and staff) imports the Excel file filled in at the club stand, with the columns `Nom`, `Prénom` and `Apogée`. Students are found by Apogée, e-mail or name. A student without an active account becomes a member when activating it (`club_pending_members`). Namesakes and unknown names are shown and skipped.

A student can belong to several clubs and see the page of every club. Announcements (`club_announcements`) and the member list are for members only.

Code: `app/Services/Clubs/ClubMemberImport.php`, `frontend/src/components/clubs/`.

## Gestion & contrôles

Page `/administration` (React, `frontend/src/components/admin/`). The header draws one arch per filière and one line per year, filled by the share of activated accounts (`promotions` in `GET /api/admin/overview`). Choosing an arch opens the scolarité list of that filière.

## Tableau de bord

Page `/tableau-de-bord` (React), data from `GET /api/dashboard?annee=2026-2027` (signed in, confirmed e-mail). Without `annee`, the current academic year (1 September to 31 August) is used.

| Who | What they see |
|---|---|
| `responsable_vie_estudiantine`, `administration` | Every club and the ADE |
| `marrain_parrain` | The clubs they sponsor (`club.id_utilisateur`) |
| Student in a current bureau (`appartenir` + `bureau.statut_mandat = 'actif'`, any fonction), or in charge until the new bureau is approved | That club |
| Other students | Their clubs, upcoming activities, participations |

Staff, sponsors and bureau members get: what waits for a decision (headline), the academic year drawn as arches (one arch per month, one line per activity: solid = carried out, light = validated, dashed = pending; click a month to filter), the activities to decide with their room request, the validated ones, the latest decisions (historique des décisions), then budget, activities per club and room hours.

Code: `app/Services/DashboardService.php` (all the queries), `app/Http/Controllers/DashboardController.php`, `frontend/src/pages/Dashboard.jsx`, `frontend/src/components/YearArches.jsx`, `frontend/src/dashboard.css`.

### Status values

`activite.statut`, `decider.statut_validation` and `reservation.statut_reservation` are plain `varchar` columns, so the dashboard relies on these exact strings (`app/Enums`):

- activity: `en_attente`, `validee`, `refusee`, `realisee`, `archivee`, `annulee` (réalisées = `realisee` + `archivee`)
- booking: `en_attente`, `acceptee`, `refusee`, `annulee`

To have the database reject any other value (recommended), run once in the Supabase SQL editor:

```sql
alter table activite add constraint activite_statut_check
  check (statut in ('en_attente','validee','refusee','realisee','archivee','annulee'));
alter table reservation add constraint reservation_statut_check
  check (statut_reservation in ('en_attente','acceptee','refusee','annulee'));
alter table decider add constraint decider_statut_check
  check (statut_validation in ('validee','refusee'));
```

## Presidents without their rights

When a mandate is closed, its president keeps every right as "président sortant" until a new bureau is approved (see [Renewing the bureaux](#renewing-the-bureaux)). To see the state of every club, with the reason and what to do:

```bash
php artisan clubs:presidences              # read only
php artisan clubs:presidences --corriger   # also fixes badly written statuses and functions ("Actif", "Président du club"...)
```

If a mandate was closed by mistake, the administration opens the club page, clicks "Ouvrir le mandat" and chooses "Reprendre le bureau clôturé par erreur".

## Renewing the bureaux

Page **Clubs → Renouveler les bureaux** (`/renouvellement`), for the director and the deputy director for Student Life only (`clubs` permission). Needs the migration `2026_12_30_100000_create_club_renewal_tables`.

1. **Clôturer les mandats** for one, several or all clubs. The old bureaux go to the history. Each president becomes "président sortant": same rights, but not shown to other students.
2. **Ouvrir les mandats** from 1 September. The person in charge gets an e-mail and a message asking for the new trombinoscope. A mandate opened between June and August would belong to the year that ends, so it is refused.
3. The person in charge sends the list. The administration accepts it (it is installed as sent) or refuses it with a reason. The sponsor is told once the bureau is installed.
4. The outgoing president becomes **Consultant** (read only). The administration can remove that role from the club page.

Who is in charge is decided in `app/Services/Clubs/Succession.php`: the outgoing president, or the vice-president if that account is archived, or a volunteer chosen by the administration. When both left, eligible students get an in-app call (no e-mail, to protect the SMTP quota) and can apply from the club page.

A club with no member, no bureau, nobody in charge and no volunteer for 3 months is archived (`ArchivageClubs`). The check runs at most once a day, when someone opens the clubs list. Archived clubs are hidden from students and can be restored.

## Staying in the Supabase free plan

- Lists never read the PDFs or the photos: they are loaded only when someone opens them.
- An open chat asks for the messages again only when there is a new one.
- The "Gestion & contrôles" header shows how full the database is, measured at most every 15 minutes.

## Demo data

```bash
php artisan db:seed --class=DemoSeeder
```

Adds 6 clubs, 60 students, 4 sponsors, 8 rooms and two academic years of activities, bookings, decisions and documents, with dates relative to today. It does nothing if clubs or activities already exist. Demo accounts, password `Enset2026!`:

| E-mail | Role |
|---|---|
| `vie.etudiante@demo.enset.test` | Student Life (Responsable Vie Estudiantine) |
| `secretaire.generale@demo.enset.test` | General Secretary |
| `administration@demo.enset.test` | Administration |
| `parrain@demo.enset.test` | Sponsor of Club Informatique and Club Cybersécurité |
| `president@demo.enset.test` | Président of Club Cybersécurité |
| `etudiant@demo.enset.test` | Member of two clubs |

To remove it later: delete the `@demo.enset.test` users and the clubs, activities, ADE rows and rooms the seeder created (or reset the database).

## Known limitations

- **Activation needs e-mail:** no mail service is configured in production yet, so students never receive their activation link. Set the `MAIL_*` variables, or use the demo accounts.
- **The schema is not in the migrations:** the domain tables (`club`, `activite`, `reservation`…) were created directly in Supabase, so a fresh database cannot be rebuilt from this repo yet.
