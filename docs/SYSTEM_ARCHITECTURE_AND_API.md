# System Architecture and API Reference

## 1. Architecture Diagram (Text)

```text
[User Browser]
   |
   | HTTP/HTTPS
   v
[Frontend Pages: HTML/CSS/JS]
   |
   | fetch() JSON requests with session cookie
   v
[PHP REST API Router]
   |
   | mysqli prepared statements
   v
[MySQL Database]
```

## 2. Database Schema (Summary)

- `users`: system users, roles, account status
- `patients`: patient demographic records
- `visits`: encounter history and clinical notes
- `audit_log`: accountability trail for sensitive actions

Relationships:
- One patient -> many visits
- One user -> many visits (created_by)
- One user -> many audit logs

## 3. API Endpoints

### Authentication
- `POST /backend/api/auth/register`
- `POST /backend/api/auth/login`
- `POST /backend/api/auth/logout`
- `GET /backend/api/auth/me`

### User Management (Admin)
- `GET /backend/api/users`
- `POST /backend/api/users`
- `PATCH /backend/api/users/:id`

### Patients
- `GET /backend/api/patients?q=...`
- `POST /backend/api/patients`
- `GET /backend/api/patients/:id`
- `PATCH /backend/api/patients/:id`

### Visits / Medical History
- `GET /backend/api/patients/:id/visits`
- `POST /backend/api/patients/:id/visits`
- `GET /backend/api/visits/:id`
- `PATCH /backend/api/visits/:id`

### Reports
- `GET /backend/api/reports/visits?from=YYYY-MM-DD&to=YYYY-MM-DD`
- `GET /backend/api/reports/new-patients?from=YYYY-MM-DD&to=YYYY-MM-DD`

## 4. Security Notes

- Password hashing: `password_hash(..., PASSWORD_BCRYPT)`
- Session cookies with `HttpOnly`
- Role-based access checks at API level
- Prepared SQL statements to reduce SQL injection risk
- Audit logs for key system actions

