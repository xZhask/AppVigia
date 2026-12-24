-- =====================================================================
-- Fichas de dengue y arbovirosis (A97) en validación, 2026-12-24. SOLO LEE.
-- Muchas IPRESS envían la ficha a validación creyendo que hace falta para
-- los reportes (no hace falta: cuentan desde que se guardan). En validación
-- la IPRESS que notificó ya no puede editarla (alta, tratamiento
-- ambulatorio, clasificación final). Para devolverlas a «Abierta»:
-- reabrir_a97_en_validacion_servidor.sql.
-- MariaDB 10.11 y MySQL 8 (local).
-- =====================================================================

-- 1) Resumen por IPRESS.
SELECT r.nombre AS red, est.nombre AS ipress, COUNT(*) AS en_validacion,
       SUM(c.clasificacion = 'PROBABLE') AS probables,
       SUM(c.hospitalizado = 1 AND c.fecha_alta IS NULL) AS hospitalizados_sin_alta
  FROM caso c
  JOIN enfermedad e      ON e.id = c.enfermedad_id AND e.cie10 = 'A97'
  JOIN establecimiento est ON est.id = c.establecimiento_id
  LEFT JOIN red_salud r  ON r.id = est.red_id
 WHERE c.estado = 'VALIDACION' AND c.anulado = 0
 GROUP BY r.id, r.nombre, est.id, est.nombre
 ORDER BY en_validacion DESC, red, ipress;

-- 2) Detalle, una fila por ficha.
SELECT c.id, c.codigo, est.nombre AS ipress, c.fecha_notif, c.anio_epi, c.semana_epi,
       c.clasificacion, c.hospitalizado, c.fecha_alta, c.fallecido
  FROM caso c
  JOIN enfermedad e      ON e.id = c.enfermedad_id AND e.cie10 = 'A97'
  JOIN establecimiento est ON est.id = c.establecimiento_id
 WHERE c.estado = 'VALIDACION' AND c.anulado = 0
 ORDER BY est.nombre, c.fecha_notif;
