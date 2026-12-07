-- Ejecutar una vez en instalaciones con la base ya creada.
SET @idx_exists=(SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='solicitudes' AND INDEX_NAME='idx_requests_created');
SET @idx_ddl=IF(@idx_exists=0,'ALTER TABLE solicitudes ADD INDEX idx_requests_created (created_at,id)','SELECT 1');
PREPARE idx_stmt FROM @idx_ddl; EXECUTE idx_stmt; DEALLOCATE PREPARE idx_stmt;

SET @idx_exists=(SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='historial_flujo' AND INDEX_NAME='idx_history_ordered');
SET @idx_ddl=IF(@idx_exists=0,'ALTER TABLE historial_flujo ADD INDEX idx_history_ordered (request_id,created_at,id)','SELECT 1');
PREPARE idx_stmt FROM @idx_ddl; EXECUTE idx_stmt; DEALLOCATE PREPARE idx_stmt;

SET @idx_exists=(SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='documentos' AND INDEX_NAME='idx_documents_visible');
SET @idx_ddl=IF(@idx_exists=0,'ALTER TABLE documentos ADD INDEX idx_documents_visible (request_id,deleted_at,id)','SELECT 1');
PREPARE idx_stmt FROM @idx_ddl; EXECUTE idx_stmt; DEALLOCATE PREPARE idx_stmt;

SET @idx_exists=(SELECT COUNT(*) FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='validaciones_documento' AND INDEX_NAME='idx_validation_latest');
SET @idx_ddl=IF(@idx_exists=0,'ALTER TABLE validaciones_documento ADD INDEX idx_validation_latest (document_id,id)','SELECT 1');
PREPARE idx_stmt FROM @idx_ddl; EXECUTE idx_stmt; DEALLOCATE PREPARE idx_stmt;
