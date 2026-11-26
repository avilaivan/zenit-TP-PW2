-- ════════════════════════════════════════════════════════════
-- ZENIT · Entrega 4 (rol editor, métricas del admin, ranking mensual)
-- Para una base que YA está funcionando (XAMPP o InfinityFree):
--   phpMyAdmin → entrá a tu base → Importar → este archivo.
-- NO borra nada. Se puede importar más de una vez.
-- Antes tienen que estar importados entrega2.sql y entrega3.sql.
-- ════════════════════════════════════════════════════════════

-- ── 1. Roles: jugador, editor y admin ──
ALTER TABLE usuario MODIFY rol ENUM('jugador','editor','admin') NOT NULL DEFAULT 'jugador';

-- ── 2. Categorías: el editor las puede dar de baja ──
ALTER TABLE categoria ADD COLUMN IF NOT EXISTS activa TINYINT(1) NOT NULL DEFAULT 1;

-- ── 3. Fecha de creación de cada pregunta (métrica "preguntas creadas") ──
ALTER TABLE pregunta ADD COLUMN IF NOT EXISTS creada TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP;

-- ── 4. Índice para el ranking del mes y los filtros por fecha ──
CREATE INDEX IF NOT EXISTS idx_partida_creada ON partida (creada);

-- ── 5. Cuenta de editor (si todavía no existe) ──
-- usuario: editor   ·   contraseña: Zenit#Editor2026
INSERT INTO usuario (nombre_completo, nombre_usuario, email, password, anio_nacimiento, sexo, pais, ciudad, rol, activo)
SELECT 'Editor ZENIT', 'editor', 'editor@zenit.local', '$2y$10$sK9bfbKu2HdbUZcl5DhpzOCf4xTnKyDoFMy4Z04WdHY76VZSNKYKW', 2000, 'no_informa', 'Argentina', 'Buenos Aires', 'editor', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM usuario WHERE nombre_usuario = 'editor');

-- Para que otra cuenta sea editor o admin (solo por SQL):
--   UPDATE usuario SET rol = 'editor' WHERE nombre_usuario = 'juan';
