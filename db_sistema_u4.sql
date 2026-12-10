CREATE DATABASE IF NOT EXISTS db_sistema_u4
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE db_sistema_u4;

CREATE TABLE IF NOT EXISTS servicios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(120) NOT NULL,
  descripcion VARCHAR(1000) NOT NULL DEFAULT '',
  precio DECIMAL(10, 2) UNSIGNED NOT NULL,
  duracion_minutos SMALLINT UNSIGNED NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_servicios_precio CHECK (precio >= 0),
  CONSTRAINT chk_servicios_duracion CHECK (duracion_minutos BETWEEN 1 AND 1440),
  CONSTRAINT chk_servicios_activo CHECK (activo IN (0, 1)),
  INDEX idx_servicios_activo_nombre (activo, nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(100) NOT NULL,
  fecha_nacimiento DATE NOT NULL,
  telefono CHAR(10) NOT NULL,
  correo VARCHAR(254) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  terminos_aceptados_en TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_usuarios_correo (correo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS productos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(120) NOT NULL,
  descripcion VARCHAR(1000) NOT NULL DEFAULT '',
  precio DECIMAL(10, 2) UNSIGNED NOT NULL,
  stock INT UNSIGNED NOT NULL DEFAULT 0,
  fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT chk_productos_precio CHECK (precio >= 0),
  INDEX idx_productos_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS barberos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  nombre VARCHAR(100) NOT NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (id),
  CONSTRAINT chk_barberos_activo CHECK (activo IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS horarios_barberos (
  barbero_id INT UNSIGNED NOT NULL,
  dia_semana TINYINT UNSIGNED NOT NULL,
  hora_inicio TIME NOT NULL,
  hora_fin TIME NOT NULL,
  PRIMARY KEY (barbero_id, dia_semana),
  CONSTRAINT fk_horarios_barberos_barbero FOREIGN KEY (barbero_id) REFERENCES barberos (id),
  CONSTRAINT chk_horarios_barberos_dia CHECK (dia_semana BETWEEN 1 AND 7),
  CONSTRAINT chk_horarios_barberos_horas CHECK (hora_inicio < hora_fin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bloqueos_barberos (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  barbero_id INT UNSIGNED NOT NULL,
  fecha DATE NOT NULL,
  motivo VARCHAR(200) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  UNIQUE KEY uq_bloqueos_barbero_fecha (barbero_id, fecha),
  CONSTRAINT fk_bloqueos_barberos_barbero FOREIGN KEY (barbero_id) REFERENCES barberos (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS citas (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  usuario_id INT UNSIGNED NOT NULL,
  servicio_id INT UNSIGNED NULL,
  barbero_id INT UNSIGNED NOT NULL,
  inicio DATETIME NOT NULL,
  fin DATETIME NOT NULL,
  servicio_nombre VARCHAR(120) NOT NULL,
  servicio_precio DECIMAL(10, 2) UNSIGNED NOT NULL,
  servicio_duracion SMALLINT UNSIGNED NOT NULL,
  estado ENUM('confirmada', 'completada', 'cancelada', 'no_asistio') NOT NULL DEFAULT 'confirmada',
  fecha_creacion TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_citas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id),
  CONSTRAINT fk_citas_servicio FOREIGN KEY (servicio_id) REFERENCES servicios (id) ON DELETE SET NULL,
  CONSTRAINT fk_citas_barbero FOREIGN KEY (barbero_id) REFERENCES barberos (id),
  CONSTRAINT chk_citas_intervalo CHECK (inicio < fin),
  INDEX idx_citas_agenda (barbero_id, inicio, estado),
  INDEX idx_citas_cliente (usuario_id, inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
