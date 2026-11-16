-- ════════════════════════════════════════════════════════════
-- ZENIT · Entrega 2 (ranking, panel admin, recuperar contraseña, crear pregunta)
-- Para una base que YA está funcionando (XAMPP o InfinityFree):
--   phpMyAdmin → entrá a tu base → Importar → este archivo.
--
-- ¡OJO! BORRA TODAS LAS CUENTAS (y con ellas partidas, estadísticas,
-- historial y reportes). Las 320 preguntas NO se tocan.
-- Después deja una sola cuenta: el administrador (datos abajo).
-- Importalo UNA vez en cada base, antes o junto con el código nuevo.
-- ════════════════════════════════════════════════════════════

-- ── 1. Tabla de historial (por si no se importó historial_preguntas.sql) ──
CREATE TABLE IF NOT EXISTS pregunta_vista (
    usuario_id  INT NOT NULL,
    pregunta_id INT NOT NULL,
    orden       BIGINT NOT NULL DEFAULT 0,
    vista       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (usuario_id, pregunta_id),
    FOREIGN KEY (usuario_id)  REFERENCES usuario(id)  ON DELETE CASCADE,
    FOREIGN KEY (pregunta_id) REFERENCES pregunta(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 2. Tablas nuevas ──
-- ── Cada respuesta dada en el juego (estadísticas por pregunta y actividad del Panel) ──
CREATE TABLE IF NOT EXISTS respuesta (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    partida_id      INT NULL,
    usuario_id      INT NOT NULL,
    pregunta_id     INT NOT NULL,
    correcta        TINYINT(1) NOT NULL,
    fuera_de_tiempo TINYINT(1) NOT NULL DEFAULT 0,
    creada          TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_respuesta_pregunta (pregunta_id),
    INDEX idx_respuesta_creada (creada),
    FOREIGN KEY (partida_id)  REFERENCES partida(id)  ON DELETE CASCADE,
    FOREIGN KEY (usuario_id)  REFERENCES usuario(id)  ON DELETE CASCADE,
    FOREIGN KEY (pregunta_id) REFERENCES pregunta(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Preguntas propuestas por los jugadores ("Crear pregunta") ──
-- El admin las revisa en el Panel → Propuestas; al aprobarla se copia a pregunta/opcion.
CREATE TABLE IF NOT EXISTS pregunta_sugerida (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    usuario_id    INT NOT NULL,
    categoria_id  INT NOT NULL,
    enunciado     VARCHAR(255) NOT NULL,
    correcta      VARCHAR(150) NOT NULL,
    incorrecta_1  VARCHAR(150) NOT NULL,
    incorrecta_2  VARCHAR(150) NOT NULL,
    incorrecta_3  VARCHAR(150) NOT NULL,
    incorrecta_4  VARCHAR(150) NOT NULL,
    incorrecta_5  VARCHAR(150) NOT NULL,
    estado        ENUM('pendiente','aprobada','rechazada') NOT NULL DEFAULT 'pendiente',
    pregunta_id   INT NULL,              -- la pregunta creada al aprobarla
    creada        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    revisada      DATETIME NULL,
    FOREIGN KEY (usuario_id)   REFERENCES usuario(id)  ON DELETE CASCADE,
    FOREIGN KEY (categoria_id) REFERENCES categoria(id),
    FOREIGN KEY (pregunta_id)  REFERENCES pregunta(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 3. Borrar todas las cuentas y lo que depende de ellas ──
-- (el contador de ids NO se reinicia: así una sesión vieja nunca "cae" en una cuenta nueva)
DELETE FROM pregunta_sugerida;
DELETE FROM respuesta;
DELETE FROM reporte;
DELETE FROM pregunta_vista;
DELETE FROM partida;
DELETE FROM usuario_categoria;
DELETE FROM usuario;

-- ── 4. Roles: solo jugador o admin · nuevo código "recuperar" (olvidé mi contraseña) ──
ALTER TABLE usuario MODIFY rol ENUM('jugador','admin') NOT NULL DEFAULT 'jugador';
ALTER TABLE usuario MODIFY codigo_proposito ENUM('registro','password','eliminar','recuperar') NULL;

-- ── 5. Cuenta de administrador (ya verificada) ─────────────────
-- usuario: admin   ·   contraseña: Zenit#Admin2026
-- Cambiá el email por uno real tuyo ANTES de importar si querés poder recuperar la contraseña por mail.
-- Los jugadores se registran solos desde la web (siempre con rol 'jugador').
INSERT INTO usuario (nombre_completo, nombre_usuario, email, password, anio_nacimiento, sexo, pais, ciudad, rol, activo)
VALUES ('Administrador ZENIT', 'admin', 'admin@zenit.local', '$2y$10$l7hC1AdIHR7pVecuQwBHyutpIcv4ZkENXkv3Wa.1uyr25.N88bCMu', 2000, 'no_informa', 'Argentina', 'Buenos Aires', 'admin', 1);
