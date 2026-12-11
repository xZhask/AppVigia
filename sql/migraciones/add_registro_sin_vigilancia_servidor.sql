-- Diagnósticos no sujetos a vigilancia (2026-12-10, PLAN_DIAGNOSTICOS_NO_VIGILANCIA.md).
-- Para el servidor (cPanel, sin consola): correr UNA sola vez en phpMyAdmin,
-- sobre la base de la app. Es lo mismo que en local hacen
-- add_registro_sin_vigilancia.php + cargar_fichas.php --apply --cie10=REG-NOV.
-- Sin ids fijos: todo se resuelve por código, nombre de catálogo o clave.
-- Si falla a la mitad, revisar qué quedó antes de volver a correrlo.

ALTER TABLE enfermedad MODIFY modalidad enum('FICHA','REGISTRO','SIN_VIGILANCIA') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'FICHA';

INSERT INTO enfermedad (nombre, nombre_corto, palabras_clave, cie10, tipo_notif, modalidad, grupo, familia, activo,
                        tablas_hijas, nucleo_omitidos, nucleo_incluidos, unidades_edad, nucleo_ajustes)
VALUES ('Diagnósticos no sujetos a vigilancia', 'Otros diagnósticos', 'hipertension presion arterial obesidad imc peso talla',
        'REG-NOV', 'SEMANAL', 'SIN_VIGILANCIA', 'N', 'No sujetos a vigilancia', 1,
        '[]',
        '["observaciones_pnp","celular","nacionalidad","referencia_localizar","etnia","pueblo_etnico","ocupacion","nombre_tutor","celular_tutor","gestante","captacion","clasificacion","investigador","localidad","fecha_inicio_sintomas"]',
        '["n_historia_clinica"]',
        '["ANIOS","MESES","DIAS"]',
        '{"cie10_dx_desde":"nov_cie10","registrar_y_agregar_otra":true,"etiquetas":{"fecha_notif":"Fecha de atención"}}');
SET @enf = LAST_INSERT_ID();

-- Catálogos propios; el de Sí/No es el compartido.
INSERT INTO catalogo (nombre) VALUES ('REG-NOV - Diagnóstico');
SET @cat_dx = LAST_INSERT_ID();
INSERT INTO catalogo (nombre) VALUES ('REG-NOV - Tipo de caso');
SET @cat_tipo = LAST_INSERT_ID();
SET @cat_si_no = (SELECT id FROM catalogo WHERE nombre = 'Compartido: Sí/No');
INSERT INTO catalogo_item (catalogo_id, valor, etiqueta, orden) VALUES
  (@cat_dx, 'HIPERTENSION_ARTERIAL', 'Hipertensión arterial', 1),
  (@cat_dx, 'OBESIDAD', 'Obesidad', 2),
  (@cat_tipo, 'CASO_NUEVO', 'Caso nuevo', 1),
  (@cat_tipo, 'CASO_CONOCIDO_CONTROL', 'Caso conocido (control)', 2);

INSERT INTO seccion_def (enfermedad_id, nombre, orden) VALUES (@enf, 'Atención', 1);
SET @sec_atencion = LAST_INSERT_ID();
INSERT INTO seccion_def (enfermedad_id, nombre, orden) VALUES (@enf, 'Hipertensión arterial', 2);
SET @sec_hta = LAST_INSERT_ID();
INSERT INTO seccion_def (enfermedad_id, nombre, orden) VALUES (@enf, 'Obesidad', 3);
SET @sec_obesidad = LAST_INSERT_ID();

INSERT INTO campo_def (seccion_id, clave, etiqueta, tipo, obligatorio, rol_sujeto, sensible, catalogo_id, config, origen, orden) VALUES
  (@sec_atencion, 'nov_diagnostico', 'Diagnóstico', 'SELECT', 1, 'CASO_INDICE', 0, @cat_dx, NULL, 'FICHA_MINSA', 1),
  (@sec_atencion, 'nov_cie10', 'Diagnóstico CIE-10', 'TEXTO', 1, 'CASO_INDICE', 0, NULL, '{"formato":"cie10"}', 'FICHA_MINSA', 2),
  (@sec_hta, 'nov_pa_sistolica', 'Presión sistólica (mmHg)', 'NUMERO', 1, 'CASO_INDICE', 0, NULL, '{"minimo":60,"maximo":300}', 'FICHA_MINSA', 1),
  (@sec_hta, 'nov_pa_diastolica', 'Presión diastólica (mmHg)', 'NUMERO', 1, 'CASO_INDICE', 0, NULL, '{"minimo":30,"maximo":200}', 'FICHA_MINSA', 2),
  (@sec_hta, 'nov_hta_tipo_caso', 'Tipo de caso', 'SELECT', 1, 'CASO_INDICE', 0, @cat_tipo, NULL, 'FICHA_MINSA', 3),
  (@sec_hta, 'nov_hta_tratamiento', '¿Recibe tratamiento?', 'SELECT', 1, 'CASO_INDICE', 0, @cat_si_no, NULL, 'FICHA_MINSA', 4),
  (@sec_obesidad, 'nov_peso', 'Peso (kg)', 'NUMERO', 1, 'CASO_INDICE', 0, NULL, '{"decimales":true,"minimo":10,"maximo":400}', 'FICHA_MINSA', 1),
  (@sec_obesidad, 'nov_talla', 'Talla (cm)', 'NUMERO', 1, 'CASO_INDICE', 0, NULL, '{"minimo":50,"maximo":250}', 'FICHA_MINSA', 2),
  (@sec_obesidad, 'nov_imc', 'IMC (kg/m²)', 'TEXTO', 0, 'CASO_INDICE', 0, NULL, '{"calculado":"imc"}', 'FICHA_MINSA', 3),
  (@sec_obesidad, 'nov_imc_clasificacion', 'Clasificación por IMC', 'TEXTO', 0, 'CASO_INDICE', 0, NULL, '{"calculado":"clasificacion_imc"}', 'FICHA_MINSA', 4),
  (@sec_obesidad, 'nov_perimetro_abdominal', 'Perímetro abdominal (cm)', 'NUMERO', 0, 'CASO_INDICE', 0, NULL, '{"decimales":true,"minimo":30,"maximo":250}', 'FICHA_MINSA', 5);

-- Las secciones de hipertensión y obesidad dependen del diagnóstico.
SET @campo_dx = (SELECT id FROM campo_def WHERE seccion_id = @sec_atencion AND clave = 'nov_diagnostico');
UPDATE seccion_def SET depende_de = @campo_dx, valor_activador = 'HIPERTENSION_ARTERIAL' WHERE id = @sec_hta;
UPDATE seccion_def SET depende_de = @campo_dx, valor_activador = 'OBESIDAD' WHERE id = @sec_obesidad;

-- Comprobación: 1 enfermedad, 3 secciones, 11 campos, y el catálogo Sí/No encontrado (no NULL).
SELECT @enf AS enfermedad_id, @cat_si_no AS catalogo_si_no,
       (SELECT COUNT(*) FROM seccion_def WHERE enfermedad_id = @enf) AS secciones,
       (SELECT COUNT(*) FROM campo_def cd JOIN seccion_def s ON s.id = cd.seccion_id WHERE s.enfermedad_id = @enf) AS campos;
