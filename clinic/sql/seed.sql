-- =====================================================
-- SEED DATA FOR LIFECARE CLINIC SYSTEM
-- Default password for all seeded accounts: password1
-- =====================================================
USE clinic_system;

DELETE FROM audit_log;
DELETE FROM medical_record_history;
DELETE FROM receipts;
DELETE FROM consultations;
DELETE FROM appointments;
DELETE FROM medical_profiles;
DELETE FROM day_offs;
DELETE FROM doctor_schedules;
DELETE FROM doctor_services;
DELETE FROM users;
DELETE FROM patients;
DELETE FROM services;
DELETE FROM doctors;

-- Doctors
INSERT INTO doctors (doctor_id, first_name, last_name, contact_no, specialty, is_active) VALUES
(1, 'Elena', 'Reyes', '0917-555-0101', 'Pediatrics', 1),
(2, 'Marco', 'Cruz', '0917-555-0102', 'General Medicine', 1),
(3, 'Anna', 'Lim', '0917-555-0103', 'Dentistry', 1);

-- Services
INSERT INTO services (service_id, name, price, is_active) VALUES
(1, 'General Consultation', 500.00, 1),
(2, 'Dental Checkup', 800.00, 1),
(3, 'Laboratory Request', 300.00, 1),
(4, 'Pediatric Visit', 600.00, 1);

-- Doctor Services
INSERT INTO doctor_services (doctor_id, service_id) VALUES
(1, 1), (1, 4), (1, 3),
(2, 1), (2, 3),
(3, 2), (3, 1);

-- Users (Password for all: password1)
INSERT INTO users (user_id, username, password_hash, role, doctor_id, display_name, is_active, must_change_password, password_changed_at, last_login) VALUES
(1, 'admin',   '$2y$12$Pj3.jGVbJ.Zx4PWQ.KhqquQ/O74j0215XyHg/M1fupQh33d8jHy5m', 'Admin',  NULL, 'ALITA Administrator', 1, 0, NOW(), DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(2, 'msantos', '$2y$12$Pj3.jGVbJ.Zx4PWQ.KhqquQ/O74j0215XyHg/M1fupQh33d8jHy5m', 'Staff',  NULL, 'Maria Santos', 1, 0, NOW(), DATE_SUB(NOW(), INTERVAL 1 HOUR)),
(3, 'ereyes',  '$2y$12$Pj3.jGVbJ.Zx4PWQ.KhqquQ/O74j0215XyHg/M1fupQh33d8jHy5m', 'Doctor', 1,    NULL,           1, 0, NOW(), DATE_SUB(NOW(), INTERVAL 45 MINUTE)),
(4, 'mcruz',   '$2y$12$Pj3.jGVbJ.Zx4PWQ.KhqquQ/O74j0215XyHg/M1fupQh33d8jHy5m', 'Doctor', 2,    NULL,           1, 0, NOW(), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(5, 'alim',    '$2y$12$Pj3.jGVbJ.Zx4PWQ.KhqquQ/O74j0215XyHg/M1fupQh33d8jHy5m', 'Doctor', 3,    NULL,           1, 0, NOW(), DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(6, 'jramos',  '$2y$12$Pj3.jGVbJ.Zx4PWQ.KhqquQ/O74j0215XyHg/M1fupQh33d8jHy5m', 'Staff',  NULL, 'Jose Ramos',   0, 1, NULL,  DATE_SUB(NOW(), INTERVAL 8 DAY));

-- Weekly Schedules (1 = Monday ... 6 = Saturday; 8:00-12:00 & 13:00-17:00)
INSERT INTO doctor_schedules (doctor_id, day_of_week, start_time, end_time) VALUES
-- Dr. Elena Reyes (Mon-Thu, Sat morning)
(1, 1, '08:00:00', '12:00:00'), (1, 1, '13:00:00', '17:00:00'),
(1, 2, '08:00:00', '12:00:00'), (1, 2, '13:00:00', '17:00:00'),
(1, 3, '08:00:00', '12:00:00'), (1, 3, '13:00:00', '17:00:00'),
(1, 4, '08:00:00', '12:00:00'), (1, 4, '13:00:00', '17:00:00'),
(1, 5, '08:00:00', '12:00:00'), (1, 5, '13:00:00', '17:00:00'),
(1, 6, '08:00:00', '12:00:00'),
-- Dr. Marco Cruz (Mon-Sat)
(2, 1, '08:00:00', '12:00:00'), (2, 1, '13:00:00', '17:00:00'),
(2, 2, '08:00:00', '12:00:00'), (2, 2, '13:00:00', '17:00:00'),
(2, 3, '08:00:00', '12:00:00'), (2, 3, '13:00:00', '17:00:00'),
(2, 4, '08:00:00', '12:00:00'), (2, 4, '13:00:00', '17:00:00'),
(2, 5, '08:00:00', '12:00:00'), (2, 5, '13:00:00', '17:00:00'),
(2, 6, '08:00:00', '12:00:00'),
-- Dr. Anna Lim (Mon-Sat)
(3, 1, '08:00:00', '12:00:00'), (3, 1, '13:00:00', '17:00:00'),
(3, 2, '08:00:00', '12:00:00'), (3, 2, '13:00:00', '17:00:00'),
(3, 3, '08:00:00', '12:00:00'), (3, 3, '13:00:00', '17:00:00'),
(3, 4, '08:00:00', '12:00:00'), (3, 4, '13:00:00', '17:00:00'),
(3, 5, '08:00:00', '12:00:00'), (3, 5, '13:00:00', '17:00:00'),
(3, 6, '08:00:00', '12:00:00');

-- Upcoming Days Off
INSERT INTO day_offs (doctor_id, off_date, start_time, end_time, reason, created_by) VALUES
(2, DATE_ADD(CURDATE(), INTERVAL 4 DAY), '00:00:00', '23:59:00', 'Medical Conference', 2),
(3, DATE_ADD(CURDATE(), INTERVAL 7 DAY), '13:00:00', '17:00:00', 'Dental Workshop', 2);

-- Patients
INSERT INTO patients (patient_id, first_name, last_name, contact_no, birth_date, is_active) VALUES
(1, 'Sarah',   'Johnson',   '0917 123 4567', '1992-03-14', 1),
(2, 'Michael', 'Brown',     '0918 222 3344', '1985-07-02', 1),
(3, 'Emily',   'Davis',     '0920 555 7788', '2016-11-21', 1),
(4, 'Chris',   'Wilson',    '0915 909 1020', '1978-01-30', 1),
(5, 'Ana',     'Dela Cruz', '0927 303 4455', '2014-08-09', 1),
(6, 'Liam',    'Torres',    '0919 412 8899', '2018-05-19', 1),
(7, 'Mia',     'Garcia',    '0926 778 2211', '2015-12-03', 1);

-- Medical Profiles
INSERT INTO medical_profiles (patient_id, blood_type, allergies, conditions) VALUES
(1, 'A+', 'None known', 'Mild seasonal rhinitis'),
(2, 'B+', 'Ibuprofen', 'Hypertension (controlled)'),
(3, 'O+', 'None known', 'None'),
(4, 'AB+', 'Sulfa drugs', 'Type 2 Diabetes'),
(5, 'O+', 'Penicillin', 'Asthma'),
(6, 'A-', 'Peanuts', 'None'),
(7, 'O-', 'None known', 'None');

-- Today's Appointments
INSERT INTO appointments (appointment_id, patient_id, doctor_id, service_id, appt_date, start_time, source, status, notes, cancel_reason, created_by, arrived_at) VALUES
(1, 1, 2, 1, CURDATE(), '08:30:00', 'Walk-in', 'Booked',    'Routine checkup', NULL, 2, NULL),
(2, 2, 3, 2, CURDATE(), '09:00:00', 'Phone',   'Completed', 'Cleaning and checkup', NULL, 2, DATE_SUB(NOW(), INTERVAL 3 HOUR)),
(3, 3, 1, 4, CURDATE(), '10:30:00', 'Phone',   'Cancelled', NULL, 'Parent called to cancel', 2, NULL),
(4, 4, 2, 1, CURDATE(), '11:00:00', 'Walk-in', 'No-Show',   NULL, NULL, 2, NULL),
(5, 5, 1, 4, CURDATE(), '13:30:00', 'Phone',   'Arrived',   'Cough and mild fever for 2 days', NULL, 2, DATE_SUB(NOW(), INTERVAL 15 MINUTE)),
(6, 6, 1, 4, CURDATE(), '14:00:00', 'Phone',   'Booked',    'Follow-up immunization check', NULL, 2, NULL),
(7, 7, 1, 4, CURDATE(), '14:30:00', 'Walk-in', 'Booked',    'Pediatric consultation', NULL, 2, NULL);

-- Receipts (one per appointment, snapshot pricing)
INSERT INTO receipts (receipt_id, receipt_no, appointment_id, service_name, doctor_name, fee, payment_status, received_by, paid_at) VALUES
(1, CONCAT('R-', DATE_FORMAT(CURDATE(), '%Y%m%d'), '-0001'), 1, 'General Consultation', 'Dr. Marco Cruz',  500.00, 'Unpaid', NULL, NULL),
(2, CONCAT('R-', DATE_FORMAT(CURDATE(), '%Y%m%d'), '-0002'), 2, 'Dental Checkup',       'Dr. Anna Lim',    800.00, 'Paid',   2,    DATE_SUB(NOW(), INTERVAL 2 HOUR)),
(3, CONCAT('R-', DATE_FORMAT(CURDATE(), '%Y%m%d'), '-0003'), 3, 'Pediatric Visit',      'Dr. Elena Reyes', 600.00, 'Void',   NULL, NULL),
(4, CONCAT('R-', DATE_FORMAT(CURDATE(), '%Y%m%d'), '-0004'), 4, 'General Consultation', 'Dr. Marco Cruz',  500.00, 'Void',   NULL, NULL),
(5, CONCAT('R-', DATE_FORMAT(CURDATE(), '%Y%m%d'), '-0005'), 5, 'Pediatric Visit',      'Dr. Elena Reyes', 600.00, 'Unpaid', NULL, NULL),
(6, CONCAT('R-', DATE_FORMAT(CURDATE(), '%Y%m%d'), '-0006'), 6, 'Pediatric Visit',      'Dr. Elena Reyes', 600.00, 'Unpaid', NULL, NULL),
(7, CONCAT('R-', DATE_FORMAT(CURDATE(), '%Y%m%d'), '-0007'), 7, 'Pediatric Visit',      'Dr. Elena Reyes', 600.00, 'Unpaid', NULL, NULL);

-- Sample Completed Consultation + Follow-up
INSERT INTO consultations (consultation_id, appointment_id, complaint, diagnosis, treatment, follow_up_date) VALUES
(1, 2, 'Routine dental prophylaxis and sensitivity check', 'Mild dental plaque buildup, healthy gingiva', 'Oral prophylaxis performed; prescribed desensitizing toothpaste', DATE_ADD(CURDATE(), INTERVAL 14 DAY));

-- Initial Audit Log
INSERT INTO audit_log (user_id, action, record_type, record_id, details, ip_address) VALUES
(1, 'SYSTEM_SEED', 'System', NULL, 'Database initialized with ALITA seed data', '127.0.0.1'),
(2, 'LOGIN_SUCCESS', 'User', 2, 'Staff Maria Santos logged in', '127.0.0.1'),
(3, 'LOGIN_SUCCESS', 'User', 3, 'Doctor Elena Reyes logged in', '127.0.0.1');
