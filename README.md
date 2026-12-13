# Vie étudiante ENSET

Laravel API (`/api`) and React front end (`frontend/`) for managing clubs and extracurricular activities, on the team's Supabase PostgreSQL database.

## Run locally

```bash
composer install && cp .env.example .env && php artisan key:generate   # then fill the DB_ lines
php artisan serve                     # API on http://localhost:8000
cd frontend && npm install && npm run dev   # app on http://localhost:5173 (forwards /api to Laravel)
```

## Deployment (one container: React app + API on the same URL)

The `Dockerfile` builds `frontend/` into `public/spa`, and `routes/web.php` returns `public/spa/index.html` for every page URL, so the site and `/api` share one origin and Sanctum's session cookie works without CORS. `/api`, `/sanctum` and `/up` stay Laravel routes.

Environment variables on the host (Vercel, Render…), besides the `DB_` ones and `APP_KEY`:

| Variable | Value |
|---|---|
| `APP_URL` | the public URL, e.g. `https://your-app.vercel.app` (Sanctum trusts this domain for logins) |
| `FRONTEND_URL` | the same URL (used in confirmation and password e-mails) |
| `SESSION_SECURE_COOKIE` | `true` |

`SESSION_DRIVER` defaults to `database` in the image (the `sessions` table): a session must survive between requests for logins to work.

To check a production build locally: `cd frontend && npm run build`, then `php artisan serve` and open http://localhost:8000.

## Tableau de bord

Page `/tableau-de-bord` (React), data from `GET /api/dashboard?annee=2026-2027` (signed in, confirmed e-mail). Without `annee`, the current academic year (1 September to 31 August) is used.

| Who | What they see |
|---|---|
| `responsable_vie_estudiantine`, `administration` | Every club and the ADE |
| `marrain_parrain` | The clubs they sponsor (`club.id_utilisateur`) |
| Student in a current bureau (`appartenir` + `bureau.statut_mandat = 'actif'`, any fonction) | That club |
| Other students | Their clubs, upcoming activities, participations |

Staff, sponsors and bureau members get: activities carried out (headline), pending validations, upcoming activities, pending room bookings, members, documents generated, budget planned vs spent, activities per month, per status, per club, room occupation, and the lists to act on, including the latest decisions (historique des décisions).

Code: `app/Services/DashboardService.php` (all the queries), `app/Http/Controllers/DashboardController.php`, `frontend/src/pages/Dashboard.jsx`, `frontend/src/components/Charts.jsx`.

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

### Demo data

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
