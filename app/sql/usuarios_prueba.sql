-- ════════════════════════════════════════════════════════════
-- ZENIT · Usuarios de PRUEBA (para mostrar ranking, perfiles y métricas)
-- phpMyAdmin → tu base → Importar → este archivo. Requiere entrega4.sql.
-- Se puede importar varias veces: primero borra los de prueba (@prueba.zenit) y los vuelve a crear.
-- NO toca las cuentas reales ni las preguntas.
--
-- Jugador principal:  ivan_avila  ·  contraseña: Ivan#2026
-- Otros jugadores:    lu_martinez, mateo_uy, sofi.cl, diego_mx, cami_es, tomas_br  ·  contraseña: Prueba1234
-- Staff (ya vienen en la base): admin / Zenit#Admin2026  ·  editor / Zenit#Editor2026
-- ════════════════════════════════════════════════════════════

DELETE FROM usuario WHERE email LIKE '%@prueba.zenit';   -- borra también sus partidas, respuestas, etc. (CASCADE)

-- Fechas relativas a HOY (siempre dentro del mes actual, para el ranking mensual)
SET @hoy = NOW();
SET @mes = TIMESTAMP(DATE_FORMAT(NOW(), '%Y-%m-01'));
SET @t0  = @hoy - INTERVAL 1 HOUR;
SET @t1  = GREATEST(@mes, @hoy - INTERVAL 1 DAY);
SET @t2  = GREATEST(@mes, @hoy - INTERVAL 3 DAY);
SET @t3  = GREATEST(@mes, @hoy - INTERVAL 6 DAY);
SET @ant = @mes - INTERVAL 5 DAY;   -- mes anterior (temporada pasada)


-- ── Ivan Avila (Argentina) ──
INSERT INTO usuario (nombre_completo, nombre_usuario, email, password, anio_nacimiento, sexo, pais, ciudad, latitud, longitud, rol, activo, creado)
VALUES ('Ivan Avila', 'ivan_avila', 'ivan_avila@prueba.zenit', '$2y$10$V4nr4J/Oe66K9hQOW2I49uMdSOPCDRRFaVUMf5mkSJGrHfr0ybnwy', 2001, 'masculino', 'Argentina', 'Buenos Aires', -34.6, -58.38, 'jugador', 1, @hoy - INTERVAL 40 DAY);
SET @u = LAST_INSERT_ID();
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 530, 'ZEN', 21, 15, @t0, @t0 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 15, 1, @t0 + INTERVAL 0 SECOND),
  (@p, @u, 16, 1, @t0 + INTERVAL 20 SECOND),
  (@p, @u, 17, 1, @t0 + INTERVAL 40 SECOND),
  (@p, @u, 18, 1, @t0 + INTERVAL 60 SECOND),
  (@p, @u, 19, 1, @t0 + INTERVAL 80 SECOND),
  (@p, @u, 20, 1, @t0 + INTERVAL 100 SECOND),
  (@p, @u, 21, 1, @t0 + INTERVAL 120 SECOND),
  (@p, @u, 22, 0, @t0 + INTERVAL 140 SECOND),
  (@p, @u, 23, 1, @t0 + INTERVAL 160 SECOND),
  (@p, @u, 24, 1, @t0 + INTERVAL 180 SECOND),
  (@p, @u, 25, 1, @t0 + INTERVAL 200 SECOND),
  (@p, @u, 26, 0, @t0 + INTERVAL 220 SECOND),
  (@p, @u, 27, 1, @t0 + INTERVAL 240 SECOND),
  (@p, @u, 28, 0, @t0 + INTERVAL 260 SECOND),
  (@p, @u, 29, 0, @t0 + INTERVAL 280 SECOND),
  (@p, @u, 30, 1, @t0 + INTERVAL 300 SECOND),
  (@p, @u, 31, 0, @t0 + INTERVAL 320 SECOND),
  (@p, @u, 32, 1, @t0 + INTERVAL 340 SECOND),
  (@p, @u, 33, 1, @t0 + INTERVAL 360 SECOND),
  (@p, @u, 34, 0, @t0 + INTERVAL 380 SECOND),
  (@p, @u, 35, 1, @t0 + INTERVAL 400 SECOND);
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'victoria', 1390, 'ZENIT', 33, 27, @t1, @t1 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 36, 1, @t1 + INTERVAL 0 SECOND),
  (@p, @u, 37, 1, @t1 + INTERVAL 20 SECOND),
  (@p, @u, 38, 1, @t1 + INTERVAL 40 SECOND),
  (@p, @u, 39, 1, @t1 + INTERVAL 60 SECOND),
  (@p, @u, 40, 1, @t1 + INTERVAL 80 SECOND),
  (@p, @u, 41, 0, @t1 + INTERVAL 100 SECOND),
  (@p, @u, 42, 1, @t1 + INTERVAL 120 SECOND),
  (@p, @u, 43, 1, @t1 + INTERVAL 140 SECOND),
  (@p, @u, 44, 1, @t1 + INTERVAL 160 SECOND),
  (@p, @u, 45, 0, @t1 + INTERVAL 180 SECOND),
  (@p, @u, 46, 0, @t1 + INTERVAL 200 SECOND),
  (@p, @u, 47, 1, @t1 + INTERVAL 220 SECOND),
  (@p, @u, 48, 1, @t1 + INTERVAL 240 SECOND),
  (@p, @u, 49, 1, @t1 + INTERVAL 260 SECOND),
  (@p, @u, 50, 0, @t1 + INTERVAL 280 SECOND),
  (@p, @u, 51, 1, @t1 + INTERVAL 300 SECOND),
  (@p, @u, 52, 1, @t1 + INTERVAL 320 SECOND),
  (@p, @u, 53, 1, @t1 + INTERVAL 340 SECOND),
  (@p, @u, 54, 1, @t1 + INTERVAL 360 SECOND),
  (@p, @u, 55, 1, @t1 + INTERVAL 380 SECOND),
  (@p, @u, 56, 1, @t1 + INTERVAL 400 SECOND),
  (@p, @u, 57, 1, @t1 + INTERVAL 420 SECOND),
  (@p, @u, 58, 1, @t1 + INTERVAL 440 SECOND),
  (@p, @u, 59, 1, @t1 + INTERVAL 460 SECOND),
  (@p, @u, 60, 0, @t1 + INTERVAL 480 SECOND),
  (@p, @u, 61, 1, @t1 + INTERVAL 500 SECOND),
  (@p, @u, 62, 1, @t1 + INTERVAL 520 SECOND),
  (@p, @u, 63, 1, @t1 + INTERVAL 540 SECOND),
  (@p, @u, 64, 1, @t1 + INTERVAL 560 SECOND),
  (@p, @u, 65, 1, @t1 + INTERVAL 580 SECOND),
  (@p, @u, 66, 1, @t1 + INTERVAL 600 SECOND),
  (@p, @u, 67, 0, @t1 + INTERVAL 620 SECOND),
  (@p, @u, 68, 1, @t1 + INTERVAL 640 SECOND);
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 230, 'Z', 12, 7, @t2, @t2 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 69, 1, @t2 + INTERVAL 0 SECOND),
  (@p, @u, 70, 1, @t2 + INTERVAL 20 SECOND),
  (@p, @u, 71, 1, @t2 + INTERVAL 40 SECOND),
  (@p, @u, 72, 1, @t2 + INTERVAL 60 SECOND),
  (@p, @u, 73, 1, @t2 + INTERVAL 80 SECOND),
  (@p, @u, 74, 0, @t2 + INTERVAL 100 SECOND),
  (@p, @u, 75, 0, @t2 + INTERVAL 120 SECOND),
  (@p, @u, 76, 0, @t2 + INTERVAL 140 SECOND),
  (@p, @u, 77, 1, @t2 + INTERVAL 160 SECOND),
  (@p, @u, 78, 1, @t2 + INTERVAL 180 SECOND),
  (@p, @u, 79, 0, @t2 + INTERVAL 200 SECOND),
  (@p, @u, 80, 0, @t2 + INTERVAL 220 SECOND);
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 360, 'ZE', 15, 10, @ant, @ant + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 1, 1, @ant + INTERVAL 0 SECOND),
  (@p, @u, 2, 1, @ant + INTERVAL 20 SECOND),
  (@p, @u, 3, 0, @ant + INTERVAL 40 SECOND),
  (@p, @u, 4, 1, @ant + INTERVAL 60 SECOND),
  (@p, @u, 5, 1, @ant + INTERVAL 80 SECOND),
  (@p, @u, 6, 1, @ant + INTERVAL 100 SECOND),
  (@p, @u, 7, 0, @ant + INTERVAL 120 SECOND),
  (@p, @u, 8, 1, @ant + INTERVAL 140 SECOND),
  (@p, @u, 9, 1, @ant + INTERVAL 160 SECOND),
  (@p, @u, 10, 1, @ant + INTERVAL 180 SECOND),
  (@p, @u, 11, 0, @ant + INTERVAL 200 SECOND),
  (@p, @u, 12, 1, @ant + INTERVAL 220 SECOND),
  (@p, @u, 13, 0, @ant + INTERVAL 240 SECOND),
  (@p, @u, 14, 1, @ant + INTERVAL 260 SECOND),
  (@p, @u, 15, 0, @ant + INTERVAL 280 SECOND);
UPDATE usuario SET puntos = 2510, respondidas = 81, correctas = 59, partidas_jugadas = 4, partidas_ganadas = 1 WHERE id = @u;
INSERT INTO usuario_categoria (usuario_id, categoria_id, respondidas, correctas)
  SELECT r.usuario_id, p.categoria_id, COUNT(*), SUM(r.correcta) FROM respuesta r JOIN pregunta p ON p.id = r.pregunta_id
  WHERE r.usuario_id = @u GROUP BY r.usuario_id, p.categoria_id;

-- ── Lucía Martínez (Argentina) ──
INSERT INTO usuario (nombre_completo, nombre_usuario, email, password, anio_nacimiento, sexo, pais, ciudad, latitud, longitud, rol, activo, creado)
VALUES ('Lucía Martínez', 'lu_martinez', 'lu_martinez@prueba.zenit', '$2y$10$eNSABqsdIQuKT9eeuPQr5emsGGPiucAVGEjkSH9Vp/XuKLRBrzoci', 1998, 'femenino', 'Argentina', 'Córdoba', -31.42, -64.18, 'jugador', 1, @hoy - INTERVAL 30 DAY);
SET @u = LAST_INSERT_ID();
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 490, 'ZEN', 18, 13, @t1, @t1 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 16, 0, @t1 + INTERVAL 0 SECOND),
  (@p, @u, 17, 1, @t1 + INTERVAL 20 SECOND),
  (@p, @u, 18, 1, @t1 + INTERVAL 40 SECOND),
  (@p, @u, 19, 1, @t1 + INTERVAL 60 SECOND),
  (@p, @u, 20, 1, @t1 + INTERVAL 80 SECOND),
  (@p, @u, 21, 1, @t1 + INTERVAL 100 SECOND),
  (@p, @u, 22, 0, @t1 + INTERVAL 120 SECOND),
  (@p, @u, 23, 1, @t1 + INTERVAL 140 SECOND),
  (@p, @u, 24, 0, @t1 + INTERVAL 160 SECOND),
  (@p, @u, 25, 1, @t1 + INTERVAL 180 SECOND),
  (@p, @u, 26, 1, @t1 + INTERVAL 200 SECOND),
  (@p, @u, 27, 1, @t1 + INTERVAL 220 SECOND),
  (@p, @u, 28, 0, @t1 + INTERVAL 240 SECOND),
  (@p, @u, 29, 1, @t1 + INTERVAL 260 SECOND),
  (@p, @u, 30, 1, @t1 + INTERVAL 280 SECOND),
  (@p, @u, 31, 1, @t1 + INTERVAL 300 SECOND),
  (@p, @u, 32, 1, @t1 + INTERVAL 320 SECOND),
  (@p, @u, 33, 0, @t1 + INTERVAL 340 SECOND);
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 350, 'ZE', 15, 9, @t3, @t3 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 34, 0, @t3 + INTERVAL 0 SECOND),
  (@p, @u, 35, 1, @t3 + INTERVAL 20 SECOND),
  (@p, @u, 36, 0, @t3 + INTERVAL 40 SECOND),
  (@p, @u, 37, 0, @t3 + INTERVAL 60 SECOND),
  (@p, @u, 38, 1, @t3 + INTERVAL 80 SECOND),
  (@p, @u, 39, 1, @t3 + INTERVAL 100 SECOND),
  (@p, @u, 40, 0, @t3 + INTERVAL 120 SECOND),
  (@p, @u, 41, 1, @t3 + INTERVAL 140 SECOND),
  (@p, @u, 42, 1, @t3 + INTERVAL 160 SECOND),
  (@p, @u, 43, 1, @t3 + INTERVAL 180 SECOND),
  (@p, @u, 44, 0, @t3 + INTERVAL 200 SECOND),
  (@p, @u, 45, 1, @t3 + INTERVAL 220 SECOND),
  (@p, @u, 46, 0, @t3 + INTERVAL 240 SECOND),
  (@p, @u, 47, 1, @t3 + INTERVAL 260 SECOND),
  (@p, @u, 48, 1, @t3 + INTERVAL 280 SECOND);
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'victoria', 1350, 'ZENIT', 30, 25, @ant, @ant + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 49, 0, @ant + INTERVAL 0 SECOND),
  (@p, @u, 50, 1, @ant + INTERVAL 20 SECOND),
  (@p, @u, 51, 1, @ant + INTERVAL 40 SECOND),
  (@p, @u, 52, 0, @ant + INTERVAL 60 SECOND),
  (@p, @u, 53, 1, @ant + INTERVAL 80 SECOND),
  (@p, @u, 54, 1, @ant + INTERVAL 100 SECOND),
  (@p, @u, 55, 1, @ant + INTERVAL 120 SECOND),
  (@p, @u, 56, 1, @ant + INTERVAL 140 SECOND),
  (@p, @u, 57, 0, @ant + INTERVAL 160 SECOND),
  (@p, @u, 58, 1, @ant + INTERVAL 180 SECOND),
  (@p, @u, 59, 1, @ant + INTERVAL 200 SECOND),
  (@p, @u, 60, 1, @ant + INTERVAL 220 SECOND),
  (@p, @u, 61, 0, @ant + INTERVAL 240 SECOND),
  (@p, @u, 62, 1, @ant + INTERVAL 260 SECOND),
  (@p, @u, 63, 1, @ant + INTERVAL 280 SECOND),
  (@p, @u, 64, 1, @ant + INTERVAL 300 SECOND),
  (@p, @u, 65, 1, @ant + INTERVAL 320 SECOND),
  (@p, @u, 66, 1, @ant + INTERVAL 340 SECOND),
  (@p, @u, 67, 1, @ant + INTERVAL 360 SECOND),
  (@p, @u, 68, 1, @ant + INTERVAL 380 SECOND),
  (@p, @u, 69, 0, @ant + INTERVAL 400 SECOND),
  (@p, @u, 70, 1, @ant + INTERVAL 420 SECOND),
  (@p, @u, 71, 1, @ant + INTERVAL 440 SECOND),
  (@p, @u, 72, 1, @ant + INTERVAL 460 SECOND),
  (@p, @u, 73, 1, @ant + INTERVAL 480 SECOND),
  (@p, @u, 74, 1, @ant + INTERVAL 500 SECOND),
  (@p, @u, 75, 1, @ant + INTERVAL 520 SECOND),
  (@p, @u, 76, 1, @ant + INTERVAL 540 SECOND),
  (@p, @u, 77, 1, @ant + INTERVAL 560 SECOND),
  (@p, @u, 78, 1, @ant + INTERVAL 580 SECOND);
UPDATE usuario SET puntos = 2190, respondidas = 63, correctas = 47, partidas_jugadas = 3, partidas_ganadas = 1 WHERE id = @u;
INSERT INTO usuario_categoria (usuario_id, categoria_id, respondidas, correctas)
  SELECT r.usuario_id, p.categoria_id, COUNT(*), SUM(r.correcta) FROM respuesta r JOIN pregunta p ON p.id = r.pregunta_id
  WHERE r.usuario_id = @u GROUP BY r.usuario_id, p.categoria_id;

-- ── Mateo Rodríguez (Uruguay) ──
INSERT INTO usuario (nombre_completo, nombre_usuario, email, password, anio_nacimiento, sexo, pais, ciudad, latitud, longitud, rol, activo, creado)
VALUES ('Mateo Rodríguez', 'mateo_uy', 'mateo_uy@prueba.zenit', '$2y$10$eNSABqsdIQuKT9eeuPQr5emsGGPiucAVGEjkSH9Vp/XuKLRBrzoci', 2003, 'masculino', 'Uruguay', 'Montevideo', -34.9, -56.16, 'jugador', 1, @hoy - INTERVAL 20 DAY);
SET @u = LAST_INSERT_ID();
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 360, 'ZE', 15, 10, @t0, @t0 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 79, 1, @t0 + INTERVAL 0 SECOND),
  (@p, @u, 80, 1, @t0 + INTERVAL 20 SECOND),
  (@p, @u, 1, 0, @t0 + INTERVAL 40 SECOND),
  (@p, @u, 2, 1, @t0 + INTERVAL 60 SECOND),
  (@p, @u, 3, 1, @t0 + INTERVAL 80 SECOND),
  (@p, @u, 4, 1, @t0 + INTERVAL 100 SECOND),
  (@p, @u, 5, 0, @t0 + INTERVAL 120 SECOND),
  (@p, @u, 6, 1, @t0 + INTERVAL 140 SECOND),
  (@p, @u, 7, 0, @t0 + INTERVAL 160 SECOND),
  (@p, @u, 8, 1, @t0 + INTERVAL 180 SECOND),
  (@p, @u, 9, 1, @t0 + INTERVAL 200 SECOND),
  (@p, @u, 10, 1, @t0 + INTERVAL 220 SECOND),
  (@p, @u, 11, 1, @t0 + INTERVAL 240 SECOND),
  (@p, @u, 12, 0, @t0 + INTERVAL 260 SECOND),
  (@p, @u, 13, 0, @t0 + INTERVAL 280 SECOND);
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 190, 'Z', 9, 5, @t2, @t2 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 14, 1, @t2 + INTERVAL 0 SECOND),
  (@p, @u, 15, 1, @t2 + INTERVAL 20 SECOND),
  (@p, @u, 16, 1, @t2 + INTERVAL 40 SECOND),
  (@p, @u, 17, 1, @t2 + INTERVAL 60 SECOND),
  (@p, @u, 18, 0, @t2 + INTERVAL 80 SECOND),
  (@p, @u, 19, 1, @t2 + INTERVAL 100 SECOND),
  (@p, @u, 20, 0, @t2 + INTERVAL 120 SECOND),
  (@p, @u, 21, 0, @t2 + INTERVAL 140 SECOND),
  (@p, @u, 22, 0, @t2 + INTERVAL 160 SECOND);
UPDATE usuario SET puntos = 550, respondidas = 24, correctas = 15, partidas_jugadas = 2, partidas_ganadas = 0 WHERE id = @u;
INSERT INTO usuario_categoria (usuario_id, categoria_id, respondidas, correctas)
  SELECT r.usuario_id, p.categoria_id, COUNT(*), SUM(r.correcta) FROM respuesta r JOIN pregunta p ON p.id = r.pregunta_id
  WHERE r.usuario_id = @u GROUP BY r.usuario_id, p.categoria_id;

-- ── Sofía González (Chile) ──
INSERT INTO usuario (nombre_completo, nombre_usuario, email, password, anio_nacimiento, sexo, pais, ciudad, latitud, longitud, rol, activo, creado)
VALUES ('Sofía González', 'sofi.cl', 'sofi_cl@prueba.zenit', '$2y$10$eNSABqsdIQuKT9eeuPQr5emsGGPiucAVGEjkSH9Vp/XuKLRBrzoci', 1955, 'femenino', 'Chile', 'Santiago', -33.45, -70.67, 'jugador', 1, @hoy - INTERVAL 12 DAY);
SET @u = LAST_INSERT_ID();
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 670, 'ZENI', 24, 19, @t1, @t1 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 23, 0, @t1 + INTERVAL 0 SECOND),
  (@p, @u, 24, 1, @t1 + INTERVAL 20 SECOND),
  (@p, @u, 25, 1, @t1 + INTERVAL 40 SECOND),
  (@p, @u, 26, 1, @t1 + INTERVAL 60 SECOND),
  (@p, @u, 27, 1, @t1 + INTERVAL 80 SECOND),
  (@p, @u, 28, 0, @t1 + INTERVAL 100 SECOND),
  (@p, @u, 29, 1, @t1 + INTERVAL 120 SECOND),
  (@p, @u, 30, 1, @t1 + INTERVAL 140 SECOND),
  (@p, @u, 31, 0, @t1 + INTERVAL 160 SECOND),
  (@p, @u, 32, 1, @t1 + INTERVAL 180 SECOND),
  (@p, @u, 33, 0, @t1 + INTERVAL 200 SECOND),
  (@p, @u, 34, 1, @t1 + INTERVAL 220 SECOND),
  (@p, @u, 35, 1, @t1 + INTERVAL 240 SECOND),
  (@p, @u, 36, 1, @t1 + INTERVAL 260 SECOND),
  (@p, @u, 37, 1, @t1 + INTERVAL 280 SECOND),
  (@p, @u, 38, 1, @t1 + INTERVAL 300 SECOND),
  (@p, @u, 39, 1, @t1 + INTERVAL 320 SECOND),
  (@p, @u, 40, 1, @t1 + INTERVAL 340 SECOND),
  (@p, @u, 41, 0, @t1 + INTERVAL 360 SECOND),
  (@p, @u, 42, 1, @t1 + INTERVAL 380 SECOND),
  (@p, @u, 43, 1, @t1 + INTERVAL 400 SECOND),
  (@p, @u, 44, 1, @t1 + INTERVAL 420 SECOND),
  (@p, @u, 45, 1, @t1 + INTERVAL 440 SECOND),
  (@p, @u, 46, 1, @t1 + INTERVAL 460 SECOND);
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 180, 'Z', 9, 4, @t3, @t3 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 47, 0, @t3 + INTERVAL 0 SECOND),
  (@p, @u, 48, 0, @t3 + INTERVAL 20 SECOND),
  (@p, @u, 49, 0, @t3 + INTERVAL 40 SECOND),
  (@p, @u, 50, 1, @t3 + INTERVAL 60 SECOND),
  (@p, @u, 51, 1, @t3 + INTERVAL 80 SECOND),
  (@p, @u, 52, 1, @t3 + INTERVAL 100 SECOND),
  (@p, @u, 53, 0, @t3 + INTERVAL 120 SECOND),
  (@p, @u, 54, 0, @t3 + INTERVAL 140 SECOND),
  (@p, @u, 55, 1, @t3 + INTERVAL 160 SECOND);
UPDATE usuario SET puntos = 850, respondidas = 33, correctas = 23, partidas_jugadas = 2, partidas_ganadas = 0 WHERE id = @u;
INSERT INTO usuario_categoria (usuario_id, categoria_id, respondidas, correctas)
  SELECT r.usuario_id, p.categoria_id, COUNT(*), SUM(r.correcta) FROM respuesta r JOIN pregunta p ON p.id = r.pregunta_id
  WHERE r.usuario_id = @u GROUP BY r.usuario_id, p.categoria_id;

-- ── Diego Hernández (México) ──
INSERT INTO usuario (nombre_completo, nombre_usuario, email, password, anio_nacimiento, sexo, pais, ciudad, latitud, longitud, rol, activo, creado)
VALUES ('Diego Hernández', 'diego_mx', 'diego_mx@prueba.zenit', '$2y$10$eNSABqsdIQuKT9eeuPQr5emsGGPiucAVGEjkSH9Vp/XuKLRBrzoci', 1990, 'masculino', 'México', 'Ciudad de México', 19.43, -99.13, 'jugador', 1, @hoy - INTERVAL 8 DAY);
SET @u = LAST_INSERT_ID();
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 320, 'ZE', 12, 8, @t2, @t2 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 56, 1, @t2 + INTERVAL 0 SECOND),
  (@p, @u, 57, 1, @t2 + INTERVAL 20 SECOND),
  (@p, @u, 58, 1, @t2 + INTERVAL 40 SECOND),
  (@p, @u, 59, 1, @t2 + INTERVAL 60 SECOND),
  (@p, @u, 60, 0, @t2 + INTERVAL 80 SECOND),
  (@p, @u, 61, 1, @t2 + INTERVAL 100 SECOND),
  (@p, @u, 62, 1, @t2 + INTERVAL 120 SECOND),
  (@p, @u, 63, 0, @t2 + INTERVAL 140 SECOND),
  (@p, @u, 64, 0, @t2 + INTERVAL 160 SECOND),
  (@p, @u, 65, 0, @t2 + INTERVAL 180 SECOND),
  (@p, @u, 66, 1, @t2 + INTERVAL 200 SECOND),
  (@p, @u, 67, 1, @t2 + INTERVAL 220 SECOND);
UPDATE usuario SET puntos = 320, respondidas = 12, correctas = 8, partidas_jugadas = 1, partidas_ganadas = 0 WHERE id = @u;
INSERT INTO usuario_categoria (usuario_id, categoria_id, respondidas, correctas)
  SELECT r.usuario_id, p.categoria_id, COUNT(*), SUM(r.correcta) FROM respuesta r JOIN pregunta p ON p.id = r.pregunta_id
  WHERE r.usuario_id = @u GROUP BY r.usuario_id, p.categoria_id;

-- ── Camila López (España) ──
INSERT INTO usuario (nombre_completo, nombre_usuario, email, password, anio_nacimiento, sexo, pais, ciudad, latitud, longitud, rol, activo, creado)
VALUES ('Camila López', 'cami_es', 'cami_es@prueba.zenit', '$2y$10$eNSABqsdIQuKT9eeuPQr5emsGGPiucAVGEjkSH9Vp/XuKLRBrzoci', 2010, 'femenino', 'España', 'Madrid', 40.42, -3.7, 'jugador', 1, @hoy - INTERVAL 3 DAY);
SET @u = LAST_INSERT_ID();
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 190, 'Z', 9, 5, @t0, @t0 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 68, 1, @t0 + INTERVAL 0 SECOND),
  (@p, @u, 69, 0, @t0 + INTERVAL 20 SECOND),
  (@p, @u, 70, 0, @t0 + INTERVAL 40 SECOND),
  (@p, @u, 71, 1, @t0 + INTERVAL 60 SECOND),
  (@p, @u, 72, 1, @t0 + INTERVAL 80 SECOND),
  (@p, @u, 73, 0, @t0 + INTERVAL 100 SECOND),
  (@p, @u, 74, 0, @t0 + INTERVAL 120 SECOND),
  (@p, @u, 75, 1, @t0 + INTERVAL 140 SECOND),
  (@p, @u, 76, 1, @t0 + INTERVAL 160 SECOND);
UPDATE usuario SET puntos = 190, respondidas = 9, correctas = 5, partidas_jugadas = 1, partidas_ganadas = 0 WHERE id = @u;
INSERT INTO usuario_categoria (usuario_id, categoria_id, respondidas, correctas)
  SELECT r.usuario_id, p.categoria_id, COUNT(*), SUM(r.correcta) FROM respuesta r JOIN pregunta p ON p.id = r.pregunta_id
  WHERE r.usuario_id = @u GROUP BY r.usuario_id, p.categoria_id;

-- ── Tomás Silva (Brasil) ──
INSERT INTO usuario (nombre_completo, nombre_usuario, email, password, anio_nacimiento, sexo, pais, ciudad, latitud, longitud, rol, activo, creado)
VALUES ('Tomás Silva', 'tomas_br', 'tomas_br@prueba.zenit', '$2y$10$eNSABqsdIQuKT9eeuPQr5emsGGPiucAVGEjkSH9Vp/XuKLRBrzoci', 1985, 'no_informa', 'Brasil', 'São Paulo', -23.55, -46.63, 'jugador', 1, @hoy - INTERVAL 1 DAY);
SET @u = LAST_INSERT_ID();
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 480, 'ZEN', 18, 12, @t0, @t0 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 77, 1, @t0 + INTERVAL 0 SECOND),
  (@p, @u, 78, 0, @t0 + INTERVAL 20 SECOND),
  (@p, @u, 79, 1, @t0 + INTERVAL 40 SECOND),
  (@p, @u, 80, 0, @t0 + INTERVAL 60 SECOND),
  (@p, @u, 1, 0, @t0 + INTERVAL 80 SECOND),
  (@p, @u, 2, 1, @t0 + INTERVAL 100 SECOND),
  (@p, @u, 3, 1, @t0 + INTERVAL 120 SECOND),
  (@p, @u, 4, 0, @t0 + INTERVAL 140 SECOND),
  (@p, @u, 5, 1, @t0 + INTERVAL 160 SECOND),
  (@p, @u, 6, 1, @t0 + INTERVAL 180 SECOND),
  (@p, @u, 7, 1, @t0 + INTERVAL 200 SECOND),
  (@p, @u, 8, 1, @t0 + INTERVAL 220 SECOND),
  (@p, @u, 9, 0, @t0 + INTERVAL 240 SECOND),
  (@p, @u, 10, 1, @t0 + INTERVAL 260 SECOND),
  (@p, @u, 11, 0, @t0 + INTERVAL 280 SECOND),
  (@p, @u, 12, 1, @t0 + INTERVAL 300 SECOND),
  (@p, @u, 13, 1, @t0 + INTERVAL 320 SECOND),
  (@p, @u, 14, 1, @t0 + INTERVAL 340 SECOND);
INSERT INTO partida (usuario_id, resultado, puntos, letras, respondidas, correctas, creada, terminada) VALUES (@u, 'derrota', 320, 'ZE', 12, 8, @t1, @t1 + INTERVAL 12 MINUTE);
SET @p = LAST_INSERT_ID();
INSERT INTO respuesta (partida_id, usuario_id, pregunta_id, correcta, creada) VALUES
  (@p, @u, 15, 1, @t1 + INTERVAL 0 SECOND),
  (@p, @u, 16, 0, @t1 + INTERVAL 20 SECOND),
  (@p, @u, 17, 0, @t1 + INTERVAL 40 SECOND),
  (@p, @u, 18, 1, @t1 + INTERVAL 60 SECOND),
  (@p, @u, 19, 0, @t1 + INTERVAL 80 SECOND),
  (@p, @u, 20, 1, @t1 + INTERVAL 100 SECOND),
  (@p, @u, 21, 1, @t1 + INTERVAL 120 SECOND),
  (@p, @u, 22, 1, @t1 + INTERVAL 140 SECOND),
  (@p, @u, 23, 1, @t1 + INTERVAL 160 SECOND),
  (@p, @u, 24, 1, @t1 + INTERVAL 180 SECOND),
  (@p, @u, 25, 0, @t1 + INTERVAL 200 SECOND),
  (@p, @u, 26, 1, @t1 + INTERVAL 220 SECOND);
UPDATE usuario SET puntos = 800, respondidas = 30, correctas = 20, partidas_jugadas = 2, partidas_ganadas = 0 WHERE id = @u;
INSERT INTO usuario_categoria (usuario_id, categoria_id, respondidas, correctas)
  SELECT r.usuario_id, p.categoria_id, COUNT(*), SUM(r.correcta) FROM respuesta r JOIN pregunta p ON p.id = r.pregunta_id
  WHERE r.usuario_id = @u GROUP BY r.usuario_id, p.categoria_id;

-- ── Para el editor: un reporte y una pregunta sugerida de ejemplo ──
SET @u = (SELECT id FROM usuario WHERE nombre_usuario = 'ivan_avila');
INSERT INTO reporte (usuario_id, pregunta_id, motivo, detalle)
VALUES (@u, 5, 'respuesta_incorrecta', 'Me parece que la respuesta marcada como correcta está mal (prueba).');
INSERT INTO pregunta_sugerida (usuario_id, categoria_id, enunciado, correcta, incorrecta_1, incorrecta_2, incorrecta_3, incorrecta_4, incorrecta_5)
VALUES (@u, 4, '¿En qué año ganó Argentina su tercer Mundial de fútbol?', '2022', '1986', '2014', '1978', '2018', '2006');

