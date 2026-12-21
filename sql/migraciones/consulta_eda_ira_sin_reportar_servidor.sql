-- =====================================================================
-- SOLO LECTURA (2026-12-21). IPRESS que no reportaron EDAs e IRAs en las
-- SE 48, 49 o 50 de 2026, para que las carguen con el formulario semanal.
-- No cambia nada: se puede correr las veces que se quiera.
--
-- Una fila por IPRESS y semana sin ningún dato en el formulario. En la SE 48
-- no lista a las que tienen EDA/IRA registradas por paciente: esa semana
-- cuenta con esos registros. Solo IPRESS activas con un registrador activo.
--   situacion: «REABRIR» = la semana está cerrada en Notificación semanal; un
--              administrador debe reabrirla para que puedan cargarla.
-- =====================================================================
SELECT r.nombre AS red, es.nombre AS ipress, s.semana,
       CASE WHEN ns.id IS NOT NULL THEN 'REABRIR la semana y avisar' ELSE 'Avisar: ya puede cargarla' END AS situacion
  FROM establecimiento es
  JOIN (SELECT 48 AS semana UNION ALL SELECT 49 UNION ALL SELECT 50) s
  LEFT JOIN red_salud r ON r.id = es.red_id
  LEFT JOIN notificacion_semanal ns
         ON ns.establecimiento_id = es.id AND ns.anio_epi = 2026 AND ns.semana_epi = s.semana AND ns.anulada_en IS NULL
 WHERE es.activo = 1
   AND EXISTS (SELECT 1 FROM usuario u WHERE u.establecimiento_id = es.id AND u.rol = 'REGISTRADOR' AND u.activo = 1)
   AND NOT EXISTS (SELECT 1 FROM eda_ira_dia d WHERE d.establecimiento_id = es.id AND d.anio_epi = 2026 AND d.semana_epi = s.semana)
   AND NOT (s.semana = 48 AND EXISTS (
        SELECT 1 FROM caso c
          JOIN enfermedad e ON e.id = c.enfermedad_id
          JOIN cie10_vigilancia v ON v.consolidado IS NOT NULL AND v.consolidado <> 'COLERA'
           AND UPPER(REPLACE(REPLACE(c.cie10_dx, '.', ''), ' ', ''))
               REGEXP CONCAT('^(', REPLACE(REPLACE(v.prefijos, ' ', ''), ',', '|'), ')')
         WHERE c.establecimiento_id = es.id AND e.cie10 = 'REG-PNP' AND c.anulado = 0 AND c.clasificacion <> 'DESCARTADO'
           AND c.anio_epi = 2026 AND c.semana_epi = 48))
 ORDER BY r.nombre, es.nombre, s.semana;
