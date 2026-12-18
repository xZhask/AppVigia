-- =====================================================================
-- EDAs e IRAs: alumno y cadete por separado (2026-12-18).
-- El Área quiere saber si es alumno o cadete: el formulario diario pasa de
-- una pestaña «Alumno o cadete» (FORMACION) a dos (ALUMNO y CADETE).
-- FORMACION se conserva para lo que ya se guardó.
-- Correr en phpMyAdmin ANTES de subir el ZIP. Se puede repetir sin efecto.
-- =====================================================================
ALTER TABLE `eda_ira_conteo`
  MODIFY `beneficiario` enum('TITULAR_ACT','TITULAR_RET','TITULAR_DISP','FAMILIAR','FORMACION','PARTICULAR','ALUMNO','CADETE') CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;

-- Verificación: el tipo debe terminar en ...,'ALUMNO','CADETE').
SHOW COLUMNS FROM `eda_ira_conteo` LIKE 'beneficiario';
-- Días con «Alumno o cadete» sin separar (para avisar a esas IPRESS).
SELECT es.nombre AS establecimiento, d.fecha, SUM(c.valor) AS valores
  FROM eda_ira_conteo c JOIN eda_ira_dia d ON d.id = c.dia_id JOIN establecimiento es ON es.id = d.establecimiento_id
 WHERE c.beneficiario = 'FORMACION'
 GROUP BY es.nombre, d.fecha ORDER BY es.nombre, d.fecha;
