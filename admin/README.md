# LegalConecta — base de datos y panel de administración

Este repositorio contiene **solo la parte asignada al administrador**. Los módulos de cliente y abogado los realizan otros integrantes.

## Ya disponible

- Login exclusivo de usuarios `rol='administrador'` y `estado='activo'`.
- Listado de abogados y filtros por estado.
- Aprobar/rechazar abogados; habilitar/deshabilitar cuentas.
- Eliminar abogado (eliminación definitiva, con confirmación); historial de acciones.
- Consulta del estado de documentos (solo metadatos, no descarga).
- Consultas preparadas, hashes de contraseña, protección CSRF, validación de sesión y TLS con certificado CA.

## Requisitos

- PHP 8.0 o superior con `pdo_mysql` y `openssl` habilitados.
- Base de datos `legalconecta` en Aiven con sus diez tablas ya importadas.
- Credenciales de un usuario MySQL **propio** con permisos `SELECT, INSERT, UPDATE, DELETE` en `legalconecta.*`. No usar credenciales de compañeros.
- Certificado CA del servicio Aiven.

## Instalación en Windows

1. Copia `config.example.php` como `config.local.php`.
2. Edita `config.local.php` con host, puerto, base, usuario, contraseña y ruta al certificado CA. Este archivo **no se sube a GitHub**.
3. Guarda el certificado descargado de Aiven en `certificados/ca.pem` (crea la carpeta). No subas certificados privados ni claves.
4. Abre CMD en la raíz de esta carpeta. Si PHP está instalado y en PATH:

   ```bat
   php scripts\verificar_conexion.php
   ```

   Debe decir `Tablas en legalconecta: 10`.
5. Crea tu usuario administrador desde terminal (el correo no debe existir previamente):

   ```bat
   php scripts\crear_admin.php
   ```

   La contraseña escrita **será visible** en el terminal: hazlo en tu computadora privada y cierra la terminal al terminar. No pegues contraseñas en capturas.
6. Inicia un servidor PHP local (no necesitas Apache):

   ```bat
   php -S 127.0.0.1:8000 -t public
   ```

7. Abre `http://127.0.0.1:8000` en Chrome.

Si `php` no es reconocido, prueba con la ruta completa de `php.exe` de tu instalación (por ejemplo la de XAMPP). Si moviste XAMPP y PHP falla por rutas antiguas, será necesario corregir su instalación o usar otra instalación funcional de PHP; no se necesita Apache.

## Trabajo con tus compañeras

- Comparte por GitHub el código y el SQL de estructura, **no** `config.local.php`, credenciales ni certificados privados.
- Tus compañeras deben implementar sus módulos separados y enviar los registros a las tablas existentes.
- En su registro de abogado, deben insertar un usuario `rol='abogado'` y su perfil con `estado_aprobacion='pendiente'`.
- El catálogo público debe mostrar solo abogados `estado_aprobacion='aprobado'` y cuentas `estado='activo'`.
- Los permisos SQL no sustituyen los permisos de la aplicación; no deben conectarse directamente a MySQL desde JavaScript del navegador.

## Precauciones

- **Eliminar** borra permanentemente al abogado, el usuario y datos relacionados por las claves foráneas existentes. Se recomienda usar **Deshabilitar** para suspender una cuenta y conservar el historial.
- Los documentos se listan como metadatos. Para ver archivos privados hay que implementar un endpoint autenticado y almacenamiento seguro.
- El módulo está orientado a desarrollo universitario local. Antes de publicarlo en Internet se necesitan HTTPS, políticas de acceso, control de intentos a nivel de servidor, auditoría y pruebas de seguridad adicionales.
- La base de datos está alojada en un servicio con costos y límites de prueba: revisa su facturación.

## Archivo SQL incluido

`database/legalconecta_aiven_mysql84.sql` contiene el esquema de las 10 tablas y las especialidades iniciales. Ya has importado este esquema a Aiven: **no necesitas ejecutarlo otra vez**. Consérvalo como referencia para GitHub. Si en algún momento se modifica el esquema, versiona las modificaciones mediante archivos de migración en lugar de reinstalar las tablas.
