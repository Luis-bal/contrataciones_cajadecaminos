# Guía para instalar Contrataciones Camins en otra PC

Cada PC tendrá su propia base de datos y sus propios expedientes. Repite estos pasos en cada equipo.

## 1. Preparar la PC

Instala:

- XAMPP en `C:\xampp`.
- Node.js compatible con este proyecto: 22.22.3 o superior dentro de la serie 22, 24.15.0 o superior dentro de la serie 24, o 26 o superior.

Copia la carpeta completa `contratacion` a la PC. Puedes usar una memoria USB o copiarla por la red. No hace falta copiar `node_modules`; se instala en el paso 5.

## 2. Instalar el backend

1. Abre XAMPP Control Panel e inicia **Apache** y **MySQL**.
2. Copia el contenido de la carpeta `backend` del proyecto a `C:\xampp\htdocs\backend\v2`.
3. Conserva juntas las carpetas `config`, `templates` y `uploads`.

## 3. Crear la base de datos

1. Abre `http://localhost/phpmyadmin`.
2. Entra a **Importar** y selecciona `backend/schema.sql` desde la carpeta del proyecto.
3. Ejecuta la importación. Se creará `contrataciones_camins` con las tablas necesarias.
4. Si la base ya existía de una versión anterior, selecciona `contrataciones_camins` en phpMyAdmin e importa también, en este orden:
   - `backend/migrations/20261126_stage_approvals.sql`
   - `backend/migrations/20261204_performance_indexes.sql`

La migración de índices se puede ejecutar más de una vez; revisa que phpMyAdmin indique que terminó sin errores.

## 4. Configurar la conexión

En `C:\xampp\htdocs\backend\v2\config`, copia `config.example.php` y nombra la copia `config.php`. Ábrela y revisa estos valores:

- Base: `contrataciones_camins`
- Usuario MySQL: `root` para una instalación XAMPP local nueva
- Contraseña: vacía si tu MySQL de XAMPP no tiene contraseña; si configuraste una, escribe esa contraseña
- Origen permitido: `http://localhost:4200`
- Carpeta de archivos: `C:\xampp\htdocs\backend\v2\uploads`

Si cambiaste la contraseña de MySQL, actualiza también `backend/config/config.php` en la carpeta del servidor, no solo el archivo del proyecto.

Comprueba la conexión abriendo `http://localhost/backend/v2/api/health`. Debe responder `database: connected`.

## 5. Crear todos los perfiles iniciales

En phpMyAdmin, selecciona la base contrataciones_camins, abre Importar y carga seed-usuarios-iniciales.sql. Crea siete perfiles; si un nombre de usuario ya existe, lo deja sin cambios. Después actualiza la pantalla de perfiles.
## 6. Iniciar la aplicación

Abre PowerShell en la carpeta `contratacion` y ejecuta:

```powershell
npm ci
npm start
```

Entra a `http://localhost:4200` y selecciona el perfil para iniciar. En los siguientes usos solo necesitas iniciar Apache y MySQL en XAMPP y ejecutar `npm start`.

## 7. Repetir en otra PC

Copia el proyecto y repite los pasos. Cada instalación usa su propio MySQL local, así que los expedientes de una PC no aparecerán en las otras.

Para conectar este sistema con otro programa, primero hay que definir el nombre de ese programa y qué información se compartirá. La API de este sistema está bajo `http://localhost/backend/v2/api`.

### Si Apache usa el puerto 8080

La app prueba la API en el puerto 80 y luego en el 8080. Si la otra PC todavía usa una copia anterior del frontend, copia el archivo actualizado src/app/controllers/api.service.ts y reinicia 
pm start. Verifica la base visitando http://localhost:8080/backend/v2/api/health; debe responder database: connected.


