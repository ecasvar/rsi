<?php
// Datos del tablero de Inicio.
declare(strict_types=1);

require_once __DIR__ . '/fallas.php';

/**
 * Todo lo que muestra el tablero para un patio.
 * Viajes y fila: sólo los del patio. Disponibles por lugar y taller: de todos los lugares.
 */
function tablero_datos(int $patioId): array
{
    $porCargar = $enViaje = $atrasados = [];
    foreach (viajes_activos_patio($patioId) as $v) {
        if (viaje_estado($v) === 'por_cargar') {
            $porCargar[] = $v;
        } else {
            $enViaje[] = $v;
            if (viaje_atrasado($v)) {
                $atrasados[] = $v;
            }
        }
    }
    $porLlegar = viajes_por_llegar($patioId);
    $mananaFin = strtotime('tomorrow +1 day');
    $porCargarHoyManana = array_filter($porCargar, fn($v) => strtotime($v['fecha_carga']) < $mananaFin);

    // Operadores de la fila del patio.
    $fila = fila_patio($patioId);
    $disp = count(array_filter($fila, fn($f) => $f['estado'] === 'disponible'));
    $porConfirmar = array_values(array_filter($fila, fn($f) => $f['por_confirmar']));

    // Siguientes en turno por lugar del patio.
    $siguientes = [];
    foreach (lugares_del_patio($patioId) as $lid => $lnom) {
        $siguientes[$lnom] = proximos_en_fila($patioId, (int)$lid, 3);
    }

    return [
        'por_cargar'      => $porCargar,
        'por_cargar_hm'   => count($porCargarHoyManana),
        'en_viaje'        => $enViaje,
        'atrasados'       => $atrasados,
        'por_llegar'      => $porLlegar,
        'op_disponibles'  => $disp,
        'op_no_disp'      => count($fila) - $disp,
        'por_confirmar'   => $porConfirmar,
        'siguientes'      => $siguientes,
        'por_lugar'       => disponibles_por_lugar(),
        'comprometido'    => comprometido(),
        'taller'          => taller_abiertos(),
        'en_usa'          => cajas_en_usa(),
        'fallas'          => fallas_abiertas($patioId),
    ];
}

/** Por cada lugar: operadores disponibles y tractos/cajas libres (sin viaje activo ni taller). */
function disponibles_por_lugar(): array
{
    $res = [];
    foreach (db()->query('SELECT l.id, l.nombre, p.nombre AS patio FROM lugares l JOIN patios p ON p.id = l.patio_id ORDER BY l.orden') as $l) {
        $res[(int)$l['id']] = ['lugar' => $l['nombre'], 'patio' => $l['patio'], 'operadores' => [], 'tractos' => [], 'cajas' => []];
    }
    $ops = db()->query("SELECT nombre, lugar_id FROM operadores WHERE activo = 1 AND estado = 'disponible' ORDER BY formado_en");
    foreach ($ops as $o) {
        $res[(int)$o['lugar_id']]['operadores'][] = $o['nombre'];
    }
    foreach (['tracto' => 'tractos', 'caja' => 'cajas'] as $tipo => $k) {
        foreach (equipo_disponible($tipo, null) as $eq) {
            if ($tipo === 'caja' && !empty($eq['en_usa'])) {
                continue;   // se muestran aparte
            }
            $res[(int)$eq['lugar_id']][$k][] = $eq['numero'] . (($eq['tamano'] ?? '') === '48' ? ' (48)' : '');
        }
    }
    return $res;
}

/** Equipo apartado en viajes que todavía no cargan (todos los patios). */
function comprometido(): array
{
    $sql = SQL_VIAJE . " WHERE v.estado = 'activo' AND v.fecha_carga > NOW() ORDER BY v.fecha_carga";
    return db()->query($sql)->fetchAll();
}
