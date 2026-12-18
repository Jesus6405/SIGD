-- Base de Datos: Sistema Integrado de Gestión Deportiva
-- Autor: Jesús Alfonso Guerrero García
-- Motor: MySQL

CREATE DATABASE IF NOT EXISTS gestion_deportiva_db
CHARACTER SET utf8mb4 
COLLATE utf8mb4_unicode_ci;

USE gestion_deportiva_db;

-- Usuarios y Roles

-- Roles para usuarios del sistema
CREATE TABLE roles_usuario (
    id_rol_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE,          -- Ej: Administrador, Entrenador, Asistente
    descripcion VARCHAR(150) NULL,
    acceso_total BOOLEAN NOT NULL DEFAULT FALSE, -- TRUE: acceso completo (lectura y escritura) a todos los módulos
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL
);

-- Módulos funcionales del sistema (catálogo fijo; la clave se usa en el código para validar permisos)
CREATE TABLE modulos (
    id_modulo INT AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(50) NOT NULL UNIQUE,           -- Ej: representantes, pagos, roles_usuario
    nombre VARCHAR(50) NOT NULL,
    descripcion VARCHAR(150) NULL,
    ruta VARCHAR(100) NOT NULL,                  -- Vista principal del módulo. Ej: index.html, pagos.html
    orden TINYINT NOT NULL DEFAULT 0,            -- Orden de aparición en el menú lateral
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL
);

-- Permisos de cada rol sobre los módulos (N:M). La existencia del registro activo otorga consulta del módulo.
CREATE TABLE rol_modulo (
    id_rol_usuario INT NOT NULL,
    id_modulo INT NOT NULL,
    puede_escribir BOOLEAN NOT NULL DEFAULT FALSE, -- FALSE: solo consulta; TRUE: consulta, registro, edición y borrado
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id_rol_usuario, id_modulo),
    CONSTRAINT fk_rolmod_rol FOREIGN KEY (id_rol_usuario) 
        REFERENCES roles_usuario(id_rol_usuario) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_rolmod_modulo FOREIGN KEY (id_modulo) 
        REFERENCES modulos(id_modulo) ON DELETE CASCADE ON UPDATE CASCADE
);

-- Tablas de parámetros y catálogos

-- Catálogo de monedas soportadas para pagos
CREATE TABLE monedas (
    id_moneda INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(5) NOT NULL UNIQUE,           -- Ej: USD, VES
    nombre VARCHAR(30) NOT NULL,                 -- Ej: Dólar Estadounidense, Bolívar Digital
    simbolo VARCHAR(5) NOT NULL,                 -- Ej: $, Bs.
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL
);

-- Catálogo de conceptos de pago
CREATE TABLE conceptos_pago (
    id_concepto_pago INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE,          -- Ej: Mensualidad, Uniforme, Seguro Médico
    descripcion VARCHAR(150) NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL
);

-- Catálogo de métodos o medios de pago
CREATE TABLE metodos_pago (
    id_metodo_pago INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE,          -- Ej: Efectivo, Transferencia, Pago Móvil, Zelle
    descripcion VARCHAR(150) NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL
);

-- Catálogo de estados de los jugadores
CREATE TABLE estados_jugador (
    id_estado_jugador INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(30) NOT NULL UNIQUE,          -- Ej: Activo, Inactivo, Lesionado, Suspendido
    descripcion VARCHAR(150) NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL
);

-- Catálogo de roles para el cuerpo técnico en cada categoría
CREATE TABLE roles_entrenador (
    id_rol_entrenador INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL UNIQUE,          -- Ej: Director Técnico Principal, Asistente Técnico, Preparador Físico
    descripcion VARCHAR(150) NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL
);

-- Tablas principales de gestión deportiva

-- Categorías deportivas del club
CREATE TABLE categorias (
    id_categoria INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(30) NOT NULL UNIQUE,
    edad_min TINYINT NOT NULL,
    edad_max TINYINT NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL
);

-- Personal técnico / entrenadores contratados
CREATE TABLE entrenadores (
    id_entrenador INT AUTO_INCREMENT PRIMARY KEY,
    nacionalidad ENUM('V', 'E') NOT NULL DEFAULT 'V', -- V: Venezolano, E: Extranjero
    dni VARCHAR(10) NOT NULL,                    -- Solo dígitos, sin puntos ni prefijo. Ej: 20123456
    nombre VARCHAR(50) NOT NULL,
    apellido VARCHAR(50) NOT NULL,
    fecha_contratacion DATE NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT uq_entrenador_dni UNIQUE (nacionalidad, dni)
);

-- Cuentas de usuario para acceso al sistema
CREATE TABLE usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    id_rol_usuario INT NOT NULL,
    id_entrenador INT NULL UNIQUE,               -- Vinculación opcional 1:1 con un entrenador
    usuario VARCHAR(50) NOT NULL UNIQUE,
    clave VARCHAR(255) NOT NULL,
    nombre VARCHAR(50) NOT NULL,
    apellido VARCHAR(50) NOT NULL,
    email VARCHAR(100) NOT NULL UNIQUE,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_usuario_rol FOREIGN KEY (id_rol_usuario) 
        REFERENCES roles_usuario(id_rol_usuario) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_usuario_entrenador FOREIGN KEY (id_entrenador) 
        REFERENCES entrenadores(id_entrenador) ON DELETE SET NULL ON UPDATE CASCADE
);

-- Teléfonos de entrenadores (1:N)
CREATE TABLE telefonos_entrenador (
    id_telefono_entrenador INT AUTO_INCREMENT PRIMARY KEY,
    id_entrenador INT NOT NULL,
    codigo_area CHAR(4) NOT NULL,                -- Ej: 0414, 0424, 0212
    numero CHAR(7) NOT NULL,                     -- Solo dígitos. Ej: 1234567
    tipo VARCHAR(30) NULL,                      -- Ej: Móvil, Personal, Emergencia
    es_principal BOOLEAN NOT NULL DEFAULT FALSE,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_telent_entrenador FOREIGN KEY (id_entrenador) 
        REFERENCES entrenadores(id_entrenador) ON DELETE CASCADE ON UPDATE CASCADE
);

-- Correos electrónicos de entrenadores (1:N)
CREATE TABLE emails_entrenador (
    id_email_entrenador INT AUTO_INCREMENT PRIMARY KEY,
    id_entrenador INT NOT NULL,
    email VARCHAR(100) NOT NULL,
    tipo VARCHAR(30) NULL,                      -- Ej: Personal, Institucional, Alternativo
    es_principal BOOLEAN NOT NULL DEFAULT FALSE,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_eml_entrenador FOREIGN KEY (id_entrenador) 
        REFERENCES entrenadores(id_entrenador) ON DELETE CASCADE ON UPDATE CASCADE
);

-- Asignación de entrenadores a categorías con su respectivo rol (N:M parametrizada)
CREATE TABLE categoria_entrenador (
    id_categoria INT NOT NULL,
    id_entrenador INT NOT NULL,
    id_rol_entrenador INT NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id_categoria, id_entrenador, id_rol_entrenador),
    CONSTRAINT fk_catent_categoria FOREIGN KEY (id_categoria) 
        REFERENCES categorias(id_categoria) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_catent_entrenador FOREIGN KEY (id_entrenador) 
        REFERENCES entrenadores(id_entrenador) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_catent_rol FOREIGN KEY (id_rol_entrenador) 
        REFERENCES roles_entrenador(id_rol_entrenador) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- Representantes legales o tutores
CREATE TABLE representantes (
    id_representante INT AUTO_INCREMENT PRIMARY KEY,
    nacionalidad ENUM('V', 'E') NOT NULL DEFAULT 'V', -- V: Venezolano, E: Extranjero
    dni VARCHAR(10) NOT NULL,                    -- Solo dígitos, sin puntos ni prefijo. Ej: 20123456
    nombre VARCHAR(50) NOT NULL,
    apellido VARCHAR(50) NOT NULL,
    direccion VARCHAR(255) NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT uq_representante_dni UNIQUE (nacionalidad, dni)
);

-- Teléfonos de representantes (1:N)
CREATE TABLE telefonos_representante (
    id_telefono_representante INT AUTO_INCREMENT PRIMARY KEY,
    id_representante INT NOT NULL,
    codigo_area CHAR(4) NOT NULL,                -- Ej: 0414, 0424, 0212
    numero CHAR(7) NOT NULL,                     -- Solo dígitos. Ej: 1234567
    tipo VARCHAR(30) NULL,                      -- Ej: Móvil, Habitación, Trabajo, Emergencia
    es_principal BOOLEAN NOT NULL DEFAULT FALSE,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_telrep_representante FOREIGN KEY (id_representante) 
        REFERENCES representantes(id_representante) ON DELETE CASCADE ON UPDATE CASCADE
);

-- Correos electrónicos de representantes (1:N)
CREATE TABLE emails_representante (
    id_email_representante INT AUTO_INCREMENT PRIMARY KEY,
    id_representante INT NOT NULL,
    email VARCHAR(100) NOT NULL,
    tipo VARCHAR(30) NULL,                      -- Ej: Personal, Trabajo, Alternativo
    es_principal BOOLEAN NOT NULL DEFAULT FALSE,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_eml_representante FOREIGN KEY (id_representante) 
        REFERENCES representantes(id_representante) ON DELETE CASCADE ON UPDATE CASCADE
);

-- Jugadores inscritos en el club
CREATE TABLE jugadores (
    id_jugador INT AUTO_INCREMENT PRIMARY KEY,
    id_representante INT NOT NULL,
    id_categoria INT NOT NULL,
    id_estado_jugador INT NOT NULL,
    nacionalidad ENUM('V', 'E') NULL,            -- NULL si el jugador aún no posee cédula
    dni VARCHAR(10) NULL,                        -- Solo dígitos, sin puntos ni prefijo
    nombre VARCHAR(50) NOT NULL,
    apellido VARCHAR(50) NOT NULL,
    fecha_nacimiento DATE NOT NULL,
    fecha_ingreso DATE NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT uq_jugador_dni UNIQUE (nacionalidad, dni),
    CONSTRAINT fk_jugador_representante FOREIGN KEY (id_representante) 
        REFERENCES representantes(id_representante) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_jugador_categoria FOREIGN KEY (id_categoria) 
        REFERENCES categorias(id_categoria) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_jugador_estado FOREIGN KEY (id_estado_jugador) 
        REFERENCES estados_jugador(id_estado_jugador) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- Inventario de material deportivo y estado de conservación
CREATE TABLE material_deportivo (
    id_material INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(50) NOT NULL,
    descripcion VARCHAR(150) NULL,
    cantidad_buen_estado INT NOT NULL DEFAULT 0,
    cantidad_reemplazar INT NOT NULL DEFAULT 0,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL
);

-- Registro de pagos, mensualidades y cuotas multimoneda
CREATE TABLE pagos (
    id_pago INT AUTO_INCREMENT PRIMARY KEY,
    id_jugador INT NOT NULL,
    id_concepto_pago INT NOT NULL,
    id_moneda INT NOT NULL,
    id_metodo_pago INT NOT NULL,
    monto DECIMAL(10, 2) NOT NULL,
    tasa_cambio DECIMAL(10, 4) NULL,
    numero_cuota TINYINT NOT NULL DEFAULT 1,
    total_cuotas TINYINT NOT NULL DEFAULT 1,
    referencia VARCHAR(50) NULL,
    fecha_pago DATETIME DEFAULT CURRENT_TIMESTAMP,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    modificado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP NOT NULL,
    borrado_en TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_pago_jugador FOREIGN KEY (id_jugador) 
        REFERENCES jugadores(id_jugador) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pago_concepto FOREIGN KEY (id_concepto_pago) 
        REFERENCES conceptos_pago(id_concepto_pago) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pago_moneda FOREIGN KEY (id_moneda) 
        REFERENCES monedas(id_moneda) ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_pago_metodo FOREIGN KEY (id_metodo_pago) 
        REFERENCES metodos_pago(id_metodo_pago) ON DELETE RESTRICT ON UPDATE CASCADE
);

-- Tablas de logs

-- Logs de accesos y sesiones de usuario (Login / Logout / Intentos fallidos)
CREATE TABLE logs_acceso (
    id_log_acceso BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NULL,                         -- NULL si el intento falló con usuario inexistente
    usuario_intentado VARCHAR(50) NOT NULL,      -- Nombre de usuario ingresado en el login
    evento VARCHAR(30) NOT NULL,                 -- Ej: LOGIN_EXITOSO, LOGIN_FALLIDO, LOGOUT
    ip VARCHAR(45) NOT NULL,                     -- Soporte IPv4 e IPv6
    user_agent VARCHAR(255) NULL,                -- Información del navegador / cliente HTTP
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT fk_logacc_usuario FOREIGN KEY (id_usuario) 
        REFERENCES usuarios(id_usuario) ON DELETE SET NULL ON UPDATE CASCADE
);

-- Logs de operaciones (qué registro se modificó y cuándo)
CREATE TABLE logs_auditoria (
    id_log_auditoria BIGINT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT NULL,                         -- Usuario que ejecutó la acción
    tabla_afectada VARCHAR(50) NOT NULL,         -- Tabla modificada (ej. pagos, jugadores)
    id_registro_afectado INT NOT NULL,           -- Clave primaria del registro intervenido
    operacion VARCHAR(30) NOT NULL,              -- INSERT, UPDATE, SOFT_DELETE
    ip VARCHAR(45) NULL,                         -- IP del cliente
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT fk_logaud_usuario FOREIGN KEY (id_usuario) 
        REFERENCES usuarios(id_usuario) ON DELETE SET NULL ON UPDATE CASCADE
);

-- Triggers y procedimientos de sincronización (usuarios <-> entrenadores)

DELIMITER //

DROP PROCEDURE IF EXISTS sp_sincronizar_entrenador_desde_usuario //
CREATE PROCEDURE sp_sincronizar_entrenador_desde_usuario(
    IN p_id_entrenador INT,
    IN p_nombre VARCHAR(50),
    IN p_apellido VARCHAR(50),
    IN p_email VARCHAR(100)
)
BEGIN
    DECLARE v_entrenador_activo TINYINT(1) DEFAULT 0;
    DECLARE v_id_email_existente INT DEFAULT NULL;
    DECLARE v_es_principal_existente TINYINT(1) DEFAULT 0;
    DECLARE v_hay_principal TINYINT(1) DEFAULT 0;
    DECLARE CONTINUE HANDLER FOR NOT FOUND BEGIN END;

    IF p_id_entrenador IS NOT NULL
        AND (@sigd_sync_origen IS NULL OR @sigd_sync_origen <> 'entrenador') THEN

        SELECT COUNT(*)
          INTO v_entrenador_activo
        FROM entrenadores
        WHERE id_entrenador = p_id_entrenador
          AND borrado_en IS NULL;

        IF v_entrenador_activo > 0 THEN
            UPDATE entrenadores
            SET nombre = p_nombre,
                apellido = p_apellido
            WHERE id_entrenador = p_id_entrenador
              AND borrado_en IS NULL
              AND (
                  NOT (nombre <=> p_nombre)
                  OR NOT (apellido <=> p_apellido)
              );

            IF p_email IS NOT NULL AND TRIM(p_email) <> '' THEN
                SELECT id_email_entrenador, es_principal
                  INTO v_id_email_existente, v_es_principal_existente
                FROM emails_entrenador
                WHERE id_entrenador = p_id_entrenador
                  AND borrado_en IS NULL
                  AND LOWER(email) = LOWER(p_email)
                ORDER BY es_principal DESC, id_email_entrenador ASC
                LIMIT 1;

                IF v_id_email_existente IS NOT NULL THEN
                    UPDATE emails_entrenador
                    SET es_principal = 0
                    WHERE id_entrenador = p_id_entrenador
                      AND borrado_en IS NULL
                      AND id_email_entrenador <> v_id_email_existente
                      AND es_principal = 1;

                    IF v_es_principal_existente = 0 THEN
                        UPDATE emails_entrenador
                        SET es_principal = 1
                        WHERE id_email_entrenador = v_id_email_existente;
                    END IF;
                ELSE
                    SELECT COUNT(*)
                      INTO v_hay_principal
                    FROM emails_entrenador
                    WHERE id_entrenador = p_id_entrenador
                      AND borrado_en IS NULL
                      AND es_principal = 1;

                    IF v_hay_principal > 0 THEN
                        UPDATE emails_entrenador
                        SET borrado_en = NOW(),
                            es_principal = 0
                        WHERE id_entrenador = p_id_entrenador
                          AND borrado_en IS NULL
                          AND es_principal = 1;
                    END IF;

                    INSERT INTO emails_entrenador (id_entrenador, email, tipo, es_principal)
                    VALUES (p_id_entrenador, p_email, 'Personal', 1);
                END IF;
            END IF;
        END IF;
    END IF;
END //

DROP TRIGGER IF EXISTS trg_usuarios_after_insert_sync_entrenador //
CREATE TRIGGER trg_usuarios_after_insert_sync_entrenador
AFTER INSERT ON usuarios
FOR EACH ROW
BEGIN
    IF NEW.id_entrenador IS NOT NULL
        AND NEW.borrado_en IS NULL
        AND (@sigd_sync_origen IS NULL OR @sigd_sync_origen <> 'entrenador') THEN
        CALL sp_sincronizar_entrenador_desde_usuario(
            NEW.id_entrenador,
            NEW.nombre,
            NEW.apellido,
            NEW.email
        );
    END IF;
END //

DROP TRIGGER IF EXISTS trg_usuarios_after_update_sync_entrenador //
CREATE TRIGGER trg_usuarios_after_update_sync_entrenador
AFTER UPDATE ON usuarios
FOR EACH ROW
BEGIN
    IF NEW.id_entrenador IS NOT NULL
        AND NEW.borrado_en IS NULL
        AND (@sigd_sync_origen IS NULL OR @sigd_sync_origen <> 'entrenador')
        AND (
            NOT (NEW.id_entrenador <=> OLD.id_entrenador)
            OR NOT (NEW.nombre <=> OLD.nombre)
            OR NOT (NEW.apellido <=> OLD.apellido)
            OR NOT (NEW.email <=> OLD.email)
            OR OLD.borrado_en IS NOT NULL
        ) THEN
        CALL sp_sincronizar_entrenador_desde_usuario(
            NEW.id_entrenador,
            NEW.nombre,
            NEW.apellido,
            NEW.email
        );
    END IF;
END //

DROP PROCEDURE IF EXISTS sp_sincronizar_usuario_desde_entrenador //
CREATE PROCEDURE sp_sincronizar_usuario_desde_entrenador(IN p_id_entrenador INT)
BEGIN
    DECLARE v_nombre VARCHAR(50);
    DECLARE v_apellido VARCHAR(50);
    DECLARE v_email_principal VARCHAR(100) DEFAULT NULL;
    DECLARE v_encontrado TINYINT(1) DEFAULT 0;
    DECLARE v_origen_previo VARCHAR(30) DEFAULT NULL;
    DECLARE CONTINUE HANDLER FOR NOT FOUND BEGIN END;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        SET @sigd_sync_origen = v_origen_previo;
        RESIGNAL;
    END;

    SELECT 1, nombre, apellido
      INTO v_encontrado, v_nombre, v_apellido
    FROM entrenadores
    WHERE id_entrenador = p_id_entrenador
      AND borrado_en IS NULL
    LIMIT 1;

    IF v_encontrado = 1 THEN
        SELECT email
          INTO v_email_principal
        FROM emails_entrenador
        WHERE id_entrenador = p_id_entrenador
          AND borrado_en IS NULL
        ORDER BY es_principal DESC, id_email_entrenador ASC
        LIMIT 1;

        SET v_origen_previo = @sigd_sync_origen;
        SET @sigd_sync_origen = 'entrenador';

        UPDATE usuarios
        SET nombre = v_nombre,
            apellido = v_apellido,
            email = COALESCE(v_email_principal, email)
        WHERE id_entrenador = p_id_entrenador
          AND borrado_en IS NULL
          AND (
              NOT (nombre <=> v_nombre)
              OR NOT (apellido <=> v_apellido)
              OR (v_email_principal IS NOT NULL AND NOT (email <=> v_email_principal))
          );

        SET @sigd_sync_origen = v_origen_previo;
    END IF;
END //

-- Funciones almacenadas para métricas simples del dashboard inicial

DROP FUNCTION IF EXISTS fn_contar_jugadores_total //
CREATE FUNCTION fn_contar_jugadores_total()
RETURNS INT
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    SELECT COUNT(*) INTO v_total
    FROM jugadores
    WHERE borrado_en IS NULL;
    RETURN COALESCE(v_total, 0);
END //

DROP FUNCTION IF EXISTS fn_contar_jugadores_activos //
CREATE FUNCTION fn_contar_jugadores_activos()
RETURNS INT
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    SELECT COUNT(*) INTO v_total
    FROM jugadores j
    INNER JOIN estados_jugador e ON j.id_estado_jugador = e.id_estado_jugador
    WHERE j.borrado_en IS NULL
      AND e.borrado_en IS NULL
      AND LOWER(e.nombre) = 'activo';
    RETURN COALESCE(v_total, 0);
END //

DROP FUNCTION IF EXISTS fn_contar_representantes //
CREATE FUNCTION fn_contar_representantes()
RETURNS INT
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    SELECT COUNT(*) INTO v_total
    FROM representantes
    WHERE borrado_en IS NULL;
    RETURN COALESCE(v_total, 0);
END //

DROP FUNCTION IF EXISTS fn_contar_entrenadores //
CREATE FUNCTION fn_contar_entrenadores()
RETURNS INT
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    SELECT COUNT(*) INTO v_total
    FROM entrenadores
    WHERE borrado_en IS NULL;
    RETURN COALESCE(v_total, 0);
END //

DROP FUNCTION IF EXISTS fn_contar_categorias //
CREATE FUNCTION fn_contar_categorias()
RETURNS INT
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    SELECT COUNT(*) INTO v_total
    FROM categorias
    WHERE borrado_en IS NULL;
    RETURN COALESCE(v_total, 0);
END //

DROP FUNCTION IF EXISTS fn_contar_material_buen_estado //
CREATE FUNCTION fn_contar_material_buen_estado()
RETURNS INT
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    SELECT COALESCE(SUM(cantidad_buen_estado), 0) INTO v_total
    FROM material_deportivo
    WHERE borrado_en IS NULL;
    RETURN COALESCE(v_total, 0);
END //

DROP FUNCTION IF EXISTS fn_contar_material_reemplazar //
CREATE FUNCTION fn_contar_material_reemplazar()
RETURNS INT
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    SELECT COALESCE(SUM(cantidad_reemplazar), 0) INTO v_total
    FROM material_deportivo
    WHERE borrado_en IS NULL;
    RETURN COALESCE(v_total, 0);
END //

DROP FUNCTION IF EXISTS fn_contar_pagos_mes //
CREATE FUNCTION fn_contar_pagos_mes(p_mes INT, p_anio INT)
RETURNS INT
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    DECLARE v_inicio DATETIME;
    DECLARE v_fin DATETIME;

    SET v_inicio = STR_TO_DATE(CONCAT(p_anio, '-', LPAD(p_mes, 2, '0'), '-01 00:00:00'), '%Y-%m-%d %H:%i:%s');
    SET v_fin = DATE_ADD(v_inicio, INTERVAL 1 MONTH);

    SELECT COUNT(*) INTO v_total
    FROM pagos
    WHERE borrado_en IS NULL
      AND fecha_pago >= v_inicio
      AND fecha_pago < v_fin;

    RETURN COALESCE(v_total, 0);
END //

DROP FUNCTION IF EXISTS fn_total_recaudado_mes_moneda //
CREATE FUNCTION fn_total_recaudado_mes_moneda(p_mes INT, p_anio INT, p_id_moneda INT)
RETURNS DECIMAL(12, 2)
READS SQL DATA
BEGIN
    DECLARE v_total DECIMAL(12, 2) DEFAULT 0.00;
    DECLARE v_inicio DATETIME;
    DECLARE v_fin DATETIME;

    SET v_inicio = STR_TO_DATE(CONCAT(p_anio, '-', LPAD(p_mes, 2, '0'), '-01 00:00:00'), '%Y-%m-%d %H:%i:%s');
    SET v_fin = DATE_ADD(v_inicio, INTERVAL 1 MONTH);

    SELECT COALESCE(SUM(monto), 0.00) INTO v_total
    FROM pagos
    WHERE borrado_en IS NULL
      AND id_moneda = p_id_moneda
      AND fecha_pago >= v_inicio
      AND fecha_pago < v_fin;

    RETURN COALESCE(v_total, 0.00);
END //

DROP FUNCTION IF EXISTS fn_contar_usuarios //
CREATE FUNCTION fn_contar_usuarios()
RETURNS INT
READS SQL DATA
BEGIN
    DECLARE v_total INT DEFAULT 0;
    SELECT COUNT(*) INTO v_total
    FROM usuarios
    WHERE borrado_en IS NULL;
    RETURN COALESCE(v_total, 0);
END //

DELIMITER ;

-- Vistas resumen para las tablas del dashboard inicial

CREATE OR REPLACE VIEW vw_dashboard_ultimos_pagos AS
SELECT p.id_pago,
       p.monto,
       p.fecha_pago,
       CONCAT(j.nombre, ' ', j.apellido) AS jugador_nombre,
       cp.nombre AS concepto_nombre,
       m.codigo AS moneda_codigo,
       m.simbolo AS moneda_simbolo
FROM pagos p
LEFT JOIN jugadores j ON p.id_jugador = j.id_jugador AND j.borrado_en IS NULL
LEFT JOIN conceptos_pago cp ON p.id_concepto_pago = cp.id_concepto_pago AND cp.borrado_en IS NULL
LEFT JOIN monedas m ON p.id_moneda = m.id_moneda AND m.borrado_en IS NULL
WHERE p.borrado_en IS NULL
ORDER BY p.fecha_pago DESC, p.id_pago DESC
LIMIT 5;

CREATE OR REPLACE VIEW vw_dashboard_resumen_categorias AS
SELECT c.id_categoria,
       c.nombre,
       c.edad_min,
       c.edad_max,
       COUNT(j.id_jugador) AS total_jugadores
FROM categorias c
LEFT JOIN jugadores j ON j.id_categoria = c.id_categoria AND j.borrado_en IS NULL
WHERE c.borrado_en IS NULL
GROUP BY c.id_categoria, c.nombre, c.edad_min, c.edad_max
ORDER BY c.edad_min ASC, c.edad_max ASC, c.nombre ASC
LIMIT 6;

-- Datos iniciales

INSERT INTO roles_usuario (nombre, descripcion, acceso_total) VALUES
('Administrador', 'Acceso total a la configuración, registros financieros e inventario', TRUE),
('Entrenador', 'Acceso a la consulta de plantillas deportivas y reporte de inventario', FALSE),
('Asistente', 'Registro de cobranzas y actualización de datos de jugadores', FALSE);

INSERT INTO modulos (clave, nombre, descripcion, ruta, orden) VALUES
('representantes', 'Representantes', 'Representantes legales y sus datos de contacto', 'representantes.html', 1),
('jugadores', 'Jugadores', 'Jugadores inscritos, categoría y estado', 'jugadores.html', 2),
('entrenadores', 'Entrenadores', 'Personal técnico y sus datos de contacto', 'entrenadores.html', 3),
('categorias', 'Categorías', 'Categorías deportivas y asignación del cuerpo técnico', 'categorias.html', 4),
('material_deportivo', 'Material Deportivo', 'Inventario y estado del material deportivo', 'material_deportivo.html', 5),
('pagos', 'Pagos', 'Cobranzas, mensualidades y planes de cuotas', 'pagos.html', 6),
('usuarios', 'Usuarios', 'Cuentas de acceso al sistema', 'usuarios.html', 7),
('roles_usuario', 'Roles', 'Roles de usuario y sus permisos por módulo', 'roles.html', 8),
('catalogos', 'Catálogos', 'Monedas, conceptos y métodos de pago, estados de jugador y roles de entrenador', 'catalogos.html', 9),
('logs', 'Logs', 'Registro de auditoría de operaciones e historial de accesos', 'logs.html', 10);

-- Permisos iniciales por módulo (Administrador posee acceso_total = TRUE)
INSERT INTO rol_modulo (id_rol_usuario, id_modulo, puede_escribir)
SELECT r.id_rol_usuario, m.id_modulo, FALSE
FROM roles_usuario r
INNER JOIN modulos m ON m.clave IN ('representantes', 'jugadores', 'entrenadores', 'categorias', 'material_deportivo')
WHERE r.nombre = 'Entrenador';

INSERT INTO rol_modulo (id_rol_usuario, id_modulo, puede_escribir)
SELECT r.id_rol_usuario, m.id_modulo, m.clave IN ('representantes', 'jugadores', 'pagos')
FROM roles_usuario r
INNER JOIN modulos m ON m.clave IN ('representantes', 'jugadores', 'entrenadores', 'categorias', 'material_deportivo', 'pagos')
WHERE r.nombre = 'Asistente';

-- Usuario administrador por defecto
INSERT INTO usuarios (id_rol_usuario, id_entrenador, usuario, clave, nombre, apellido, email) VALUES
(1, NULL, 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrador', 'Principal', 'admin@clubdeportivo.com');

INSERT INTO monedas (codigo, nombre, simbolo) VALUES
('USD', 'Dólar Estadounidense', '$'),
('VES', 'Bolívar Digital', 'Bs.');

INSERT INTO conceptos_pago (nombre, descripcion) VALUES
('Mensualidad', 'Cuota regular mensual de entrenamiento'),
('Uniforme', 'Kit de entrenamiento y uniforme oficial'),
('Seguro', 'Póliza colectiva contra accidentes deportivos');

INSERT INTO metodos_pago (nombre, descripcion) VALUES
('Efectivo', 'Pago presencial en moneda física'),
('Transferencia', 'Transferencia bancaria nacional o internacional'),
('Pago Movil', 'Pago interbancario instantáneo'),
('Zelle', 'Transferencia digital en dólares');

INSERT INTO estados_jugador (nombre, descripcion) VALUES
('Activo', 'Jugador habilitado para entrenar y jugar partidos'),
('Inactivo', 'Jugador temporalmente desincorporado'),
('Lesionado', 'En proceso de recuperación física');

INSERT INTO roles_entrenador (nombre, descripcion) VALUES
('Principal', 'Director técnico responsable de la categoría'),
('Asistente', 'Segundo entrenador o asistente técnico'),
('Preparador Físico', 'Responsable del acondicionamiento físico');
