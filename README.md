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

From the project brief, still to build:

<<<<<<< HEAD
- [ ] Clubs: create and manage, members and their fonctions
=======

>>>>>>> 4d04360 (club workflow)
- [ ] Bureaux and mandats per academic year
- [ ] Activity workflow: propose, submit, validate or refuse, carry out, archive, with the history of decisions
- [ ] Global calendar of activities
- [ ] Room and space booking requests
- [ ] Generated documents: posters, lists, printable reports
- [ ] Trombinoscopes of the ADE and the clubs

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
  migrations/            Laravel tables + users (renamed from utilisateur)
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
| `SESSION_DRIVER` | `cookie` (encrypted HttpOnly cookie — avoids extra database round-trips on every request) |
| `CACHE_STORE` | `database` (or `redis`, so rate limits and email-change tokens persist across requests) |

`SESSION_DRIVER=cookie` keeps logins working across serverless requests without hitting PostgreSQL on every page load, and `CACHE_STORE=database` (or `redis`) keeps login rate limits and email-change tokens active.

To check a production build locally: `cd frontend && npm run build`, then `php artisan serve` and open http://localhost:8000.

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

<<<<<<< HEAD
=======
## Clubs, sponsors, members and bureaux

A club is not an account: it is managed from the accounts of the people around it (`/clubs`, `/clubs/:id`, API `/api/clubs/...`). Rules live in `app/Services/Clubs/ClubAccess.php`.

| Who | May |
|---|---|
| `administration`, `responsable_vie_estudiantine` | create clubs (choosing the sponsor), edit, change the sponsor, delete, manage members, bureau and mandates |
| `marrain_parrain` | create a club (they become its sponsor); edit, manage members, bureau and mandates of the clubs they sponsor |
| Student in the current bureau as Président, Vice-président or Secrétaire général | add and remove members |
| Other members | read the club, its members and bureaux |

- One bureau (`bureau` + `appartenir`) per club and academic year. "Ouvrir le mandat" opens the current year's mandate and closes any older active one; closed mandates are history and cannot be edited.
- Only club members can sit on the bureau. Président, Vice-président, Secrétaire général and Trésorier have one holder each; other functions are free text.
- A member in the active bureau must leave the bureau before leaving the club.
- A club with activities or room bookings cannot be deleted.
- The Administration's club sanctions apply: a suspended club cannot change anything, `recruit_members` blocks new members, `manage_bureau` blocks bureau changes (staff are not blocked). A `join_club` restriction on a student stops them being added.
- Every change is written to the admin audit log (`club.*`).
- Logos are not handled yet (no file storage in production).

>>>>>>> 4d04360 (club workflow)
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
