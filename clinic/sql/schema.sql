-- =====================================================
-- CLINIC APPOINTMENT AND MEDICAL RECORDS SYSTEM
-- Database: clinic_system
-- DBMS: MySQL 8.0+ / MariaDB 10.4+ (XAMPP)
-- Storage Engine: InnoDB
-- =====================================================

CREATE DATABASE IF NOT EXISTS clinic_system
DEFAULT CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;
USE clinic_system;

-- 1. DOCTORS TABLE
CREATE TABLE IF NOT EXISTS doctors (
    doctor_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    contact_no VARCHAR(20) NULL,
    specialty VARCHAR(80) NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (doctor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. SERVICES TABLE
CREATE TABLE IF NOT EXISTS services (
    service_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    price DECIMAL(10,2) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (service_id),
    CONSTRAINT ck_service_price CHECK (price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. PATIENTS TABLE
CREATE TABLE IF NOT EXISTS patients (
    patient_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    contact_no VARCHAR(20) NOT NULL,
    birth_date DATE NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (patient_id),
    KEY idx_patient_name (last_name, first_name, birth_date),
    KEY idx_patient_contact (contact_no)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. USERS TABLE
CREATE TABLE IF NOT EXISTS users (
    user_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username VARCHAR(50) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('Admin','Staff','Doctor') NOT NULL,
    doctor_id INT UNSIGNED NULL,
    display_name VARCHAR(100) NULL,
    can_view_all_medical_records TINYINT(1) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    must_change_password TINYINT(1) NOT NULL DEFAULT 1,
    password_changed_at DATETIME NULL,
    failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    last_login DATETIME NULL,
    PRIMARY KEY (user_id),
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_doctor (doctor_id),
    CONSTRAINT fk_users_doctor_id
        FOREIGN KEY (doctor_id)
        REFERENCES doctors (doctor_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. DOCTOR SERVICES TABLE
CREATE TABLE IF NOT EXISTS doctor_services (
    doctor_id INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (doctor_id, service_id),
    CONSTRAINT fk_doctor_services_doctor_id
        FOREIGN KEY (doctor_id)
        REFERENCES doctors (doctor_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_doctor_services_service_id
        FOREIGN KEY (service_id)
        REFERENCES services (service_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. DOCTOR SCHEDULES TABLE
CREATE TABLE IF NOT EXISTS doctor_schedules (
    schedule_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id INT UNSIGNED NOT NULL,
    day_of_week TINYINT UNSIGNED NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    PRIMARY KEY (schedule_id),
    UNIQUE KEY uq_sched_block (doctor_id, day_of_week, start_time),
    CONSTRAINT ck_sched_time CHECK (end_time > start_time),
    CONSTRAINT ck_sched_dow CHECK (day_of_week BETWEEN 1 AND 7),
    CONSTRAINT fk_doctor_schedules_doctor_id
        FOREIGN KEY (doctor_id)
        REFERENCES doctors (doctor_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. DAY OFFS TABLE
CREATE TABLE IF NOT EXISTS day_offs (
    dayoff_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    doctor_id INT UNSIGNED NOT NULL,
    off_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    reason VARCHAR(255) NULL,
    created_by INT UNSIGNED NOT NULL,
    PRIMARY KEY (dayoff_id),
    UNIQUE KEY uq_dayoff_block (doctor_id, off_date, start_time),
    CONSTRAINT ck_dayoff_time CHECK (end_time > start_time),
    CONSTRAINT fk_day_offs_doctor_id
        FOREIGN KEY (doctor_id)
        REFERENCES doctors (doctor_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_day_offs_created_by
        FOREIGN KEY (created_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. APPOINTMENTS TABLE
CREATE TABLE IF NOT EXISTS appointments (
    appointment_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id INT UNSIGNED NOT NULL,
    doctor_id INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    appt_date DATE NOT NULL,
    start_time TIME NOT NULL,
    source ENUM('Walk-in','Phone') NOT NULL,
    status ENUM('Booked','Arrived','Completed','Cancelled','No-Show') NOT NULL DEFAULT 'Booked',
    notes VARCHAR(255) NULL,
    cancel_reason VARCHAR(255) NULL,
    created_by INT UNSIGNED NOT NULL,
    arrived_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    active_slot TINYINT
        GENERATED ALWAYS AS (
            IF(status IN ('Booked','Arrived','Completed'), 1, NULL)
        ) STORED,
    PRIMARY KEY (appointment_id),
    UNIQUE KEY uq_doctor_slot (doctor_id, appt_date, start_time, active_slot),
    UNIQUE KEY uq_patient_slot (patient_id, appt_date, start_time, active_slot),
    KEY idx_appt_date_status (appt_date, status),
    CONSTRAINT fk_appointments_patient_id
        FOREIGN KEY (patient_id)
        REFERENCES patients (patient_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_appointments_doctor_id
        FOREIGN KEY (doctor_id)
        REFERENCES doctors (doctor_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_appointments_service_id
        FOREIGN KEY (service_id)
        REFERENCES services (service_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_appointments_created_by
        FOREIGN KEY (created_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. RECEIPTS TABLE
CREATE TABLE IF NOT EXISTS receipts (
    receipt_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    receipt_no VARCHAR(30) NOT NULL,
    appointment_id INT UNSIGNED NOT NULL,
    service_name VARCHAR(100) NOT NULL,
    doctor_name VARCHAR(100) NOT NULL,
    fee DECIMAL(10,2) NOT NULL,
    payment_status ENUM('Unpaid','Paid','Void') NOT NULL DEFAULT 'Unpaid',
    received_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at DATETIME NULL,
    PRIMARY KEY (receipt_id),
    UNIQUE KEY uq_receipt_no (receipt_no),
    UNIQUE KEY uq_receipt_appt (appointment_id),
    CONSTRAINT ck_receipt_fee CHECK (fee >= 0),
    CONSTRAINT fk_receipts_appointment_id
        FOREIGN KEY (appointment_id)
        REFERENCES appointments (appointment_id)
        ON DELETE RESTRICT,
    CONSTRAINT fk_receipts_received_by
        FOREIGN KEY (received_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. CONSULTATIONS TABLE
CREATE TABLE IF NOT EXISTS consultations (
    consultation_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    appointment_id INT UNSIGNED NOT NULL,
    complaint TEXT NULL,
    diagnosis TEXT NULL,
    treatment TEXT NULL,
    follow_up_date DATE NULL,
    PRIMARY KEY (consultation_id),
    UNIQUE KEY uq_consult_appt (appointment_id),
    CONSTRAINT fk_consultations_appointment_id
        FOREIGN KEY (appointment_id)
        REFERENCES appointments (appointment_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11. MEDICAL PROFILES TABLE
CREATE TABLE IF NOT EXISTS medical_profiles (
    profile_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    patient_id INT UNSIGNED NOT NULL,
    blood_type VARCHAR(3) NULL,
    allergies TEXT NULL,
    conditions TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (profile_id),
    UNIQUE KEY uq_profile_patient (patient_id),
    CONSTRAINT fk_medical_profiles_patient_id
        FOREIGN KEY (patient_id)
        REFERENCES patients (patient_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 12. MEDICAL RECORD HISTORY TABLE
CREATE TABLE IF NOT EXISTS medical_record_history (
    history_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    record_type ENUM('Consultation','Profile') NOT NULL,
    record_id INT UNSIGNED NOT NULL,
    old_values TEXT NOT NULL,
    changed_by INT UNSIGNED NOT NULL,
    changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (history_id),
    KEY idx_hist_record (record_type, record_id),
    CONSTRAINT fk_medical_record_history_changed_by
        FOREIGN KEY (changed_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 13. AUDIT LOG TABLE
CREATE TABLE IF NOT EXISTS audit_log (
    log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NULL,
    action VARCHAR(60) NOT NULL,
    record_type VARCHAR(40) NULL,
    record_id INT UNSIGNED NULL,
    details VARCHAR(500) NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (log_id),
    KEY idx_audit_created (created_at),
    CONSTRAINT fk_audit_log_user_id
        FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 14. APPLICATION DATABASE USER & PERMISSIONS
CREATE USER IF NOT EXISTS 'clinic_app'@'localhost' IDENTIFIED BY 'ChangeThisPassword!1';
ALTER USER 'clinic_app'@'localhost' IDENTIFIED BY 'ChangeThisPassword!1';

GRANT SELECT, INSERT, UPDATE, DELETE ON clinic_system.users TO 'clinic_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON clinic_system.patients TO 'clinic_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON clinic_system.doctors TO 'clinic_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON clinic_system.services TO 'clinic_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON clinic_system.doctor_services TO 'clinic_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON clinic_system.doctor_schedules TO 'clinic_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON clinic_system.day_offs TO 'clinic_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON clinic_system.medical_profiles TO 'clinic_app'@'localhost';

-- NO DELETE ON APPOINTMENTS, RECEIPTS, CONSULTATIONS
GRANT SELECT, INSERT, UPDATE ON clinic_system.appointments TO 'clinic_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON clinic_system.receipts TO 'clinic_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON clinic_system.consultations TO 'clinic_app'@'localhost';

-- APPEND-ONLY (INSERT + SELECT ONLY) ON HISTORY & AUDIT LOG
GRANT SELECT, INSERT ON clinic_system.medical_record_history TO 'clinic_app'@'localhost';
GRANT SELECT, INSERT ON clinic_system.audit_log TO 'clinic_app'@'localhost';

FLUSH PRIVILEGES;
