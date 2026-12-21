-- =====================================================================
-- EDAs e IRAs semanales desde la SE 51 de 2026 (2026-12-21).
-- eda_ira_dia.semanal = 1: la fila reporta la semana completa (fecha =
-- domingo de la SE). Lo ya cargado por día conserva 0 y no se toca.
-- Correr en phpMyAdmin UNA sola vez, ANTES de subir el ZIP. Si se repite,
-- da «Duplicate column name 'semanal'»: no hace daño, ya estaba.
-- =====================================================================
ALTER TABLE `eda_ira_dia`
  ADD COLUMN `semanal` tinyint(1) NOT NULL DEFAULT 0 AFTER `semana_epi`;

-- Verificación: debe listar la columna semanal.
SHOW COLUMNS FROM `eda_ira_dia` LIKE 'semanal';

-- Lo que ya se cargó por día desde la SE 51 (aparece sumado en el formulario
-- semanal; esas IPRESS deben abrir la semana, completarla y guardarla).
-- particular: casos que ya no se cuentan. disponibilidad: pasan a actividad.
SELECT es.nombre AS establecimiento, d.anio_epi, d.semana_epi,
       COUNT(DISTINCT d.id) AS dias_cargados,
       COALESCE(SUM(CASE WHEN c.beneficiario = 'PARTICULAR'   AND (c.columna LIKE '%casos' OR c.columna IN ('iras','neum_no_grave','neum_grave','sob','asma')) THEN c.valor END), 0) AS casos_particular,
       COALESCE(SUM(CASE WHEN c.beneficiario = 'TITULAR_DISP' AND (c.columna LIKE '%casos' OR c.columna IN ('iras','neum_no_grave','neum_grave','sob','asma')) THEN c.valor END), 0) AS casos_disponibilidad
  FROM eda_ira_dia d
  JOIN establecimiento es ON es.id = d.establecimiento_id
  LEFT JOIN eda_ira_conteo c ON c.dia_id = d.id
 WHERE d.anio_epi * 100 + d.semana_epi >= 202651
 GROUP BY es.nombre, d.anio_epi, d.semana_epi
 ORDER BY es.nombre, d.anio_epi, d.semana_epi;
