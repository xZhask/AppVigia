-- =====================================================================
-- Reabre las SE 48, 49 y 50 de 2026 CERRADAS SIN EDAs e IRAs reportadas
-- (2026-12-21): las que salen «REABRIR» en
-- consulta_eda_ira_sin_reportar_servidor.sql. Con la lista del 21/12 son 43
-- semanas de 33 IPRESS (SE 48: 8, SE 49: 31, SE 50: 4); pueden ser algunas
-- más o menos si desde entonces alguna cerró o cargó la semana.
--
-- Correr en phpMyAdmin DESPUÉS de subir el ZIP: con esa versión, la semana
-- que se cerró a tiempo conserva «a tiempo» al volver a cerrarla.
-- No borra datos. Si se repite, no vuelve a reabrir las que ya reabrió.
-- =====================================================================
UPDATE notificacion_semanal ns
  JOIN establecimiento es ON es.id = ns.establecimiento_id
   SET ns.anulada_en = CURRENT_TIMESTAMP,
       ns.anulada_por = NULL,
       ns.motivo_reapertura = 'Cargar EDAs e IRAs que no se reportaron, con el total de la semana',
       ns.reapertura_solicitada_por = NULL,
       ns.reapertura_solicitada_en = NULL,
       ns.motivo_solicitud = NULL
 WHERE ns.anio_epi = 2026
   AND ns.semana_epi IN (48, 49, 50)
   AND ns.anulada_en IS NULL
   AND (ns.motivo_reapertura IS NULL OR ns.motivo_reapertura <> 'Cargar EDAs e IRAs que no se reportaron, con el total de la semana')
   AND es.activo = 1
   AND EXISTS (SELECT 1 FROM usuario u WHERE u.establecimiento_id = es.id AND u.rol = 'REGISTRADOR' AND u.activo = 1)
   AND NOT EXISTS (SELECT 1 FROM eda_ira_dia d WHERE d.establecimiento_id = es.id AND d.anio_epi = 2026 AND d.semana_epi = ns.semana_epi)
   AND NOT (ns.semana_epi = 48 AND EXISTS (
        SELECT 1 FROM caso c
          JOIN enfermedad e ON e.id = c.enfermedad_id
          JOIN cie10_vigilancia v ON v.consolidado IS NOT NULL AND v.consolidado <> 'COLERA'
           AND UPPER(REPLACE(REPLACE(c.cie10_dx, '.', ''), ' ', ''))
               REGEXP CONCAT('^(', REPLACE(REPLACE(v.prefijos, ' ', ''), ',', '|'), ')')
         WHERE c.establecimiento_id = es.id AND e.cie10 = 'REG-PNP' AND c.anulado = 0 AND c.clasificacion <> 'DESCARTADO'
           AND c.anio_epi = 2026 AND c.semana_epi = 48));

-- Verificación: las semanas reabiertas, para avisar a cada IPRESS. Al
-- repetir esta consulta en los días siguientes, «Ya la volvió a cerrar»
-- muestra las que terminaron.
SELECT r.nombre AS red, es.nombre AS ipress, ns.semana_epi AS semana,
       CASE WHEN ns.anulada_en IS NULL THEN 'Ya la volvió a cerrar' ELSE 'Reabierta: avisar' END AS situacion,
       CASE WHEN ns.tardia = 0 THEN 'A tiempo' ELSE 'Fuera de plazo' END AS cierre
  FROM notificacion_semanal ns
  JOIN establecimiento es ON es.id = ns.establecimiento_id
  LEFT JOIN red_salud r ON r.id = es.red_id
 WHERE ns.anio_epi = 2026
   AND ns.motivo_reapertura = 'Cargar EDAs e IRAs que no se reportaron, con el total de la semana'
 ORDER BY r.nombre, es.nombre, ns.semana_epi;
