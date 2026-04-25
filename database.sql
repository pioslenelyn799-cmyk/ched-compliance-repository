-- CHED Compliance System Database Structure
-- Version: 1.1
-- Created: 2026-03-24
-- Updated: 2026-04-13

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

-- Create Database
CREATE DATABASE IF NOT EXISTS `ched_compliance` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `ched_compliance`;

-- =============================================================================
-- Table: users
-- =============================================================================
CREATE TABLE `users` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','department','teacher') NOT NULL DEFAULT 'teacher',
  `department_id` bigint unsigned DEFAULT NULL,
  `last_seen_pending_review` timestamp NULL DEFAULT NULL,
  `last_seen_requirements` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  KEY `users_department_id_foreign` (`department_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- Table: departments
-- =============================================================================
CREATE TABLE `departments` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `department_name` varchar(255) NOT NULL,
  `department_code` varchar(20) DEFAULT NULL,
  `description` text,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `departments_department_name_unique` (`department_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- Table: audit_trail
-- =============================================================================
CREATE TABLE `audit_trail` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned DEFAULT NULL,
  `action` varchar(255) NOT NULL,
  `description` text,
  `entity_type` varchar(100) DEFAULT NULL,
  `entity_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `audit_trail_user_id_foreign` (`user_id`),
  KEY `audit_trail_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- Table: department_requirements
-- =============================================================================
CREATE TABLE `department_requirements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `department_id` bigint unsigned NOT NULL,
  `semester` varchar(50) NOT NULL DEFAULT 'First Semester',
  `category` varchar(100) NOT NULL,
  `document_type` varchar(255) NOT NULL,
  `mandatory` tinyint(1) NOT NULL DEFAULT '1',
  `expiration_date` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `status` enum('active','expiring','expired') NOT NULL DEFAULT 'active',
  `completion_status` enum('pending','partial','complete') DEFAULT 'pending',
  PRIMARY KEY (`id`),
  KEY `department_requirements_department_id_foreign` (`department_id`),
  KEY `department_requirements_semester_index` (`semester`),
  KEY `department_requirements_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- Table: teacher_requirements
-- =============================================================================
CREATE TABLE `teacher_requirements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `teacher_id` bigint unsigned NOT NULL,
  `semester` varchar(50) NOT NULL DEFAULT 'First Semester',
  `requirement_id` bigint unsigned NOT NULL,
  `requirement_type` enum('admin_requirement','program_head_requirement') NOT NULL DEFAULT 'admin_requirement',
  `assigned_by` bigint unsigned DEFAULT NULL,
  `assigned_at` timestamp NULL DEFAULT NULL,
  `deadline` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `teacher_requirements_teacher_id_foreign` (`teacher_id`),
  KEY `teacher_requirements_requirement_id_foreign` (`requirement_id`),
  KEY `teacher_requirements_assigned_by_foreign` (`assigned_by`),
  KEY `teacher_requirements_semester_index` (`semester`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- Table: documents
-- =============================================================================

-- MIGRATION SCRIPT - Run this if upgrading existing database:
-- ALTER TABLE `department_requirements` ADD COLUMN `completion_status` enum('pending','partial','complete') DEFAULT 'pending' AFTER `status`;

CREATE TABLE `documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `teacher_requirement_id` bigint unsigned DEFAULT NULL,
  `department_id` bigint unsigned NOT NULL,
  `category` varchar(100) NOT NULL,
  `document_type` varchar(255) NOT NULL,
  `title` varchar(255) NOT NULL,
  `filename` varchar(255) DEFAULT NULL,
  `file_path` varchar(500) DEFAULT NULL,
  `description` text,
  `uploaded_by` bigint unsigned DEFAULT NULL,
  `status` enum('pending_program_head','pending_admin','approved_admin','rejected_program_head','rejected_admin') NOT NULL DEFAULT 'pending_program_head',
  `version` int(11) NOT NULL DEFAULT '1',
  `program_head_comment` text,
  `admin_comment` text,
  `reviewed_by_program_head` bigint unsigned DEFAULT NULL,
  `reviewed_at_program_head` timestamp NULL DEFAULT NULL,
  `reviewed_by_admin` bigint unsigned DEFAULT NULL,
  `reviewed_at_admin` timestamp NULL DEFAULT NULL,
  `upload_date` timestamp NULL DEFAULT NULL,
  `expiry_date` date DEFAULT NULL,
  `validity_status` enum('active','expiring','expired','no_validity') DEFAULT 'no_validity',
  `archived` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `documents_teacher_requirement_id_foreign` (`teacher_requirement_id`),
  KEY `documents_department_id_foreign` (`department_id`),
  KEY `documents_uploaded_by_foreign` (`uploaded_by`),
  KEY `idx_status` (`status`),
  KEY `idx_expiry` (`expiry_date`),
  KEY `fk_doc_reviewer_ph` (`reviewed_by_program_head`),
  KEY `fk_doc_reviewer_admin` (`reviewed_by_admin`),
  KEY `documents_status_index` (`status`),
  KEY `documents_upload_date_index` (`upload_date`),
  KEY `documents_archived_index` (`archived`),
  KEY `documents_validity_status_index` (`validity_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- Table: document_tokens
-- =============================================================================
CREATE TABLE `document_tokens` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `document_id` bigint unsigned NOT NULL,
  `token` varchar(255) NOT NULL,
  `expiry` datetime NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `document_tokens_token_unique` (`token`),
  KEY `document_tokens_document_id_foreign` (`document_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- Table: in_app_notifications
-- =============================================================================
CREATE TABLE `in_app_notifications` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','success','warning','danger') NOT NULL DEFAULT 'info',
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `related_document_id` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `in_app_notifications_user_id_foreign` (`user_id`),
  KEY `in_app_notifications_related_document_id_foreign` (`related_document_id`),
  KEY `in_app_notifications_is_read_index` (`is_read`),
  KEY `in_app_notifications_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- Table: ph_requirements
-- =============================================================================
CREATE TABLE `ph_requirements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `department_id` bigint unsigned NOT NULL,
  `created_by` bigint unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `description` text,
  `filename` varchar(255) DEFAULT NULL,
  `file_path` varchar(500) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `assigned` tinyint(1) NOT NULL DEFAULT '0',
  `assigned_at` timestamp NULL DEFAULT NULL,
  `deadline` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ph_requirements_department_id_foreign` (`department_id`),
  KEY `ph_requirements_created_by_foreign` (`created_by`),
  KEY `ph_requirements_assigned_index` (`assigned`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- Table: teacher_ph_requirements
-- =============================================================================
CREATE TABLE `teacher_ph_requirements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `teacher_id` bigint unsigned NOT NULL,
  `ph_requirement_id` bigint unsigned NOT NULL,
  `requirement_type` enum('admin_requirement','program_head_requirement') NOT NULL DEFAULT 'program_head_requirement',
  `status` enum('pending','submitted','approved','rejected') DEFAULT 'pending',
  `assigned_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `teacher_ph_requirements_teacher_id_foreign` (`teacher_id`),
  KEY `teacher_ph_requirements_ph_requirement_id_foreign` (`ph_requirement_id`),
  KEY `teacher_ph_requirements_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- Table: ph_documents
-- =============================================================================
CREATE TABLE `ph_documents` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `teacher_ph_requirement_id` bigint unsigned NOT NULL,
  `department_id` bigint unsigned NOT NULL,
  `title` varchar(255) NOT NULL,
  `filename` varchar(255) DEFAULT NULL,
  `file_path` varchar(500) DEFAULT NULL,
  `description` text,
  `uploaded_by` bigint unsigned NOT NULL,
  `status` enum('pending_program_head','approved_program_head','rejected_program_head','pending_admin','approved_admin','rejected_admin') NOT NULL DEFAULT 'pending_program_head',
  `version` int(11) NOT NULL DEFAULT '1',
  `program_head_comment` text,
  `admin_comment` text,
  `reviewed_by_program_head` bigint unsigned DEFAULT NULL,
  `reviewed_at_program_head` timestamp NULL DEFAULT NULL,
  `reviewed_by_admin` bigint unsigned DEFAULT NULL,
  `reviewed_at_admin` timestamp NULL DEFAULT NULL,
  `upload_date` timestamp NULL DEFAULT NULL,
  `archived` tinyint(1) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `ph_documents_teacher_ph_requirement_id_foreign` (`teacher_ph_requirement_id`),
  KEY `ph_documents_department_id_foreign` (`department_id`),
  KEY `ph_documents_uploaded_by_foreign` (`uploaded_by`),
  KEY `ph_documents_status_index` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- Table: ph_repository
-- =============================================================================
CREATE TABLE `ph_repository` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `department_id` bigint unsigned NOT NULL,
  `program_head_id` bigint unsigned NOT NULL,
  `document_id` bigint unsigned DEFAULT NULL,
  `ph_requirement_id` bigint unsigned DEFAULT NULL,
  `title` varchar(255) NOT NULL,
  `description` text,
  `forwarded_to_admin` tinyint(1) DEFAULT 0,
  `forwarded_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `file_path` varchar(500) DEFAULT NULL,
  `uploaded_at` timestamp NULL DEFAULT NULL,
  `ph_document_id` bigint unsigned DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `ph_repository_department_id_foreign` (`department_id`),
  KEY `ph_repository_program_head_id_foreign` (`program_head_id`),
  KEY `ph_repository_document_id_foreign` (`document_id`),
  KEY `ph_repository_ph_requirement_id_foreign` (`ph_requirement_id`),
  KEY `ph_repository_ph_document_id_foreign` (`ph_document_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- =============================================================================
-- FOREIGN KEY CONSTRAINTS
-- =============================================================================

-- users table foreign keys
ALTER TABLE `users`
  ADD CONSTRAINT `users_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE SET NULL;

-- audit_trail table foreign keys
ALTER TABLE `audit_trail`
  ADD CONSTRAINT `audit_trail_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

-- department_requirements table foreign keys
ALTER TABLE `department_requirements`
  ADD CONSTRAINT `department_requirements_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE CASCADE;

-- teacher_requirements table foreign keys
ALTER TABLE `teacher_requirements`
  ADD CONSTRAINT `teacher_requirements_teacher_id_foreign` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `teacher_requirements_requirement_id_foreign` FOREIGN KEY (`requirement_id`) REFERENCES `department_requirements` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `teacher_requirements_assigned_by_foreign` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL;

-- documents table foreign keys
ALTER TABLE `documents`
  ADD CONSTRAINT `documents_teacher_requirement_id_foreign` FOREIGN KEY (`teacher_requirement_id`) REFERENCES `teacher_requirements` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `documents_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `documents_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `documents_reviewed_by_program_head_foreign` FOREIGN KEY (`reviewed_by_program_head`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `documents_reviewed_by_admin_foreign` FOREIGN KEY (`reviewed_by_admin`) REFERENCES `users` (`id`) ON DELETE SET NULL;

-- document_tokens table foreign keys
ALTER TABLE `document_tokens`
  ADD CONSTRAINT `document_tokens_document_id_foreign` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE CASCADE;

-- in_app_notifications table foreign keys
ALTER TABLE `in_app_notifications`
  ADD CONSTRAINT `in_app_notifications_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `in_app_notifications_related_document_id_foreign` FOREIGN KEY (`related_document_id`) REFERENCES `documents` (`id`) ON DELETE SET NULL;

-- ph_requirements table foreign keys
ALTER TABLE `ph_requirements`
  ADD CONSTRAINT `ph_requirements_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ph_requirements_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE;

-- teacher_ph_requirements table foreign keys
ALTER TABLE `teacher_ph_requirements`
  ADD CONSTRAINT `teacher_ph_requirements_teacher_id_foreign` FOREIGN KEY (`teacher_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `teacher_ph_requirements_ph_requirement_id_foreign` FOREIGN KEY (`ph_requirement_id`) REFERENCES `ph_requirements` (`id`) ON DELETE CASCADE;

-- ph_documents table foreign keys
ALTER TABLE `ph_documents`
  ADD CONSTRAINT `ph_documents_teacher_ph_requirement_id_foreign` FOREIGN KEY (`teacher_ph_requirement_id`) REFERENCES `teacher_ph_requirements` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ph_documents_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ph_documents_uploaded_by_foreign` FOREIGN KEY (`uploaded_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ph_documents_reviewed_by_program_head_foreign` FOREIGN KEY (`reviewed_by_program_head`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `ph_documents_reviewed_by_admin_foreign` FOREIGN KEY (`reviewed_by_admin`) REFERENCES `users` (`id`) ON DELETE SET NULL;

-- ph_repository table foreign keys
ALTER TABLE `ph_repository`
  ADD CONSTRAINT `ph_repository_department_id_foreign` FOREIGN KEY (`department_id`) REFERENCES `departments` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ph_repository_program_head_id_foreign` FOREIGN KEY (`program_head_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ph_repository_document_id_foreign` FOREIGN KEY (`document_id`) REFERENCES `documents` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `ph_repository_ph_requirement_id_foreign` FOREIGN KEY (`ph_requirement_id`) REFERENCES `ph_requirements` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `ph_repository_ph_document_id_foreign` FOREIGN KEY (`ph_document_id`) REFERENCES `ph_documents` (`id`) ON DELETE SET NULL;

-- =============================================================================
-- SEED DATA
-- =============================================================================

-- Admin Account (Password: usat2025)
INSERT INTO `users` (`name`, `email`, `password`, `role`, `department_id`, `created_at`) VALUES
('Admin', 'shanglynne616@gmail.com', '$2y$10$G7NmzJrYaLAmEbmIOVkDweWcPMPRn7Eay36383qhqFu7fAHCYG3yi', 'admin', NULL, NOW());