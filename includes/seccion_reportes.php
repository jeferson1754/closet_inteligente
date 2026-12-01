<?php

// Consulta: Top Prendas más usadas (Excluyendo pijamas)
$sqlMasUsadas = "SELECT p.nombre, COUNT(dv.id) AS Total_Usos 
                 FROM prendas p 
                 LEFT JOIN historial_usos dv ON dv.prenda_id = p.id 
                 WHERE p.tipo != 'pijama' 
                 GROUP BY p.id, p.nombre 
                 ORDER BY Total_Usos DESC 
                 LIMIT 50";

$resMasUsadas = $mysqli_obj->query($sqlMasUsadas);
$nombresPrendas = [];
$conteoUsos = [];

while ($row = $resMasUsadas->fetch_assoc()) {
    // Si el nombre es muy largo, lo acortamos para el gráfico
    $nombreCorto = (strlen($row['nombre']) > 20) ? substr($row['nombre'], 0, 18) . '..' : $row['nombre'];
    $nombresPrendas[] = $nombreCorto;
    $conteoUsos[] = $row['Total_Usos'];
}

// Consulta 2: Tipos de prendas disponibles

// Consulta mejorada: Cuenta prendas agrupadas por tipo
$sqlTipos = "SELECT tipo, COUNT(*) as cantidad FROM prendas GROUP BY tipo";
$resTipos = $mysqli_obj->query($sqlTipos);

$labelsTipos = [];
$datosCantidades = [];

while ($row = $resTipos->fetch_assoc()) {
    $labelsTipos[] = ucfirst($row['tipo']); // Capitaliza la primera letra (ej: 'pijama' -> 'Pijama')
    $datosCantidades[] = (int)$row['cantidad'];
}

// 1. Total de prendas
$resTotal = $mysqli_obj->query("SELECT COUNT(*) as total FROM prendas");
$totalPrendas = $resTotal->fetch_assoc()['total'];

// 2. Prendas usadas en los últimos 30 días
$resUsadas = $mysqli_obj->query("SELECT COUNT(DISTINCT prenda_id) as usadas FROM historial_usos WHERE fecha >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
$usadasReciente = $resUsadas->fetch_assoc()['usadas'];

$porcentajeRotacion = ($totalPrendas > 0) ? round(($usadasReciente / $totalPrendas) * 100, 1) : 0;


// 1. Las 5 prendas MÁS usadas
$sqlMas = "SELECT p.nombre, COUNT(hv.id) AS total 
           FROM prendas p 
           LEFT JOIN historial_usos hv ON p.id = hv.prenda_id 
           GROUP BY p.id, p.nombre 
           ORDER BY total DESC 
           LIMIT 5";
$resMas = $mysqli_obj->query($sqlMas);
$masUsadas = [];
while ($row = $resMas->fetch_assoc()) {
    $masUsadas[] = $row;
}

// 2. Las 5 prendas MENOS usadas (Olvidadas)
$sqlMenos = "SELECT p.nombre, COUNT(hv.id) AS total 
             FROM prendas p 
             LEFT JOIN historial_usos hv ON p.id = hv.prenda_id 
             GROUP BY p.id, p.nombre 
             ORDER BY total ASC 
             LIMIT 5";
$resMenos = $mysqli_obj->query($sqlMenos);
$menosUsadas = [];
while ($row = $resMenos->fetch_assoc()) {
    $menosUsadas[] = $row;
}

// Combinamos nombres y datos para el gráfico
$nombresUsoOlvido = array_merge(
    array_column($masUsadas, 'nombre'),
    array_column($menosUsadas, 'nombre')
);
$datosUsoOlvido = array_merge(
    array_column($masUsadas, 'total'),
    array_column($menosUsadas, 'total')
);

$categoriasBase = [
    'Negro'    => '#212121',
    'Gris'     => '#9e9e9e',
    'Azul'     => '#1e88e5',
    'Rojo'     => '#e53935',
    'Blanco'   => '#f5f5f5',
    'Verde'    => '#2e7d32',
    'Rosa'     => '#f06292',
    'Naranja'  => '#ff8a65',
    'Beige'    => '#f5f5dc',
    'Marrón'   => '#795548',
    'Vino'     => '#880e4f',
    'Borgoña'  => '#800020',
    'Turquesa' => '#40E0D0'
];

// Cambiamos la SQL: Solo agrupamos por color_principal para sumar todas las prendas de ese tono
$sqlColores = "SELECT color_principal, COUNT(*) as cantidad 
               FROM prendas 
               WHERE color_principal IS NOT NULL AND color_principal != '' 
               GROUP BY color_principal";

$resColores = $mysqli_obj->query($sqlColores);
$conteoAgrupado = [];

while ($row = $resColores->fetch_assoc()) {
    $colorDB = mb_strtolower($row['color_principal']);
    $cantidad = (int)$row['cantidad'];
    $encontrado = false;

    foreach ($categoriasBase as $nombreBase => $hex) {
        // Si el color de la base está contenido en el texto de la DB (ej: "azul marino" contiene "azul")
        if (strpos($colorDB, mb_strtolower($nombreBase)) !== false) {
            if (!isset($conteoAgrupado[$nombreBase])) {
                $conteoAgrupado[$nombreBase] = 0;
            }
            $conteoAgrupado[$nombreBase] += $cantidad;
            $encontrado = true;
            break;
        }
    }

    if (!$encontrado) {
        if (!isset($conteoAgrupado['Otros'])) $conteoAgrupado['Otros'] = 0;
        $conteoAgrupado['Otros'] += $cantidad;
    }
}

arsort($conteoAgrupado);

// Formateamos EXACTAMENTE como lo pide ECharts (Array de Objetos)
$dataParaJS = [];
foreach ($conteoAgrupado as $nombre => $total) {
    $dataParaJS[] = [
        'name' => $nombre,
        'value' => $total,
        'itemStyle' => [
            'color' => $categoriasBase[$nombre] ?? '#bdc3c7'
        ]
    ];
}



// Inicializamos los ejes
$radarEjes = [
    'Formal'      => 0,
    'Semi-formal' => 0,
    'Casual'      => 0,
    'Deportivo'   => 0,
    'Exterior'    => 0
];

// Consulta que trae formalidad y tipo
$sqlRadar = "SELECT formalidad, tipo, COUNT(*) as cantidad FROM prendas GROUP BY formalidad, tipo";
$resRadar = $mysqli_obj->query($sqlRadar);

while ($row = $resRadar->fetch_assoc()) {
    $formalidad = mb_strtolower($row['formalidad'] ?? '');
    $tipo = mb_strtolower($row['tipo'] ?? '');
    $cant = (int)$row['cantidad'];

    // 1. Mapeo directo por tu campo 'formalidad'
    if ($formalidad == 'formal') $radarEjes['Formal'] += $cant;
    if ($formalidad == 'semi-formal') $radarEjes['Semi-formal'] += $cant;
    if ($formalidad == 'casual') $radarEjes['Casual'] += $cant;

    // 2. Mapeo complementario por 'tipo' para completar el radar
    if (strpos($tipo, 'zapatillas') !== false || strpos($tipo, 'short') !== false) {
        $radarEjes['Deportivo'] += $cant;
    }
    if (strpos($tipo, 'chaqueta') !== false || strpos($tipo, 'suéter') !== false || strpos($tipo, 'abrigo') !== false) {
        $radarEjes['Exterior'] += $cant;
    }
}

$valoresRadar = array_values($radarEjes);
$maxValor = max($valoresRadar) > 0 ? max($valoresRadar) + 2 : 10;

// Obtenemos el conteo de registros por cada día del último año
$sqlHeatmap = "SELECT DATE(fecha) as dia, COUNT(*) as cantidad 
               FROM historial_usos 
               WHERE fecha >= DATE_SUB(NOW(), INTERVAL 1 YEAR)
               GROUP BY DATE(fecha)";
$resHeatmap = $mysqli_obj->query($sqlHeatmap);

$dataHeatmap = [];
while ($row = $resHeatmap->fetch_assoc()) {
    // ECharts necesita el formato [fecha, cantidad]
    $dataHeatmap[] = [$row['dia'], (int)$row['cantidad']];
}

// Año actual para el calendario
$currentYear = date('Y');

// Consulta que une el inventario con el historial de usos
$sqlTreemap = "SELECT 
                p.tipo, 
                COUNT(DISTINCT p.id) as total_prendas,
                COUNT(h.id) as total_usos
               FROM prendas p
               LEFT JOIN historial_usos h ON p.id = h.prenda_id
               GROUP BY p.tipo;";

$resTreemap = $mysqli_obj->query($sqlTreemap);
$dataTreemap = [];

while ($row = $resTreemap->fetch_assoc()) {
    $tipo = ucfirst(mb_strtolower($row['tipo'] ?? 'Desconocido'));
    $total = (int)$row['total_prendas'];
    $usos = (int)$row['total_usos'];

    // El 'valor' del cuadro es el número de prendas (tamaño)
    // Guardamos los usos para el color y el tooltip
    $dataTreemap[] = [
        'name' => $tipo,
        'value' => $total,
        'usos' => $usos
    ];
}

// --- NUEVAS ALERTAS DE SALUD DEL CLÓSET ---
$sqlAlertasPrendas = "
    SELECT 
        p.id,
        p.nombre,
        p.tipo,
        p.foto,
        p.estado,
        p.fecha_cambio_estado,
        p.fecha_agregado,
        MAX(h.fecha) AS ultimo_uso,
        COUNT(h.id) AS total_usos,
        DATEDIFF(CURDATE(), MAX(h.fecha)) AS dias_sin_uso,
        DATEDIFF(CURDATE(), p.fecha_cambio_estado) AS dias_en_estado
    FROM prendas p
    LEFT JOIN historial_usos h ON p.id = h.prenda_id
    GROUP BY p.id, p.nombre, p.tipo, p.foto, p.estado, p.fecha_cambio_estado, p.fecha_agregado
    ORDER BY p.nombre ASC
";

$resAlertas = $mysqli_obj->query($sqlAlertasPrendas);

$prendasNuncaUsadas = [];
$prendasSinUso3Meses = [];
$prendasEstadoAtascado = [];

$estadosAtascadosPermitidos = ['sucio', 'lavando', 'en uso'];

if ($resAlertas) {
    while ($alerta = $resAlertas->fetch_assoc()) {
        $totalUsos = (int)$alerta['total_usos'];
        $diasSinUso = $alerta['dias_sin_uso'] !== null ? (int)$alerta['dias_sin_uso'] : null;
        $estadoActual = mb_strtolower(trim($alerta['estado'] ?? ''));
        $diasEnEstado = $alerta['dias_en_estado'] !== null ? (int)$alerta['dias_en_estado'] : null;

        // 1. Nunca ocupada (0 usos en historial)
        if ($totalUsos === 0) {
            $prendasNuncaUsadas[] = $alerta;
        }
        // 2. Sin uso en 3 meses (90 días o más desde su último uso)
        elseif ($diasSinUso !== null && $diasSinUso >= 90) {
            $prendasSinUso3Meses[] = $alerta;
        }

        // 3. Atascada en mismo estado ('sucio', 'lavando', 'en uso') por 1 mes seguido (30 días o más)
        if (in_array($estadoActual, $estadosAtascadosPermitidos) && $diasEnEstado !== null && $diasEnEstado >= 30) {
            $prendasEstadoAtascado[] = $alerta;
        }
    }
}


$consejosIA = [];

// 1. Análisis de Rotación (Basado en tu Gauge)
if ($porcentajeRotacion < 30) {
    $consejosIA[] = "⚠️ <b>Baja Rotación:</b> Estás usando menos del 30% de tu closet. Tienes 'ropa dormida' que podrías empezar a rotar mañana mismo.";
}

// 2. Análisis de Versatilidad (Basado en el Radar)
if ($radarEjes['Formal'] == 0) {
    $consejosIA[] = "👔 <b>Vacío de Estilo:</b> No tienes prendas marcadas como 'Formal'. Si tienes un evento importante pronto, estarás en problemas.";
}

/*
// 3. Análisis de Color (Basado en Colorimetría)
$colorDominante = $labelsFinales[0]; // El primero tras el arsort
if ($datosFinales[0] > (array_sum($datosFinales) * 0.5)) {
    $consejosIA[] = "🎨 <b>Monocromía detectada:</b> Más de la mitad de tu closet es de color <b>$colorDominante</b>. ¿Has pensado en probar tonos complementarios?";
}
    */

// 4. Análisis de Eficiencia (Basado en el Treemap)
foreach ($dataTreemap as $item) {
    if ($item['value'] > 5 && $item['usos'] == 0) {
        $consejosIA[] = "📦 <b>Exceso Crítico:</b> Tienes {$item['value']} prendas de tipo '{$item['name']}' que NUNCA has usado. Considera donarlas o venderlas.";
    }
}
// Consultamos las relaciones entre tipo y formalidad
$sqlSankey = "SELECT tipo, formalidad, COUNT(*) as cantidad FROM prendas GROUP BY tipo, formalidad";
$resSankey = $mysqli_obj->query($sqlSankey);

$nodes = [];
$links = [];
$tempNodes = [];

while ($row = $resSankey->fetch_assoc()) {
    $source = ucfirst(mb_strtolower($row['tipo']));
    $target = ucfirst(mb_strtolower($row['formalidad']));
    $value = (int)$row['cantidad'];

    // Registrar nodos únicos
    if (!in_array($source, $tempNodes)) $tempNodes[] = $source;
    if (!in_array($target, $tempNodes)) $tempNodes[] = $target;

    $links[] = ['source' => $source, 'target' => $target, 'value' => $value];
}

foreach ($tempNodes as $node) {
    $nodes[] = ['name' => $node];
}

// Obtenemos días desde que se agregó la prenda y sus usos totales
$sqlScatter = "SELECT 
                    p.nombre, 
                    DATEDIFF(NOW(), p.fecha_agregado) as dias_antiguedad, 
                    COUNT(h.id) as usos_totales 
               FROM prendas p
               LEFT JOIN historial_usos h ON p.id = h.prenda_id
               GROUP BY p.id;";
$resScatter = $mysqli_obj->query($sqlScatter);
$dataScatter = [];

while ($row = $resScatter->fetch_assoc()) {
    // [X: Antigüedad, Y: Usos, Nombre]
    $dataScatter[] = [
        (int)$row['dias_antiguedad'],
        (int)$row['usos_totales'],
        $row['nombre']
    ];
}

// Definimos el orden deseado: primero poleras/camisas, luego pantalones, luego zapatos, etc.

$sqlDiarioVisual = "
    SELECT 
        DATE(h.fecha) as dia, 
        GROUP_CONCAT(p.nombre ORDER BY h.fecha ASC, FIELD(LOWER(p.tipo), $orden_prendas) ASC SEPARATOR '|') as nombres_usados,
        GROUP_CONCAT(LOWER(p.tipo) ORDER BY h.fecha ASC, FIELD(LOWER(p.tipo), $orden_prendas) ASC SEPARATOR '|') as tipos_usados,
        GROUP_CONCAT(p.foto ORDER BY h.fecha ASC, FIELD(LOWER(p.tipo), $orden_prendas) ASC SEPARATOR '|') as fotos_usadas,
        GROUP_CONCAT(TIME_FORMAT(h.fecha, '%H:%i') ORDER BY h.fecha ASC SEPARATOR '|') as horas_usadas,
        COUNT(p.id) as total_prendas
    FROM historial_usos h
    JOIN prendas p ON h.prenda_id = p.id
    WHERE h.fecha >= DATE_SUB(CURDATE(), INTERVAL 9 DAY)
    GROUP BY DATE(h.fecha)
    ORDER BY dia DESC";

$resDiario = $mysqli_obj->query($sqlDiarioVisual);

// Función auxiliar para renderizar cada prenda con su foto y detalles
function renderizarListaPrendasAlerta($prendas, $tipoAlerta) {
    // Ordenar por defecto: fecha más antigua primero (mayor urgencia)
    usort($prendas, function ($a, $b) use ($tipoAlerta) {
        if ($tipoAlerta === 'nunca') {
            $tA = !empty($a['fecha_agregado']) ? strtotime($a['fecha_agregado']) : 0;
            $tB = !empty($b['fecha_agregado']) ? strtotime($b['fecha_agregado']) : 0;
        } elseif ($tipoAlerta === 'inactiva') {
            $tA = !empty($a['ultimo_uso']) ? strtotime($a['ultimo_uso']) : 0;
            $tB = !empty($b['ultimo_uso']) ? strtotime($b['ultimo_uso']) : 0;
        } else { // 'atascada'
            $tA = !empty($a['fecha_cambio_estado']) ? strtotime($a['fecha_cambio_estado']) : 0;
            $tB = !empty($b['fecha_cambio_estado']) ? strtotime($b['fecha_cambio_estado']) : 0;
        }
        return $tA <=> $tB;
    });

    $ahora = time();
    $unAnioSegundos = 365 * 86400; // 365 días

    $html = '<div class="alerta-prendas-lista mt-2">';
    foreach ($prendas as $p) {
        $foto = !empty($p['foto']) ? htmlspecialchars($p['foto']) : 'https://via.placeholder.com/45x45?text=Sin+Img';
        $nombre = htmlspecialchars($p['nombre']);
        $tipo = htmlspecialchars(ucfirst($p['tipo']));

        $detalle = '';
        $timestamp = 0;
        $superaUnAnio = false;

        if ($tipoAlerta === 'nunca') {
            $timestamp = !empty($p['fecha_agregado']) ? strtotime($p['fecha_agregado']) : 0;
            $fechaAgregado = $timestamp ? date('d/m/Y', $timestamp) : 'Sin fecha';
            $superaUnAnio = ($timestamp > 0 && ($ahora - $timestamp) >= $unAnioSegundos);
            $detalle = "<span class='text-muted'>{$tipo} • Agregada el {$fechaAgregado}</span>";
        } elseif ($tipoAlerta === 'inactiva') {
            $timestamp = !empty($p['ultimo_uso']) ? strtotime($p['ultimo_uso']) : 0;
            $fechaFmt = date('d/m/Y', $timestamp);
            $diasSinUso = (int)$p['dias_sin_uso'];
            $superaUnAnio = ($diasSinUso >= 365);
            $detalle = "<span class='text-muted'>{$tipo} • Último uso: {$fechaFmt} (<strong>{$diasSinUso} días</strong>)</span>";
        } elseif ($tipoAlerta === 'atascada') {
            $timestamp = !empty($p['fecha_cambio_estado']) ? strtotime($p['fecha_cambio_estado']) : 0;
            $diasEnEstado = (int)$p['dias_en_estado'];
            $superaUnAnio = ($diasEnEstado >= 365);
            $estadoCap = htmlspecialchars(ucfirst($p['estado']));
            $badgeColor = ($p['estado'] === 'sucio') ? 'bg-danger' : (($p['estado'] === 'lavando') ? 'bg-info text-dark' : 'bg-warning text-dark');
            $detalle = "<span class='badge {$badgeColor} me-1'>{$estadoCap}</span> <span class='text-muted'>hace <strong>{$diasEnEstado} días</strong></span>";
        }

        // Badge de aviso si supera el año (365+ días)
        $badgeUnAnio = $superaUnAnio
            ? "<span class='badge bg-danger rounded-pill ms-auto flex-shrink-0' title='Esta prenda supera 1 año en esta condición'><i class='fas fa-exclamation-triangle me-1'></i>+1 año</span>"
            : "";

        // Borde rojo sutil en la fila si supera el año
        $claseBordeFila = $superaUnAnio ? 'border-danger bg-danger-subtle' : 'bg-white';

        $html .= "
        <div class='alerta-prenda-row d-flex align-items-center gap-2 p-2 mb-1 {$claseBordeFila} rounded border' data-timestamp='{$timestamp}'>
            <img src='{$foto}' alt='{$nombre}' loading='lazy' class='rounded flex-shrink-0' style='width: 44px; height: 44px; object-fit: cover;'>
            <div class='overflow-hidden lh-sm flex-grow-1'>
                <div class='fw-bold text-dark text-truncate small'>{$nombre}</div>
                <div style='font-size: 0.76rem;'>{$detalle}</div>
            </div>
            {$badgeUnAnio}
        </div>";
    }
    $html .= '</div>';
    return $html;
}
// 5. Aviso: Prendas nunca ocupadas
if (!empty($prendasNuncaUsadas)) {
    $cant = count($prendasNuncaUsadas);
    $listaHtml = renderizarListaPrendasAlerta($prendasNuncaUsadas, 'nunca');

    $consejosIA[] = "🆕 <b>Sin estrenar ({$cant}):</b> Tienes {$cant} prenda(s) que <b>nunca has ocupado</b>." .
        "<details class='mt-1'><summary>Ver prendas ({$cant})</summary>{$listaHtml}</details>";
}

// 6. Aviso: Prendas sin uso en 3 meses (90+ días)
if (!empty($prendasSinUso3Meses)) {
    $cant = count($prendasSinUso3Meses);
    $listaHtml = renderizarListaPrendasAlerta($prendasSinUso3Meses, 'inactiva');

    $consejosIA[] = "🕸️ <b>Inactivas (+3 meses):</b> Tienes {$cant} prenda(s) sin uso hace más de 90 días." .
        "<details class='mt-1'><summary>Ver prendas ({$cant})</summary>{$listaHtml}</details>";
}

// 7. Aviso: Prendas atascadas en el mismo estado por 1 mes (30+ días)
if (!empty($prendasEstadoAtascado)) {
    $cant = count($prendasEstadoAtascado);
    $listaHtml = renderizarListaPrendasAlerta($prendasEstadoAtascado, 'atascada');

    $consejosIA[] = "⏳ <b>Estado atascado (+1 mes):</b> Tienes {$cant} prenda(s) en <i>sucio, lavando o en uso</i> por 30 días o más." .
        "<details class='mt-1'><summary>Ver prendas ({$cant})</summary>{$listaHtml}</details>";
}

?>

<style>
    /* --- ESTILOS DIAGNÓSTICO Y TARJETAS DE GRÁFICOS (BOOTSTRAP 5) --- */
    .diagnostico-card {
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid rgba(102, 126, 234, 0.15);
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.06);
        overflow: hidden;
    }

    .diagnostico-header {
        background: linear-gradient(135deg, #11998e 0%, #38ef7d 100%);
        color: #ffffff;
        padding: 1.25rem 1.5rem;
    }

    .diagnostico-icon-box {
        width: 48px;
        height: 48px;
        background: rgba(255, 255, 255, 0.22);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.4rem;
        flex-shrink: 0;
    }

    .alerta-item-card {
        background: #f8f9fa;
        border-radius: 12px;
        padding: 1rem 1.15rem;
        border-left: 4px solid #667eea;
        height: 100%;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .alerta-item-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.06);
    }

    .alerta-item-card.tipo-peligro {
        border-left-color: #dc3545;
        background: #fff8f8;
    }

    .alerta-item-card.tipo-advertencia {
        border-left-color: #fd7e14;
        background: #fffaf5;
    }

    .alerta-item-card.tipo-info {
        border-left-color: #0d6efd;
        background: #f5f9ff;
    }

    .alerta-item-card details summary {
        display: inline-block;
        margin-top: 0.5rem;
        padding: 0.25rem 0.75rem;
        font-size: 0.8rem;
        font-weight: 600;
        color: #495057;
        background: #ffffff;
        border: 1px solid #dee2e6;
        border-radius: 20px;
        cursor: pointer;
        user-select: none;
        transition: all 0.2s ease;
    }

    .alerta-item-card details summary:hover {
        background: #667eea;
        color: #ffffff;
        border-color: #667eea;
    }

    .alerta-prendas-lista {
        max-height: 240px;
        overflow-y: auto;
        padding-right: 4px;
    }

    /* Tarjetas unificadas para los gráficos */
    /* Tarjetas unificadas para los gráficos */
    .chart-card {
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid rgba(0, 0, 0, 0.05);
        box-shadow: 0 6px 22px rgba(0, 0, 0, 0.05);
        /* ELIMINADO: height: 100%; (esto causaba que las filas siguientes se montaran encima) */
        display: flex;
        flex-direction: column;
        transition: transform 0.25s ease, box-shadow 0.25s ease;
    }

    .chart-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 12px 28px rgba(0, 0, 0, 0.09);
    }

    .chart-card-header {
        padding: 1.25rem 1.4rem 0.75rem 1.4rem;
        border-bottom: 1px solid #f1f3f5;
        display: flex;
        align-items: center;
        gap: 0.85rem;
    }

    .chart-icon {
        width: 40px;
        height: 40px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.1rem;
        flex-shrink: 0;
    }

    .chart-title {
        font-size: 1rem;
        font-weight: 700;
        color: #2c3e50;
        margin: 0;
    }

    .chart-subtitle {
        font-size: 0.8rem;
        color: #6c757d;
        margin: 0;
    }

    .chart-card-body {
        padding: 1rem 1.25rem 1.25rem 1.25rem;
        flex-grow: 1;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    /* --- ESTILOS DIARIO VISUAL --- */
    .diario-visual-container {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
    }

    .diario-celular-view {
        display: flex;
        flex-direction: column;
        gap: 15px;
    }

    .dia-card-celular {
        background: #fff;
        border-radius: 15px;
        padding: 15px;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.05);
        border: 1px solid #eaeaea;
    }

    .header-celular {
        display: flex;
        justify-content: space-between;
        align-items: center;
        border-bottom: 1px solid #eee;
        padding-bottom: 10px;
        margin-bottom: 10px;
    }

    .fecha-celular {
        font-weight: bold;
        font-size: 1.1em;
        text-transform: capitalize;
    }

    .fotos-grid-celular {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 10px;
    }

    .prenda-celular-item img {
        width: 100%;
        height: auto;
        aspect-ratio: 1/1;
        object-fit: cover;
        border-radius: 10px;
        border: 2px solid #fff;
        box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
    }

    .diario-pc-view {
        display: none;
    }

    @media (min-width: 768px) {
        .diario-celular-view {
            display: none;
        }

        .diario-pc-view {
            display: block;
            background: #fff;
            border-radius: 15px;
            overflow: hidden;
        }

        .table-diario {
            width: 100%;
            border-collapse: collapse;
        }

        .table-diario th {
            background-color: #f8f9fa;
            color: #666;
            text-transform: uppercase;
            font-size: 0.8rem;
            letter-spacing: 1px;
            padding: 15px;
            text-align: left;
        }

        .table-diario td {
            padding: 15px;
            border-bottom: 1px solid #eee;
            vertical-align: middle;
        }

        .table-diario tr:last-child td {
            border-bottom: none;
        }

        .fecha-pc {
            font-weight: bold;
            text-transform: capitalize;
            color: #333;
        }

        .fotos-wrap-pc {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .prenda-pc-item img {
            width: 60px;
            height: 60px;
            object-fit: cover;
            border-radius: 10px;
            border: 2px solid #fff;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.1);
            transition: transform 0.2s;
        }

        .prenda-pc-item img:hover {
            transform: scale(1.1);
            z-index: 5;
        }
    }

    .status-badge {
        font-size: 0.75rem;
        padding: 5px 10px;
        border-radius: 20px;
        font-weight: bold;
    }

    .status-completo {
        background-color: #e6f4ea;
        color: #1e7e34;
    }

    .status-incompleto {
        background-color: #f6f6f6;
        color: #888;
        border: 1px solid #ddd;
    }
</style>

<div class="tab-pane fade" id="reportes">
    <div class="container-fluid px-0 mt-2">

        <!-- Tarjeta de Diagnóstico del Clóset -->
        <div class="diagnostico-card mb-4">
            <div class="diagnostico-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center gap-3">
                    <div class="diagnostico-icon-box">
                        <i class="fas fa-brain"></i>
                    </div>
                    <div>
                        <h5 class="mb-0 fw-bold">Diagnóstico del Clóset Inteligente</h5>
                        <small class="opacity-75">Análisis automático de rotación, inactividad y estados</small>
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <select id="ordenAlertasSelect" class="form-select form-select-sm rounded-pill border-0 shadow-sm" style="width: auto; font-weight: 600;">
                        <option value="antigua" selected>Más antigua primero</option>
                        <option value="reciente">Más reciente primero</option>
                    </select>
                    <span class="badge bg-white text-dark rounded-pill px-3 py-2 fw-semibold">
                        <?= count($consejosIA) ?> <?= count($consejosIA) === 1 ? 'alerta activa' : 'alertas activas' ?>
                    </span>
                </div>
            </div>

            <div class="p-4">
                <?php if (empty($consejosIA)): ?>
                    <div class="alert alert-success d-flex align-items-center mb-0 border-0 rounded-3">
                        <i class="fas fa-check-circle fa-lg me-3"></i>
                        <div>
                            <strong>¡Todo en orden!</strong> Tu clóset está equilibrado, sin prendas atascadas ni inactivas.
                        </div>
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($consejosIA as $consejo):
                            // Detectar severidad visual según el contenido del aviso
                            $claseTipo = 'tipo-info';
                            if (strpos($consejo, 'Atascado') !== false || strpos($consejo, 'Exceso') !== false || strpos($consejo, 'Vacío') !== false) {
                                $claseTipo = 'tipo-peligro';
                            } elseif (strpos($consejo, 'Inactivas') !== false || strpos($consejo, 'Baja Rotación') !== false) {
                                $claseTipo = 'tipo-advertencia';
                            }
                        ?>
                            <div class="col-md-6">
                                <div class="alerta-item-card <?= $claseTipo ?>">
                                    <div class="text-dark" style="font-size: 0.92rem; line-height: 1.45;">
                                        <?= $consejo ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Diario Visual de Outfits -->
        <div class="chart-card mb-4">
            <div class="chart-card-header">
                <div class="chart-icon bg-primary-subtle text-primary">
                    <i class="fas fa-history"></i>
                </div>
                <div>
                    <h6 class="chart-title">Mi Diario Visual de Outfits</h6>
                    <p class="chart-subtitle">Registro cronológico de prendas usadas en los últimos 9 días</p>
                </div>
            </div>
            <div class="p-3 p-md-4 diario-visual-container">
                <?php if ($resDiario && $resDiario->num_rows > 0): ?>
                    <div class="diario-celular-view">
                        <?php
                        $resDiario->data_seek(0);
                        while ($row = $resDiario->fetch_assoc()):
                            $diaNum = date('N', strtotime($row['dia']));
                            $fotos = explode('|', $row['fotos_usadas']);
                            $tipos = explode('|', $row['tipos_usados']);
                            $horas = explode('|', $row['horas_usadas']);
                            $meta = ($diaNum <= 5) ? 4 : 2;
                            $completado = (count($tipos) >= $meta);
                        ?>
                            <div class="dia-card-celular">
                                <div class="header-celular">
                                    <div class="fecha-celular">
                                        <?php
                                        $timestamp = strtotime($row['dia']);
                                        $nombre_dia = $dias[date('l', $timestamp)];
                                        ?>
                                        <?= $nombre_dia ?>
                                        <span class="text-muted fw-normal fs-7 ms-1"><?= date('d/m', $timestamp) ?></span>
                                    </div>
                                    <?php if ($completado): ?>
                                        <span class="status-badge status-completo"><i class="fas fa-check-circle"></i></span>
                                    <?php else: ?>
                                        <span class="status-badge status-incompleto"><?= count($tipos) ?>/<?= $meta ?></span>
                                    <?php endif; ?>
                                </div>

                                <div class="fotos-grid-celular">
                                    <?php foreach ($fotos as $index => $foto): ?>
                                        <div class="prenda-item-contenedor text-center">
                                            <div class="prenda-celular-item">
                                                <img src="<?= htmlspecialchars($foto) ?>" alt="Prenda" title="<?= htmlspecialchars($tipos[$index]) ?>">
                                            </div>
                                            <small class="text-muted" style="font-size: 0.65rem;">
                                                <i class="far fa-clock"></i> <?= $horas[$index] ?>
                                            </small>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endwhile; ?>
                    </div>

                    <div class="diario-pc-view">
                        <table class="table-diario">
                            <thead>
                                <tr>
                                    <th style="width: 18%;">Día</th>
                                    <th>Outfit Ocupado</th>
                                    <th style="width: 16%; text-align: center;">Validación</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $resDiario->data_seek(0);
                                while ($row = $resDiario->fetch_assoc()):
                                    $diaNum = date('N', strtotime($row['dia']));
                                    $fotos = explode('|', $row['fotos_usadas']);
                                    $tipos = explode('|', $row['tipos_usados']);
                                    $horas = explode('|', $row['horas_usadas']);
                                    $meta = ($diaNum <= 5) ? 4 : 2;
                                    $completado = (count($tipos) >= $meta);
                                    $timestamp = strtotime($row['dia']);
                                    $nombre_dia = $dias[date('l', $timestamp)];
                                    $dia_num = date('d', $timestamp);
                                    $nombre_mes = $meses[date('F', $timestamp)];
                                    $anio = date('Y', $timestamp);
                                ?>
                                    <tr>
                                        <td>
                                            <div class="fecha-pc"><?= $nombre_dia ?></div>
                                            <div class="text-muted small"><?= "$dia_num de $nombre_mes, $anio" ?></div>
                                        </td>
                                        <td>
                                            <div class="fotos-wrap-pc">
                                                <?php foreach ($fotos as $index => $foto): ?>
                                                    <div class="prenda-pc-item" title="<?= htmlspecialchars($tipos[$index]) ?>">
                                                        <img src="<?= htmlspecialchars($foto) ?>" alt="Prenda">
                                                        <div class="text-center" style="font-size: 0.65rem; color: #888;">
                                                            <i class="far fa-clock"></i> <?= $horas[$index] ?>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($completado): ?>
                                                <span class="status-badge status-completo">
                                                    <i class="fas fa-check-circle me-1"></i>Outfit Listo
                                                </span>
                                            <?php else: ?>
                                                <span class="status-badge status-incompleto">
                                                    Falta <?= $meta - count($tipos) ?> prenda(s)
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center text-muted py-4">
                        <i class="fas fa-box-open fa-2x mb-2 opacity-50"></i>
                        <p class="mb-0">No hay registros de uso en los últimos 9 días.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Grid de Gráficos -->
        <div class="row g-4">
            <div class="col-md-6">
                <div class="chart-card">
                    <div class="chart-card-header">
                        <div class="chart-icon bg-success-subtle text-success"><i class="fas fa-sync"></i></div>
                        <div>
                            <h6 class="chart-title">Uso del Clóset (30 días)</h6>
                            <p class="chart-subtitle">Porcentaje de prendas rotadas este mes</p>
                        </div>
                    </div>
                    <div class="chart-card-body">
                        <div id="echartGauge" style="width: 100%; height: 290px;"></div>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="chart-card">
                    <div class="chart-card-header">
                        <div class="chart-icon bg-primary-subtle text-primary"><i class="fas fa-th-large"></i></div>
                        <div>
                            <h6 class="chart-title">Distribución por Tipo</h6>
                            <p class="chart-subtitle">Variedad de categorías en tu armario</p>
                        </div>
                    </div>
                    <div class="chart-card-body">
                        <div id="echartPie" style="width: 100%; height: 290px;"></div>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="chart-card">
                    <div class="chart-card-header">
                        <div class="chart-icon bg-info-subtle text-info"><i class="fas fa-palette"></i></div>
                        <div>
                            <h6 class="chart-title">Paleta de Estilo</h6>
                            <p class="chart-subtitle">Distribución cromática de tus prendas</p>
                        </div>
                    </div>
                    <div class="chart-card-body">
                        <div id="echartColorimetria" style="width: 100%; height: 340px;"></div>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="chart-card">
                    <div class="chart-card-header">
                        <div class="chart-icon bg-warning-subtle text-warning"><i class="fas fa-spider"></i></div>
                        <div>
                            <h6 class="chart-title">Radar de Versatilidad</h6>
                            <p class="chart-subtitle">Equilibrio de formalidad y estilos</p>
                        </div>
                    </div>
                    <div class="chart-card-body">
                        <div id="echartRadar" style="width: 100%; height: 340px;"></div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="chart-card">
                    <div class="chart-card-header">
                        <div class="chart-icon bg-success-subtle text-success"><i class="fas fa-th"></i></div>
                        <div>
                            <h6 class="chart-title">Mapa de Eficiencia por Categoría</h6>
                            <p class="chart-subtitle">Tamaño = Cantidad de ropa • Intensidad = Frecuencia de uso</p>
                        </div>
                    </div>
                    <div class="chart-card-body">
                        <div id="echartTreemap" style="width: 100%; height: 380px;"></div>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="chart-card">
                    <div class="chart-card-header">
                        <div class="chart-icon bg-danger-subtle text-danger"><i class="fas fa-fire"></i></div>
                        <div>
                            <h6 class="chart-title">Ranking de Actividad</h6>
                            <p class="chart-subtitle">Top prendas con más registros históricos</p>
                        </div>
                    </div>
                    <div class="chart-card-body">
                        <div id="echartBarras" style="width: 100%; height: 480px;"></div>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="chart-card">
                    <div class="chart-card-header">
                        <div class="chart-icon bg-primary-subtle text-primary"><i class="fas fa-balance-scale"></i></div>
                        <div>
                            <h6 class="chart-title">Uso vs. Olvido</h6>
                            <p class="chart-subtitle">Comparativa: 5 más usadas vs. 5 menos usadas</p>
                        </div>
                    </div>
                    <div class="chart-card-body">
                        <div id="echartUsoOlvido" style="width: 100%; height: 480px;"></div>
                    </div>
                </div>
            </div>

            <div class="col-md-7">
                <div class="chart-card">
                    <div class="chart-card-header">
                        <div class="chart-icon bg-info-subtle text-info"><i class="fas fa-project-diagram"></i></div>
                        <div>
                            <h6 class="chart-title">Flujo de Estilo (Tipo → Formalidad)</h6>
                            <p class="chart-subtitle">Relación entre categorías y nivel de formalidad</p>
                        </div>
                    </div>
                    <div class="chart-card-body">
                        <div id="echartSankey" style="width: 100%; height: 380px;"></div>
                    </div>
                </div>
            </div>

            <div class="col-md-5">
                <div class="chart-card">
                    <div class="chart-card-header">
                        <div class="chart-icon bg-warning-subtle text-warning"><i class="fas fa-braille"></i></div>
                        <div>
                            <h6 class="chart-title">Novedad vs. Olvido</h6>
                            <p class="chart-subtitle">Antigüedad en días frente a usos acumulados</p>
                        </div>
                    </div>
                    <div class="chart-card-body">
                        <div id="echartScatter" style="width: 100%; height: 380px;"></div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="chart-card">
                    <div class="chart-card-header">
                        <div class="chart-icon bg-danger-subtle text-danger"><i class="fas fa-calendar-alt"></i></div>
                        <div>
                            <h6 class="chart-title">Consistencia de Registro</h6>
                            <p class="chart-subtitle">Intensidad de uso diario durante el año <?= $currentYear ?></p>
                        </div>
                    </div>
                    <div class="chart-card-body">
                        <div id="echartHeatmap" style="width: 100%; height: 240px;"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        // 1. Definimos las OPCIONES (pero no inicializamos el gráfico aún)
        const optionPie = {
            tooltip: {
                trigger: 'item',
                formatter: '{b}: {c} ({d}%)'
            },
            legend: {
                type: 'scroll', // Añadido scroll por si hay muchos tipos
                bottom: '0%',
                left: 'center'
            },
            series: [{
                name: 'Tipo de Prenda',
                type: 'pie',
                radius: ['50%', '80%'],
                avoidLabelOverlap: false,
                itemStyle: {
                    borderRadius: 10,
                    borderColor: '#fff',
                    borderWidth: 2
                },
                label: {
                    show: false,
                    position: 'center'
                },
                emphasis: {
                    label: {
                        show: true,
                        fontSize: '18',
                        fontWeight: 'bold'
                    }
                },
                data: <?php
                        $dataPie = [];
                        for ($i = 0; $i < count($labelsTipos); $i++) {
                            $dataPie[] = ['name' => $labelsTipos[$i], 'value' => $datosCantidades[$i]];
                        }
                        echo json_encode($dataPie);
                        ?>
            }]
        };

        const optionBarras = {
            tooltip: {
                trigger: 'axis',
                axisPointer: {
                    type: 'shadow'
                }
            },
            grid: {
                left: '3%',
                right: '10%',
                bottom: '3%',
                containLabel: true
            }, // Aumentado margen derecho
            xAxis: {
                type: 'value',
                boundaryGap: [0, 0.01]
            },
            yAxis: {
                type: 'category',
                data: <?php echo json_encode(array_reverse($nombresPrendas)); ?>,
                inverse: false
            },
            dataZoom: [{
                    type: 'inside',
                    start: 70,
                    end: 100,
                    yAxisIndex: 0
                },
                {
                    type: 'slider',
                    yAxisIndex: 0,
                    right: 10
                }
            ],
            series: [{
                name: 'Usos',
                type: 'bar',
                data: <?php echo json_encode(array_reverse($conteoUsos)); ?>,
                itemStyle: {
                    color: new echarts.graphic.LinearGradient(0, 0, 1, 0, [{
                            offset: 0,
                            color: '#83a4d4'
                        },
                        {
                            offset: 1,
                            color: '#b6fbff'
                        }
                    ]),
                    borderRadius: [0, 5, 5, 0]
                }
            }]

        };

        const optionGauge = {
            series: [{
                type: 'gauge',
                startAngle: 180,
                endAngle: 0,
                min: 0,
                max: 100,
                itemStyle: {
                    color: '#58D68D',
                    shadowColor: 'rgba(0,138,255,0.45)',
                    shadowBlur: 10,
                    shadowOffsetX: 2,
                    shadowOffsetY: 2
                },
                progress: {
                    show: true,
                    roundCap: true,
                    width: 18
                },
                pointer: {
                    show: false
                },
                axisLine: {
                    roundCap: true,
                    lineStyle: {
                        width: 18
                    }
                },
                axisTick: {
                    show: false
                },
                splitLine: {
                    show: false
                },
                axisLabel: {
                    show: false
                },
                detail: {
                    valueAnimation: true,
                    formatter: '{value}%',
                    fontSize: 30,
                    offsetCenter: [0, '0%'],
                    color: '#4b5563'
                },
                data: [{
                    value: <?php echo $porcentajeRotacion; ?>,
                    name: 'Rotación'
                }]
            }]
        };

        const optionUsoOlvido = {
            tooltip: {
                trigger: 'axis',
                axisPointer: {
                    type: 'shadow'
                }
            },
            grid: {
                left: '3%',
                right: '10%', // Aumentado para que no se corte la etiqueta de usos
                bottom: '3%',
                containLabel: true
            },
            xAxis: {
                type: 'value',
                name: 'Usos',
                splitLine: {
                    lineStyle: {
                        type: 'dashed'
                    }
                }
            },
            yAxis: {
                type: 'category',
                // Invertimos para que las más usadas aparezcan arriba
                data: <?php echo json_encode(array_reverse($nombresUsoOlvido)); ?>,
                axisLabel: {
                    fontSize: 11,
                    fontWeight: 'bold',
                    // Color de texto gris oscuro para mejor lectura
                    color: '#374151'
                }
            },
            series: [{
                name: 'Veces Usada',
                type: 'bar',
                barWidth: '60%',
                data: <?php echo json_encode(array_reverse($datosUsoOlvido)); ?>,
                itemStyle: {
                    // Lógica de color mejorada
                    color: function(params) {
                        /* Al usar array_reverse:
                           - Los índices 0 a 4 son las MENOS usadas (abajo en el gráfico)
                           - Los índices 5 a 9 son las MÁS usadas (arriba en el gráfico)
                        */
                        return params.dataIndex < 5 ? '#f87171' : '#34d399';
                    },
                    borderRadius: [0, 4, 4, 0], // Bordes redondeados en la punta derecha
                    shadowBlur: 2,
                    shadowColor: 'rgba(0,0,0,0.1)'
                },
                label: {
                    show: true,
                    position: 'right',
                    formatter: '{c}', // Muestra el número de usos al final de la barra
                    fontWeight: 'bold',
                    color: '#4b5563'
                },
                // Efecto visual al pasar el mouse
                emphasis: {
                    itemStyle: {
                        shadowBlur: 10,
                        shadowColor: 'rgba(0,0,0,0.3)'
                    }
                }
            }]
        };

        const optionColorimetria = {
            tooltip: {
                trigger: 'item',
                formatter: '{b}: <b>{c} prendas</b> ({d}%)'
            },
            series: [{
                name: 'Colores',
                type: 'pie',
                avoidLabelOverlap: true,
                itemStyle: {
                    borderRadius: 10,
                    borderColor: '#fff',
                    borderWidth: 2
                },
                label: {
                    show: false, // Ocultamos labels fuera para que no se amontonen
                    position: 'center'
                },
                emphasis: {
                    label: {
                        show: true,
                        fontSize: 18,
                        fontWeight: 'bold',
                        formatter: '{b}'
                    }
                },
                data: <?php echo json_encode($dataParaJS); ?>
            }]
        };

        const optionRadar = {
            tooltip: {
                trigger: 'item',
                formatter: function(params) {
                    const labels = ['Formal', 'Semi-Formal', 'Casual', 'Deportivo', 'Exterior'];

                    let texto = `<strong>${params.name}</strong><br>`;

                    params.value.forEach((val, i) => {
                        texto += `${labels[i]}: ${val}<br>`;
                    });

                    return texto;
                }
            },


            radar: {
                indicator: [{
                        name: 'Formal',
                        max: <?php echo $maxValor; ?>
                    },
                    {
                        name: 'Semi-Formal',
                        max: <?php echo $maxValor; ?>
                    },
                    {
                        name: 'Casual',
                        max: <?php echo $maxValor; ?>
                    },
                    {
                        name: 'Deportivo',
                        max: <?php echo $maxValor; ?>
                    },
                    {
                        name: 'Exterior',
                        max: <?php echo $maxValor; ?>
                    }
                ],
                radius: '65%',
                axisName: {
                    color: '#374151',
                    backgroundColor: '#f3f4f6',
                    borderRadius: 3,
                    padding: [3, 5]
                },
                splitLine: {
                    lineStyle: {
                        color: '#e5e7eb'
                    }
                },
                splitArea: {
                    show: true,
                    areaStyle: {
                        color: ['#fff', '#f9fafb']
                    }
                }
            },

            series: [{
                name: 'Estilos',
                type: 'radar',
                data: [{
                    value: <?php echo json_encode($valoresRadar); ?>,
                    name: 'Mi Perfil de Estilo',
                    areaStyle: {
                        color: new echarts.graphic.RadialGradient(0.5, 0.5, 1, [{
                                color: 'rgba(99, 102, 241, 0.1)',
                                offset: 0
                            },
                            {
                                color: 'rgba(99, 102, 241, 0.6)',
                                offset: 1
                            }
                        ])
                    },
                    lineStyle: {
                        color: '#6366f1',
                        width: 3
                    },
                    itemStyle: {
                        color: '#4f46e5'
                    }
                }]
            }]
        };

        const optionHeatmap = {
            tooltip: {
                position: 'top',
                formatter: function(p) {
                    const format = echarts.format.formatTime('yyyy-MM-dd', p.data[0]);
                    return `<b>${format}</b><br/>${p.data[1]} prendas usadas`;
                }
            },
            visualMap: {
                min: 0,
                max: 10, // Ajusta esto según el máximo de prendas que sueles usar al día
                type: 'piecewise',
                orient: 'horizontal',
                left: 'center',
                top: 0,
                pieces: [{
                        min: 0,
                        max: 0,
                        label: 'Sin uso',
                        color: '#ebedf0'
                    },
                    {
                        min: 1,
                        max: 2,
                        label: 'Bajo',
                        color: '#9be9a8'
                    },
                    {
                        min: 3,
                        max: 5,
                        label: 'Medio',
                        color: '#40c463'
                    },
                    {
                        min: 6,
                        max: 10,
                        label: 'Alto',
                        color: '#216e39'
                    }
                ]
            },
            calendar: {
                top: 60,
                left: 30,
                right: 30,
                cellSize: ['auto', 13],
                range: '<?php echo $currentYear; ?>',
                itemStyle: {
                    borderWidth: 0.5
                },
                yearLabel: {
                    show: false
                },
                dayLabel: {
                    firstDay: 1,
                    nameMap: ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb']
                },
                monthLabel: {
                    // Definición manual de meses en español
                    nameMap: [
                        'Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun',
                        'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'
                    ],
                    fontSize: 11
                }
            },
            series: {
                type: 'heatmap',
                coordinateSystem: 'calendar',
                data: <?php echo json_encode($dataHeatmap); ?>,
                emphasis: {
                    itemStyle: {
                        shadowBlur: 10,
                        shadowColor: 'rgba(0, 0, 0, 0.5)'
                    }
                }
            }
        };

        const dataTreemapRaw = <?php echo json_encode($dataTreemap); ?>;
        const optionTreemap = {
            tooltip: {
                formatter: function(info) {
                    return [
                        '<div class="tooltip-title">' + info.name + '</div>',
                        'Cantidad: ' + info.value + ' prendas<br>',
                        'Uso Total: ' + info.data.usos + ' veces'
                    ].join('');
                }
            },
            series: [{
                name: 'Categorías',
                type: 'treemap',
                visibleMin: 300,
                label: {
                    show: true,
                    formatter: '{b}'
                },
                itemStyle: {
                    borderColor: '#fff'
                },
                // Configuración de niveles para el color
                levels: [{
                    itemStyle: {
                        borderGapWidth: 1
                    },
                    upperLabel: {
                        show: false
                    }
                }],
                data: dataTreemapRaw.map((item, index) => {
                    // Definimos una paleta de colores moderna
                    const palette = [
                        '#5470c6', '#91cc75', '#fac858', '#ee6666',
                        '#73c0de', '#3ba272', '#fc8452', '#9a60b4'
                    ];

                    return {
                        name: item.name,
                        value: item.value,
                        usos: item.usos,
                        itemStyle: {
                            // El color base viene de la paleta
                            color: palette[index % palette.length],

                            // La opacidad varía según el uso:
                            // Si tiene > 10 usos, opacidad 1 (sólido)
                            // Si tiene entre 2 y 10, opacidad 0.6 (medio)
                            // Si tiene 0-1, opacidad 0.3 (casi transparente/lavado)
                            opacity: item.usos > 10 ? 1 : (item.usos > 2 ? 0.6 : 0.3)
                        },
                        label: {
                            show: true,
                            // Mostramos el nombre, cantidad y usos para que quede claro
                            formatter: '{b}\n({c} prendas)\n Usos:' + item.usos,
                            fontSize: 12,
                            fontWeight: 'bold',
                            color: item.usos > 2 ? '#fff' : '#444' // Texto oscuro si el fondo es muy transparente
                        }
                    };
                })

            }]
        };


        const optionSankey = {
            tooltip: {
                trigger: 'item',
                triggerOn: 'mousemove'
            },
            series: [{
                type: 'sankey',
                data: <?php echo json_encode($nodes); ?>,
                links: <?php echo json_encode($links); ?>,
                emphasis: {
                    focus: 'adjacency'
                },
                lineStyle: {
                    color: 'gradient',
                    curveness: 0.5
                }
            }]
        };

        const optionScatter = {
            title: {
                text: 'Uso según Antigüedad',
                left: 'center'
            },
            tooltip: {
                trigger: 'item',
                formatter: function(params) {
                    return `<b>${params.data[2]}</b><br/>Antigüedad: ${params.data[0]} días<br/>Usos: ${params.data[1]}`;
                }
            },
            // --- NUEVO: Herramientas de Zoom ---
            dataZoom: [{
                    type: 'inside',
                    xAxisIndex: 0
                }, // Zoom con scroll del mouse
                {
                    type: 'slider',
                    xAxisIndex: 0,
                    bottom: 10
                } // Barra inferior para deslizar
            ],
            // --- NUEVO: Escala de colores inteligente ---
            visualMap: {
                min: 0,
                max: 50, // Ajusta según tu uso máximo promedio
                dimension: 1, // El color depende del eje Y (Usos)
                orient: 'vertical',
                right: 10,
                top: 'center',
                text: ['Mucho Uso', 'Poco Uso'],
                calculable: true,
                inRange: {
                    color: ['#f87171', '#fbbf24', '#34d399'] // Rojo (poco uso) -> Amarillo -> Verde (mucho uso)
                }
            },
            xAxis: {
                name: 'Días',
                splitLine: {
                    lineStyle: {
                        type: 'dashed'
                    }
                },
                scale: true // Esto hace que el eje no empiece en 0 si no es necesario
            },
            yAxis: {
                name: 'Usos Totales'
            },
            series: [{
                symbolSize: function(data) {
                    // El punto se hace un poco más grande si se usa mucho
                    return Math.sqrt(data[1]) * 5 + 10;
                },
                data: <?php echo json_encode($dataScatter); ?>,
                type: 'scatter',
                itemStyle: {
                    opacity: 0.8,
                    shadowBlur: 10,
                    shadowColor: 'rgba(0, 0, 0, 0.2)'
                }
            }]
        };

        let chartInstances = [];
        let chartsInitialized = false;

        function inicializarGraficosReportes() {
            if (!chartsInitialized) {
                const configs = [{
                        id: 'echartPie',
                        opt: optionPie
                    },
                    {
                        id: 'echartBarras',
                        opt: optionBarras
                    },
                    {
                        id: 'echartGauge',
                        opt: optionGauge
                    },
                    {
                        id: 'echartUsoOlvido',
                        opt: optionUsoOlvido
                    },
                    {
                        id: 'echartColorimetria',
                        opt: optionColorimetria
                    },
                    {
                        id: 'echartRadar',
                        opt: optionRadar
                    },
                    {
                        id: 'echartHeatmap',
                        opt: optionHeatmap
                    },
                    {
                        id: 'echartTreemap',
                        opt: optionTreemap
                    },
                    {
                        id: 'echartSankey',
                        opt: optionSankey
                    },
                    {
                        id: 'echartScatter',
                        opt: optionScatter
                    }
                ];

                configs.forEach(cfg => {
                    const el = document.getElementById(cfg.id);
                    if (el && typeof echarts !== 'undefined') {
                        const inst = echarts.init(el);
                        inst.setOption(cfg.opt);
                        chartInstances.push(inst);
                    }
                });

                chartsInitialized = true;
            } else {
                chartInstances.forEach(inst => inst.resize());
            }
        }

        const tabReportes = document.querySelector('a[href="#reportes"]');
        if (tabReportes) {
            tabReportes.addEventListener('shown.bs.tab', inicializarGraficosReportes);
        }

        // Si se recarga la página estando ya en #reportes, inicializar tras mostrar la pestaña
        if (window.location.hash === '#reportes') {
            setTimeout(inicializarGraficosReportes, 200);
        }

        window.addEventListener('resize', () => {
            if (chartsInitialized) {
                chartInstances.forEach(inst => inst.resize());
            }
        });

        const ordenAlertasSelect = document.getElementById('ordenAlertasSelect');
        if (ordenAlertasSelect) {
            ordenAlertasSelect.addEventListener('change', function() {
                const direccion = this.value; // 'antigua' o 'reciente'

                document.querySelectorAll('.alerta-prendas-lista').forEach(lista => {
                    const items = Array.from(lista.querySelectorAll('.alerta-prenda-row'));

                    items.sort((a, b) => {
                        const tA = parseInt(a.dataset.timestamp || '0', 10);
                        const tB = parseInt(b.dataset.timestamp || '0', 10);
                        return direccion === 'antigua' ? (tA - tB) : (tB - tA);
                    });

                    items.forEach(item => lista.appendChild(item));
                });
            });
        }
    });
</script>