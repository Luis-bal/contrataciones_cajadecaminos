-- Perfiles iniciales Camins. Importar después de schema.sql.
-- No borra la base ni los expedientes. Los usuarios existentes se conservan.
-- La app está configurada con acceso directo por perfil; estos hashes no se usan para iniciar sesión.
SET NAMES utf8mb4;
USE contrataciones_camins;

INSERT IGNORE INTO usuarios (username,name,password_hash,role,area,department) VALUES
  ('rocio', 'Rocio Huncaaaaa', '$2y$10$yEnKo5j/bTBOB6MIsiiyXuQb./gUWu9TEmP5GjdM/bKOIwOxeia76', 'solicitante', 'unidad-solicitante', 'Área Médica'),
  ('nicanor', 'Dr. Nicanor Alberto Jove Aparicio', '$2y$10$.f/q9Jgk/yocxao6cbQ0wOYvIwmY.2CcblbJvvpSitQifYkXTsKpG', 'jefe-medico', 'jefe-medico', 'Jefatura Médica'),
  ('jorge', 'Lic. Jorge Paredes', '$2y$10$py.gZdqqkpL1L8nGcTe0MubSX9Eamsm3vtwMZrG.vIkHZkhVCU7Hm', 'adm-financiero', 'adm-financiero', 'Administración Financiera'),
  ('ivan', 'Ivan Chacon', '$2y$10$9YXOt9XlZV3PglmtJbDVFeVTqdaK7IvTmuFNyngNZQMIweXDDfKES', 'presupuesto', 'presupuesto', 'Presupuesto'),
  ('reyna', 'Reyna', '$2y$10$QU.luOS38YgYh72vJH2EyePtXx8VmyOy7yyabInWxEF371k/Cc6yG', 'planificacion', 'planificacion', 'Planificación'),
  ('leonardo', 'Leonardo Acuña', '$2y$10$mrjFZCwIGpq4N4EEejJWJOCw2FnGgKq0y3yxJf8eH2U42DfDADQC6', 'contrataciones', 'contrataciones', 'Contrataciones'),
  ('admin', 'Usuario Administrador del Sistema', '$2y$10$Jxyrf3cTBM5urxDrWqretuZNojGahvOZ/9ao4vV8tiKpz80Z.wzT6', 'superadmin', 'global', 'Global');
