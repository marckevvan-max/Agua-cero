-- SIMCRA · Agua-cero · Base de datos para MySQL / MariaDB (phpMyAdmin)
-- Importar desde phpMyAdmin > Importar (a nivel de servidor). Crea la base "simcra".

CREATE DATABASE IF NOT EXISTS simcra CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE simcra;

CREATE TABLE IF NOT EXISTS usuarios (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  usuario    VARCHAR(60)  NOT NULL UNIQUE,
  nombre     VARCHAR(80)  NOT NULL,
  rol        VARCHAR(20)  NOT NULL DEFAULT 'adm',
  clave_hash VARCHAR(255) NOT NULL,
  tema       ENUM('auto','light','dark') NOT NULL DEFAULT 'light',
  creado     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS config (
  clave VARCHAR(50)  PRIMARY KEY,
  valor VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cisternas (
  id        INT AUTO_INCREMENT PRIMARY KEY,
  nombre    VARCHAR(60) NOT NULL,
  capacidad INT NOT NULL,
  nivel     TINYINT UNSIGNED NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS consumos (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  fecha         DATE NOT NULL,
  cisterna_id   INT NOT NULL,
  lectura_ini   INT NOT NULL,
  lectura_fin   INT NOT NULL,
  litros        INT NOT NULL,
  observaciones VARCHAR(200) NOT NULL DEFAULT '',
  usuario_id    INT NULL,
  creado        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_consumos_fecha (fecha),
  FOREIGN KEY (cisterna_id) REFERENCES cisternas(id),
  FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fugas (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  ubicacion      VARCHAR(60)  NOT NULL,
  tipo           VARCHAR(80)  NOT NULL,
  descripcion    VARCHAR(300) NOT NULL DEFAULT '',
  prioridad      ENUM('Alta','Media','Baja') NOT NULL,
  estado         ENUM('Pendiente','En atención','Resuelta') NOT NULL DEFAULT 'Pendiente',
  foto           VARCHAR(60) NULL,
  usuario_id     INT NULL,
  fecha_reporte  VARCHAR(20) NOT NULL,
  fecha_atencion VARCHAR(20) NULL,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS fugas_historial (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  fuga_id         INT NOT NULL,
  estado_anterior VARCHAR(20) NULL,
  estado_nuevo    VARCHAR(20) NOT NULL,
  usuario_id      INT NULL,
  fecha           VARCHAR(20) NOT NULL,
  INDEX idx_historial_fuga (fuga_id),
  FOREIGN KEY (fuga_id)    REFERENCES fugas(id) ON DELETE CASCADE,
  FOREIGN KEY (usuario_id) REFERENCES usuarios(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS intentos_login (
  ip              VARCHAR(45) PRIMARY KEY,
  intentos        INT NOT NULL DEFAULT 0,
  bloqueado_hasta INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

INSERT INTO config (clave, valor) VALUES ('meta', '10');
INSERT INTO cisternas (nombre, capacidad, nivel) VALUES ('Cisterna 1', 30000, 62), ('Cisterna 2', 20000, 22);
INSERT INTO usuarios (usuario, nombre, rol, clave_hash) VALUES
  ('Evann',  'Evann',  'adm', '$6$rounds=100000$SmWQNKQCoApkbmHv$7dpm0k3w7KiNOw3cS8rT8lMGVxzSXELEGOmzvF5SGsuD.u8M8.iQZAK8VKZCVXTJFVmvKSfZkV4UXty7XEX0a1'),
  ('Julian', 'Julian', 'adm', '$6$rounds=100000$kFytOTm3Ut90f5w7$xpESR1wH5amrZNhgat9RGP1RoRg7a5RM/OJweptfqAhKHQTbFMoBdq7KnaaTzeDA2fsZszobWe0s2uWtAdDKi.');
