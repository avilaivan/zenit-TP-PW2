-- ════════════════════════════════════════════════════════════
-- ZENIT · Entrega 3 (baneos y protección del login)
-- Para una base que YA está funcionando (XAMPP o InfinityFree):
--   phpMyAdmin → entrá a tu base → Importar → este archivo.
-- NO borra nada: solo agrega columnas a la tabla usuario.
-- Se puede importar más de una vez. Si todavía no importaste
-- entrega2.sql, importá primero ese y después este.
-- ════════════════════════════════════════════════════════════

-- Baneo: la cuenta no puede entrar hasta que un admin la desbanee
ALTER TABLE usuario ADD COLUMN IF NOT EXISTS baneado TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE usuario ADD COLUMN IF NOT EXISTS baneo_motivo VARCHAR(255) NULL;
ALTER TABLE usuario ADD COLUMN IF NOT EXISTS baneado_el DATETIME NULL;

-- Protección contra adivinar contraseñas: 5 intentos fallidos → bloqueo de unos minutos
ALTER TABLE usuario ADD COLUMN IF NOT EXISTS login_fallidos TINYINT NOT NULL DEFAULT 0;
ALTER TABLE usuario ADD COLUMN IF NOT EXISTS login_bloqueado_hasta DATETIME NULL;
