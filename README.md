# Contrataciones Camins · sistema oficial

Este es el proyecto oficial. La aplicación guarda usuarios, solicitudes, documentos, notificaciones y auditoría en MySQL. El detalle de instalación está en [`backend/README.md`](backend/README.md).

## Inicio local

1. Instala la base desde `backend/schema.sql` y configura `backend/config/config.php`.
2. Inicia Apache y MySQL en XAMPP; crea el primer superadministrador con `backend/create-user.php`.
3. Ejecuta `npm start` y abre `http://localhost:4200`.

Al entrar a Presupuesto y Planificación se genera un documento Word de etapa. Cada área tiene además su formulario DOCX oficial para descargar; al aprobar y derivar, el sistema guarda responsable, cargo, fecha, hora y folio, y genera una constancia sellada usando ese formato. Los documentos pueden previsualizarse durante el flujo, y al finalizar se puede descargar el expediente completo en ZIP.
