-- =====================================================================
-- SOLO LECTURA (2026-12-19). EDAs e IRAs de la SE 48 de 2026 por IPRESS.
-- No cambia nada: se puede correr las veces que se quiera, antes o después
-- de subir el parche de la semana de transición (EdaIraDiario::TRANSICION).
--
-- Regla del parche: en la SE 48, la IPRESS SIN registros por paciente de
-- EDA/IRA puede cargar el formulario diario. La que SÍ los tiene sigue
-- contando esos registros y no puede usar el formulario esa semana.
--
-- Columnas:
--   registros_eda_ira: registros PNP de la SE 48 sin anular ni descartar, con
--                      Dx de EDA, disentería, IRA, neumonía, SOB o asma (los
--                      grupos de cie10_vigilancia.consolidado, sin cólera).
--   dias_formulario:   días de la SE 48 ya cargados en el formulario diario.
--   se48_cerrada:      fecha de cierre vigente en Notificación semanal, si la
--                      hay. Con la semana cerrada, el formulario no deja
--                      guardar: hay que reabrírsela.
--   situacion:         qué le toca a cada IPRESS.
-- Lista las IPRESS activas con un registrador activo o con algo en la SE 48.
-- =====================================================================
SELECT r.nombre AS red,
       es.nombre AS ipress,
       COALESCE(reg.n, 0) AS registros_eda_ira,
       COALESCE(dia.n, 0) AS dias_formulario,
       DATE_FORMAT(ns.creado_en, '%d/%m/%Y %H:%i') AS se48_cerrada,
       CASE
         WHEN COALESCE(dia.n, 0) > 0 THEN 'Usa el formulario (ya cargó días)'
         WHEN COALESCE(reg.n, 0) > 0 THEN 'Cuenta con sus registros por paciente'
         WHEN ns.id IS NOT NULL      THEN 'Puede cargar la SE 48: REABRIR la semana'
         ELSE 'Puede cargar la SE 48'
       END AS situacion
  FROM establecimiento es
  LEFT JOIN red_salud r ON r.id = es.red_id
  LEFT JOIN (
        SELECT c.establecimiento_id, COUNT(*) AS n
          FROM caso c
          JOIN enfermedad e ON e.id = c.enfermedad_id
         WHERE e.cie10 = 'REG-PNP' AND c.anulado = 0 AND c.clasificacion <> 'DESCARTADO'
           AND c.anio_epi = 2026 AND c.semana_epi = 48 AND c.cie10_dx IS NOT NULL
           AND EXISTS (SELECT 1 FROM cie10_vigilancia v
                        WHERE v.consolidado IS NOT NULL AND v.consolidado <> 'COLERA'
                          AND UPPER(REPLACE(REPLACE(c.cie10_dx, '.', ''), ' ', ''))
                              REGEXP CONCAT('^(', REPLACE(REPLACE(v.prefijos, ' ', ''), ',', '|'), ')'))
         GROUP BY c.establecimiento_id
       ) reg ON reg.establecimiento_id = es.id
  LEFT JOIN (
        SELECT establecimiento_id, COUNT(*) AS n
          FROM eda_ira_dia
         WHERE anio_epi = 2026 AND semana_epi = 48
         GROUP BY establecimiento_id
       ) dia ON dia.establecimiento_id = es.id
  LEFT JOIN notificacion_semanal ns
         ON ns.establecimiento_id = es.id AND ns.anio_epi = 2026 AND ns.semana_epi = 48 AND ns.anulada_en IS NULL
 WHERE es.activo = 1
   AND (reg.n IS NOT NULL OR dia.n IS NOT NULL OR ns.id IS NOT NULL
        OR EXISTS (SELECT 1 FROM usuario u WHERE u.establecimiento_id = es.id AND u.rol = 'REGISTRADOR' AND u.activo = 1))
 ORDER BY situacion, red, ipress;
