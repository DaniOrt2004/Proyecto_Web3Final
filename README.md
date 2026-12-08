# LegalConecta

Plataforma web academica que facilita la conexion entre clientes
y profesionales del derecho mediante un directorio de abogados,
publicacion de servicios y gestion de solicitudes juridicas.

## Proyecto

- Materia: Web III
- Modalidad: Proyecto final individual
- Repositorio: https://github.com/DaniOrt2004/Proyecto_Web3Final

## Tecnologias utilizadas

- PHP
- MySQL 8.4
- HTML5
- CSS3
- JavaScript
- PDO
- Aiven Cloud
- Git y GitHub
- Docker
- Apache

## Funcionalidades

### Portal publico

- Directorio de abogados.
- Busqueda y filtros avanzados.
- Perfiles profesionales.
- Consulta de servicios y resenas.
- Registro e inicio de sesion.

### Cliente

- Panel personal.
- Solicitud de servicios juridicos.
- Seguimiento de solicitudes.
- Calificaciones y resenas.
- Notificaciones internas.

### Abogado

- Panel profesional.
- Edicion del perfil.
- Gestion de servicios.
- Gestion de solicitudes recibidas.
- Consulta de resenas.
- Notificaciones internas.

### Administrador

- Panel administrativo independiente.
- Indicadores y graficos estadisticos.
- Aprobacion y rechazo de abogados.
- Habilitacion y deshabilitacion de cuentas.
- Consulta de registros de documentos.
- Historial de acciones administrativas.

## Arquitectura

El sistema utiliza PHP para la logica del servidor,
MySQL para la persistencia de datos y HTML, CSS y
JavaScript para la interfaz.

La base de datos se encuentra alojada en Aiven y
la conexion utiliza PDO mediante SSL/TLS.

## Estructura principal

    public/          Portal publico, cliente y abogado
    admin/public/    Panel administrativo
    admin/app/       Configuracion y funciones del servidor
    admin/scripts/   Utilidades administrativas
    shared/          Autenticacion y funciones compartidas
    database/        Esquema de base de datos
    deploy/          Configuracion de produccion
    router.php       Enrutamiento para desarrollo local
    Dockerfile       Imagen de despliegue

## Base de datos

La base de datos contiene diez tablas:

- usuarios
- clientes
- abogados
- especialidades
- abogado_especialidad
- servicios
- solicitudes
- resenas
- documentos_abogado
- acciones_admin

El esquema se encuentra en:

    database/legalconecta_aiven_mysql84.sql

## APIs

| Metodo | Endpoint | Acceso |
| --- | --- | --- |
| GET | /api-abogados.php | Publico |
| GET | /api-servicios.php | Publico |
| GET | /api-resenas.php?id_abogado=1 | Publico |
| GET | /api-solicitudes.php | Autenticado |
| GET | /api-notificaciones.php | Autenticado |
| GET | /admin/api-estadisticas.php | Administrador |

## Instalacion local

1. Clonar el repositorio.
2. Instalar PHP con las extensiones PDO MySQL y mbstring.
3. Configurar una base de datos MySQL.
4. Importar el esquema SQL.
5. Copiar admin/config.example.php como admin/config.local.php.
6. Configurar las credenciales y el certificado CA.
7. Ejecutar desde la raiz del proyecto:

    php -S 127.0.0.1:8002 -t public router.php

Portal publico:

    http://127.0.0.1:8002/

Panel administrativo:

    http://127.0.0.1:8002/admin/

## Despliegue

El proyecto incluye una configuracion Docker con PHP y Apache.

Las credenciales de produccion deben configurarse mediante
variables de entorno y un certificado CA privado.

Variables requeridas:

- DB_HOST
- DB_PORT
- DB_NAME
- DB_USER
- DB_PASSWORD
- DB_SSL_CA
- LC_FORCE_HTTPS

Consultar el archivo .env.example.

## Seguridad

- Contrasenas almacenadas mediante hashing.
- Consultas preparadas con PDO.
- Proteccion CSRF en formularios.
- Validacion de roles y permisos.
- Regeneracion de identificadores de sesion.
- Cookies HttpOnly y SameSite.
- Conexion cifrada con la base de datos.
- Credenciales excluidas del repositorio.

## Alcance academico

LegalConecta es un prototipo universitario.
Los perfiles y registros de demostracion son ficticios.
No ofrece asesoramiento juridico real ni procesamiento de pagos.

No se deben introducir datos personales o juridicos sensibles.

## Estado

Funcionalidades principales implementadas.
Configuracion preparada para despliegue mediante Docker.