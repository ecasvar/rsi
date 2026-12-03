<?php
// Tabla de viajes y botones de mensaje (Viajes y tablero).
declare(strict_types=1);

require_once __DIR__ . '/viajes.php';

/** Botones de WhatsApp y copiar mensaje para un viaje. */
function botones_mensaje(array $v): string
{
    if (!$v['operador_id']) {
        return '';
    }
    // En la lista el ícono sólo abre la conversación con el operador (sin mensaje).
    // Los datos del viaje se mandan desde el detalle o al guardar el viaje.
    $html = '';
    $wa = enlace_whatsapp($v, '');
    if ($wa) {
        $html .= '<a class="btn btn-sm btn-wa" target="_blank" rel="noopener" href="' . e($wa) . '" title="Abrir WhatsApp con ' . e($v['operador']) . '"><i class="bi bi-whatsapp"></i></a> ';
    }
    if (viaje_estado($v) === 'por_cargar') {
        $html .= '<button type="button" class="btn btn-sm btn-outline-secondary" title="Copiar los datos del viaje" data-copiar="' . e(mensaje_operador($v)) . '"><i class="bi bi-clipboard"></i></button> ';
    }
    return $html;
}

/** $compacto: para el tablero (tracto y caja juntos, sin botón Abrir; el folio ya abre el viaje). */
function tabla_viajes(array $viajes, bool $porLlegar = false, bool $compacto = false): void
{
    if (!$viajes) {
        echo '<div class="card-body text-muted">No hay viajes.</div>';
        return;
    }
    ?>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
      <thead class="table-light"><tr>
        <th>Folio</th><th>Carga</th><th>Cliente / lugar de carga</th><th>Destino</th><th>Temp.</th>
        <th>Operador</th><?php if ($compacto): ?><th>Tracto / caja</th><?php else: ?><th>Tracto</th><th>Caja</th><?php endif; ?><th>Llegada est.</th><th class="text-end"></th></tr></thead>
      <tbody>
      <?php foreach ($viajes as $v):
          $atrasado = viaje_atrasado($v); ?>
        <tr class="<?= $atrasado ? 'fila-atrasada' : '' ?>">
          <td class="num text-nowrap"><a href="/viaje.php?id=<?= e($v['id']) ?>"><?= e(viaje_folio($v)) ?></a>
            <?php if ($porLlegar): ?><div class="small text-muted">de <?= e($v['patio']) ?></div><?php endif; ?></td>
          <td class="num text-nowrap"><?= e(date('d/m H:i', strtotime($v['fecha_carga']))) ?><div class="small text-muted">sale de <?= e($v['lugar_salida']) ?></div></td>
          <td><?php if ($v['vacio']): ?><span class="badge text-bg-secondary">REGRESO EN VACÍO</span><?php else: ?><?= e($v['cliente']) ?><div class="small text-muted"><?= e($v['lugar_carga']) ?></div><?php endif; ?></td>
          <td><?= e($v['destino']) ?><?= $v['sigue_usa'] ? ' <span class="badge text-bg-info">USA</span>' : '' ?>
            <div class="small text-muted">se reporta: <?= e($v['lugar_reporte']) ?></div></td>
          <td class="text-nowrap"><b><?= e(viaje_temp_texto($v)) ?></b></td>
          <td><?= $v['operador'] ? e($v['operador']) : '<span class="badge text-bg-warning">Sin operador</span>' ?></td>
          <?php $tr = $v['tracto'] ? e($v['tracto']) : '<span class="badge text-bg-warning">Pendiente</span>'; ?>
          <?php if ($compacto): ?>
          <td class="num text-nowrap"><?= $tr ?><div class="small text-muted">caja <?= e($v['caja'] ?? '—') ?></div></td>
          <?php else: ?>
          <td class="num"><?= $tr ?></td>
          <td class="num"><?= e($v['caja'] ?? '—') ?></td>
          <?php endif; ?>
          <td class="num text-nowrap"><?= $v['llegada_estimada'] ? e(date('d/m H:i', strtotime($v['llegada_estimada']))) : '<span class="text-muted">—</span>' ?>
            <?php if ($atrasado): ?><div><span class="badge e-atrasado"><i class="bi bi-exclamation-triangle"></i> Revisar GPS</span></div><?php endif; ?></td>
          <td class="text-end text-nowrap">
            <?= botones_mensaje($v) ?>
            <?php if (!$compacto): ?><a class="btn btn-sm btn-outline-primary" href="/viaje.php?id=<?= e($v['id']) ?>">Abrir</a><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php
}
