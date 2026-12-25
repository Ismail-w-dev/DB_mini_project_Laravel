# Vie étudiante ENSET

Platform for managing extracurricular activities at ENSET Mohammedia: clubs, the ADE, activities, room bookings and their validation by the Responsable de la Vie Estudiantine. Built for the SGBDR project (Cycle d'Ingénieur, Pr N. Benmoussa).

**Live:** [bd-mini-project-laravel.vercel.app](https://bd-mini-project-laravel.vercel.app) · demo accounts [below](#demo-data)

![Dashboard of the Responsable Vie Estudiantine](docs/screenshots/dashboard.png)

## Features

Done:

- [x] Student sign-up (Apogée, niveau), login, e-mail confirmation, password reset
- [x] "Mon espace": member card and contact details
- [x] Role-based dashboard (`/tableau-de-bord`): activities carried out, pending validations, upcoming activities, room bookings, members, budget planned vs spent, charts per month, status, club and room
- [x] Demo data for testing every role
- [x] Clubs, members, bureaux and mandats per academic year
- [x] Site in French, English and Arabic (right to left), chosen in "Mon espace"
- [x] Activity workflow: propose, validate or refuse, submit again, carry out with the actual cost, cancel, archive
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
  pages/                 Home, Login, Register, Account, Dashboard…
  components/            AppHeader, Charts, forms
routes/api.php           the JSON API (/api/...)
routes/web.php           serves the React app for every page URL
Dockerfile               builds the React app + Laravel into one image
```

## Run locally

Needs PHP 8.4, Composer and Node.js 22.

```bash
composer install && cp .env.example .env && php artisan key:generate   # then fill the DB_ lines
php artisan serve                     # API on http://localhost:8000
cd frontend && npm install && npm run dev   # app on http://localhost:5173 (forwards /api to Laravel)
```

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

## Tableau de bord

Page `/tableau-de-bord` (React), data from `GET /api/dashboard?annee=2026-2027` (signed in, confirmed e-mail). Without `annee`, the current academic year (1 September to 31 August) is used.

| Who | What they see |
|---|---|
| `responsable_vie_estudiantine`, `administration` | Every club and the ADE |
| `marrain_parrain` | The clubs they sponsor (`club.id_utilisateur`) |
| Student in a current bureau (`appartenir` + `bureau.statut_mandat = 'actif'`, any fonction) | That club |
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

## Demo data

```bash
php artisan db:seed --class=DemoSeeder
```

Adds 6 clubs, 60 students, 4 sponsors, 8 rooms and two academic years of activities, bookings, decisions and documents, with dates relative to today. It does nothing if clubs or activities already exist. Demo accounts, password `Enset2026!`:

| E-mail | Role |
|---|---|
| `responsable@demo.enset.test` | Responsable Vie Estudiantine |
| `administration@demo.enset.test` | Administration |
| `parrain@demo.enset.test` | Sponsor of Club Informatique and Club Cybersécurité |
| `president@demo.enset.test` | Président of Club Cybersécurité |
| `etudiant@demo.enset.test` | Member of two clubs |

To remove it later: delete the `@demo.enset.test` users and the clubs, activities, ADE rows and rooms the seeder created (or reset the database).

## Known limitations

- **Sign-up needs e-mail:** no mail service is configured in production yet, so new accounts never receive their confirmation link. Use the demo accounts.
- **The schema is not in the migrations:** the domain tables (`club`, `activite`, `reservation`…) were created directly in Supabase, so a fresh database cannot be rebuilt from this repo yet.
