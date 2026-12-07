CREATE DATABASE IF NOT EXISTS contrataciones_camins
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE contrataciones_camins;

CREATE TABLE IF NOT EXISTS usuarios (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('solicitante','jefe-medico','adm-financiero','presupuesto','planificacion','contrataciones','recepcion','contabilidad','superadmin') NOT NULL,
  area VARCHAR(80) NOT NULL,
  department VARCHAR(120) NOT NULL DEFAULT 'Unidad Solicitante',
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

SET @department_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='usuarios' AND COLUMN_NAME='department');
SET @department_ddl = IF(@department_exists=0, 'ALTER TABLE usuarios ADD COLUMN department VARCHAR(120) NOT NULL DEFAULT ''Unidad Solicitante'' AFTER area', 'SELECT 1');
PREPARE department_stmt FROM @department_ddl;
EXECUTE department_stmt;
DEALLOCATE PREPARE department_stmt;

CREATE TABLE IF NOT EXISTS solicitudes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(32) NOT NULL UNIQUE,
  subject VARCHAR(255) NOT NULL,
  description TEXT NULL,
  modality ENUM('D.S. 4505','D.S. 0181') NOT NULL,
  requester_id BIGINT UNSIGNED NOT NULL,
  requester_area VARCHAR(120) NOT NULL,
  current_step TINYINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('En curso','Observado','Completado') NOT NULL DEFAULT 'En curso',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_requests_requester FOREIGN KEY (requester_id) REFERENCES usuarios(id),
  INDEX idx_requests_status_step (status, current_step),
  INDEX idx_requests_requester (requester_id),
  INDEX idx_requests_created (created_at, id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notas_solicitud (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id BIGINT UNSIGNED NOT NULL,
  author_id BIGINT UNSIGNED NOT NULL,
  kind ENUM('observacion','movimiento','sistema') NOT NULL,
  message TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notes_request FOREIGN KEY (request_id) REFERENCES solicitudes(id) ON DELETE CASCADE,
  CONSTRAINT fk_notes_author FOREIGN KEY (author_id) REFERENCES usuarios(id),
  INDEX idx_notes_request (request_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS historial_flujo (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id BIGINT UNSIGNED NOT NULL,
  actor_id BIGINT UNSIGNED NOT NULL,
  from_step TINYINT UNSIGNED NOT NULL,
  to_step TINYINT UNSIGNED NOT NULL,
  action ENUM('creado','derivado','observado','completado','documento','validacion') NOT NULL,
  details VARCHAR(500) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_history_request FOREIGN KEY (request_id) REFERENCES solicitudes(id) ON DELETE CASCADE,
  CONSTRAINT fk_history_actor FOREIGN KEY (actor_id) REFERENCES usuarios(id),
  INDEX idx_history_request (request_id, created_at),
  INDEX idx_history_ordered (request_id, created_at, id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS documentos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id BIGINT UNSIGNED NOT NULL,
  uploaded_by BIGINT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name VARCHAR(100) NOT NULL UNIQUE,
  mime_type VARCHAR(120) NOT NULL,
  file_size BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at TIMESTAMP NULL DEFAULT NULL,
  CONSTRAINT fk_documents_request FOREIGN KEY (request_id) REFERENCES solicitudes(id) ON DELETE CASCADE,
  CONSTRAINT fk_documents_uploader FOREIGN KEY (uploaded_by) REFERENCES usuarios(id),
  INDEX idx_documents_request (request_id),
  INDEX idx_documents_visible (request_id, deleted_at, id)
) ENGINE=InnoDB;

SET @deleted_at_exists = (SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='documentos' AND COLUMN_NAME='deleted_at');
SET @deleted_at_ddl = IF(@deleted_at_exists=0, 'ALTER TABLE documentos ADD COLUMN deleted_at TIMESTAMP NULL DEFAULT NULL AFTER created_at', 'SELECT 1');
PREPARE deleted_at_stmt FROM @deleted_at_ddl;
EXECUTE deleted_at_stmt;
DEALLOCATE PREPARE deleted_at_stmt;

CREATE TABLE IF NOT EXISTS notificaciones (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipient_id BIGINT UNSIGNED NOT NULL,
  request_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(180) NOT NULL,
  message TEXT NOT NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_notifications_recipient FOREIGN KEY (recipient_id) REFERENCES usuarios(id),
  CONSTRAINT fk_notifications_request FOREIGN KEY (request_id) REFERENCES solicitudes(id) ON DELETE CASCADE,
  INDEX idx_notifications_recipient (recipient_id, is_read, created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS validaciones_documento (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  document_id BIGINT UNSIGNED NOT NULL,
  validator_id BIGINT UNSIGNED NOT NULL,
  validation_code VARCHAR(40) NOT NULL UNIQUE,
  note VARCHAR(500) NULL,
  validated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_validation_document FOREIGN KEY (document_id) REFERENCES documentos(id) ON DELETE CASCADE,
  CONSTRAINT fk_validation_user FOREIGN KEY (validator_id) REFERENCES usuarios(id),
  INDEX idx_validation_document (document_id, validated_at),
  INDEX idx_validation_latest (document_id, id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS aprobaciones_etapa (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id BIGINT UNSIGNED NOT NULL,
  stage ENUM('presupuesto','planificacion') NOT NULL,
  approver_id BIGINT UNSIGNED NOT NULL,
  approver_title VARCHAR(160) NOT NULL,
  approval_code VARCHAR(40) NOT NULL UNIQUE,
  approved_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_stage_approval_request FOREIGN KEY (request_id) REFERENCES solicitudes(id) ON DELETE CASCADE,
  CONSTRAINT fk_stage_approval_user FOREIGN KEY (approver_id) REFERENCES usuarios(id),
  INDEX idx_stage_approval_request (request_id, approved_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS aprobaciones_solicitud (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id BIGINT UNSIGNED NOT NULL,
  approver_id BIGINT UNSIGNED NOT NULL,
  approval_code VARCHAR(40) NOT NULL UNIQUE,
  note VARCHAR(500) NULL,
  approved_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_approval_request FOREIGN KEY (request_id) REFERENCES solicitudes(id) ON DELETE CASCADE,
  CONSTRAINT fk_approval_user FOREIGN KEY (approver_id) REFERENCES usuarios(id),
  INDEX idx_approval_request (request_id, approved_at)
) ENGINE=InnoDB;
