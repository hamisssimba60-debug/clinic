# Phase 1 + Phase 2: Authentication, Patients, Visits, Reports

## 1. Database setup (MySQL / XAMPP)
1. Start Apache + MySQL in XAMPP.
2. Open `http://localhost/phpmyadmin`.
3. Create/import the database using:
   - `database/schema.sql`
   - `database/seed.sql`

You should end up with default users:
- `admin@clinic.local` / `Admin123!` (role: `admin`)
- `staff@clinic.local` / `Staff123!` (role: `staff`)

## 2. Run the app
Open:
- `http://localhost/clinic-hamis/frontend/login.html`

After login you will land on:
- `dashboard.html`

From dashboard, open:
- `patients.html` (patient registration + list/search)
- `visits.html` (visit recording + per-patient medical history)
- `reports.html` (visits and new patients reports by date range)

## 3. API endpoints used in this phase
- `POST /clinic-hamis/backend/api/auth/login`
- `POST /clinic-hamis/backend/api/auth/logout`
- `GET  /clinic-hamis/backend/api/auth/me`
- `POST /clinic-hamis/backend/api/auth/register`
- `GET  /clinic-hamis/backend/api/users` (admin only)
- `POST /clinic-hamis/backend/api/users` (admin only)
- `PATCH /clinic-hamis/backend/api/users/:id` (admin only)
- `GET  /clinic-hamis/backend/api/patients`
- `POST /clinic-hamis/backend/api/patients`
- `GET  /clinic-hamis/backend/api/patients/:id`
- `PATCH /clinic-hamis/backend/api/patients/:id`
- `GET  /clinic-hamis/backend/api/patients/:id/visits`
- `POST /clinic-hamis/backend/api/patients/:id/visits`
- `GET  /clinic-hamis/backend/api/visits/:id`
- `PATCH /clinic-hamis/backend/api/visits/:id`
- `GET  /clinic-hamis/backend/api/reports/visits?from=YYYY-MM-DD&to=YYYY-MM-DD`
- `GET  /clinic-hamis/backend/api/reports/new-patients?from=YYYY-MM-DD&to=YYYY-MM-DD`

Note: these are implemented via an Apache `.htaccess` rewrite in `backend/api/`.

