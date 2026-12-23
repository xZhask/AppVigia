<?php
// Funciones de ayuda para las vistas. Sin namespace: de uso global.

use App\Models\CampoDef;
use App\Models\CatalogoItem;
use App\Models\Departamento;
use App\Models\Distrito;
use App\Models\Provincia;

/**
 * Arma las opciones iniciales del selector encadenado de UBIGEO a partir
 * de un distrito ya guardado, para que el formulario de edición muestre
 * los tres niveles (departamento, provincia, distrito) correctamente.
 */
function contextoUbigeo(?string $distritoId): array
{
    $departamentoId = '';
    $provinciaId = '';
    $provinciasIniciales = [];
    $distritosIniciales = [];

    if (!empty($distritoId)) {
        $distrito = Distrito::buscarPorId($distritoId);
        if ($distrito) {
            $departamentoId = $distrito['departamento_id'];
            $provinciaId = $distrito['provincia_id'];
            $provinciasIniciales = Provincia::porDepartamento($departamentoId);
            $distritosIniciales = Distrito::porProvincia($provinciaId);
        }
    }

    return [
        'departamentos'            => Departamento::todosOrdenados(),
        'provinciasIniciales'      => $provinciasIniciales,
        'distritosIniciales'       => $distritosIniciales,
        'departamentoSeleccionado' => $departamentoId,
        'provinciaSeleccionada'    => $provinciaId,
        'distritoSeleccionado'     => $distritoId ?? '',
    ];
}

/**
 * Resolver de "columnas_sujeto" (PETICION_P35_RUBEOLA_CONGENITA.md Fase 2):
 * qué columnas de caso_sujeto declara el manifiesto para un rol secundario
 * (hoy MADRE en P35.0 y P96). Recibe el JSON crudo de
 * enfermedad.columnas_sujeto (o caso.enfermedad_columnas_sujeto), no el
 * array de $enfermedad completo, para no acoplarse a si el llamador tiene
 * una fila de enfermedad o una fila de caso con el join ya hecho.
 */
function columnasSujeto(?string $columnasSujetoJson, string $rol): array
{
    if (!$columnasSujetoJson) {
        return [];
    }
    $decodificado = json_decode($columnasSujetoJson, true);
    return is_array($decodificado[$rol] ?? null) ? $decodificado[$rol] : [];
}

/**
 * true si la ficha tiene bloque propio (identidad/residencia) para ese rol
 * -- la sola presencia del rol como clave de columnas_sujeto es lo que lo
 * activa, no hay un booleano aparte (mismo idioma que nucleo_omitidos).
 */
function tieneSujeto(?string $columnasSujetoJson, string $rol): bool
{
    return columnasSujeto($columnasSujetoJson, $rol) !== [];
}

/**
 * Todos los roles que columnas_sujeto declara para esta ficha (hoy casi
 * siempre uno solo, MADRE, pero el mecanismo no asume eso).
 */
function rolesSujetoDeclarados(?string $columnasSujetoJson): array
{
    $decodificado = $columnasSujetoJson ? json_decode($columnasSujetoJson, true) : null;
    return is_array($decodificado) ? array_keys($decodificado) : [];
}

/**
 * De los roles declarados, cuáles NO tienen sección propia en el
 * manifiesto -- esos son los que secciones-clinicas.php no puede anclar
 * (no tiene antes de qué sección pintarlos) y siguen renderizando en la
 * tarjeta de siempre ("Antecedentes epidemiológicos"). $rolesConSeccionPropia
 * viene de CampoDef::rolesConSeccionPropia($enfermedadId).
 */
function rolesSujetoSinAnclaje(?string $columnasSujetoJson, array $rolesConSeccionPropia): array
{
    return array_values(array_diff(rolesSujetoDeclarados($columnasSujetoJson), $rolesConSeccionPropia));
}

/**
 * Metadatos columna → control para el bloque de identidad/residencia de un
 * sujeto secundario (PETICION_P35_RUBEOLA_CONGENITA.md Fase 2). El orden de
 * las claves es el orden canónico de render -- ver
 * tablas-hijas/residencia-madre.php, que lo usa vía array_intersect_key()
 * para que el bloque se pinte siempre en este orden sin importar el orden
 * en que columnas_sujeto las declare en el manifiesto. Sigue el orden de
 * los ítems 23-29 del PDF de P35.0 (identidad), con direccion/distrito_id
 * al final (el caso de P96, residencia solamente).
 */
function metaColumnasSujeto(): array
{
    return [
        'tipo_doc'         => ['label' => 'Tipo de documento', 'kind' => 'tipo_doc'],
        'doc'              => ['label' => 'N.° de documento', 'kind' => 'texto'],
        'apellidos'        => ['label' => 'Apellidos', 'kind' => 'texto'],
        'nombres'          => ['label' => 'Nombres', 'kind' => 'texto'],
        // Edad antes que Sexo: el orden de V99 (ítems 24-25 del conductor).
        // P35.0 no declara sexo, así que no cambia.
        'edad'             => ['label' => 'Edad (años)', 'kind' => 'numero'],
        'sexo'             => ['label' => 'Sexo', 'kind' => 'sexo'],
        'fecha_nacimiento' => ['label' => 'Fecha de nacimiento', 'kind' => 'fecha'],
        'nacionalidad'     => ['label' => 'Nacionalidad', 'kind' => 'texto'],
        'ocupacion'        => ['label' => 'Ocupación', 'kind' => 'texto'],
        'direccion'        => ['label' => 'Dirección', 'kind' => 'texto_wide'],
        'distrito_id'      => ['label' => null, 'kind' => 'ubigeo'],
    ];
}

/**
 * Título del bloque de un sujeto secundario, con default explícito cuando
 * la ficha declara columnas_sujeto para el rol pero no titulo_sujeto
 * (verificar_fichas.php avisa de este caso, no bloquea -- ver Fase 2b).
 */
function tituloSujeto(?string $tituloSujetoJson, string $rol): string
{
    $decodificado = $tituloSujetoJson ? json_decode($tituloSujetoJson, true) : null;
    $titulo = is_array($decodificado) ? ($decodificado[$rol] ?? null) : null;
    return $titulo ?? ('Datos de ' . mb_strtolower($rol));
}

function e(mixed $valor): string
{
    return htmlspecialchars((string) ($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * URL de un asset estático (public/...) con ?v=<mtime> para romper la caché
 * del navegador en cada edición -- sin esto, un cambio en ficha.js puede
 * quedar invisible en un navegador que ya lo tenía cacheado, indistinguible
 * de un bug real (PENDIENTES.md ítem V, adenda). $rutaPublica empieza con
 * "/", p. ej. "/js/ficha.js".
 */
function asset(string $rutaPublica): string
{
    $rutaDisco = __DIR__ . '/../../public' . $rutaPublica;
    $mtime = @filemtime($rutaDisco);
    return $rutaPublica . ($mtime ? '?v=' . $mtime : '');
}

function seleccionado(mixed $actual, mixed $opcion): string
{
    return (string) $actual === (string) $opcion ? 'selected' : '';
}

function marcado(mixed $valor): string
{
    return $valor ? 'checked' : '';
}

/**
 * Categorías de establecimiento de RENIPRESS (NTS N.° 021-MINSA/DGSP) y el
 * tipo de EE.SS. que les corresponde en las fichas en papel ("Hospital /
 * Centro de Salud / Puesto de Salud"). Es la lista válida de
 * establecimiento.categoria (sql/migraciones/add_categoria_establecimiento.php):
 * el tipo no se captura en la ficha, se toma del establecimiento elegido,
 * igual que DISA/DIRESA e institución.
 */
const CATEGORIAS_ESTABLECIMIENTO = [
    'I-1'   => 'Puesto de Salud',
    'I-2'   => 'Puesto de Salud',
    'I-3'   => 'Centro de Salud',
    'I-4'   => 'Centro de Salud',
    'II-1'  => 'Hospital',
    'II-2'  => 'Hospital',
    'II-E'  => 'Hospital',
    'III-1' => 'Hospital',
    'III-E' => 'Hospital',
    // La norma llama a III-2 "instituto de salud especializado", no hospital:
    // cae en el "Otro" del papel. Ninguna IPRESS PNP del padrón es III-2.
    'III-2' => 'Otro',
];

/** Tipo de EE.SS. de una categoría RENIPRESS; null si no tiene categoría. */
function tipoEstablecimientoPorCategoria(?string $categoria): ?string
{
    return CATEGORIAS_ESTABLECIMIENTO[(string) $categoria] ?? null;
}

/**
 * Catálogo único de valores de clasificación final que puede mostrar el chip
 * "Clasificación del caso" (clasificacion-chips.php), con su etiqueta y color
 * de punto. Cada ficha filtra/ordena un subconjunto vía
 * enfermedad.opciones_clasificacion (CSV) — ej. difteria solo admite
 * Confirmado/Descartado (AUDITORIA_FICHA_DIFTERIA.md, punto 7), O95 usa un
 * subconjunto propio (Directa/Indirecta/Incidental/Por determinar) en vez de
 * las 4 genéricas. Ya no hay excepciones hardcodeadas por CIE-10 aquí: todo
 * ficha nueva que necesite valores propios solo agrega entradas al catálogo
 * y su CSV en la BD.
 */
const CATALOGO_CLASIFICACION = [
    'SOSPECHOSO'     => ['etiqueta' => 'Sospechoso',      'dot' => 'dot-sos'],
    'PROBABLE'       => ['etiqueta' => 'Probable',        'dot' => 'dot-pro'],
    'CONFIRMADO'     => ['etiqueta' => 'Confirmado',      'dot' => 'dot-con'],
    // 'COMPATIBLE' (2026-09-07, cotejo A00 / EDA grave-cólera, "VI.
    // CLASIFICACIÓN" de la pág. 51): caso que no se pudo confirmar ni
    // descartar por laboratorio y se cierra por criterio clínico-
    // epidemiológico. Va entre Confirmado y Descartado porque el orden de
    // salida de opcionesClasificacionPara() es el de esta constante, no el
    // del CSV de la ficha. Sólo lo ve A00 (única con COMPATIBLE en su
    // enfermedad.opciones_clasificacion); las demás no cambian.
    'COMPATIBLE'     => ['etiqueta' => 'Compatible',      'dot' => 'dot-pro'],
    'DESCARTADO'     => ['etiqueta' => 'Descartado',      'dot' => 'dot-des'],
    'DIRECTA'        => ['etiqueta' => 'Directa',         'dot' => 'dot-con'],
    'INDIRECTA'      => ['etiqueta' => 'Indirecta',       'dot' => 'dot-pro'],
    'INCIDENTAL'     => ['etiqueta' => 'Incidental',      'dot' => 'dot-sos'],
    'POR_DETERMINAR' => ['etiqueta' => 'Por determinar',  'dot' => 'dot-des'],
    // Z21 (2026-09-13): "Clasificación de caso" del registro por búsqueda
    // activa (pág. 15 del PDF). No se elige: la calculan las reglas
    // "clasificar" de enfermedad.reglas_campos (ver clasificacionDerivada()).
    'GESTANTE_CON_VIH'  => ['etiqueta' => 'Gestante con VIH',             'dot' => 'dot-con'],
    'ABORTO'            => ['etiqueta' => 'Aborto',                       'dot' => 'dot-des'],
    'MORTINATO'         => ['etiqueta' => 'Mortinato',                    'dot' => 'dot-des'],
    'NINO_EXPUESTO_VIH' => ['etiqueta' => 'Niño nacido expuesto al VIH',  'dot' => 'dot-pro'],
    // P96 (2026-09-13): "Tipo de muerte" del Anexo 1 de la R.M.
    // 279-2009/MINSA. Tampoco se elige: la calcula la regla "clasificar".
    'MUERTE_FETAL'      => ['etiqueta' => 'Muerte fetal',                 'dot' => 'dot-des'],
    'MUERTE_NEONATAL'   => ['etiqueta' => 'Muerte neonatal',              'dot' => 'dot-con'],
];

/**
 * Etiqueta y punto de color de una clasificación guardada, para las vistas
 * que la muestran fuera de la ficha (listado, panel, reportes, ver). Antes
 * cada una tenía su propio mapa con solo las 4 genéricas, y los valores de
 * O95/A00 (y ahora Z21) salían sin etiqueta y con avisos de índice
 * inexistente. Un código desconocido se muestra tal cual.
 *
 * @return array{etiqueta: string, dot: string, color: string}
 */
function datosClasificacion(string $codigo): array
{
    $coloresPorDot = [
        'dot-sos' => 'var(--s-sospechoso)', 'dot-pro' => 'var(--s-probable)',
        'dot-con' => 'var(--s-confirmado)', 'dot-des' => 'var(--s-descartado)',
    ];
    // Registro PNP y febriles en Panel y Reportes (Consolidado::SIN_CLASIFICACION).
    if ($codigo === 'SIN_CLASIFICACION') {
        return ['etiqueta' => 'Sin clasificación', 'dot' => 'dot-sin', 'color' => 'var(--faint)'];
    }
    $datos = CATALOGO_CLASIFICACION[$codigo] ?? ['etiqueta' => $codigo, 'dot' => 'dot-sos'];

    return $datos + ['color' => $coloresPorDot[$datos['dot']] ?? 'var(--s-sospechoso)'];
}

/**
 * reglas_campos "clasificar" (Z21, 2026-09-13): la clasificación del caso que
 * corresponde a los valores capturados -- la de la PRIMERA regla cuya
 * condición se cumple, en el orden del manifiesto. null si la ficha no
 * declara reglas "clasificar" o ninguna se cumple.
 */
function clasificacionDerivada(array $enfermedad, callable $valorPorClave): ?string
{
    foreach (jsonDeEnfermedad($enfermedad, 'reglas_campos') as $regla) {
        if (isset($regla['clasificar']) && condicionReglaCampos($regla['si'], $valorPorClave)) {
            return $regla['clasificar'];
        }
    }
    return null;
}

/**
 * nucleo_ajustes.fecha_inicio_sintomas_desde (O95, 2026-10-15; lista,
 * 2026-10-16): la ficha no pinta la fecha genérica y declara de qué campo (o
 * campos) sale caso.fecha_inicio_sintomas. Con varios, la más temprana (A95:
 * cada síntoma lleva su fecha). Un FECHA cuenta con su valor (sin la hora, si
 * es "con_hora"); un SI_NO_FECHA, solo si está marcado Sí. null si ninguno
 * trae una fecha válida.
 *
 * @return string[] claves declaradas ([] si la ficha no lo declara)
 */
function clavesFechaInicioSintomas(array $enfermedad): array
{
    $declarado = nucleoAjuste($enfermedad, 'fecha_inicio_sintomas_desde');
    $claves = is_string($declarado) ? [$declarado] : (is_array($declarado) ? $declarado : []);

    return array_values(array_filter($claves, fn($clave) => is_string($clave) && $clave !== ''));
}

/**
 * nucleo_ajustes.fecha_notif_en (2026-10-16): clave del FECHA de la cadena de
 * notificación del PDF ("Fecha de notificación EE.SS. a Red/Microred") en
 * cuyo sitio se pinta la fecha de notificación del núcleo (caso.fecha_notif).
 * El servidor guarda en ese campo_def el mismo valor. null si la ficha no lo
 * declara.
 */
function claveFechaNotifEn(array $enfermedad): ?string
{
    $clave = nucleoAjuste($enfermedad, 'fecha_notif_en');

    return is_string($clave) && $clave !== '' ? $clave : null;
}

function fechaInicioSintomasDerivada(array $enfermedad, callable $valorPorClave): ?string
{
    $fechas = [];
    foreach (clavesFechaInicioSintomas($enfermedad) as $clave) {
        $valor = $valorPorClave($clave);
        if (is_array($valor)) {
            $valor = ($valor['marcado'] ?? '') === 'SI' ? ($valor['fecha'] ?? '') : '';
        }
        $valor = trim((string) $valor);
        $fechaHora = fechaHoraIsoValida($valor);
        $fecha = $fechaHora !== null ? substr($fechaHora, 0, 10) : fechaIsoValida($valor);
        if ($fecha !== null) {
            $fechas[] = $fecha;
        }
    }

    return $fechas ? min($fechas) : null;
}

/**
 * reglas_campos "fallecido" (A50, 2026-09-14): el caso es una defunción cuando
 * se cumple alguna de estas reglas (estado vital "Nació vivo, luego falleció",
 * "Mortinato" o "Aborto"). 1 o 0; null si la ficha no declara ninguna, así
 * las demás siguen guardando caso.fallecido como antes.
 * $efecto 'hospitalizado' (registros PNP, 2026-10-21): lo mismo para
 * caso.hospitalizado ("Situación del paciente: Hospitalizado").
 */
function fallecidoDerivado(array $enfermedad, callable $valorPorClave, string $efecto = 'fallecido'): ?int
{
    $declara = false;
    foreach (jsonDeEnfermedad($enfermedad, 'reglas_campos') as $regla) {
        if (empty($regla[$efecto])) {
            continue;
        }
        $declara = true;
        if (condicionReglaCampos($regla['si'], $valorPorClave)) {
            return 1;
        }
    }
    return $declara ? 0 : null;
}

/** ¿La ficha calcula la clasificación del caso en vez de pedirla? */
function fichaDerivaClasificacion(array $enfermedad): bool
{
    foreach (jsonDeEnfermedad($enfermedad, 'reglas_campos') as $regla) {
        if (isset($regla['clasificar'])) {
            return true;
        }
    }
    return false;
}

/**
 * Valores de clasificación final permitidos para una ficha: por defecto las
 * 4 genéricas, o el subconjunto/orden propio que defina
 * enfermedad.opciones_clasificacion (CSV), intersectado contra
 * CATALOGO_CLASIFICACION (así el orden de salida es siempre el del catálogo,
 * no el de la BD).
 *
 * @return string[]
 */
function opcionesClasificacionPara(array $enfermedad): array
{
    $restriccion = trim($enfermedad['opciones_clasificacion'] ?? '');
    if ($restriccion === '') {
        return ['SOSPECHOSO', 'PROBABLE', 'CONFIRMADO', 'DESCARTADO'];
    }

    $permitidas = array_map('trim', explode(',', $restriccion));
    return array_values(array_intersect(array_keys(CATALOGO_CLASIFICACION), $permitidas));
}

/**
 * Categoría RENIPRESS (establecimiento.categoria) de la IPRESS del padrón con
 * ese nombre exacto; null si no está o no tiene categoría. Para los campos
 * con "categoria_de_ipress" (O95, 2026-10-16).
 */
function categoriaDeIpress(string $nombre): ?string
{
    if (trim($nombre) === '') {
        return null;
    }
    $consulta = \App\Core\Database::conexion()->prepare('SELECT categoria FROM establecimiento WHERE nombre = ? LIMIT 1');
    $consulta->execute([trim($nombre)]);
    $categoria = $consulta->fetchColumn();

    return is_string($categoria) && $categoria !== '' ? $categoria : null;
}

/** Clave del campo con el nombre de la IPRESS del padrón ("categoria_de_ipress"), o null. */
function claveCategoriaDeIpress(array $campo): ?string
{
    $clave = (json_decode((string) ($campo['config'] ?? ''), true) ?: [])['categoria_de_ipress'] ?? null;

    return is_string($clave) && $clave !== '' ? $clave : null;
}

/**
 * Clasificaciones que muestran el listado, el panel y los reportes
 * (2026-10-16): las de la enfermedad filtrada (opcionesClasificacionPara()) o,
 * sin filtro, las 4 genéricas; más cualquier otra que aparezca en los datos
 * (O95, A00, Z21...). Siempre en el orden de CATALOGO_CLASIFICACION. Antes
 * todo asumía las 4 genéricas y los casos con otra clasificación entraban en
 * el total pero en ninguna columna.
 *
 * @param string[] $presentes códigos que traen los datos
 * @return string[]
 */
function clasificacionesParaMostrar(?array $enfermedad, array $presentes = []): array
{
    $base = $enfermedad ? opcionesClasificacionPara($enfermedad) : ['SOSPECHOSO', 'PROBABLE', 'CONFIRMADO', 'DESCARTADO'];
    $codigos = array_values(array_unique(array_merge($base, array_map('strval', $presentes))));
    $orden = array_flip(array_keys(CATALOGO_CLASIFICACION));
    usort($codigos, fn($a, $b) => ($orden[$a] ?? PHP_INT_MAX) <=> ($orden[$b] ?? PHP_INT_MAX) ?: strcmp($a, $b));

    return $codigos;
}

/**
 * Una ficha "requiere elección explícita" de Clasificación del caso cuando
 * su primera opción permitida (opcionesClasificacionPara()[0]) ya es un
 * resultado definitivo tipo CONFIRMADO, en vez de un estado neutral tipo
 * SOSPECHOSO/PROBABLE. Hoy eso pasa con las fichas restringidas a solo
 * "CONFIRMADO,DESCARTADO" (A33/A35/A36/A95/B57, sin ninguna opción
 * intermedia): pre-marcar "Confirmado" por defecto en un caso nuevo dejaba
 * que un registro se guardara como Confirmado sin que nadie lo hubiera
 * elegido -- distorsiona reportes que cuentan por caso.clasificacion.
 * Para estas fichas, "nuevo()" no pre-marca ningún chip y "crear()" exige
 * que el usuario elija Confirmado o Descartado antes de guardar.
 */
function clasificacionRequiereEleccionExplicita(array $enfermedad): bool
{
    return (opcionesClasificacionPara($enfermedad)[0] ?? null) === 'CONFIRMADO';
}

/**
 * Evalúa si un campo con `depende_de` debe mostrarse, según el valor ya
 * asignado a su campo padre en $valoresCampos (mismo formato que usa
 * partials/secciones-clinicas.php: MULTISELECT como array, el resto como
 * string). Sin dependencia, siempre visible.
 */
function campoVisiblePorDependencia(array $campo, array $valoresCampos): bool
{
    if (empty($campo['depende_de'])) {
        return true;
    }

    $padre = CampoDef::buscar((int) $campo['depende_de']);
    if (!$padre) {
        return true; // dependencia rota (dato inconsistente): no ocultar por error ajeno al usuario
    }

    $valorPadre = $valoresCampos[(int) $padre['id']] ?? null;

    if ($padre['tipo'] === 'MULTISELECT') {
        return is_array($valorPadre) && in_array($campo['valor_activador'], $valorPadre, true);
    }

    // SI_NO (campos/si-no.php) guarda su valor como array ['marcado' => 'SI'|
    // 'NO'|'IGNORADO'], no como escalar -- sin este caso, (string) $valorPadre
    // convertía el array entero al literal "Array" (con warning), la
    // comparación nunca coincidía y cualquier hijo de un padre SI_NO se
    // guardaba vacío en silencio aunque el navegador lo mostrara lleno.
    // Hallado 2026-09-02 al dar "Recibe TAR"/"¿Utilizó red social...?" (B04X,
    // Sección V) hijos por primera vez -- el único SI_NO anterior (B55) no
    // tenía ninguno, por eso el bug estaba dormido.
    if ($padre['tipo'] === 'SI_NO') {
        $valorPadre = is_array($valorPadre) ? ($valorPadre['marcado'] ?? '') : $valorPadre;
    }

    $activadores = array_map('trim', explode(',', (string) $campo['valor_activador']));
    return in_array((string) $valorPadre, $activadores, true);
}

/**
 * Ids de los campos dinámicos de un caso guardado que no aplican: su sección
 * condicionada, su depende_de o una regla "mostrar" de reglas_campos no se
 * cumple con lo guardado. Es lo mismo que decide el servidor al guardar
 * (CasosController::validarCamposDinamicos/aplicarReglasCampos), para que
 * "ver" no pinte con "—" lo que la ficha no pide en este caso. Un campo
 * oculto cuenta como vacío para sus hijos (hasta un punto fijo).
 *
 * $campos: CampoDef::porEnfermedad() (id => campo); $valoresCrudos: caso_valor
 * tal cual (id => texto); $valoresNucleo: columnas del caso para las reglas
 * con "nucleo:<columna>".
 */
function camposOcultosDelCaso(array $campos, array $valoresCrudos, array $reglas = [], array $valoresNucleo = []): array
{
    // Mismas formas que arma validarCamposDinamicos(): listas para MULTISELECT
    // y JSON decodificado para los tipos que se guardan así.
    $valores = [];
    foreach ($campos as $id => $campo) {
        $crudo = $valoresCrudos[$id] ?? null;
        if ($crudo === null || $crudo === '') {
            continue;
        }
        if ($campo['tipo'] === 'MULTISELECT') {
            $valores[$id] = array_values(array_filter(explode(',', (string) $crudo), 'strlen'));
        } elseif (in_array($campo['tipo'], ['GRUPO_SI_NO', 'SI_NO_FECHA', 'SI_NO', 'MATRIZ', 'CRONOLOGIA'], true)) {
            $decodificado = json_decode((string) $crudo, true);
            $valores[$id] = is_array($decodificado) ? $decodificado : (string) $crudo;
        } else {
            $valores[$id] = (string) $crudo;
        }
    }
    $idPorClave = [];
    foreach ($campos as $id => $campo) {
        $idPorClave[$campo['clave']] = $id;
    }
    $valorPorClave = function (string $clave) use (&$valores, $idPorClave, $valoresNucleo) {
        if (str_starts_with($clave, 'nucleo:')) {
            return (string) ($valoresNucleo[substr($clave, 7)] ?? '');
        }
        return $valores[$idPorClave[$clave] ?? 0] ?? '';
    };

    $ocultos = [];
    do {
        $huboCambio = false;
        foreach ($campos as $id => $campo) {
            if (isset($ocultos[$id])) {
                continue;
            }
            $visible = (empty($campo['seccion_depende_de']) || campoVisiblePorDependencia(
                    ['depende_de' => $campo['seccion_depende_de'], 'valor_activador' => $campo['seccion_valor_activador']],
                    $valores
                ))
                && (empty($campo['depende_de']) || campoVisiblePorDependencia($campo, $valores));
            // "categoria_de_ipress" (O95, 2026-10-16): con la IPRESS elegida, la
            // categoría la puso el servidor desde el padrón aunque una regla
            // "mostrar" no la pida en pantalla.
            $claveIpress = claveCategoriaDeIpress($campo);
            $categoriaDelPadron = $claveIpress !== null && (string) $valorPorClave($claveIpress) !== '';
            foreach ($reglas as $regla) {
                if ($visible && !$categoriaDelPadron && in_array($campo['clave'], $regla['mostrar'] ?? [], true) && !condicionReglaCampos($regla['si'], $valorPorClave)) {
                    $visible = false;
                }
            }
            if (!$visible) {
                $ocultos[$id] = true;
                unset($valores[$id]);
                $huboCambio = true;
            }
        }
    } while ($huboCambio);

    return $ocultos;
}

/**
 * reglas_campos (Z21, 2026-09-13, "Culminación del embarazo"): ¿se cumple la
 * condición "si" de una regla? Dos formas, las que valida cargar_fichas.php:
 *   {"clave": ..., "valores": [...]}             el valor del campo es uno de esos
 *   {"claves": [...], "alguno_mayor_que": N}     algún NUMERO de la lista supera N
 * $valorPorClave(clave) devuelve el valor crudo del campo; un SI_NO llega como
 * ['marcado' => 'SI'|'NO'] y se compara por su marca. Un MULTISELECT (A50,
 * 2026-09-14) llega como lista y cumple si alguna opción marcada está en
 * "valores". La misma lógica vive en condicionReglaCumplida() de ficha.js.
 */
function condicionReglaCampos(array $si, callable $valorPorClave): bool
{
    $escalar = function (mixed $valor): string {
        if (is_array($valor)) {
            $valor = $valor['marcado'] ?? '';
        }
        return trim((string) $valor);
    };

    if (isset($si['clave'])) {
        $valores = array_map('strval', $si['valores'] ?? []);
        $valor = $valorPorClave($si['clave']);
        if (is_array($valor) && array_is_list($valor)) {
            return (bool) array_intersect(array_map('strval', $valor), $valores);
        }
        return in_array($escalar($valor), $valores, true);
    }

    foreach ($si['claves'] ?? [] as $clave) {
        $valor = $escalar($valorPorClave($clave));
        if (is_numeric($valor) && (float) $valor > (float) ($si['alguno_mayor_que'] ?? 0)) {
            return true;
        }
    }
    return false;
}

/**
 * Un lugar de "Contactos por lugar" (B26, B01, A37.0) en texto: "Colegio:
 * IE 123 (Av. Lima 1) · sanos 20 · enfermos 3". Los tipos son los de
 * lugar-probable-infeccion-b26.php/-b01.php y secciones-clinicas.php (A37.0).
 * Una fila sin nombre, dirección ni conteos queda fuera ('').
 */
function textoContactoPorLugar(mixed $fila): string
{
    if (!is_array($fila)) {
        return '';
    }
    $tipos = [
        'CASA' => 'Casa', 'NIDO_GUARDERIA' => 'Nido / guardería', 'COLEGIO' => 'Colegio',
        'ESCUELA_MILITAR' => 'Escuela militar / policial', 'UNIVERSIDAD_INSTITUTO' => 'Universidad / instituto',
        'CENTRO_TRABAJO' => 'Centro de trabajo', 'ESTABLECIMIENTO_SALUD' => 'Establecimiento de salud', 'OTROS' => 'Otro',
    ];
    $conteos = [
        'sanos' => 'sanos', 'enfermos' => 'enfermos', 'total' => 'total', 'con_sintomas' => 'con síntomas',
        'esquema_completo' => 'esquema completo', 'esquema_incompleto' => 'esquema incompleto',
        'recibieron_vacunacion' => 'recibieron vacunación', 'recibieron_antibioticos' => 'recibieron antibióticos',
    ];
    $nombre = trim((string) ($fila['nombre'] ?? ''));
    $direccion = trim((string) ($fila['direccion'] ?? ''));
    $partes = [];
    foreach ($conteos as $clave => $etiqueta) {
        $valor = trim((string) ($fila[$clave] ?? ''));
        if ($valor !== '') {
            $partes[] = "{$etiqueta} {$valor}";
        }
    }
    if ($nombre === '' && $direccion === '' && !$partes) {
        return '';
    }
    $tipo = (string) ($fila['tipo'] ?? '');
    $lugar = ($tipos[$tipo] ?? ($tipo !== '' ? $tipo : 'Lugar'))
        . ($nombre !== '' ? ": {$nombre}" : '')
        . ($direccion !== '' ? " ({$direccion})" : '');

    return implode(' · ', array_merge([$lugar], $partes));
}

/**
 * Una lesión del mapa de B55 (Leishmaniasis) en texto: "#1: Úlcera en cabeza,
 * perfil izquierdo (5×3 mm)". Los códigos son los de leishmaniasis-body-map.php
 * (tipo sin tilde, vista por clave del dibujo).
 */
function textoLesionB55(array $lesion, int $numero): string
{
    $tipos = ['Ulcera' => 'Úlcera', 'Nodulo' => 'Nódulo', 'Verrugosa' => 'Verrugosa', 'Cicatriz' => 'Cicatriz'];
    $vistas = [
        'cuerpo_anterior' => 'cuerpo, vista anterior', 'cuerpo_posterior' => 'cuerpo, vista posterior',
        'cabeza_perfil_der' => 'perfil derecho', 'cabeza_frontal' => 'rostro, vista frontal',
        'cabeza_perfil_izq' => 'perfil izquierdo',
    ];
    $tipo = $tipos[$lesion['tipo'] ?? ''] ?? (($lesion['tipo'] ?? '') ?: 'Lesión');
    $partes = array_filter([
        ($lesion['localizacion'] ?? '') !== '' ? mb_strtolower($lesion['localizacion']) : null,
        $vistas[$lesion['vista'] ?? ''] ?? null,
    ]);
    $donde = $partes ? ' en ' . implode(', ', $partes) : '';
    $medidas = (!empty($lesion['d1']) && !empty($lesion['d2'])) ? " ({$lesion['d1']}×{$lesion['d2']} mm)" : '';

    return "#{$numero}: {$tipo}{$donde}{$medidas}";
}

/**
 * Lista u objeto JSON declarado en una columna de `enfermedad`
 * (nucleo_omitidos, campos_notificacion, vinculo_caso, nucleo_condicional...),
 * ya decodificado; [] si la ficha no declara nada o el JSON no es válido.
 */
function jsonDeEnfermedad(array $enfermedad, string $columna): array
{
    $crudo = $enfermedad[$columna] ?? null;
    if (empty($crudo)) {
        return [];
    }
    $decodificado = json_decode((string) $crudo, true);
    return is_array($decodificado) ? $decodificado : [];
}

/**
 * Bloque de gestación del núcleo: qué pide cada ficha además de "¿Gestante?".
 * La vista (datos-paciente-nucleo.php) y el servidor (qué columnas de persona
 * escribe CasosController) leen estas mismas reglas.
 *   - FUR: solo A44 (cotejo 2026-08-18, ítem 4 del PDF).
 *   - Trimestre en vez de semanas de gestación: B26 y B01 (ítem 20 del PDF).
 */
function pideFurGestacion(array $enfermedad): bool
{
    return ($enfermedad['cie10'] ?? '') === 'A44';
}

function pideTrimestreGestacion(array $enfermedad): bool
{
    return in_array($enfermedad['cie10'] ?? '', ['B26', 'B01'], true);
}

/**
 * Tablas hijas de un caso que una ficha puede declarar en "tablas_hijas" del
 * manifiesto (2026-10-15). cargar_fichas.php valida las claves contra esta
 * lista y guarda las que valen true en enfermedad.tablas_hijas.
 */
const TABLAS_HIJAS = [
    'caso_contacto', 'caso_contacto_directo', 'caso_viaje', 'caso_vacuna',
    'caso_muestra', 'caso_lugar_infeccion', 'caso_evolucion', 'caso_examen_auxiliar',
];

/**
 * ¿La ficha usa esta tabla hija? CasosController guarda solo las que usa: sin
 * esto, un POST forjado agregaba filas (muestras, viajes...) a fichas que no
 * tienen esa tabla. NULL en enfermedad.tablas_hijas = la ficha aún no se
 * cargó con el manifiesto que la declara: se guardan todas, como antes.
 */
function tablaHijaUsada(array $enfermedad, string $tabla): bool
{
    if (($enfermedad['tablas_hijas'] ?? null) === null) {
        return true;
    }
    return in_array($tabla, jsonDeEnfermedad($enfermedad, 'tablas_hijas'), true);
}

/**
 * ¿La ficha declara este campo/bloque en nucleo_omitidos? Además de los
 * campos de persona de siempre (celular, etnia...), desde el cotejo de Z21
 * (2026-09-11) admite 4 bloques enteros del formulario: 'captacion',
 * 'clasificacion', 'investigador' y 'fecha_inicio_sintomas' -- la versión
 * declarativa de las listas de CIE-10 que ya ocultaban esos bloques en
 * nueva/index.php, fichas/editar.php, secciones-clinicas.php y
 * CasosController (esas listas siguen igual para las fichas que ya las usan).
 */
function nucleoOmitido(array $enfermedad, string $campoNucleo): bool
{
    return in_array($campoNucleo, jsonDeEnfermedad($enfermedad, 'nucleo_omitidos'), true);
}

/**
 * nucleo_ajustes (P96, muerte fetal y neonatal, 2026-09-13): valor de un
 * ajuste de la tarjeta de identidad o del caso que la ficha declara en el
 * manifiesto -- "sin_documento", "nombres_opcionales", "fallecido",
 * "registrar_y_agregar_otra" (bool), "titulo_persona", "titulo_residencia"
 * (texto) o "condiciones_paciente" (lista). null si no lo declara, así las
 * fichas que no lo usan siguen igual. cargar_fichas.php valida las claves.
 *
 * Ajustes por rama (A50, 2026-09-14): una regla de nucleo_condicional puede
 * declarar "ajustes" que solo valen con cierto valor de su campo (en A50, la
 * rama "Sífilis congénita" admite persona sin documento y sin nombres, y no
 * admite efectivo PNP; la de la madre, no). Con $valoresCampos (id de campo =>
 * valor: el POST o lo guardado) gana el ajuste de la rama elegida; sin rama que
 * lo declare, el de toda la ficha.
 */
function nucleoAjuste(array $enfermedad, string $clave, ?array $valoresCampos = null): mixed
{
    if ($valoresCampos !== null) {
        foreach (reglasAjusteNucleo($enfermedad, $clave) as $regla) {
            if (in_array((string) ($valoresCampos[$regla['campo_id']] ?? ''), $regla['valores'], true)) {
                return $regla['valor'];
            }
        }
    }

    return jsonDeEnfermedad($enfermedad, 'nucleo_ajustes')[$clave] ?? null;
}

/**
 * Reglas de nucleo_condicional que declaran este ajuste por rama: campo que
 * decide la rama, valores con los que aplica y valor del ajuste. [] en las
 * fichas que no lo declaran.
 *
 * @return array<int, array{campo_id: int, valores: string[], valor: mixed}>
 */
function reglasAjusteNucleo(array $enfermedad, string $clave): array
{
    $reglas = [];
    foreach (jsonDeEnfermedad($enfermedad, 'nucleo_condicional') as $regla) {
        if (!is_array($regla['ajustes'] ?? null) || !array_key_exists($clave, $regla['ajustes'])) {
            continue;
        }
        $campo = CampoDef::porClave((int) $enfermedad['id'], (string) ($regla['clave'] ?? ''));
        if ($campo) {
            $reglas[] = [
                'campo_id' => (int) $campo['id'],
                'valores'  => array_map('strval', $regla['valores'] ?? []),
                'valor'    => $regla['ajustes'][$clave],
            ];
        }
    }

    return $reglas;
}

/**
 * Atributos de un trozo de la tarjeta de identidad que se muestra u oculta
 * según la rama (ficha.js, actualizarPorRama()): la casilla "Sin documento",
 * el asterisco de Nombres, la etiqueta de la fecha de nacimiento, una tarjeta
 * de condición del paciente. $excepto: se ve cuando el campo NO tiene ninguno
 * de esos valores. $visible: estado con el que se pinta.
 */
function atributosRama(int $campoId, array $valores, bool $excepto, bool $visible): string
{
    return ' data-rama-campo="campo_' . $campoId . '" data-rama-valores="' . e(implode(',', $valores)) . '"'
        . ($excepto ? ' data-rama-excepto' : '') . ($visible ? '' : ' hidden');
}

/**
 * Asterisco de "Nombres" en la tarjeta de identidad: no va con
 * nucleo_ajustes.nombres_opcionales (P96) y, si el ajuste es por rama (A50),
 * se muestra u oculta según la rama. Sin ajuste, el de siempre.
 */
function marcaObligatorioNombres(array $enfermedad, array $valoresCampos): string
{
    $reglas = reglasAjusteNucleo($enfermedad, 'nombres_opcionales');
    if (!$reglas) {
        return nucleoAjuste($enfermedad, 'nombres_opcionales') ? '' : ' <span class="req">*</span>';
    }
    $valoresOpcionales = array_merge(...array_column($reglas, 'valores'));
    $actual = (string) ($valoresCampos[$reglas[0]['campo_id']] ?? '');

    return ' <span class="req"' . atributosRama($reglas[0]['campo_id'], $valoresOpcionales, true, !in_array($actual, $valoresOpcionales, true)) . '>*</span>';
}

/**
 * Etiqueta de la fecha de nacimiento del núcleo. Con
 * nucleo_condicional.ajustes.etiqueta_fecha_nac (A50: "Fecha de parto /
 * culminación del embarazo" en la rama del producto) se pintan las dos
 * etiquetas y la rama decide cuál se ve. Sin ajuste, el texto de siempre.
 */
function etiquetaFechaNacimiento(array $enfermedad, array $valoresCampos): string
{
    $reglas = reglasAjusteNucleo($enfermedad, 'etiqueta_fecha_nac');
    if (!$reglas) {
        return 'Fecha de nacimiento';
    }
    $actual = (string) ($valoresCampos[$reglas[0]['campo_id']] ?? '');
    $html = '';
    $valoresConEtiqueta = [];
    foreach ($reglas as $regla) {
        $html .= '<span' . atributosRama($regla['campo_id'], $regla['valores'], false, in_array($actual, $regla['valores'], true)) . '>'
            . e((string) $regla['valor']) . '</span>';
        $valoresConEtiqueta = array_merge($valoresConEtiqueta, $regla['valores']);
    }

    return $html . '<span' . atributosRama($reglas[0]['campo_id'], $valoresConEtiqueta, true, !in_array($actual, $valoresConEtiqueta, true)) . '>Fecha de nacimiento</span>';
}

/** Valor que se guarda en una FECHA o NUMERO con "desconocido": true cuando se marca "Desconocido" (A50). */
const VALOR_DESCONOCIDO = 'DESCONOCIDO';

/**
 * Tipo de asentamiento del domicilio (2026-10-16, "Códigos de Zona" del pie
 * de A00; "TIPO DE ZONA" de A95/B57): persona.tipo_asentamiento y
 * anterior_tipo_asentamiento. Es otro eje que tipo_zona (Urbano/Rural).
 */
const TIPOS_ASENTAMIENTO = [
    'URBANIZACION'       => 'Urbanización',
    'VILLA'              => 'Villa',
    'COOPERATIVA'        => 'Cooperativa',
    'PROYECTO_MUNICIPAL' => 'Proyecto municipal de vivienda',
    'PPJJ_AAHH'          => 'PPJJ / AA.HH.',
    'OTRO'               => 'Otro',
];

/**
 * La ficha ofrece la casilla "Desconocido" junto a la fecha de nacimiento del
 * núcleo (nucleo_ajustes.fecha_nac_desconocida, o por rama en
 * nucleo_condicional.ajustes). A50, 2026-09-14: ítem 13, la fecha de parto o
 * culminación del embarazo del producto. Marcada, el caso guarda
 * caso.fecha_nac_desconocida = 1 y la persona queda sin fecha de nacimiento.
 */
function fichaAdmiteFechaNacDesconocida(array $enfermedad): bool
{
    return nucleoAjuste($enfermedad, 'fecha_nac_desconocida') === true
        || reglasAjusteNucleo($enfermedad, 'fecha_nac_desconocida') !== [];
}

/**
 * Casilla "Desconocido" de la fecha de nacimiento, con el mismo aspecto que la
 * de campos/fecha.php y el mismo manejo en ficha.js (aplicarDesconocidos():
 * deshabilita y vacía el input marcado con data-con-desconocido). Por rama, se
 * ve solo en esa rama y ficha.js la desmarca al cambiar a otra; va envuelta en
 * un div porque .sym (display:flex) ganaría al atributo hidden. '' en las
 * fichas que no la declaran.
 */
function casillaFechaNacDesconocida(array $enfermedad, array $valoresCampos, bool $marcada): string
{
    if (!fichaAdmiteFechaNacDesconocida($enfermedad)) {
        return '';
    }
    $atributos = '';
    $reglas = reglasAjusteNucleo($enfermedad, 'fecha_nac_desconocida');
    if ($reglas) {
        $valores = array_merge(...array_column($reglas, 'valores'));
        $atributos = atributosRama($reglas[0]['campo_id'], $valores, false, in_array((string) ($valoresCampos[$reglas[0]['campo_id']] ?? ''), $valores, true));
    }

    return '<div' . $atributos . ' style="margin-top:4px"><label class="sym"><input type="checkbox" name="fecha_nac_desconocida" value="1" data-casilla-desconocido'
        . ($marcada ? ' checked' : '') . '> Desconocido</label></div>';
}

/** Atributos del input de la fecha de nacimiento cuando la ficha admite "Desconocido" ('' si no). */
function atributosFechaNacDesconocida(array $enfermedad, bool $marcada): string
{
    return fichaAdmiteFechaNacDesconocida($enfermedad) ? ' data-con-desconocido' . ($marcada ? ' disabled' : '') : '';
}

/**
 * Campos de la tarjeta núcleo "Investigador" (partials/investigador.php), en
 * su orden y con su etiqueta de siempre.
 */
const CAMPOS_INVESTIGADOR = [
    'nombre'              => 'Nombres y apellidos de quién investiga',
    'cargo'               => 'Cargo',
    'profesion'           => 'Profesión',
    'fecha_investigacion' => 'Fecha de investigación',
    'telefono'            => 'Teléfono',
    'email'               => 'Email',
];

/**
 * Etiqueta con la que se pinta un campo de la tarjeta "Investigador", o null
 * si la ficha no lo pide (y entonces tampoco se guarda). Con
 * nucleo_ajustes.investigador la ficha declara qué campos lleva la tarjeta,
 * con su etiqueta o true para la de siempre (A50, 2026-09-14: solo "Nombres y
 * apellidos del notificador", lo que pide el PDF). Sin ajuste, los seis; si
 * la ficha omite la tarjeta (nucleo_omitidos), ninguno.
 */
function campoInvestigador(array $enfermedad, string $campo): ?string
{
    if (nucleoOmitido($enfermedad, 'investigador')) {
        return null;
    }
    $ajuste = nucleoAjuste($enfermedad, 'investigador');
    if (!is_array($ajuste)) {
        return CAMPOS_INVESTIGADOR[$campo] ?? null;
    }
    $declarado = $ajuste['campos'][$campo] ?? null;
    if ($declarado === null) {
        return null;
    }

    return is_string($declarado) ? $declarado : (CAMPOS_INVESTIGADOR[$campo] ?? null);
}

/**
 * Etiqueta de un campo del núcleo: la que declara nucleo_ajustes.etiquetas
 * (B24, 2026-09-14: "Sexo al nacer", "Comunidad") o la de siempre.
 */
function etiquetaNucleo(array $enfermedad, string $campo, string $porDefecto): string
{
    $etiquetas = nucleoAjuste($enfermedad, 'etiquetas');

    return is_array($etiquetas) && is_string($etiquetas[$campo] ?? null) ? $etiquetas[$campo] : $porDefecto;
}

/**
 * nucleo_ajustes.hospitalizacion (2026-12-16): campo de la ficha que dice si
 * el paciente está hospitalizado, valores que lo activan y si además se pide
 * la fecha de ingreso (Registro PNP, leishmaniasis). Con él se piden Servicio
 * y N.° de cama (caso.hosp_*). null si la ficha no lo declara.
 *
 * Base de laboratorio (2026-12-17): "condicion_egreso_desde",
 * "fecha_ingreso_desde" y "fecha_egreso_desde" nombran los campos propios de
 * la ficha que ya traen ese dato (A95: "Condición de egreso"); la sábana los
 * lee de ahí. Sin "condicion_egreso_desde", el bloque pide la condición de
 * egreso común (caso.hosp_condicion_egreso, "egreso" => true).
 *
 * @return array{clave: string, valores: string[], fecha_ingreso: bool, egreso: bool, condicion_egreso_desde: ?string, fecha_ingreso_desde: ?string, fecha_egreso_desde: ?string}|null
 */
function hospitalizacionDeFicha(array $enfermedad): ?array
{
    $ajuste = nucleoAjuste($enfermedad, 'hospitalizacion');
    $clave = is_array($ajuste) ? ($ajuste['si']['clave'] ?? null) : null;
    $valores = is_array($ajuste) ? ($ajuste['si']['valores'] ?? null) : null;
    if (!is_string($clave) || !is_array($valores) || $valores === []) {
        return null;
    }
    $desde = fn(string $llave): ?string => is_string($ajuste[$llave] ?? null) && $ajuste[$llave] !== '' ? $ajuste[$llave] : null;

    return [
        'clave'                  => $clave,
        'valores'                => array_map('strval', $valores),
        'fecha_ingreso'          => ($ajuste['fecha_ingreso'] ?? false) === true,
        'egreso'                 => $desde('condicion_egreso_desde') === null,
        'condicion_egreso_desde' => $desde('condicion_egreso_desde'),
        'fecha_ingreso_desde'    => $desde('fecha_ingreso_desde'),
        'fecha_egreso_desde'     => $desde('fecha_egreso_desde'),
    ];
}

/**
 * nucleo_ajustes.fecha_alta_desde (A97, 2026-12-23): campos FECHA de la ficha
 * que dan la fecha de alta, en orden de preferencia (A97: alta de la
 * hospitalización y, si no, del tratamiento ambulatorio). Con él no se pide
 * «Fecha de alta» en «Observaciones adicionales (PNP)»: caso.fecha_alta se
 * copia del primero con dato (CasosController::fechaAltaDesdeFicha), así la
 * sábana y el registro individual la siguen leyendo de caso.fecha_alta.
 *
 * @return string[]
 */
function clavesFechaAlta(array $enfermedad): array
{
    $claves = nucleoAjuste($enfermedad, 'fecha_alta_desde');

    return is_array($claves) ? array_values(array_filter($claves, 'is_string')) : [];
}

/**
 * Condición de egreso común del bloque de hospitalización (2026-12-17,
 * caso.hosp_condicion_egreso), para las fichas que no la traen. "Fallecido"
 * no va: la defunción la marca la ficha (caso.fallecido) y la sábana la toma
 * de ahí.
 */
const CONDICIONES_EGRESO = [
    'ALTA'              => 'Alta',
    'REFERIDO'          => 'Referido / transferido',
    'RETIRO_VOLUNTARIO' => 'Retiro voluntario',
];

/**
 * Entrega del resultado de laboratorio al paciente (2026-12-17,
 * caso.resultado_entrega), en "Observaciones adicionales (PNP)".
 */
const ENTREGAS_RESULTADO = [
    'PENDIENTE' => 'Pendiente',
    'ENTREGADO' => 'Entregado',
    'ENVIADO'   => 'Enviado (al paciente o al servicio)',
];

/** Título de la tarjeta "Investigador" (nucleo_ajustes.investigador.titulo: "Notificador" en A50). */
function tituloInvestigador(array $enfermedad): string
{
    $ajuste = nucleoAjuste($enfermedad, 'investigador');

    return is_array($ajuste) && is_string($ajuste['titulo'] ?? null) ? $ajuste['titulo'] : 'Investigador';
}

/**
 * Condición del paciente (partials/condicion-paciente.php), en el orden en que
 * se pintan las tarjetas.
 */
const CONDICIONES_PACIENTE = [
    'EFECTIVO'        => 'Efectivo PNP',
    'EN_FORMACION'    => 'Personal en formación',
    'DERECHOHABIENTE' => 'Derechohabiente',
    'PARTICULAR'      => 'Particular',
];

/**
 * nucleo_ajustes.condiciones_paciente (P96, 2026-09-14): condiciones que la
 * ficha admite, siempre en el orden de CONDICIONES_PACIENTE. Un fallecido
 * fetal o neonatal no puede ser efectivo PNP. Sin el ajuste, todas. Con
 * $valoresCampos, las de la rama elegida (ver nucleoAjuste()).
 */
function condicionesPacientePermitidas(array $enfermedad, ?array $valoresCampos = null): array
{
    $declaradas = nucleoAjuste($enfermedad, 'condiciones_paciente', $valoresCampos);
    $todas = array_keys(CONDICIONES_PACIENTE);
    return is_array($declaradas) ? array_values(array_intersect($todas, $declaradas)) : $todas;
}

/**
 * Nombre en MAYÚSCULAS del padrón (RENIPRESS) pasado a nombre propio para
 * listados (2026-10-17): "POLICLINICO POLICIAL SAN DIEGO" -> "Policlinico
 * Policial San Diego". Conectores en minúscula y siglas (PNP, números
 * romanos) intactas. Un nombre que ya trae minúsculas se respeta tal cual.
 */
function nombreEnOracion(?string $nombre): string
{
    $nombre = (string) $nombre;
    if ($nombre === '' || mb_strtoupper($nombre, 'UTF-8') !== $nombre) {
        return $nombre;
    }
    $conectores = ['de', 'del', 'la', 'las', 'los', 'el', 'y', 'e', 'en', 'a', 'al'];
    $siglas = ['PNP', 'EESS', 'DIRSAPOL', 'DIRESA', 'MINSA', 'ESSALUD', 'UE', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X'];
    $primera = true;
    return preg_replace_callback('/\p{L}+/u', function (array $m) use (&$primera, $conectores, $siglas): string {
        $palabra = $m[0];
        $minuscula = mb_strtolower($palabra, 'UTF-8');
        $esPrimera = $primera;
        $primera = false;
        if (in_array($palabra, $siglas, true)) {
            return $palabra;
        }
        if (!$esPrimera && in_array($minuscula, $conectores, true)) {
            return $minuscula;
        }
        return mb_strtoupper(mb_substr($minuscula, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($minuscula, 1, null, 'UTF-8');
    }, $nombre);
}

/**
 * Documento de una persona para mostrar ("DNI 76540319"). Con
 * nucleo_ajustes.sin_documento una persona puede no tener documento (tipo
 * SIN_DOCUMENTO, número NULL): antes todas lo tenían y enmascararDocumento()
 * recibía siempre un texto.
 */
function documentoParaMostrar(?string $tipoDoc, ?string $numDoc, bool $enmascarar = false): string
{
    if ($tipoDoc === 'SIN_DOCUMENTO') {
        return 'Sin documento';
    }
    $numero = (string) $numDoc;

    return $tipoDoc . ' ' . ($enmascarar ? enmascararDocumento($numero) : $numero);
}

/**
 * campos_persona (Z21, 2026-09-12): claves de campo_def que se pintan dentro
 * de la tarjeta de identidad. Admite dos formas: una lista (van en la fila del
 * documento, como en Z21) o, desde P96 (2026-09-13), un objeto por fila:
 * {"documento": [...], "nacimiento": [...]} -- "nacimiento" es la fila de Sexo
 * y Fecha de nacimiento ("Hora de nacimiento" junto a su fecha). Sin $fila
 * devuelve todas, para quien solo necesita saber qué campos ya se pintaron.
 *
 * @return string[]
 */
function clavesCamposPersona(array $enfermedad, ?string $fila = null): array
{
    $declarados = jsonDeEnfermedad($enfermedad, 'campos_persona');
    $porFila = array_is_list($declarados) ? ['documento' => $declarados] : $declarados;
    if ($fila !== null) {
        return array_values($porFila[$fila] ?? []);
    }
    $todas = [];
    foreach ($porFila as $clavesDeLaFila) {
        $todas = array_merge($todas, array_values((array) $clavesDeLaFila));
    }

    return $todas;
}

/**
 * Hora "HH:MM" de 24 horas (campo TEXTO con "formato": "hora"), normalizada
 * con cero a la izquierda ("7:05" -> "07:05"). null si no es una hora válida.
 */
function horaValida(string $hora): ?string
{
    if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($hora), $partes)) {
        return null;
    }

    return sprintf('%02d:%s', (int) $partes[1], $partes[2]);
}

/**
 * Código CIE-10 (campo TEXTO con "formato": "cie10"): letra, dos dígitos y,
 * opcional, un punto con uno o dos caracteres ("P21.9", "P95"). Se normaliza
 * a mayúsculas y sin espacios, y se agrega el punto si falta ("p219" ->
 * "P21.9"). null si no tiene forma de código. Solo valida la forma: el
 * catálogo CIE-10 todavía no está en el sistema.
 */
function codigoCie10Normalizado(string $codigo): ?string
{
    $limpio = strtoupper(preg_replace('/\s+/', '', $codigo));
    if (!preg_match('/^([A-Z]\d{2})\.?([0-9A-Z]{1,2})?$/', $limpio, $partes)) {
        return null;
    }

    return $partes[1] . (isset($partes[2]) && $partes[2] !== '' ? '.' . $partes[2] : '');
}

/**
 * Código CIE-10 de un campo con "formato": "cie10", contra el catálogo oficial
 * del MINSA (tabla cie10, 2026-10-16): el código tal como figura en el
 * catálogo ("p219" -> "P21.9", "a18 51" -> "A1851") si existe y está activo;
 * null si no. Sin catálogo cargado, solo se valida la forma
 * (codigoCie10Normalizado()).
 */
function codigoCie10DelCatalogo(string $valor): ?string
{
    if (!\App\Models\Cie10::hayCatalogo()) {
        return codigoCie10Normalizado($valor);
    }
    $fila = \App\Models\Cie10::buscarPorCodigo($valor);

    return $fila && (int) $fila['activo'] === 1 ? $fila['codigo'] : null;
}

/** Mensaje para un código que codigoCie10DelCatalogo() rechazó. */
function errorCodigoCie10(string $valor): string
{
    if (!\App\Models\Cie10::hayCatalogo()) {
        return 'Ingresa un código CIE-10 válido: una letra, dos dígitos y, si corresponde, el subcódigo (P21.9).';
    }
    $fila = \App\Models\Cie10::buscarPorCodigo($valor);

    return $fila
        ? "El código {$fila['codigo']} está inactivo en el catálogo CIE-10 del MINSA."
        : 'No es un código del catálogo CIE-10 del MINSA. Escribe el código o parte del diagnóstico y elígelo de la lista.';
}

/** Descripción del catálogo CIE-10 del MINSA para ese código, o null. */
function descripcionCie10(string $codigo): ?string
{
    $fila = $codigo !== '' && \App\Models\Cie10::hayCatalogo() ? \App\Models\Cie10::buscarPorCodigo($codigo) : null;

    return $fila ? (string) $fila['descripcion'] : null;
}

/**
 * Cotejo por sexo del catálogo CIE-10 (2026-10-16): mensaje si el código
 * (ya validado por codigoCie10DelCatalogo()) está reservado al otro sexo que
 * el del paciente ('M'/'F'); null si es compatible o no hay sexo.
 */
function errorSexoCie10(string $codigo, string $sexoPaciente): ?string
{
    if ($sexoPaciente === '' || !\App\Models\Cie10::hayCatalogo()) {
        return null;
    }
    $fila = \App\Models\Cie10::buscarPorCodigo($codigo);
    if (!$fila || \App\Models\Cie10::compatibleConSexo($fila, $sexoPaciente)) {
        return null;
    }
    $soloPara = $fila['sexo'] === 'MUJER' ? 'mujeres' : 'hombres';
    $paciente = $sexoPaciente === 'F' ? 'femenino' : 'masculino';

    return "El código {$fila['codigo']} ({$fila['descripcion']}) es solo para {$soloPara} en el catálogo CIE-10 del MINSA y el paciente es de sexo {$paciente}. Revisa el código o el sexo del paciente.";
}

/**
 * Diagnóstico específico de un caso para listados y encabezados: el de un
 * registro PNP ("A27.0 · Leptospirosis", 2026-10-21) o, desde el 25/11, el de
 * una ficha que lo elige en una opción ("A97.0 · Dengue sin signos de
 * alarma", "B06 · Rubéola"; columna opcion_cie10 = Caso::SQL_OPCION_CIE10).
 * null si no hay uno más preciso que la ficha.
 */
function diagnosticoDelCaso(array $caso): ?string
{
    $codigo = (string) ($caso['cie10_dx'] ?? '');
    if ($codigo !== '' && str_starts_with((string) ($caso['cie10'] ?? ''), 'REG-')) {
        $nombre = \App\Models\Cie10Vigilancia::nombreDiagnostico($codigo);

        return $nombre !== null ? $codigo . ' · ' . $nombre : $codigo;
    }
    if (preg_match('/^(.*?)\s*\(CIE-10: ([A-Z0-9.]+)\)/u', (string) ($caso['opcion_cie10'] ?? ''), $m)) {
        return $m[2] . ' · ' . $m[1];
    }

    return null;
}

/** Solo el código: el específico (A97.0) si lo hay; si no, el de la ficha (A97). */
function cie10DelCaso(array $caso): string
{
    $diagnostico = diagnosticoDelCaso($caso);

    return $diagnostico !== null ? strtok($diagnostico, ' ') : (string) ($caso['cie10'] ?? '');
}

/** "P21.9 — Asfixia del nacimiento, no especificada", o el código solo si no está en el catálogo. */
function cie10Legible(string $codigo): string
{
    $descripcion = descripcionCie10($codigo);

    return $descripcion !== null ? $codigo . ' — ' . $descripcion : $codigo;
}

/**
 * IMC (kg/m²) con un decimal desde el peso en kg y la talla en cm (campos
 * "calculado": "imc", diagnósticos no sujetos a vigilancia, 2026-12-10). null
 * si falta alguno o no es un número positivo. La misma cuenta hace ficha.js.
 */
function imcDesdePesoTalla(mixed $pesoKg, mixed $tallaCm): ?float
{
    if (!is_numeric($pesoKg) || !is_numeric($tallaCm) || (float) $pesoKg <= 0 || (float) $tallaCm <= 0) {
        return null;
    }
    $metros = (float) $tallaCm / 100;

    return round((float) $pesoKg / ($metros * $metros), 1);
}

/**
 * Clasificación del IMC en adultos (OMS), campo "calculado":
 * "clasificacion_imc". En menores de 18 años no aplica: se valora con tablas
 * por edad y sexo. Sin edad conocida se clasifica como adulto.
 */
function clasificacionImc(?float $imc, ?int $edadAnios = null): string
{
    if ($imc === null) {
        return '';
    }
    if ($edadAnios !== null && $edadAnios < 18) {
        return 'Menor de 18 años: usar tablas por edad';
    }

    return match (true) {
        $imc < 18.5 => 'Bajo peso',
        $imc < 25   => 'Normal',
        $imc < 30   => 'Sobrepeso',
        $imc < 35   => 'Obesidad I',
        $imc < 40   => 'Obesidad II',
        default     => 'Obesidad III',
    };
}

/**
 * Campo TEXTO "calculado": "iniciales_fecha_nac" (B24, 2026-09-14). Código del
 * paciente de la NTS 115 (Anexo 3, ítem 6): primera letra del apellido paterno
 * (AP), del materno (AM), del primer nombre (N1) y del segundo nombre (N2), y
 * la fecha de nacimiento con dos dígitos para día, mes y año ("PMJC150390").
 * Cada letra es la primera palabra de su campo tal como está escrita, sin
 * tilde; la que falta (sin apellido materno o sin segundo nombre) queda como
 * guion, igual que el recuadro vacío del papel, y sin fecha de nacimiento van
 * seis guiones. La misma cuenta hace codigoInicialesFechaNac() en ficha.js.
 */
function codigoInicialesFechaNac(string $apellidoPaterno, string $apellidoMaterno, string $nombres, ?string $fechaNacIso): string
{
    $inicial = function (string $texto, int $palabra): string {
        $palabras = preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY);
        if (!isset($palabras[$palabra])) {
            return '-';
        }
        $letra = mb_strtoupper(mb_substr($palabras[$palabra], 0, 1, 'UTF-8'), 'UTF-8');

        return strtr($letra, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
    };
    $fecha = $fechaNacIso !== null ? fechaIsoValida($fechaNacIso) : null;

    return $inicial($apellidoPaterno, 0) . $inicial($apellidoMaterno, 0) . $inicial($nombres, 0) . $inicial($nombres, 1)
        . ($fecha !== null ? substr($fecha, 8, 2) . substr($fecha, 5, 2) . substr($fecha, 2, 2) : '------');
}

/**
 * nucleo_condicional (cotejo Z21, 2026-09-11): un bloque del núcleo
 * ('etnia', 'residencia') que solo aplica cuando un campo_def de la misma
 * ficha toma uno de ciertos valores -- en Z21, Etnia y Residencia habitual
 * solo los pide la Sección I (gestante), no la II (niño). null si el bloque
 * no está condicionado (o si la clave declarada ya no existe).
 *
 * @return array{campo: array, valores: string[]}|null
 */
function condicionNucleo(array $enfermedad, string $bloque): ?array
{
    foreach (jsonDeEnfermedad($enfermedad, 'nucleo_condicional') as $regla) {
        if (!in_array($bloque, $regla['bloques'] ?? [], true)) {
            continue;
        }
        $campoDisparador = CampoDef::porClave((int) $enfermedad['id'], (string) ($regla['clave'] ?? ''));
        return $campoDisparador ? ['campo' => $campoDisparador, 'valores' => array_map('strval', $regla['valores'] ?? [])] : null;
    }
    return null;
}

/**
 * nucleo_condicional.valor_fijo (pedido del usuario, 2026-09-12): qué se
 * guarda en un bloque del núcleo cuando la rama elegida NO lo pregunta --
 * en Z21, sexo = F en la ficha de la gestante, que por definición es mujer.
 * null si la ficha no declara un valor fijo para ese bloque.
 */
function valorFijoNucleo(array $enfermedad, string $bloque): ?string
{
    foreach (jsonDeEnfermedad($enfermedad, 'nucleo_condicional') as $regla) {
        if (!in_array($bloque, $regla['bloques'] ?? [], true)) {
            continue;
        }
        $fijo = $regla['valor_fijo'][$bloque] ?? null;
        return is_string($fijo) && $fijo !== '' ? $fijo : null;
    }

    return null;
}

/**
 * nucleo_condicional, bloque 'persona' (pedido del usuario, 2026-09-12): la
 * tarjeta "Datos de la persona" solo tiene sentido cuando ya se sabe DE QUIÉN
 * son esos datos -- en Z21, la gestante o el niño nacido expuesto. Devuelve los
 * trozos de HTML de esa tarjeta: un aviso que la reemplaza mientras no hay
 * valor elegido, los atributos que la ocultan, y su título según la rama.
 * En las fichas que no lo declaran, aviso y atributos son '' y el título es el
 * genérico: su HTML no cambia.
 *
 * No usa .dep-wrap a propósito: evaluarDependencias() (ficha.js) BORRA los
 * valores de todo lo que oculta, y al abrir la ficha sin rama elegida dejaría
 * en blanco el tipo de documento y la condición del paciente. El conmutador
 * propio, actualizarTarjetaPersona(), solo muestra u oculta.
 *
 * @return array{aviso: string, atributos: string, titulo: string}
 */
function tarjetaPersonaCondicional(array $enfermedad, array $valoresCampos, string $numeroSeccion = '2'): array
{
    // nucleo_ajustes.titulo_persona (P96, 2026-09-13): "Datos del fallecido".
    $tituloGenerico = nucleoAjuste($enfermedad, 'titulo_persona') ?? 'Datos de la persona';
    $regla = null;
    foreach (jsonDeEnfermedad($enfermedad, 'nucleo_condicional') as $candidata) {
        if (in_array('persona', $candidata['bloques'] ?? [], true)) {
            $regla = $candidata;
            break;
        }
    }
    $campoDisparador = $regla ? CampoDef::porClave((int) $enfermedad['id'], (string) ($regla['clave'] ?? '')) : null;
    if (!$campoDisparador) {
        return ['aviso' => '', 'atributos' => '', 'titulo' => e($tituloGenerico)];
    }

    $valores = array_map('strval', $regla['valores'] ?? []);
    $titulos = is_array($regla['titulos'] ?? null) ? $regla['titulos'] : [];
    $valorActual = (string) ($valoresCampos[(int) $campoDisparador['id']] ?? '');
    $visible = in_array($valorActual, $valores, true);

    $titulo = '';
    foreach ($titulos as $valorTitulo => $textoTitulo) {
        $esActual = $visible && (string) $valorTitulo === $valorActual;
        $titulo .= '<span data-titulo-para="' . e((string) $valorTitulo) . '"' . ($esActual ? '' : ' hidden') . '>' . e((string) $textoTitulo) . '</span>';
    }
    $hayTituloActual = $visible && array_key_exists($valorActual, $titulos);
    $titulo .= '<span data-titulo-para=""' . ($hayTituloActual ? ' hidden' : '') . '>' . e($tituloGenerico) . '</span>';

    $atributos = ' data-tarjeta-persona="campo_' . (int) $campoDisparador['id'] . '" data-valores="' . e(implode(',', $valores)) . '"'
        . ($visible ? '' : ' hidden');

    $aviso = '<div class="card section" data-tarjeta-persona-aviso' . ($visible ? ' hidden' : '') . '>'
        . '<div class="section-head"><span class="section-num">' . e($numeroSeccion) . '</span><h3>' . e($tituloGenerico) . '</h3></div>'
        . '<div class="section-body"><p style="color:var(--muted);font-size:13px;margin:0">'
        . e((string) ($regla['aviso'] ?? 'Completa primero el campo que indica de quién son estos datos.'))
        . '</p></div></div>';

    return ['aviso' => $aviso, 'atributos' => $atributos, 'titulo' => $titulo];
}

/**
 * Envoltura .dep-wrap para un bloque del núcleo condicionado: misma mecánica
 * que cualquier depende_de (ficha.js lo muestra/oculta y limpia sus valores
 * al ocultarse). ['', ''] si el bloque no está condicionado, así el HTML de
 * las fichas que no lo declaran no cambia.
 *
 * @return array{0: string, 1: string}
 */
function envolturaNucleoCondicional(array $enfermedad, string $bloque, array $valoresCampos): array
{
    $condicion = condicionNucleo($enfermedad, $bloque);
    if (!$condicion) {
        return ['', ''];
    }
    $idDisparador = (int) $condicion['campo']['id'];
    $visible = in_array((string) ($valoresCampos[$idDisparador] ?? ''), $condicion['valores'], true);
    $abre = '<div class="dep-wrap" data-depende-de="campo_' . $idDisparador . '" data-valor-activador="'
        . e(implode(',', $condicion['valores'])) . '"' . ($visible ? '' : ' hidden') . '>';
    return [$abre, '</div>'];
}

/**
 * Normaliza un nombre propio guardado en mayúsculas sostenidas (ej. nombres
 * de establecimiento en el padrón RENIPRESS) a capitalización de título,
 * para no mostrarlo "GRITANDO" en la interfaz.
 */
function capitalizarNombre(string $texto): string
{
    return mb_convert_case(mb_strtolower($texto, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
}

function iniciales(string $nombreCompleto): string
{
    $palabras = preg_split('/\s+/', trim($nombreCompleto));
    $palabras = array_filter($palabras);

    if (empty($palabras)) {
        return '';
    }

    if (count($palabras) === 1) {
        return mb_strtoupper(mb_substr($palabras[0], 0, 2));
    }

    $primera = mb_substr(reset($palabras), 0, 1);
    $ultima = mb_substr(end($palabras), 0, 1);

    return mb_strtoupper($primera . $ultima);
}

/**
 * Convierte dd/mm/aaaa a aaaa-mm-dd. Devuelve null si el texto no es una
 * fecha real (rechaza cosas como 31/02/2026, no solo un formato inválido).
 */
function fechaDmyAIso(string $dmy): ?string
{
    $dmy = trim($dmy);
    if (!preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $dmy, $m)) {
        return null;
    }
    [, $dia, $mes, $anio] = $m;
    if (!checkdate((int) $mes, (int) $dia, (int) $anio)) {
        return null;
    }

    return sprintf('%04d-%02d-%02d', $anio, $mes, $dia);
}

/**
 * Valida una fecha aaaa-mm-dd (formato nativo de <input type="date">).
 * Devuelve la misma cadena si es una fecha real, o null si no lo es
 * (incluye 31/02, o cualquier texto fuera de formato que llegue a un POST
 * manipulado a mano, ya que el navegador no garantiza el formato).
 *
 * También rechaza años fuera de [1900, año actual + 1]: checkdate() por sí
 * solo acepta cualquier año (1500, 2206...) como "fecha real". Los atributos
 * min/max del <input type="date"> ya evitan esto al usar el navegador; este
 * límite es la misma regla aplicada en el servidor, por si el POST no pasó
 * por el control del navegador.
 */
function fechaIsoValida(?string $iso): ?string
{
    $iso = trim((string) $iso);
    if (!preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $iso, $m)) {
        return null;
    }
    [, $anio, $mes, $dia] = $m;
    if (!checkdate((int) $mes, (int) $dia, (int) $anio)) {
        return null;
    }
    if ((int) $anio < 1900 || (int) $anio > ((int) date('Y') + 1)) {
        return null;
    }

    return $iso;
}

/**
 * "AAAA-MM-DDTHH:MM" válido (lo que envía un <input type="datetime-local">;
 * también se acepta con espacio) o null. Mismos límites de año que
 * fechaIsoValida(). Para las FECHA con "con_hora" (O95, 2026-10-15).
 */
function fechaHoraIsoValida(?string $valor): ?string
{
    if (!preg_match('#^(\d{4}-\d{2}-\d{2})[T ](\d{2}):(\d{2})(?::\d{2})?$#', trim((string) $valor), $m)) {
        return null;
    }
    if (!fechaIsoValida($m[1]) || (int) $m[2] > 23 || (int) $m[3] > 59) {
        return null;
    }

    return "{$m[1]}T{$m[2]}:{$m[3]}";
}

function fechaIsoADmy(?string $iso): string
{
    if (empty($iso)) {
        return '';
    }
    $dt = DateTime::createFromFormat('Y-m-d', substr($iso, 0, 10));

    return $dt ? $dt->format('d/m/Y') : '';
}

/**
 * Primer día (domingo) de una semana epidemiológica del calendario del MINSA
 * (CDC Perú): las semanas van de domingo a sábado y la SE 1 de un año es la que
 * contiene el 4 de enero, es decir, la primera con al menos 4 días de ese año.
 * Así la SE 1 de 2025 empieza el 29/12/2024 y la de 2026 el 04/01/2026, como
 * en los calendarios epidemiológicos de pared de la DGE. Una semana mayor que
 * las que tiene el año sigue contando en el siguiente.
 */
function inicioSemanaEpidemiologica(int $anio, int $semana = 1): DateTimeImmutable
{
    $cuatroDeEnero = new DateTimeImmutable(sprintf('%04d-01-04', $anio), new DateTimeZone('UTC'));
    $domingoSemana1 = $cuatroDeEnero->modify('-' . $cuatroDeEnero->format('w') . ' days');

    return $domingoSemana1->modify('+' . (($semana - 1) * 7) . ' days');
}

/** Semanas epidemiológicas del año: 52, o 53 cuando le toca (2025 tiene 53). */
function semanasEpidemiologicasDelAnio(int $anio): int
{
    return intdiv(inicioSemanaEpidemiologica($anio)->diff(inicioSemanaEpidemiologica($anio + 1))->days, 7);
}

/**
 * Semana epidemiológica de una fecha, según el calendario del MINSA (ver
 * inicioSemanaEpidemiologica()). El año es el de la semana, no el de la fecha:
 * el 01/01/2026 es SE 53 de 2025.
 *
 * Hasta el 2026-09-14 se usaba la semana ISO-8601 (lunes a domingo), que en
 * 2026 numeraba casi todos los días una semana de más; los casos guardados se
 * recalcularon con sql/migraciones/recalcular_semana_epidemiologica_minsa.php.
 */
function semanaEpidemiologica(string $fechaIso): array
{
    $fecha = new DateTimeImmutable((new DateTime($fechaIso))->format('Y-m-d'), new DateTimeZone('UTC'));
    $anio = (int) $fecha->format('Y');
    if ($fecha >= inicioSemanaEpidemiologica($anio + 1)) {
        $anio++;
    } elseif ($fecha < inicioSemanaEpidemiologica($anio)) {
        $anio--;
    }

    return [
        'anio'   => $anio,
        'semana' => intdiv(inicioSemanaEpidemiologica($anio)->diff($fecha)->days, 7) + 1,
    ];
}

/**
 * Reconstruye el query string de un listado paginado conservando los
 * filtros activos y solo cambiando la página (o lo que se pase en $sobrescribir).
 */
function queryConPagina(array $filtros, array $sobrescribir = []): string
{
    return http_build_query(array_filter(array_merge($filtros, $sobrescribir), fn($v) => $v !== '' && $v !== null));
}

/**
 * Enmascara un número de documento para listados: primer dígito, cuatro
 * puntos fijos y los últimos tres dígitos (mismo patrón que el mockup).
 */
function enmascararDocumento(string $numDoc): string
{
    $largo = mb_strlen($numDoc);
    if ($largo <= 4) {
        return $numDoc;
    }

    return mb_substr($numDoc, 0, 1) . '••••' . mb_substr($numDoc, -3);
}

/**
 * Una línea por fila llenada de un campo MATRIZ, para la vista Ver:
 * "ELISA NS1-Dengue — Positivo · Fecha de resultado: 10/11/2026". Lee los
 * tres formatos de partials/campos/matriz.php: fila = "COLUMNA" (todas las
 * columnas radio), fila = [índice => texto] (libres) y fila con '_radio' o
 * '_radio_<grupo>' (mezcla). Las filas vacías, o solo con «No realizado», no
 * aparecen.
 */
function textoFilasMatriz(array $config, array $valores): array
{
    $filas = $config['filas'] ?? [];
    $columnas = $config['columnas'] ?? [];
    $opcion = function (string $valor): string {
        $abreviaturas = ['SI' => 'Sí', 'SÍ' => 'Sí', 'NO' => 'No', 'IGN' => 'Ignorado', 'DIM' => 'Disminuido',
                         'AUS' => 'Ausente', 'NORM' => 'Normal', 'PRES' => 'Presente'];
        $mayus = mb_strtoupper(trim($valor));
        if (isset($abreviaturas[$mayus])) {
            return $abreviaturas[$mayus];
        }
        // "NO REALIZADO" -> "No realizado"; lo que no está en mayúsculas queda igual.
        return $mayus === trim($valor) ? mb_strtoupper(mb_substr($mayus, 0, 1)) . mb_strtolower(mb_substr($mayus, 1)) : trim($valor);
    };
    $grupos = [];
    foreach (array_keys($config['grupos_columnas'] ?? []) as $nombreGrupo) {
        $slug = trim(preg_replace('/[^a-z0-9]+/', '_', strtr(mb_strtolower(trim((string) $nombreGrupo), 'UTF-8'),
            ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'])), '_');
        $grupos['_radio_' . $slug] = (string) $nombreGrupo;
    }
    $lineas = [];
    foreach ($valores as $indiceFila => $fila) {
        $partes = [];
        if (is_array($fila)) {
            if (trim((string) ($fila['_radio'] ?? '')) !== '') {
                $partes[] = $opcion((string) $fila['_radio']);
            }
            foreach ($fila as $clave => $valor) {
                $valor = is_scalar($valor) ? trim((string) $valor) : '';
                if ($valor === '') {
                    continue;
                }
                if (isset($grupos[$clave])) {
                    $partes[] = $grupos[$clave] . ': ' . $opcion($valor);
                } elseif (ctype_digit((string) $clave)) {
                    $columna = trim((string) ($columnas[(int) $clave] ?? ''));
                    $texto = str_contains(mb_strtoupper($columna), 'FECHA') ? (fechaIsoADmy($valor) ?: $valor) : $valor;
                    $partes[] = $columna !== '' ? $columna . ': ' . $texto : $texto;
                }
            }
        } elseif (is_scalar($fila) && trim((string) $fila) !== '') {
            $partes[] = $opcion((string) $fila);
        }
        // "No realizado" sola (A97: el formulario la marca por defecto en
        // todas las filas) no aporta: solo se listan las pruebas hechas.
        if ($partes && $partes !== ['No realizado']) {
            $etiquetaFila = trim((string) ($filas[$indiceFila] ?? ''));
            $lineas[] = ($etiquetaFila !== '' ? $etiquetaFila : '#' . ((int) $indiceFila + 1)) . ' — ' . implode(' · ', $partes);
        }
    }
    return $lineas;
}

/**
 * Texto legible de un valor guardado en caso_valor, para la vista de solo
 * lectura de la ficha (Ver). $campo es una fila de campo_def.
 */
function campoValorTexto(array $campo, ?string $valorCrudo): string
{
    if ($valorCrudo === null || $valorCrudo === '') {
        return '—';
    }
    // "desconocido" (A50, 2026-09-14): FECHA o NUMERO marcado "Desconocido".
    if ($valorCrudo === VALOR_DESCONOCIDO && in_array($campo['tipo'], ['FECHA', 'NUMERO'], true)) {
        return 'Desconocido';
    }
    switch ($campo['tipo']) {
        case 'BOOLEANO':
            return $valorCrudo === '1' ? 'Sí' : 'No';
        case 'SI_NO':
            $decodSiNo = json_decode($valorCrudo, true);
            $marcado = is_array($decodSiNo) ? ($decodSiNo['marcado'] ?? '') : '';
            return ['SI' => 'Sí', 'NO' => 'No', 'IGNORADO' => 'Ignorado'][$marcado] ?? '—';
        case 'SI_NO_FECHA':
            // {"marcado": SI|NO|IGNORADO, "fecha": AAAA-MM-DD, "especificar": texto}
            // (partials/campos/si-no-fecha.php): "Sí · 08/10/2026 · texto".
            // Antes caía al final y "ver" mostraba el JSON (2026-10-16).
            $decodSiNoFecha = json_decode($valorCrudo, true);
            if (!is_array($decodSiNoFecha)) {
                return $valorCrudo;
            }
            $marcado = (string) ($decodSiNoFecha['marcado'] ?? '');
            $partes = [['SI' => 'Sí', 'NO' => 'No', 'IGNORADO' => 'Ignorado'][$marcado] ?? ''];
            if ($marcado === 'SI') {
                $partes[] = fechaIsoADmy((string) ($decodSiNoFecha['fecha'] ?? ''));
                $partes[] = trim((string) ($decodSiNoFecha['especificar'] ?? ''));
            }
            return implode(' · ', array_filter($partes, fn($parte) => $parte !== '')) ?: '—';
        case 'FECHA':
            if (!empty((json_decode((string) ($campo['config'] ?? ''), true) ?: [])['con_hora'])) {
                $fechaHora = fechaHoraIsoValida($valorCrudo);
                return $fechaHora ? fechaIsoADmy($fechaHora) . ' ' . substr($fechaHora, 11, 5) : (fechaIsoADmy($valorCrudo) ?: '—');
            }
            return fechaIsoADmy($valorCrudo) ?: '—';
        case 'GRUPO_SI_NO':
            // {"CODIGO": "SI"|"NO"|"IGNORADO", ...}, en el orden del catálogo
            // (el de partials/campos/grupo-si-no.php): "Fiebre: Sí; Trismus: No".
            $decodGrupo = json_decode($valorCrudo, true);
            if (!is_array($decodGrupo)) {
                return $valorCrudo;
            }
            $etiquetasSiNo = ['SI' => 'Sí', 'NO' => 'No', 'IGNORADO' => 'Ignorado'];
            $itemsGrupo = $campo['catalogo_id'] ? CatalogoItem::porCatalogo((int) $campo['catalogo_id']) : [];
            $partesGrupo = [];
            foreach ($itemsGrupo as $item) {
                $respuesta = $decodGrupo[$item['valor']] ?? '';
                if ($respuesta !== '') {
                    $partesGrupo[] = $item['etiqueta'] . ': ' . ($etiquetasSiNo[$respuesta] ?? $respuesta);
                }
                unset($decodGrupo[$item['valor']]);
            }
            foreach ($decodGrupo as $codigo => $respuesta) {
                if ($respuesta !== '' && $respuesta !== null) {
                    $partesGrupo[] = $codigo . ': ' . ($etiquetasSiNo[$respuesta] ?? $respuesta);
                }
            }
            return implode('; ', $partesGrupo) ?: '—';
        case 'SELECT':
        case 'MULTISELECT':
            $opciones = $campo['catalogo_id'] ? CatalogoItem::porCatalogo((int) $campo['catalogo_id']) : [];
            $mapa = array_column($opciones, 'etiqueta', 'valor');
            $valores = $campo['tipo'] === 'MULTISELECT' ? explode(',', $valorCrudo) : [$valorCrudo];
            return implode(', ', array_map(fn($v) => $mapa[$v] ?? $v, $valores));
        case 'MATRIZ':
            $decoded = json_decode($valorCrudo, true);
            if (!is_array($decoded) || empty($decoded)) {
                return '—';
            }
            // "Contactos por lugar" (B26, B01, A37.0; 2026-10-15, pedido del
            // usuario): una línea por lugar en vez de "Registrado (n ítems)".
            if (str_ends_with((string) ($campo['clave'] ?? ''), '_contactos_por_lugar') && array_is_list($decoded)) {
                $lineasLugar = array_values(array_filter(array_map('textoContactoPorLugar', $decoded)));
                return $lineasLugar ? implode("
", $lineasLugar) : '—';
            }
            if (($campo['clave'] ?? '') === 'b55_lesiones') {
                $items = [];
                foreach ($decoded as $idx => $les) {
                    $items[] = textoLesionB55($les, $idx + 1);
                }
                return implode("
", $items) ?: '—';
            }
            if (($campo['clave'] ?? '') === 'b55_compromiso_de_estructuras') {
                // Mismo diccionario clave->etiqueta que
                // partials/campos/leishmaniasis-mucosa.php (la única fuente
                // real de esas claves -- el "filas" del manifiesto para este
                // campo no se usa, ver [[cotejo_leishmaniasis_b55_revision]]).
                $etiquetasEstructuras = [
                    'nariz_narinas' => 'Narinas', 'nariz_1_3_anterior' => '1/3 anterior',
                    'nariz_septo' => 'Septo nasal', 'nariz_cornetes' => 'Cornetes',
                    'boca_labios' => 'Labios', 'boca_arcada' => 'Arcada dental',
                    'boca_paladar' => 'Paladar (duro / blando)', 'boca_uvula' => 'Úvula',
                    'faringe' => 'Faringe / Rinofaringe', 'epiglotis' => 'Epiglotis',
                    'cuerdas_vocales' => 'Cuerdas vocales', 'otras_estructuras' => 'Otras estructuras',
                ];
                $afectadas = [];
                foreach ($decoded as $est => $vals) {
                    if (!empty($vals['compromiso']) || !empty($vals['eritema']) || !empty($vals['ulcera']) || !empty($vals['edema']) || !empty($vals['infiltracion'])) {
                        $signos = [];
                        if (!empty($vals['eritema'])) $signos[] = 'Eritema';
                        if (!empty($vals['edema'])) $signos[] = 'Edema';
                        if (!empty($vals['infiltracion'])) $signos[] = 'Infiltración';
                        if (!empty($vals['ulcera'])) $signos[] = 'Úlcera';
                        $lblSignos = $signos ? ' [' . implode(', ', $signos) . ']' : '';
                        $afectadas[] = ($etiquetasEstructuras[$est] ?? ucfirst(str_replace('_', ' ', $est))) . $lblSignos;
                    }
                }
                return $afectadas ? implode('; ', $afectadas) : 'Sin compromiso de estructuras mucosas';
            }
            // MATRIZ con "opciones_por_fila" (cotejo Z21, 2026-09-11): acá sí
            // se puede armar una línea legible por fila -- cada fila tiene
            // nombre propio y pocas columnas ("1.er PCR: 01/09/2026,
            // Positivo"). El resto de las matrices (A80, B26...) conserva el
            // resumen de siempre, para no cambiar lo que ya se revisó.
            $configMatrizTexto = json_decode((string) ($campo['config'] ?? '{}'), true) ?: [];
            if (!empty($configMatrizTexto['opciones_por_fila'])) {
                $filasMatrizTexto = $configMatrizTexto['filas'] ?? [];
                $columnasMatrizTexto = $configMatrizTexto['columnas'] ?? [];
                $lineasMatrizTexto = [];
                foreach ($decoded as $indiceFila => $celdasFila) {
                    if (!is_array($celdasFila)) {
                        continue;
                    }
                    $partesFila = [];
                    foreach ($celdasFila as $indiceColumna => $valorCelda) {
                        if (!ctype_digit((string) $indiceColumna)) {
                            continue; // subclaves internas (_radio y compañía)
                        }
                        $valorCelda = trim((string) $valorCelda);
                        if ($valorCelda === '') {
                            continue;
                        }
                        $etiquetaColumna = (string) ($columnasMatrizTexto[(int) $indiceColumna] ?? '');
                        $partesFila[] = str_contains(mb_strtoupper($etiquetaColumna), 'FECHA')
                            ? (fechaIsoADmy($valorCelda) ?: $valorCelda)
                            : $valorCelda;
                    }
                    if ($partesFila) {
                        $lineasMatrizTexto[] = ($filasMatrizTexto[$indiceFila] ?? ('#' . ((int) $indiceFila + 1)))
                            . ': ' . implode(', ', $partesFila);
                    }
                }
                return $lineasMatrizTexto ? implode("
", $lineasMatrizTexto) : '—';
            }
            // Resto de matrices (A97 laboratorio, A80, P35.0, Y59.0...;
            // 2026-11-12): una línea por fila llenada en vez de
            // "Registrado (n ítems)", que no decía qué se registró.
            $lineasMatriz = textoFilasMatriz($configMatrizTexto, $decoded);
            if (!$lineasMatriz) {
                return str_contains($valorCrudo, '"NO REALIZADO"') ? 'Ninguna prueba realizada' : '—';
            }
            return implode("
", $lineasMatriz);
        default:
            // TEXTO "formato": "distrito" (V99, 2026-10-08): se guarda el id
            // del distrito; se lee "Distrito, Provincia, Departamento".
            $formatoTextoVer = $campo['tipo'] === 'TEXTO'
                ? ((json_decode((string) ($campo['config'] ?? ''), true) ?: [])['formato'] ?? null)
                : null;
            if ($formatoTextoVer === 'distrito') {
                return ubigeoLegible($valorCrudo) ?? $valorCrudo;
            }
            if (in_array($formatoTextoVer, ['departamento', 'provincia'], true)) {
                return trim((string) (filaUbigeo($formatoTextoVer, $valorCrudo)['nombre'] ?? '')) ?: $valorCrudo;
            }
            // "cie10" (2026-10-16): el código con su descripción del catálogo MINSA.
            if ($formatoTextoVer === 'cie10') {
                return cie10Legible($valorCrudo);
            }
            return $valorCrudo;
    }
}

/**
 * Fila del padrón de un nivel del ubigeo ('departamento', 'provincia' o
 * 'distrito') por id, tal cual string (01 no es 1); null si no existe.
 */
function filaUbigeo(string $nivel, string $id): ?array
{
    if (!in_array($nivel, ['departamento', 'provincia', 'distrito'], true)) {
        throw new \InvalidArgumentException("Nivel de ubigeo desconocido: {$nivel}");
    }
    $consulta = \App\Core\Database::conexion()->prepare("SELECT * FROM {$nivel} WHERE id = :id");
    $consulta->execute(['id' => $id]);
    $fila = $consulta->fetch();
    return $fila ?: null;
}

/** "Distrito, Provincia, Departamento" de un id de distrito; null si no existe. */
function ubigeoLegible(string $distritoId): ?string
{
    $consulta = \App\Core\Database::conexion()->prepare(
        'SELECT d.nombre AS distrito, p.nombre AS provincia, dep.nombre AS departamento
           FROM distrito d
           JOIN provincia p ON p.id = d.provincia_id
           JOIN departamento dep ON dep.id = d.departamento_id
          WHERE d.id = :id'
    );
    $consulta->execute(['id' => $distritoId]);
    $fila = $consulta->fetch();
    return $fila ? implode(', ', array_map('trim', [$fila['distrito'], $fila['provincia'], $fila['departamento']])) : null;
}

/**
 * Secuencia ordenada de semanas epidemiológicas entre dos pares (año, SE),
 * inclusive, para rellenar de ceros las semanas sin casos en la curva
 * epidemiológica (el conteo real de cada semana lo resuelve SQL; esto solo
 * genera el calendario de semanas a mostrar).
 *
 * @return array<int, array{anio: int, semana: int}>
 */
function semanasEnRango(int $anioDesde, int $seDesde, int $anioHasta, int $seHasta): array
{
    // Se avanza de domingo en domingo (calendario del MINSA) y cada semana se
    // vuelve a numerar con semanaEpidemiologica(): así los años de 53 semanas
    // salen solos.
    $cursor = inicioSemanaEpidemiologica($anioDesde, $seDesde);
    $fin = inicioSemanaEpidemiologica($anioHasta, $seHasta);

    $semanas = [];
    while ($cursor <= $fin) {
        $semanas[] = semanaEpidemiologica($cursor->format('Y-m-d'));
        $cursor = $cursor->modify('+7 days');
    }

    return $semanas;
}

function edadDesdeFecha(?string $fechaNacIso): ?int
{
    if (empty($fechaNacIso)) {
        return null;
    }
    $nacimiento = DateTime::createFromFormat('Y-m-d', substr($fechaNacIso, 0, 10));
    if (!$nacimiento) {
        return null;
    }

    return $nacimiento->diff(new DateTime())->y;
}

/**
 * Etiqueta de enfermedad.tipo_notif (2026-10-16: + MENSUAL, B24 según la
 * NTS 115). $conPrefijo da "Notificación mensual" para el encabezado.
 */
function etiquetaTipoNotif(?string $tipo, bool $conPrefijo = false): string
{
    $etiqueta = ['INMEDIATA' => 'Inmediata', 'SEMANAL' => 'Semanal', 'MENSUAL' => 'Mensual'][$tipo] ?? (string) $tipo;

    return $conPrefijo ? 'Notificación ' . mb_strtolower($etiqueta) : $etiqueta;
}

/**
 * Edad para mostrar en las fichas que no capturan edad con unidad
 * (2026-10-16): en años y, para menores de un año, en meses o días ("8
 * meses", "12 días"; antes "0 años"). $referenciaIso es la fecha hasta la que
 * se cuenta (nucleo_ajustes.edad_a_la_fecha: P96, la edad al fallecer); sin
 * ella, hoy. $compacta da "34a", "8m", "12d" para el listado.
 */
function edadLegible(?string $fechaNacIso, ?string $referenciaIso = null, bool $compacta = false): ?string
{
    if (empty($fechaNacIso)) {
        return null;
    }
    $referenciaIso = $referenciaIso && fechaIsoValida(substr($referenciaIso, 0, 10)) ? substr($referenciaIso, 0, 10) : null;
    $edad = edadConUnidadDesdeFecha($fechaNacIso, $referenciaIso, ['ANIOS', 'MESES', 'DIAS']);
    if ($edad === null) {
        return null;
    }
    if ($edad['valor'] === 0) {
        return $compacta ? '0d' : 'menos de 1 día';
    }
    if ($compacta) {
        return $edad['valor'] . ['ANIOS' => 'a', 'MESES' => 'm', 'SEMANAS' => 's', 'DIAS' => 'd'][$edad['unidad']];
    }
    $unidades = ['ANIOS' => ['año', 'años'], 'MESES' => ['mes', 'meses'], 'SEMANAS' => ['semana', 'semanas'], 'DIAS' => ['día', 'días']][$edad['unidad']];

    return $edad['valor'] . ' ' . $unidades[$edad['valor'] === 1 ? 0 : 1];
}

/**
 * Edad (valor + unidad) calculada desde fecha de nacimiento hasta una
 * fecha de referencia (por defecto hoy), para fichas que declaran
 * `unidades_edad` (Entrada F, PETICION_MAPEO_Y_EDAD.md Parte 2 -- híbrido
 * decidido el 2026-08-27: si hay fecha de nacimiento, la edad se calcula;
 * el input manual queda solo de respaldo cuando no se conoce).
 *
 * Elige la unidad más gruesa de $unidadesPermitidas con valor > 0 (evita
 * "0 años" cuando en realidad son "8 meses"); si todas dan 0 (nacido el
 * mismo día de la referencia), usa la más gruesa disponible con su valor
 * real. "Meses" es el total de meses transcurridos (no el resto tras
 * restar años): necesario cuando la ficha no admite ANIOS (P35.0) y la
 * persona ya tiene más de un año -- no se trunca a 0-11.
 *
 * Solo contempla ANIOS/MESES/DIAS -- ninguna ficha declara hoy HORAS/
 * MINUTOS (reservadas para Y59.0 a futuro); si $unidadesPermitidas no
 * trae ninguna de las 3, devuelve null.
 *
 * @param string[] $unidadesPermitidas
 * @return array{valor:int, unidad:string}|null
 */
function edadConUnidadDesdeFecha(string $fechaNacIso, ?string $fechaReferenciaIso, array $unidadesPermitidas): ?array
{
    $nacimiento = DateTime::createFromFormat('Y-m-d', substr($fechaNacIso, 0, 10));
    if (!$nacimiento) {
        return null;
    }
    $referencia = $fechaReferenciaIso ? DateTime::createFromFormat('Y-m-d', substr($fechaReferenciaIso, 0, 10)) : null;
    if (!$referencia) {
        $referencia = new DateTime();
    }
    if ($referencia < $nacimiento) {
        return null; // fecha de nacimiento posterior a la referencia: dato inconsistente, no calcular
    }

    $diff = $nacimiento->diff($referencia);
    $valoresPorUnidad = [
        'ANIOS' => $diff->y,
        'MESES' => $diff->y * 12 + $diff->m,
        // Semanas (2026-12-14, pedido de Epidemiología: "32 S"): las completas.
        'SEMANAS' => intdiv((int) $diff->days, 7),
        'DIAS'  => (int) $diff->days,
    ];

    $disponibles = array_values(array_intersect(['ANIOS', 'MESES', 'SEMANAS', 'DIAS'], $unidadesPermitidas));
    if (!$disponibles) {
        return null;
    }
    foreach ($disponibles as $unidad) {
        if ($valoresPorUnidad[$unidad] > 0) {
            return ['valor' => $valoresPorUnidad[$unidad], 'unidad' => $unidad];
        }
    }

    return ['valor' => $valoresPorUnidad[$disponibles[0]], 'unidad' => $disponibles[0]];
}
