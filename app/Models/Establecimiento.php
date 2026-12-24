<?php
namespace App\Models;

use App\Core\Database;
use App\Core\Model;

class Establecimiento extends Model
{
    protected static string $tabla = 'establecimiento';

    public static function conRedYUbicacion(): array
    {
        $sql = 'SELECT es.*, r.nombre AS red_nombre, d.nombre AS distrito_nombre
                  FROM establecimiento es
             LEFT JOIN red_salud r ON r.id = es.red_id
             LEFT JOIN distrito d  ON d.id = es.distrito_id
              ORDER BY es.nombre';

        return Database::conexion()->query($sql)->fetchAll();
    }

    /** Clave de campo_def.config que pide sugerencias de lugar de atención (ver sugerenciasLugar()). */
    public const SUGERENCIAS_LUGAR = 'lugares_salud';

    /**
     * Sugerencias para los campos «Lugar (establecimiento de salud u otros)»
     * (2026-12-23): los establecimientos PNP activos que internan pacientes
     * (tieneHospitalizacion()) y los lugares que ya se escribieron en los
     * campos con {"sugerencias":"lugares_salud"}, para que el registrador
     * elija uno en vez de teclearlo con otra ortografía. Las variantes que
     * solo difieren en mayúsculas, tildes, espacios o signos van juntas: gana
     * el nombre del padrón y, si no, la forma más usada. Lo escrito que
     * coincide con una posta o un policlínico PNP no se sugiere.
     *
     * @return list<string>
     */
    public static function sugerenciasLugar(): array
    {
        $bd = Database::conexion();
        $clave = fn(string $texto): string => preg_replace('/[^a-z0-9]+/', '', strtr(mb_strtolower($texto),
            ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']));
        $elegidos = [];
        $sinInternamiento = [];
        foreach ($bd->query('SELECT nombre, categoria FROM establecimiento WHERE activo = 1') as $fila) {
            $nombre = nombreEnOracion((string) $fila['nombre']);
            if (($k = $clave($nombre)) === '') {
                continue;
            }
            if (self::tieneHospitalizacion((string) $fila['categoria'])) {
                $elegidos[$k] = $nombre;
            } else {
                $sinInternamiento[$k] = true;
            }
        }
        // Se cuentan en PHP (sin GROUP BY por expresión, que el MariaDB del servidor no tolera igual).
        $usados = [];
        $consulta = $bd->query(
            'SELECT cv.valor
               FROM caso_valor cv
               JOIN campo_def cd ON cd.id = cv.campo_def_id
              WHERE cd.config LIKE ' . $bd->quote('%"sugerencias":"' . self::SUGERENCIAS_LUGAR . '"%')
        );
        foreach ($consulta as $fila) {
            $valor = trim((string) $fila['valor']);
            if ($valor !== '') {
                $usados[$valor] = ($usados[$valor] ?? 0) + 1;
            }
        }
        uksort($usados, fn($a, $b) => [$usados[$b], $a] <=> [$usados[$a], $b]);
        foreach (array_keys($usados) as $valor) {
            $k = $clave((string) $valor);
            if ($k !== '' && !isset($elegidos[$k]) && !isset($sinInternamiento[$k])) {
                $elegidos[$k] = (string) $valor;
            }
        }
        $lista = array_values($elegidos);
        usort($lista, fn($a, $b) => strcoll(mb_strtolower($a), mb_strtolower($b)));

        return $lista;
    }

    /**
     * ¿La categoría RENIPRESS tiene internamiento? I-4 (centro de salud con
     * internamiento) y los niveles II y III; I-1 a I-3 (postas, policlínicos)
     * no hospitalizan. Sin categoría registrada, no.
     */
    public static function tieneHospitalizacion(string $categoria): bool
    {
        $categoria = strtoupper(trim($categoria));

        return $categoria === 'I-4' || str_starts_with($categoria, 'II') || str_starts_with($categoria, 'III');
    }

    /**
     * El <datalist> de sugerenciasLugar(), una sola vez por página: los campos
     * lo usan con list="<?= Establecimiento::DATALIST_LUGAR ?>".
     */
    public const DATALIST_LUGAR = 'sugerencias-lugar-salud';

    public static function datalistLugar(): string
    {
        static $pintado = false;
        if ($pintado) {
            return '';
        }
        $pintado = true;
        $html = '<datalist id="' . self::DATALIST_LUGAR . '">';
        foreach (self::sugerenciasLugar() as $lugar) {
            $html .= '<option value="' . e($lugar) . '"></option>';
        }

        return $html . '</datalist>';
    }

    /** Padrón completo con red y ubicación (distrito, provincia, departamento) para el catálogo. */
    public static function paraCatalogo(): array
    {
        return Database::conexion()->query(
            'SELECT es.*, r.nombre AS red_nombre, d.nombre AS distrito_nombre, p.nombre AS provincia_nombre, dp.nombre AS departamento_nombre
               FROM establecimiento es
          LEFT JOIN red_salud r ON r.id = es.red_id
          LEFT JOIN distrito d ON d.id = es.distrito_id
          LEFT JOIN provincia p ON p.id = d.provincia_id
          LEFT JOIN departamento dp ON dp.id = d.departamento_id
           ORDER BY es.nombre'
        )->fetchAll();
    }

    /** Nombre para mostrar: el corto si lo tiene; si no, el del padrón en tipo oración. */
    public static function nombreVisible(array $establecimiento): string
    {
        return trim((string) ($establecimiento['nombre_corto'] ?? '')) ?: nombreEnOracion($establecimiento['nombre']);
    }

    /**
     * Encabezado de un formulario del PDF para un establecimiento: DISA/DIRESA,
     * red, institución y ubicación (departamento, provincia, distrito). Todo
     * vacío sin establecimiento: el formulario abarca varios. Lo usan el
     * registro de búsqueda activa de Z21 y el listado de muerte fetal y
     * neonatal (P96).
     *
     * @return array{diresa: string, red: string, institucion: string, establecimiento: string, departamento: string, provincia: string, distrito: string}
     */
    public static function encabezadoFormulario(?int $establecimientoId): array
    {
        $vacio = ['diresa' => '', 'red' => '', 'institucion' => '', 'establecimiento' => '', 'departamento' => '', 'provincia' => '', 'distrito' => ''];
        if (!$establecimientoId) {
            return $vacio;
        }
        $consulta = Database::conexion()->prepare(
            'SELECT es.nombre AS establecimiento, es.institucion, r.nombre AS red, r.diresa,
                    d.nombre AS distrito, pr.nombre AS provincia, dep.nombre AS departamento
               FROM establecimiento es
          LEFT JOIN red_salud r      ON r.id = es.red_id
          LEFT JOIN distrito d       ON d.id = es.distrito_id
          LEFT JOIN provincia pr     ON pr.id = d.provincia_id
          LEFT JOIN departamento dep ON dep.id = d.departamento_id
              WHERE es.id = :id'
        );
        $consulta->execute(['id' => $establecimientoId]);

        return ($consulta->fetch() ?: []) + $vacio;
    }
}
