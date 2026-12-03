<?php
// Definición de los catálogos (operadores, tractos, cajas, clientes) y sus reglas de validación.
// Las pantallas catalogo.php y catalogo_editar.php trabajan con estas definiciones.
declare(strict_types=1);

/*
 * Tipos de campo:
 *  texto  - texto libre (max)
 *  celular- 10 dígitos (opcional)
 *  lugar  - lugar donde está (sólo lugares del patio del usuario)
 *  opcion - lista fija (opciones)
 * 'por_patio' => true: cada patio captura y edita lo que está en sus lugares; ve lo de otros sólo como consulta.
 */
const CATALOGOS = [
    'operadores' => [
        'titulo' => 'Operadores', 'singular' => 'operador', 'nuevo' => 'Nuevo operador', 'icono' => 'bi-person-badge',
        'tabla' => 'operadores', 'orden' => 't.nombre', 'por_patio' => true,
        'campos' => [
            'nombre'   => ['etiqueta' => 'Nombre', 'tipo' => 'texto', 'requerido' => true, 'max' => 120, 'mayusculas' => true],
            'celular'  => ['etiqueta' => 'Celular (10 dígitos, para WhatsApp)', 'tipo' => 'celular', 'requerido' => false],
            'lugar_id' => ['etiqueta' => 'Lugar donde está', 'tipo' => 'lugar', 'requerido' => true],
        ],
    ],
    'tractos' => [
        'titulo' => 'Tractos', 'singular' => 'tracto', 'nuevo' => 'Nuevo tracto', 'icono' => 'bi-truck-front',
        'tabla' => 'tractos', 'orden' => 'LENGTH(t.numero), t.numero', 'por_patio' => true,
        'campos' => [
            'numero'   => ['etiqueta' => 'Número económico', 'tipo' => 'texto', 'requerido' => true, 'max' => 20, 'unico' => true, 'mayusculas' => true],
            'lugar_id' => ['etiqueta' => 'Lugar donde está', 'tipo' => 'lugar', 'requerido' => true],
        ],
    ],
    'cajas' => [
        'titulo' => 'Cajas', 'singular' => 'caja', 'nuevo' => 'Nueva caja', 'icono' => 'bi-box-seam',
        'tabla' => 'cajas', 'orden' => 'LENGTH(t.numero), t.numero', 'por_patio' => true,
        'campos' => [
            'numero'   => ['etiqueta' => 'Número', 'tipo' => 'texto', 'requerido' => true, 'max' => 20, 'unico' => true, 'mayusculas' => true],
            'tamano'   => ['etiqueta' => 'Tamaño', 'tipo' => 'opcion', 'requerido' => true, 'opciones' => ['53' => '53 pies', '48' => '48 pies'], 'default' => '53'],
            'placa'    => ['etiqueta' => 'Placa (opcional)', 'tipo' => 'texto', 'requerido' => false, 'max' => 15, 'mayusculas' => true],
            'lugar_id' => ['etiqueta' => 'Lugar donde está', 'tipo' => 'lugar', 'requerido' => true],
        ],
    ],
    'clientes' => [
        'titulo' => 'Clientes', 'singular' => 'cliente', 'nuevo' => 'Nuevo cliente', 'icono' => 'bi-building',
        'tabla' => 'clientes', 'orden' => 't.nombre', 'por_patio' => false,
        'campos' => [
            'nombre' => ['etiqueta' => 'Nombre', 'tipo' => 'texto', 'requerido' => true, 'max' => 120, 'unico' => true, 'mayusculas' => true],
        ],
    ],
];

function catalogo_def(string $clave): array
{
    if (!isset(CATALOGOS[$clave])) {
        http_response_code(404);
        exit('Catálogo no encontrado.');
    }
    return CATALOGOS[$clave];
}

/** Lugares que puede usar el usuario (los de su patio). */
function lugares_del_patio(int $patioId): array
{
    $st = db()->prepare('SELECT id, nombre FROM lugares WHERE patio_id = ? ORDER BY orden');
    $st->execute([$patioId]);
    return $st->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Limpia espacios repetidos y, si aplica, pasa a mayúsculas (como en el Excel). */
function limpiar_texto(string $v, bool $mayusculas): string
{
    $v = trim(preg_replace('/\s+/u', ' ', $v));
    return $mayusculas ? mb_strtoupper($v, 'UTF-8') : $v;
}

/**
 * Valida lo capturado. Devuelve [valores limpios, errores por campo].
 * $idActual se usa para no chocar consigo mismo al revisar únicos.
 */
function catalogo_validar(array $def, array $entrada, int $patioId, ?int $idActual): array
{
    $valores = [];
    $errores = [];
    $lugares = lugares_del_patio($patioId);

    foreach ($def['campos'] as $campo => $c) {
        $v = $entrada[$campo] ?? '';
        $v = is_string($v) ? $v : '';

        switch ($c['tipo']) {
            case 'texto':
                $v = limpiar_texto($v, $c['mayusculas'] ?? false);
                if (mb_strlen($v) > $c['max']) {
                    $errores[$campo] = "Máximo {$c['max']} caracteres.";
                }
                break;
            case 'celular':
                $v = preg_replace('/\D/', '', $v);
                if ($v !== '' && strlen($v) !== 10) {
                    $errores[$campo] = 'El celular debe tener 10 dígitos.';
                }
                break;
            case 'lugar':
                if (!array_key_exists((int)$v, $lugares)) {
                    $errores[$campo] = 'Escoge un lugar de tu patio.';
                }
                $v = (int)$v;
                break;
            case 'opcion':
                if (!array_key_exists($v, $c['opciones'])) {
                    $errores[$campo] = 'Opción no válida.';
                }
                break;
        }

        if (($c['requerido'] ?? false) && ($v === '' || $v === 0) && !isset($errores[$campo])) {
            $errores[$campo] = 'Este dato es obligatorio.';
        }

        if (!isset($errores[$campo]) && ($c['unico'] ?? false) && $v !== '') {
            $st = db()->prepare("SELECT id FROM {$def['tabla']} WHERE {$campo} = ? AND id <> ?");
            $st->execute([$v, $idActual ?? 0]);
            if ($st->fetch()) {
                $errores[$campo] = 'Ya existe uno con ese dato (puede estar inactivo).';
            }
        }

        $valores[$campo] = ($v === '' && !($c['requerido'] ?? false)) ? null : $v;
    }
    return [$valores, $errores];
}
