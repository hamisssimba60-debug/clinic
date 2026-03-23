-- Additional sample data for testing Phase 2 features.
-- Run this after schema.sql and seed.sql.

USE clinic_hamis;

-- Create sample patients if they do not exist.
INSERT INTO patients (patient_no, first_name, last_name, sex, date_of_birth, phone, address)
VALUES
  ('P-2001', 'Asha', 'Mushi', 'F', '1998-04-12', '0712000001', 'Moshi, Kilimanjaro'),
  ('P-2002', 'Juma', 'Mrema', 'M', '1989-11-02', '0712000002', 'Arusha, Tanzania'),
  ('P-2003', 'Neema', 'Peter', 'F', '2001-07-25', '0712000003', 'Dar es Salaam')
ON DUPLICATE KEY UPDATE
  first_name = VALUES(first_name),
  last_name = VALUES(last_name),
  sex = VALUES(sex),
  date_of_birth = VALUES(date_of_birth),
  phone = VALUES(phone),
  address = VALUES(address);

-- Resolve user IDs for seeded accounts.
SET @admin_id = (SELECT id FROM users WHERE email = 'admin@clinic.local' LIMIT 1);
SET @staff_id = (SELECT id FROM users WHERE email = 'staff@clinic.local' LIMIT 1);

-- Resolve sample patient IDs.
SET @p1 = (SELECT id FROM patients WHERE patient_no = 'P-2001' LIMIT 1);
SET @p2 = (SELECT id FROM patients WHERE patient_no = 'P-2002' LIMIT 1);
SET @p3 = (SELECT id FROM patients WHERE patient_no = 'P-2003' LIMIT 1);

-- Insert sample visits only if they are not already present.
INSERT INTO visits (patient_id, visit_date, reason_for_visit, clinical_notes, created_by_user_id)
SELECT @p1, '2026-03-18 09:15:00', 'Fever and headache', 'Patient reports 2 days fever. Given basic medication and advised hydration.', COALESCE(@staff_id, @admin_id)
WHERE @p1 IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM visits
    WHERE patient_id = @p1 AND visit_date = '2026-03-18 09:15:00'
  );

INSERT INTO visits (patient_id, visit_date, reason_for_visit, clinical_notes, created_by_user_id)
SELECT @p2, '2026-03-19 11:40:00', 'Routine checkup', 'Vitals stable. No major complaints. Follow-up in 3 months.', COALESCE(@admin_id, @staff_id)
WHERE @p2 IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM visits
    WHERE patient_id = @p2 AND visit_date = '2026-03-19 11:40:00'
  );

INSERT INTO visits (patient_id, visit_date, reason_for_visit, clinical_notes, created_by_user_id)
SELECT @p3, '2026-03-20 14:05:00', 'Stomach pain', 'Mild abdominal pain after meals. Dietary advice and short-term treatment prescribed.', COALESCE(@staff_id, @admin_id)
WHERE @p3 IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM visits
    WHERE patient_id = @p3 AND visit_date = '2026-03-20 14:05:00'
  );

