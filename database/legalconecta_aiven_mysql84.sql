-- LegalConecta | Esquema para MySQL 8.4 (Aiven)
-- Adaptado de la exportacion MariaDB 10.4 enviada por el equipo.
-- No contiene contrasenas ni usuarios de ejemplo.
-- No elimina tablas existentes.
-- IMPORTANTE: ejecutar solo en la conexion LegalConecta Nube.
-- La base legalconecta debe existir antes de ejecutar este archivo.

USE `legalconecta`;

-- Tabla usuarios
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id_usuario` INT NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `apellido` varchar(100) NOT NULL,
  `correo` varchar(150) NOT NULL,
  `contrasena` varchar(255) NOT NULL,
  `rol` enum('cliente','abogado','administrador') NOT NULL,
  `estado` enum('activo','inactivo') DEFAULT 'activo',
  `fecha_registro` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_usuario`),
  UNIQUE KEY `correo` (`correo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla clientes
CREATE TABLE IF NOT EXISTS `clientes` (
  `id_cliente` INT NOT NULL AUTO_INCREMENT,
  `id_usuario` INT NOT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `direccion` varchar(200) DEFAULT NULL,
  `fecha_creacion` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_cliente`),
  UNIQUE KEY `id_usuario` (`id_usuario`),
  CONSTRAINT `fk_cliente_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla abogados
CREATE TABLE IF NOT EXISTS `abogados` (
  `id_abogado` INT NOT NULL AUTO_INCREMENT,
  `id_usuario` INT NOT NULL,
  `numero_matricula` varchar(100) NOT NULL,
  `descripcion` TEXT,
  `experiencia_anios` INT DEFAULT 0,
  `telefono_profesional` varchar(20) DEFAULT NULL,
  `ciudad` varchar(100) DEFAULT NULL,
  `estado_aprobacion` enum('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  `fecha_aprobacion` datetime DEFAULT NULL,
  `fecha_registro` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_abogado`),
  UNIQUE KEY `id_usuario` (`id_usuario`),
  CONSTRAINT `fk_abogado_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla especialidades
CREATE TABLE IF NOT EXISTS `especialidades` (
  `id_especialidad` INT NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `descripcion` TEXT,
  `estado` enum('activo','inactivo') NOT NULL DEFAULT 'activo',
  PRIMARY KEY (`id_especialidad`),
  UNIQUE KEY `nombre` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla abogado_especialidad
CREATE TABLE IF NOT EXISTS `abogado_especialidad` (
  `id_abogado` INT NOT NULL,
  `id_especialidad` INT NOT NULL,
  PRIMARY KEY (`id_abogado`,`id_especialidad`),
  KEY `fk_ae_especialidad` (`id_especialidad`),
  CONSTRAINT `fk_ae_abogado` FOREIGN KEY (`id_abogado`) REFERENCES `abogados` (`id_abogado`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_ae_especialidad` FOREIGN KEY (`id_especialidad`) REFERENCES `especialidades` (`id_especialidad`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla servicios
CREATE TABLE IF NOT EXISTS `servicios` (
  `id_servicio` INT NOT NULL AUTO_INCREMENT,
  `id_abogado` INT NOT NULL,
  `titulo` varchar(150) NOT NULL,
  `descripcion` text NOT NULL,
  `precio_referencial` decimal(10,2) DEFAULT NULL,
  `estado` enum('activo','inactivo') NOT NULL DEFAULT 'activo',
  `fecha_publicacion` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_servicio`),
  KEY `fk_servicio_abogado` (`id_abogado`),
  CONSTRAINT `fk_servicio_abogado` FOREIGN KEY (`id_abogado`) REFERENCES `abogados` (`id_abogado`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla solicitudes
CREATE TABLE IF NOT EXISTS `solicitudes` (
  `id_solicitud` INT NOT NULL AUTO_INCREMENT,
  `id_cliente` INT NOT NULL,
  `id_servicio` INT NOT NULL,
  `mensaje` TEXT,
  `estado` enum('pendiente','aceptada','rechazada','finalizada') NOT NULL DEFAULT 'pendiente',
  `fecha_solicitud` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_solicitud`),
  KEY `fk_solicitud_cliente` (`id_cliente`),
  KEY `fk_solicitud_servicio` (`id_servicio`),
  CONSTRAINT `fk_solicitud_cliente` FOREIGN KEY (`id_cliente`) REFERENCES `clientes` (`id_cliente`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_solicitud_servicio` FOREIGN KEY (`id_servicio`) REFERENCES `servicios` (`id_servicio`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla resenas
CREATE TABLE IF NOT EXISTS `resenas` (
  `id_resena` INT NOT NULL AUTO_INCREMENT,
  `id_solicitud` INT NOT NULL,
  `calificacion` TINYINT NOT NULL,
  `comentario` TEXT,
  `fecha_resena` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_resena`),
  UNIQUE KEY `id_solicitud` (`id_solicitud`),
  CONSTRAINT `fk_resena_solicitud` FOREIGN KEY (`id_solicitud`) REFERENCES `solicitudes` (`id_solicitud`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `chk_calificacion` CHECK (`calificacion` between 1 and 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla documentos_abogado
CREATE TABLE IF NOT EXISTS `documentos_abogado` (
  `id_documento` INT NOT NULL AUTO_INCREMENT,
  `id_abogado` INT NOT NULL,
  `tipo_documento` varchar(100) NOT NULL,
  `nombre_archivo` varchar(255) NOT NULL,
  `ruta_archivo` varchar(500) NOT NULL,
  `estado_revision` enum('pendiente','aprobado','rechazado') NOT NULL DEFAULT 'pendiente',
  `fecha_subida` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_documento`),
  KEY `fk_documento_abogado` (`id_abogado`),
  CONSTRAINT `fk_documento_abogado` FOREIGN KEY (`id_abogado`) REFERENCES `abogados` (`id_abogado`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla acciones_admin
CREATE TABLE IF NOT EXISTS `acciones_admin` (
  `id_accion` INT NOT NULL AUTO_INCREMENT,
  `id_administrador` INT NOT NULL,
  `id_abogado` INT DEFAULT NULL,
  `tipo_accion` enum('aprobar','rechazar','habilitar','deshabilitar','eliminar') NOT NULL,
  `descripcion` TEXT,
  `fecha_accion` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_accion`),
  KEY `fk_accion_administrador` (`id_administrador`),
  KEY `fk_accion_abogado` (`id_abogado`),
  CONSTRAINT `fk_accion_abogado` FOREIGN KEY (`id_abogado`) REFERENCES `abogados` (`id_abogado`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_accion_administrador` FOREIGN KEY (`id_administrador`) REFERENCES `usuarios` (`id_usuario`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Las seis especialidades registradas en la base local.
-- INSERT IGNORE evita duplicarlas si se vuelve a ejecutar el script.
INSERT IGNORE INTO `especialidades` (`id_especialidad`, `nombre`, `descripcion`, `estado`) VALUES
(1, 'Derecho Penal', 'Casos y procesos penales', 'activo'),
(2, 'Derecho Civil', 'Contratos, propiedades y asuntos civiles', 'activo'),
(3, 'Derecho Familiar', 'Divorcios y asistencia familiar', 'activo'),
(4, 'Derecho Laboral', 'Contratos y conflictos laborales', 'activo'),
(5, 'Derecho Comercial', 'Asuntos relacionados con empresas', 'activo'),
(6, 'Derecho Administrativo', 'Tramites y procesos administrativos', 'activo');

-- Consultas para comprobar la importacion
SHOW TABLES;
SELECT * FROM `especialidades` ORDER BY `id_especialidad`;
