USE clinic_hamis;
CREATE TABLE IF NOT EXISTS clinic_settings (
  id INT PRIMARY KEY DEFAULT 1,
  clinic_name VARCHAR(200) NOT NULL,
  clinic_tagline VARCHAR(255) NULL,
  phone VARCHAR(20) NULL,
  email VARCHAR(150) NULL,
  address TEXT NULL,
  footer_text VARCHAR(255) NULL,
  logo_url VARCHAR(255) NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT single_row_only CHECK (id = 1)
) ENGINE=InnoDB;

INSERT IGNORE INTO clinic_settings (id, clinic_name, clinic_tagline, phone) 
VALUES (1, 'Clinic HMIS', 'Quality Healthcare for Everyone', '+255 123 456 789');
