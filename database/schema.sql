-- ============================================================
-- School Admission and Enrollment Management System (AEMS)
-- Database: school_admission_db
-- Exactly 14 Tables as specified in project requirements
-- Storage Engine: InnoDB
-- Character Set: utf8mb4 / utf8mb4_unicode_ci
-- ============================================================

-- Create database if it does not already exist
CREATE DATABASE IF NOT EXISTS `school_admission_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `school_admission_db`;

-- ------------------------------------------------------------
-- 1. terms
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `terms` (
  `term_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `academic_year` VARCHAR(9) NOT NULL,
  `term_name` ENUM('Term 1','Term 2','Term 3') NOT NULL,
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `is_current` BOOLEAN NOT NULL DEFAULT FALSE,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. classes
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `classes` (
  `class_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `class_name` VARCHAR(30) NOT NULL,
  `stream` VARCHAR(20) NULL,
  `school_level` ENUM('Nursery','Primary','Secondary') NOT NULL,
  `class_teacher` VARCHAR(100) NULL,
  `capacity` INT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. intakes
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `intakes` (
  `intake_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `intake_name` VARCHAR(60) NOT NULL,
  `term_id` INT NOT NULL,
  `opening_date` DATE NOT NULL,
  `closing_date` DATE NOT NULL,
  `status` ENUM('Planned','Open','Closed','Cancelled') NOT NULL DEFAULT 'Planned',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_intakes_term` FOREIGN KEY (`term_id`) REFERENCES `terms` (`term_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. intake_vacancies
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `intake_vacancies` (
  `vacancy_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `intake_id` INT NOT NULL,
  `class_id` INT NOT NULL,
  `places_available` INT NOT NULL,
  `places_filled` INT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_vacancies_intake` FOREIGN KEY (`intake_id`) REFERENCES `intakes` (`intake_id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_vacancies_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`class_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. applicants
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `applicants` (
  `applicant_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `application_no` VARCHAR(20) NOT NULL UNIQUE,
  `intake_id` INT NOT NULL,
  `first_name` VARCHAR(50) NOT NULL,
  `last_name` VARCHAR(50) NOT NULL,
  `date_of_birth` DATE NOT NULL,
  `gender` ENUM('Male','Female') NOT NULL,
  `class_applied_id` INT NOT NULL,
  `previous_school` VARCHAR(120) NULL,
  `application_date` DATE NOT NULL,
  `status` ENUM('Submitted','Shortlisted','Assessed','Offered','Accepted','Rejected','Enrolled','Waitlisted') NOT NULL DEFAULT 'Submitted',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_applicants_intake` FOREIGN KEY (`intake_id`) REFERENCES `intakes` (`intake_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_applicants_class` FOREIGN KEY (`class_applied_id`) REFERENCES `classes` (`class_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. applicant_parents
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `applicant_parents` (
  `parent_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `applicant_id` INT NOT NULL,
  `full_name` VARCHAR(100) NOT NULL,
  `relationship` ENUM('Father','Mother','Guardian','Sponsor') NOT NULL,
  `phone` VARCHAR(20) NOT NULL,
  `email` VARCHAR(100) NULL,
  `occupation` VARCHAR(60) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_parents_applicant` FOREIGN KEY (`applicant_id`) REFERENCES `applicants` (`applicant_id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. application_documents
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `application_documents` (
  `document_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `applicant_id` INT NOT NULL,
  `document_type` ENUM('Birth Certificate','Report Card','Passport Photo','Medical Report','Recommendation','Other') NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `is_verified` BOOLEAN NOT NULL DEFAULT FALSE,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_documents_applicant` FOREIGN KEY (`applicant_id`) REFERENCES `applicants` (`applicant_id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. entrance_assessments
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `entrance_assessments` (
  `assessment_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `applicant_id` INT NOT NULL,
  `assessment_type` ENUM('Written Test','Oral Interview','Practical','Readiness Screening') NOT NULL,
  `assessment_date` DATE NOT NULL,
  `subject_or_area` VARCHAR(60) NULL,
  `score` DECIMAL(5,2) NULL,
  `max_score` DECIMAL(5,2) NULL,
  `assessor` VARCHAR(100) NULL,
  `comments` VARCHAR(255) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_assessments_applicant` FOREIGN KEY (`applicant_id`) REFERENCES `applicants` (`applicant_id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. admission_offers
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admission_offers` (
  `offer_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `applicant_id` INT NOT NULL,
  `class_offered_id` INT NOT NULL,
  `offer_date` DATE NOT NULL,
  `response_deadline` DATE NOT NULL,
  `response` ENUM('Pending','Accepted','Declined','Expired') NOT NULL DEFAULT 'Pending',
  `response_date` DATE NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_offers_applicant` FOREIGN KEY (`applicant_id`) REFERENCES `applicants` (`applicant_id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_offers_class` FOREIGN KEY (`class_offered_id`) REFERENCES `classes` (`class_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 10. admission_payments
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `admission_payments` (
  `payment_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `applicant_id` INT NOT NULL,
  `payment_type` ENUM('Application Fee','Admission Fee','Assessment Fee') NOT NULL,
  `amount` DECIMAL(12,2) NOT NULL,
  `payment_date` DATE NOT NULL,
  `receipt_no` VARCHAR(30) NOT NULL UNIQUE,
  `method` ENUM('Cash','Bank Deposit','Mobile Money','Cheque') NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_payments_applicant` FOREIGN KEY (`applicant_id`) REFERENCES `applicants` (`applicant_id`) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 11. users
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `user_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(50) NOT NULL UNIQUE,
  `email` VARCHAR(120) NOT NULL UNIQUE,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(100) NOT NULL,
  `role` ENUM('Administrator','Registrar','Head Teacher','Assessor','Student') NOT NULL,
  `linked_id` INT NULL,
  `is_active` BOOLEAN NOT NULL DEFAULT TRUE,
  `last_login` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 12. enrolled_students
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `enrolled_students` (
  `enrolment_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `applicant_id` INT NOT NULL UNIQUE,
  `admission_no` VARCHAR(20) NOT NULL UNIQUE,
  `class_id` INT NOT NULL,
  `term_id` INT NOT NULL,
  `enrolment_date` DATE NOT NULL,
  `enrolled_by` INT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_enrolled_applicant` FOREIGN KEY (`applicant_id`) REFERENCES `applicants` (`applicant_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_enrolled_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`class_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_enrolled_term` FOREIGN KEY (`term_id`) REFERENCES `terms` (`term_id`) ON UPDATE CASCADE,
  CONSTRAINT `fk_enrolled_user` FOREIGN KEY (`enrolled_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 13. waiting_list
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `waiting_list` (
  `waiting_id` INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `applicant_id` INT NOT NULL,
  `class_id` INT NOT NULL,
  `position` INT NOT NULL,
  `date_added` DATE NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT `fk_waiting_applicant` FOREIGN KEY (`applicant_id`) REFERENCES `applicants` (`applicant_id`) ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_waiting_class` FOREIGN KEY (`class_id`) REFERENCES `classes` (`class_id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 14. audit_log
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_log` (
  `log_id` BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NULL,
  `action` VARCHAR(30) NOT NULL,
  `table_affected` VARCHAR(60) NOT NULL,
  `record_id` VARCHAR(40) NULL,
  `details` TEXT NULL,
  `action_time` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- SEED INITIAL DATA
-- Default password for all initial accounts is: admin123
-- Uses INSERT IGNORE so re-running this file does not error
-- ============================================================

INSERT IGNORE INTO `users` (`username`, `email`, `password_hash`, `full_name`, `role`, `linked_id`, `is_active`)
VALUES
  ('admin', 'admin@matenga.ac.ug', '$2y$10$UDEucEdBlddlPK7zkb7bxeQKnmOwhYkZ0qkvJ5.2mj5YOtco0rKXS', 'System Administrator', 'Administrator', NULL, 1),
  ('registrar', 'registrar@matenga.ac.ug', '$2y$10$UDEucEdBlddlPK7zkb7bxeQKnmOwhYkZ0qkvJ5.2mj5YOtco0rKXS', 'Alice Namatovu (Registrar)', 'Registrar', NULL, 1),
  ('headteacher', 'headteacher@matenga.ac.ug', '$2y$10$UDEucEdBlddlPK7zkb7bxeQKnmOwhYkZ0qkvJ5.2mj5YOtco0rKXS', 'Dr. David Matenga (Head Teacher)', 'Head Teacher', NULL, 1),
  ('assessor', 'assessor@matenga.ac.ug', '$2y$10$UDEucEdBlddlPK7zkb7bxeQKnmOwhYkZ0qkvJ5.2mj5YOtco0rKXS', 'Sarah Kigozi (Assessor)', 'Assessor', NULL, 1),
  ('student', 'student@matenga.ac.ug', '$2y$10$UDEucEdBlddlPK7zkb7bxeQKnmOwhYkZ0qkvJ5.2mj5YOtco0rKXS', 'Brian Ssenyonjo (Student)', 'Student', 1, 1);

INSERT IGNORE INTO `terms` (`term_id`, `academic_year`, `term_name`, `start_date`, `end_date`, `is_current`)
VALUES
  (1, '2026/2027', 'Term 1', '2026-09-01', '2026-12-15', 1),
  (2, '2026/2027', 'Term 2', '2027-01-10', '2027-04-12', 0),
  (3, '2026/2027', 'Term 3', '2027-05-03', '2027-08-05', 0);

INSERT IGNORE INTO `classes` (`class_id`, `class_name`, `stream`, `school_level`, `class_teacher`, `capacity`)
VALUES
  (1, 'Baby Class', 'Rose', 'Nursery', 'Ms. Grace Nakato', 30),
  (2, 'Middle Class', 'Tulip', 'Nursery', 'Ms. Betty Babirye', 35),
  (3, 'Top Class', 'Lily', 'Nursery', 'Mrs. Jane Mukasa', 35),
  (4, 'Primary 1', 'North', 'Primary', 'Mr. Peter Okello', 40),
  (5, 'Primary 2', 'East', 'Primary', 'Mrs. Florence Achieng', 40),
  (6, 'Secondary 1', 'Alpha', 'Secondary', 'Mr. Joseph Ssebaggala', 45);

INSERT IGNORE INTO `intakes` (`intake_id`, `intake_name`, `term_id`, `opening_date`, `closing_date`, `status`)
VALUES
  (1, '2026/2027 Term 1 Main Admission', 1, '2026-06-01', '2026-12-31', 'Open'),
  (2, '2026/2027 Term 2 Mid-Year Intake', 2, '2026-11-01', '2027-01-15', 'Planned');

INSERT IGNORE INTO `intake_vacancies` (`vacancy_id`, `intake_id`, `class_id`, `places_available`, `places_filled`)
VALUES
  (1, 1, 1, 25, 0),
  (2, 1, 2, 25, 0),
  (3, 1, 3, 20, 0),
  (4, 1, 4, 30, 0),
  (5, 1, 5, 20, 0),
  (6, 1, 6, 35, 0);
