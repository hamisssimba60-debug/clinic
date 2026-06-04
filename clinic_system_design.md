# System Analysis & Design: Clinic Management System

Huu ni mwongozo kamili wa kimkakati (System Design Architecture) wa kujenga mfumo wa kisasa wa kliniki. Kwa kuzingatia hitaji lako, tutatumia **Node.js (Express)** kwa upande wa Backend badala ya PHP/Laravel.

---

## 1. System Structure (Modules Zote)

Mfumo utagawanywa katika modules kumi na moja (11) ambazo zinafanya kazi kwa ushirikiano mkubwa:

1. **Patient Management Module:** Usajili wa wagonjwa wapya, rekodi zao (EMR), na historia ya matibabu.
2. **Appointment & Queue Module:** Kupanga miadi, foleni za papo kwa papo (live queue), na mfumo wa kuitisha wagonjwa.
3. **Clinical / Consultation Module:** Madaktari kufanya uchunguzi (Triage vitals & Consultation), kuandika diagnosis, na kutoa prescriptions.
4. **Laboratory Module:** Kupokea maombi ya vipimo, kuandika majibu ya maabara, na viwango vya kawaida (reference ranges).
5. **Pharmacy / Inventory Module:** Kutoa dawa kwa wagonjwa na usimamizi wa akiba ya dawa (Stock control & expiry alerts).
6. **Billing & Invoicing Module:** Malipo ya taslimu, usimamizi wa ankara (invoices), na makusanyo ya kila siku.
7. **Insurance Module:** Kuthibitisha kadi za bima na kudhibiti "claims" zinazopelekwa bima.
8. **HR & Staff Management:** Kuratibu wafanyakazi wote, ratiba (shifts), na mahudhurio yao.
9. **Reporting & Analytics Module:** Ripoti za mapato, magonjwa makuu, idadi ya wagonjwa, na "Audit logs".
10. **System Settings Module:** Usimamizi wa roles, system parameters, na configurations.
11. **Communication Module:** SMS na Email za kuwakumbusha wagonjwa miadi zao.

---

## 2. Users na Roles Zao (Roles 7+)

Katika kliniki, tunahitaji kuwagawa watumiaji kwa mamlaka zao:

1. **System Admin:** Msimamizi mkuu wa mfumo mzima wa IT (Backend & Configurations).
2. **Receptionist:** Mpokeaj wa wagonjwa na msimamizi wa foleni la mwanzo.
3. **Nurse (Triage):** Anapima wagonjwa kabla ya kumuona daktari (Uzito, BP, mapigo ya moyo).
4. **Clinical Officer / Doctor:** Daktari ambaye anasikiliza shida za mgonjwa na kupendekeza matibabu/dawa/vipimo.
5. **Lab Technician:** Mtaalamu wa maabara anayepima damu/mkojo na kuingiza majibu kwenye mfumo.
6. **Pharmacist:** Kutoa dawa zilizoandikwa na Daktari na kufuatilia stock ya dawa.
7. **Cashier / Accountant:** Kukusanya pesa, kutoa risiti (receipts), na kusimamia billing.
8. **Clinic Manager:** Kutazama ripoti za utendaji wa kliniki, mapato, na udhibiti wa matumizi bila kujaza data za wagonjwa moja kwa moja.

---

## 3. Permissions kwa Kila Role (RBAC)

Tutatumia mfumo wa **Role-Based Access Control (RBAC)**.

| Role | Mambo anayoweza kufanya (Permissions) | Mambo asiyoweza kufanya |
| :--- | :--- | :--- |
| **System Admin** | Kuongeza users, kuseta majukumu, kufanya backup, kuona logs. | Kutibu wagonjwa au kujaza results za maabara (hairuhusiwi kimaadili). |
| **Receptionist** | Kusajili wagonjwa, kupanga appointments, kuwaweka wagonjwa kwenye Queue. | Kuona majibu ya maabara ya ndani au diagnosis za mgonjwa. |
| **Nurse** | Kujaza 'Vitals' (BP, Temp, Weight), kuhamisha mgonjwa kwenda kwa Daktari. | Kuandika prescriptions (dawa) kwenye mfumo. |
| **Doctor** | Kuona Vitals, kujaza Clinical Notes, kutuma mgonjwa Lab, na kuandika dawa. | Hawezi kupokea malipo kwenye mfumo wala kufuta ankara za malipo. |
| **Lab Technician**| Kuona order za vipimo na kujaza majibu. | Hawezi kuandika dawa. |
| **Pharmacist** | Kuona dawa zilizoidhinishwa tu ambazo zimelipiwa au zipo bima na kutoa (dispense). | Hawezi kuzibadili isipokuwa kuweka "alternative" akiwa na idhini. |
| **Cashier** | Kupokea pesa, kutoa risiti, kuweka misamaha (waivers) kwa idhini. | Kuona matatizo (Medical history) ya siri ya mgonjwa. |
| **Manager** | Kuona "Revenue reports", "Patient visit trends", na kuidhinisha punguzo (discounts). | Kubadilisha/kufuta rekodi zilizoshatibiwa (immutable logs). |

---

## 4. Database Schema (MySQL)

Tutatoa mfano wa tables kuu kwa mfumo wa Relational Database Management System ukitumia meza muhimu sana pamoja na funguo zao (Primary - `PK`, na Foreign - `FK`). Katika MySQL, tunatumia `INT AUTO_INCREMENT` au `CHAR(36)` kwa UUIDs. Kwa wepesi wa mfano, tutatumia `INT AUTO_INCREMENT`.

```sql
-- 1. USERS
CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(100) NOT NULL,
  email VARCHAR(100) UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(50) NOT NULL,
  is_active BOOLEAN DEFAULT TRUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. PATIENTS
CREATE TABLE patients (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_number VARCHAR(50) UNIQUE NOT NULL, -- e.g. MRN-2023-0001
  first_name VARCHAR(50) NOT NULL,
  last_name VARCHAR(50) NOT NULL,
  dob DATE NOT NULL,
  gender VARCHAR(10),
  phone VARCHAR(20),
  insurance_type VARCHAR(50) DEFAULT 'CASH',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 3. APPOINTMENTS (Kupanga miadi)
CREATE TABLE appointments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT,
  doctor_id INT,
  appointment_date TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status VARCHAR(20) DEFAULT 'SCHEDULED',  -- SCHEDULED, COMPLETED, CANCELLED
  reason TEXT,
  FOREIGN KEY (patient_id) REFERENCES patients(id),
  FOREIGN KEY (doctor_id) REFERENCES users(id)
);

-- 4. VISITS (Ziara ya mgonjwa ambayo inaanzisha huduma)
CREATE TABLE visits (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT,
  triage_nurse_id INT,
  doctor_id INT,
  vitals JSON, -- Example: {"bp": "120/80", "temp": 37.2}
  clinical_notes TEXT,
  diagnosis TEXT,
  status VARCHAR(20) DEFAULT 'IN_PROGRESS', 
  visit_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (patient_id) REFERENCES patients(id),
  FOREIGN KEY (triage_nurse_id) REFERENCES users(id),
  FOREIGN KEY (doctor_id) REFERENCES users(id)
);

-- 5. PRESCRIPTIONS
CREATE TABLE prescriptions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  visit_id INT,
  doctor_id INT,
  drug_name VARCHAR(100) NOT NULL,
  dosage VARCHAR(50),
  duration VARCHAR(50),
  status VARCHAR(20) DEFAULT 'PENDING',    -- PENDING, DISPENSED
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (visit_id) REFERENCES visits(id),
  FOREIGN KEY (doctor_id) REFERENCES users(id)
);

-- 6. BILLS
CREATE TABLE bills (
  id INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT,
  visit_id INT,
  total_amount DECIMAL(10,2) NOT NULL,
  balance DECIMAL(10,2) NOT NULL,
  status VARCHAR(20) DEFAULT 'UNPAID',     -- UNPAID, PARTIAL, PAID
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (patient_id) REFERENCES patients(id),
  FOREIGN KEY (visit_id) REFERENCES visits(id)
);
```

> [!TIP]
> Tunatumia `UUID` kama Primary Keys badala ya Serial IDs kwa sababu ni nzuri kiusalama (huzui idadi ya wagonjwa wako kukisiwa) na hurahisisha database synchronization au sharding baadaye.

---

## 5. API Endpoints Muhimu (RESTful)

Kama tuki-design REST API yenye base URL `/api/v1/`:

**Users / Auth:**
- `POST /auth/login` - Kupokea Token
- `GET /users/me` - Profile ya mtumiaji aliyelogin

**Patients:**
- `GET /patients` - Kuorodhesha (pamoja na limit, offset, search `?q=juma`)
- `POST /patients` - Kusajili
- `GET /patients/:id` - Rekodi za mgonjwa mmoja

**Visits / Queue:**
- `POST /visits` - Kufungua file la mgonjwa kuanza huduma
- `GET /queue?department=doctor` - Orodha ya wagonjwa wanaosubiri milangoni.

**Clinical:**
- `PATCH /visits/:id/vitals` - Nurse kujaza vipimo vya awali.
- `PATCH /visits/:id/consultation` - Daktari kufunga consultation.

**Pharmacy:**
- `POST /prescriptions` - Doctor kuunganisha dawa kwenye 'visit'
- `PATCH /prescriptions/:id/dispense` - Pharmasict akibonyeza kutoa.

---

## 6. Authentication Method

Mbinu bora zaidi kwa single-page application (React/Vue/Angular) na Node.js ni **Session-based na Cookie Management** (HTTP-only cookies zenye JWT authorization). Walakini, njia ya haraka na rahisi sana ni kutumia **JWT (JSON Web Tokens)** kupitia *Authorization Header* kama `Bearer <token>`.

Tutatumia *JWT Base Authentication*. Token inabeba payload (mfano `user_id`, `role`) na ukipata request toka frontend, Express Middleware inachambua Token na kumruhusu mtumiaji.

---

## 7. Frontend Technology Suggestion

Ninapendekeza **React.js** ukitumia mfumo wa **Vite** na **TailwindCSS**. 

**Sababu:**
1. **React Network:** Ina jamii kubwa na libraries (kama `react-router-dom`, `react-query` ya kufetch na kucache data) zinazofanya kujenga Dashboard iwe rahisi sana.
2. **Component Reusability:** Utatengeneza Modal form mara moja, Stat-Card mara moja, ukaitumia mfumo mzima.
3. **State Management:** Unaweza kutumia Redux au Zustand kwa ajili ya data za "Live Queue".

---

## 8. Deployment Architecture

Kwa kuwa ni clinic system inayopaswa kuwa macho na isitetereke:
* **Backend & Frontend:** Tutatumia **Docker Containers** ambayo inaunganisha (Orchestrate) Node.js server na MySQL instance. 
* **Cloud vs Local:** 
  - Kama ni kliniki ndogo/ya kati ina matatizo ya mtandao Tanzania/Africa, ni bora kuweka **Local Server Machine (On-Premises)**.
  - Kama mtandao ni stable sana, tutaiweka **Cloud (AWS au DigitalOcean)** ambapo mnaweza kuelekeza backup iende automatically (Cloud Backups).
* Tutatumia **NGINX** kama Reverse Proxy kuruthi traffic za HTTPS/SSL na kuelekezea port ya Node.js (Mfano: `3000`).

---

## 9. Security Considerations (Usalama)

Taarifa za kiganga ni (PHI - Protected Health Information). Mambo 5 yasiyokwepeka:
1. **At-Rest Encryption:** Password ziwe *hashed* kutumia `bcrypt` au `argon2`. Data za magonjwa kwenye database zinaweza kuwa encrypted pia.
2. **In-Transit Encryption:** Kila point inapaswa kutumia **HTTPS / TLS 1.2+**. Data hazipaswi kupita njia ya wazi hewani.
3. **Role Validation (Authorization):** Siyo suala refu la kujificha UI - hata Mtu akitumia `Postman` kujaribu kutengeneza prescription API directly bila kuwa na cheo cha `Doctor`, Server imkatae.
4. **Audit Logs:** Kila 'CRUD operation' ifanyiwe track: "User A deleted invoice X at 14:00" kuzuia wizi au ubadhirifu.
5. **Session Expiry & Rate Limiting:** JWT ife kila baada ya masaa 8. Pia weka 'Rate Limiting' kuzuia Brute-force attacks kwenye `/auth/login`.

---

## 10. Sample User Journey (Workflow ya Mgonjwa)

1. **Reception:** Mgonjwa anaingia, Namba MRN inatafutwa nikiwa receptionist. Kama hana anasajiliwa (`POST /patients`). Kisha anampeleka kwenye mfumo (Visit created & added to Triage Queue).
2. **Triage (Nurse):** Triage dashboard inaonyesha namba zikimilikiwa na Nurse. Akimclick, anajaza Uzito 70kg, Temp 37 (`PATCH /visits/id/vitals`). Akimaliza anamforward kwenye "Doctor Queue".
3. **Doctor (Consultation):** Daktari anamuita mgonjwa. Anaona records zake na Vitals. Mgonjwa analalama kuumwa kichwa. Daktari anaandika diagnosis "Malaria" na dawa "ALU" (`POST /prescriptions`).
4. **Billing/Cashier:** Mfumo utatoa Invoice (Ankara) automaticaly, Cashier atamuona na kumcharge Tsh 5000. Dawa itakuwa 'Unlocked' ndani ya mfumo (`POST /payments`).
5. **Pharmacy:** Pharmacist atapewa alert. Akija Mgonjwa kuchukua dawa atatoa 'ALU', kisha anaclick "Dispense". Hii iteremsha hesabu ya stock na kumruhusu mgonjwa aende nyumbani.

---

## Mfano wa Code - Node.js (Express)

Hii ni sample code onyesha namna ya kufanya Authentication na Appointment Booking kwa Node.js.

### 1. Authentication Route (Login kwa kutumia JWT)

```javascript
// routes/authRoutes.js
const express = require('express');
const bcrypt = require('bcrypt');
const jwt = require('jsonwebtoken');
const pool = require('../db'); // MySQL promise pool connection
const router = express.Router();

router.post('/login', async (req, res) => {
  const { email, password } = req.body;

  try {
    // Tafuta user kwa email (MySQL inatumia '?')
    const [rows] = await pool.query('SELECT * FROM users WHERE email = ?', [email]);
    if (rows.length === 0) {
      return res.status(401).json({ error: 'Barua pepe au neno siri sio sahihi.' });
    }

    const user = rows[0];

    // Linganisha (verify) password zilizopo na aliyeingiza
    const isValid = await bcrypt.compare(password, user.password_hash);
    if (!isValid) {
      return res.status(401).json({ error: 'Barua pepe au neno siri sio sahihi.' });
    }

    // Tengeneza JWT inayodumu masaa 8 (8h)
    const token = jwt.sign(
      { userId: user.id, role: user.role },
      process.env.JWT_SECRET,
      { expiresIn: '8h' }
    );

    res.json({
      message: 'Umeingia kikamilifu',
      token,
      user: {
        id: user.id,
        full_name: user.full_name,
        email: user.email,
        role: user.role
      }
    });

  } catch (err) {
    console.error(err);
    res.status(500).json({ error: 'Hitilafu kwenye server.' });
  }
});

module.exports = router;
```

### 2. Appointment Booking Route (Ikiwa na Authorization Middleware)

Hapa tutatumia TokeMiddleware ambayo inamlazimisha aliyelogin aweze kabisa kuvuka kabla ya kuomba endpoint hii.

```javascript
// routes/appointmentRoutes.js
const express = require('express');
const pool = require('../db');
const { requireRole } = require('../middlewares/authMiddleware'); 
const router = express.Router();

// Route inaruhusu mtumiaji yeyote aliyeidhinishwa kusajili appointment
router.post('/', requireRole(['receptionist', 'admin']), async (req, res) => {
  const { patient_id, doctor_id, appointment_date, reason } = req.body;

  try {
    const query = `
      INSERT INTO appointments (patient_id, doctor_id, appointment_date, reason, status)
      VALUES (?, ?, ?, ?, 'SCHEDULED')
    `;
    const values = [patient_id, doctor_id, appointment_date, reason];
    
    // Ingiza data kwenye MySQL DB
    const [result] = await pool.query(query, values);

    // Mfumo unaweza kutuma SMS Notification hapa automatically...

    res.status(201).json({
      message: 'Miadi imehifadhiwa vizuri.',
      appointmentId: result.insertId
    });
  } catch (err) {
    console.error(err);
    res.status(500).json({ error: 'Sajili ya miadi imeshindikana.' });
  }
});

module.exports = router;
```

Huu mfumo uliopangwa ndio namna ambavyo mifumo yote ya kisasa (Kama EMR Systems kwa standard za kimataifa HMIS/HL7) hujengwa!
