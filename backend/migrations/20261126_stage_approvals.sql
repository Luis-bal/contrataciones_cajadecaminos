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
