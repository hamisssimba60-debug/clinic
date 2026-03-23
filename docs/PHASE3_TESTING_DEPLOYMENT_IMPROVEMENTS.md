# Phase 3: Testing, Deployment, and Improvements

## A) Testing Guide

### 1) Prerequisites
- Apache and MySQL are running in XAMPP.
- Database scripts imported in this order:
  1. `database/schema.sql`
  2. `database/seed.sql`
  3. `database/sample_data.sql` (optional but recommended for testing)
- Backend DB config is correct in `backend/config.php`:
  - `db_host`
  - `db_port` (your setup is `3307`)
  - `db_name`
  - `db_user`
  - `db_pass`

### 2) Manual Functional Test Cases

1. **Login success**
   - Open `frontend/login.html`
   - Login with `admin@clinic.local` / `Admin123!`
   - Expected: redirect to dashboard

2. **Login failure**
   - Use wrong password
   - Expected: clear error message

3. **Register new staff**
   - Open `frontend/register.html`
   - Create account
   - Expected: account created and can login

4. **Patient registration**
   - Open `frontend/patients.html`
   - Add a patient record with `patient_no`, names
   - Expected: patient appears in list

5. **Duplicate patient number**
   - Try creating same `patient_no` again
   - Expected: validation error (`patient_no already exists`)

6. **Search patients**
   - Search by name or patient number
   - Expected: filtered result list

7. **Visit recording**
   - Open `frontend/visits.html`
   - Select patient, set date/time, reason, clinical notes
   - Expected: visit saved and listed under that patient

8. **Reports: visits**
   - Open `frontend/reports.html`
   - Set date range with known sample visits
   - Click "Load Visits Report"
   - Expected: summary totals + visit table rows

9. **Reports: new patients**
   - Same date range
   - Click "Load New Patients Report"
   - Expected: total new patients + list rows

10. **Logout**
    - From dashboard click Logout
    - Expected: redirected to login

### 3) API Smoke Tests (optional)
You can test endpoints using Postman or curl:
- `POST /backend/api/auth/login`
- `GET /backend/api/patients`
- `POST /backend/api/patients`
- `POST /backend/api/patients/{id}/visits`
- `GET /backend/api/reports/visits?from=YYYY-MM-DD&to=YYYY-MM-DD`

Use cookie/session support when testing protected endpoints.

---

## B) Deployment Guide

### 1) Local deployment (XAMPP)
1. Copy project folder into `htdocs`:
   - `C:\xampp\htdocs\clinic-hamis`
2. Start Apache + MySQL.
3. Import SQL files.
4. Update `backend/config.php` with local DB settings.
5. Open:
   - `http://localhost/clinic-hamis/frontend/login.html`

### 2) Shared hosting deployment (cPanel style)
1. Upload project to `public_html/clinic-hamis`.
2. Create MySQL database and user from hosting control panel.
3. Import:
   - `database/schema.sql`
   - `database/seed.sql`
4. Edit `backend/config.php`:
   - `db_host` (often `localhost`)
   - `db_port` (usually `3306`)
   - `db_name`, `db_user`, `db_pass`
5. Ensure Apache rewrite support is enabled (`.htaccess` in `backend/api`).
6. Open:
   - `https://your-domain/clinic-hamis/frontend/login.html`

### 3) Cloud VM deployment (Ubuntu + Apache)
1. Install `apache2`, `php`, `php-mysql`, `mysql-server`.
2. Copy project to `/var/www/html/clinic-hamis`.
3. Enable rewrite:
   - `a2enmod rewrite`
   - set `AllowOverride All` for web root
4. Restart Apache.
5. Create DB and import SQL files.
6. Update `backend/config.php`.
7. Secure with HTTPS (Let's Encrypt).

---

## C) Security and Operations Checklist

- Change default seed passwords after first login.
- Use strong DB password in production.
- Set `secure => true` for session cookie under HTTPS.
- Restrict direct DB remote access.
- Schedule database backups (daily recommended).
- Enable Apache/PHP log rotation and monitor errors.

---

## D) Future Improvements and Scalability Options

1. **Role expansion**
   - Add dedicated `seller`/`doctor`/`receptionist` roles only if workflow requires.

2. **Fine-grained access control**
   - Per-module permissions (view/edit/report export).

3. **Advanced medical modules**
   - Diagnosis codes, prescriptions, lab results, appointment scheduling.

4. **Audit and compliance**
   - Full change history per patient record.
   - Data retention and privacy policy features.

5. **Performance**
   - Add pagination and server-side limits on list endpoints.
   - Optimize indexes for high patient volumes.

6. **Reporting enhancements**
   - CSV/PDF export.
   - Monthly trend dashboards.

7. **Architecture evolution**
   - Move API into service layers/controllers.
   - Add automated tests and CI pipeline.
   - Containerize (Docker) for reproducible environments.

