-- =====================================================================
-- Devuelve a «Abierta» las fichas de dengue y arbovirosis (A97) que están
-- en validación, 2026-12-24 (decisión del usuario). Así la IPRESS que
-- notificó puede anotar el alta, cerrar el tratamiento ambulatorio y la
-- clasificación final. Deja constancia en la bitácora de cada ficha, a
-- nombre del primer administrador, igual que «Devolver» desde la ficha.
-- Antes, ver cuáles son: consulta_a97_en_validacion_servidor.sql.
-- Se puede repetir sin efecto (la segunda vez no encuentra fichas).
-- MariaDB 10.11 y MySQL 8 (local). Correr el archivo completo.
-- =====================================================================

-- 1) Bitácora primero, mientras siguen en validación.
INSERT INTO caso_bitacora (caso_id, usuario_id, accion, detalle)
SELECT c.id, (SELECT u.id FROM usuario u WHERE u.rol = 'ADMIN' AND u.activo = 1 ORDER BY u.id LIMIT 1),
       'EDICION', 'Estado: VALIDACION → ABIERTA (dengue: devuelta en bloque para completar el seguimiento, 24/12/2026).'
  FROM caso c
  JOIN enfermedad e ON e.id = c.enfermedad_id AND e.cie10 = 'A97'
 WHERE c.estado = 'VALIDACION' AND c.anulado = 0;

-- 2) Devolver.
UPDATE caso c
  JOIN enfermedad e ON e.id = c.enfermedad_id AND e.cie10 = 'A97'
   SET c.estado = 'ABIERTA'
 WHERE c.estado = 'VALIDACION' AND c.anulado = 0;

-- Comprobación: debe decir 0.
SELECT COUNT(*) AS a97_en_validacion
  FROM caso c
  JOIN enfermedad e ON e.id = c.enfermedad_id AND e.cie10 = 'A97'
 WHERE c.estado = 'VALIDACION' AND c.anulado = 0;
