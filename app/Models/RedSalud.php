<?php
namespace App\Models;

use App\Core\Model;

/**
 * Macrorregiones y redes de la Sanidad PNP (desde 2026-12-15: MR I a XV,
 * DIVRISSP de Lima y hospitales; set_macrorregiones_red.php). En pantalla se
 * llaman "Macrorregión / red".
 */
class RedSalud extends Model
{
    protected static string $tabla = 'red_salud';

    /**
     * En el orden en que se crearon (MR I a XV, DIVRISSP, hospitales): por
     * nombre, "MR IX" quedaría antes que "MR V".
     */
    public static function ordenadas(): array
    {
        return self::todos('id');
    }
}
