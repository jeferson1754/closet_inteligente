<?php
include 'bd.php'; // conexión a la base de datos

// --- NUEVO: Disparador para actualizar estados diarios ---
session_start();

$last_update_date = $_SESSION['last_daily_status_update'] ?? null;
$today_date_str = date('Y-m-d');

if ($last_update_date !== $today_date_str && file_exists('actualizar_estados_diarios.php')) {
    define('EJECUCION_INTERNA_INDEX', true);
    ob_start();
    include_once 'actualizar_estados_diarios.php';
    ob_end_clean();
    $_SESSION['last_daily_status_update'] = $today_date_str;
}
// --- FIN: Disparador ---

// Consulta para obtener prendas disponibles
$sql = "SELECT * FROM prendas ORDER BY FIELD(estado, 'en uso', 'disponible', 'sucio', 'lavando'), `prendas`.`usos_esta_semana` DESC, `prendas`.`fecha_agregado` DESC;";
$result = $mysqli_obj->query($sql);
$result_prendas = $mysqli_obj->query($sql);

$result2 = $mysqli_obj->query($sql);
$result_prendas2 = $mysqli_obj->query($sql);

$prendas_para_sugerencia_compras = [];
if ($result_prendas2) {
    while ($prenda_total = $result_prendas2->fetch_assoc()) {
        $prenda_id = $prenda_total['id'];
        $usos = $prenda_total['usos_esta_semana'];
        $prenda_tipo = $prenda_total['tipo'];
        $es_uso_ilimitado = $prenda_total['uso_ilimitado'];

        $usageStatus = getUsageLimitStatus($prenda_tipo, $usos);
        $max_usos_permitidos = $usageStatus['max_uses'];
        $isOverused = $usageStatus['is_overused'];

        if ($es_uso_ilimitado || !$isOverused) {
            $prendas_para_sugerencia_compras[] = [
                'id' => $prenda_total['id'],
                'nombre' => $prenda_total['nombre'],
                'tipo' => $prenda_total['tipo'],
                'color' => $prenda_total['color_principal'],
                'usos_esta_semana' => $usos,
                'comentarios' => $prenda_total['detalles_adicionales'] ?? '',
                'uso_ilimitado' => $prenda_total
            ];
        }
    }
}

$json_prendas_para_sugerencia_compras = json_encode($prendas_para_sugerencia_compras);

// Consulta para obtener prendas disponibles y con menos de 3 usos esta semana
$prendas_para_sugerencia_ia = [];

$sql_prendas_disponibles = "SELECT 
    p.*,
    COUNT(h.id) AS usos_totales,
    MAX(h.fecha) AS fecha_ultimo_uso,
    DATEDIFF(CURDATE(), MAX(h.fecha)) AS dias_desde_ultimo_uso
FROM prendas p
LEFT JOIN historial_usos h ON p.id = h.prenda_id
GROUP BY p.id
ORDER BY 
    FIELD(p.estado, 'en uso', 'disponible', 'sucio', 'lavando'), 
    p.usos_esta_semana DESC, 
    p.fecha_agregado DESC;";
$result_disponibles = $mysqli_obj->query($sql_prendas_disponibles);

if ($result_disponibles) {
    while ($prenda_disp = $result_disponibles->fetch_assoc()) {
        $prenda_id = $prenda_disp['id'];
        $usos_semana = $prenda_disp['usos_esta_semana'];
        $prenda_tipo = $prenda_disp['tipo'];
        $es_uso_ilimitado = $prenda_disp['uso_ilimitado'];

        $usos_totales = $prenda_disp['usos_totales'] ?? 0;
        $fecha_ultimo_uso = $prenda_disp['fecha_ultimo_uso'] ?? 'Nunca usado';
        $dias_desde_ultimo = $prenda_disp['dias_desde_ultimo_uso'] ?? 'N/A';

        $usageStatus = getUsageLimitStatus($prenda_tipo, $usos_semana);
        $isOverused = $usageStatus['is_overused'];

        if ($es_uso_ilimitado || !$isOverused) {
            $prendas_para_sugerencia_ia[] = [
                'id' => $prenda_id,
                'nombre' => $prenda_disp['nombre'],
                'tipo' => $prenda_tipo,
                'color' => $prenda_disp['color_principal'],
                'estado' => $prenda_disp['estado'],
                'usos_esta_semana' => $usos_semana,
                'usos_totales' => $usos_totales,
                'fecha_ultimo_uso' => $fecha_ultimo_uso,
                'dias_descanso' => $dias_desde_ultimo,
                'comentarios' => $prenda_disp['detalles_adicionales'] ?? '',
                'uso_ilimitado' => $es_uso_ilimitado
            ];
        }
    }
}

$json_prendas_para_sugerencia_ia = json_encode($prendas_para_sugerencia_ia);

echo "<script>console.log('Prendas para sugerencia IA:', $json_prendas_para_sugerencia_ia);</script>";

// --- INICIO: Consulta para obtener el historial de outfits usados ---
$outfits_usados_history = [];

$sql_history = "
    SELECT
        o.id,
        o.nombre,
        o.comentarios,
        o.fecha_ultimo_uso_outfit,
        GROUP_CONCAT(p.nombre ORDER BY p.nombre ASC SEPARATOR ', ') AS prendas_nombres
    FROM
        outfits o
    JOIN
        outfit_prendas op ON o.id = op.outfit_id
    JOIN
        prendas p ON op.prenda_id = p.id
    GROUP BY
        o.id, o.nombre, o.comentarios
    ORDER BY
        MAX(o.fecha_creado) DESC
    LIMIT 5;
";

$result_history = $mysqli_obj->query($sql_history);

if ($result_history) {
    while ($row = $result_history->fetch_assoc()) {
        $outfits_usados_history[] = [
            'nombre' => $row['nombre'],
            'prendas' => $row['prendas_nombres'],
            'comentarios' => $row['comentarios'],
            'fecha_ultimo_uso' => $row['fecha_ultimo_uso_outfit'] ?? ''
        ];
    }
}
$json_outfits_usados_history = json_encode($outfits_usados_history, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
// --- FIN: Consulta para obtener el historial de outfits usados ---

// --- INICIO: Consulta para obtener el Pijama Actual ---
$pijama_meta = ['fecha_ultimo_uso' => null];
$res_pijama_meta = $mysqli_obj->query("SELECT fecha_ultimo_uso FROM pijama_actual WHERE id = 1");
if ($res_pijama_meta && $res_pijama_meta->num_rows > 0) {
    $pijama_meta = $res_pijama_meta->fetch_assoc();
}

$pijama_usado_hoy = ($pijama_meta['fecha_ultimo_uso'] === date('Y-m-d'));

$prendas_pijama_actual = [];
$pijama_prendas_ids = [];
$sql_pijama = "SELECT p.id, p.nombre, p.tipo, p.color_principal, p.foto, p.estado, p.usos_esta_semana, p.uso_ilimitado
               FROM pijama_prendas pp
               JOIN prendas p ON pp.prenda_id = p.id
               ORDER BY p.nombre ASC";
$res_pijama = $mysqli_obj->query($sql_pijama);
if ($res_pijama) {
    while ($row_p = $res_pijama->fetch_assoc()) {
        $prendas_pijama_actual[] = $row_p;
        $pijama_prendas_ids[] = intval($row_p['id']);
    }
}
// --- FIN: Consulta para obtener el Pijama Actual ---

// Consulta para obtener prendas disponibles para el formulario de outfit
$sql = "SELECT id, nombre, tipo, color_principal, foto FROM prendas WHERE estado = 'disponible'";
$result_for_outfit_form = $mysqli_obj->query($sql);

$sql2 = "SELECT * FROM `historial_usos`";
$result2 = $mysqli_obj->query($sql2);

$city = $_GET['city'] ?? 'Santiago';
$api_key = "22524bcc23b8c0635c013a41f40f6a4c";
$api_url = "https://api.openweathermap.org/data/2.5/weather?q=" . urlencode($city) . "&appid=$api_key&units=metric&lang=es";

$response = @file_get_contents($api_url);
if (!$response) {
    $data = null;
} else {
    $data = json_decode($response, true);
}

if (!$data || !isset($data['main']['temp']) || !isset($data['weather'][0])) {
    $data = [
        'main' => ['temp' => null],
        'weather' => [['description' => 'No disponible']]
    ];
}

// --- INICIO: Clima actual y pronóstico para mañana ---
$city = $_GET['city'] ?? 'Santiago';
define('API_KEY', '22524bcc23b8c0635c013a41f40f6a4c');
define('API_BASE_URL', 'https://api.openweathermap.org/data/2.5/');
define('UNITS', 'metric');
define('LANG', 'es');

function fetch_api_data($url)
{
    $response = @file_get_contents($url);
    return $response ? json_decode($response, true) : null;
}

$api_url_current = API_BASE_URL . "weather?q=" . urlencode($city) . "&appid=" . API_KEY . "&units=" . UNITS . "&lang=" . LANG;
$data_current = fetch_api_data($api_url_current);

$temp_c = $data_current['main']['temp'] ?? '';
$weather_desc = ucfirst($data_current['weather'][0]['description'] ?? 'No disponible');
$icon_code = $data_current['weather'][0]['icon'] ?? '';
$icon_url = $icon_code ? "https://openweathermap.org/img/wn/{$icon_code}@2x.png" : '';

$forecast_data = [];

if (!empty($data_current['coord']['lat']) && !empty($data_current['coord']['lon'])) {
    $lat = $data_current['coord']['lat'];
    $lon = $data_current['coord']['lon'];

    $api_url_forecast = API_BASE_URL . "forecast?lat={$lat}&lon={$lon}&appid=" . API_KEY . "&units=" . UNITS . "&lang=" . LANG;
    $data_forecast = fetch_api_data($api_url_forecast);

    if ($data_forecast && !empty($data_forecast['list'])) {
        date_default_timezone_set('America/Santiago');
        $tomorrow = (new DateTime('tomorrow'))->format('Y-m-d');

        $forecast_data = [];
        $target_schedule_hours_24h = ['05', '10', '17', '22'];

        $tomorrow_forecast_items = array_filter($data_forecast['list'], function ($item) use ($tomorrow) {
            $dt = new DateTime($item['dt_txt'], new DateTimeZone('UTC'));
            $dt->setTimezone(new DateTimeZone('America/Santiago'));
            return $dt->format('Y-m-d') === $tomorrow;
        });

        foreach ($target_schedule_hours_24h as $target_hour_24) {
            $closest_temps = [];
            $main_desc = 'No disponible';
            $main_entry_for_desc = null;
            $target_dt_obj = (new DateTime($tomorrow . ' ' . $target_hour_24 . ':00', new DateTimeZone('America/Santiago')));
            $target_dt_timestamp = $target_dt_obj->getTimestamp();

            $min_time_diff = PHP_INT_MAX;
            foreach ($tomorrow_forecast_items as $item) {
                $item_dt = (new DateTime($item['dt_txt'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Santiago'));
                $time_diff = abs($item_dt->getTimestamp() - $target_dt_timestamp);
                if ($time_diff < $min_time_diff) {
                    $min_time_diff = $time_diff;
                    $main_entry_for_desc = $item;
                }
            }
            if ($main_entry_for_desc) {
                $main_desc = $main_entry_for_desc['weather'][0]['description'] ?? 'No disponible';
            }

            foreach ($tomorrow_forecast_items as $item) {
                $item_dt = (new DateTime($item['dt_txt'], new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('America/Santiago'));
                $item_timestamp = $item_dt->getTimestamp();

                if (abs($item_timestamp - $target_dt_timestamp) <= 3 * 3600) {
                    $closest_temps[] = round($item['main']['temp']);
                }
            }

            if (!empty($closest_temps)) {
                $min_temp = min($closest_temps);
                $max_temp = max($closest_temps);
                $temp_range = ($min_temp === $max_temp) ? $min_temp . '°C' : $min_temp . '°C - ' . $max_temp . '°C';
            } else {
                $temp_range = 'No disponible';
            }

            $forecast_data[] = [
                'label' => $target_dt_obj->format('g A'),
                'temp_range' => $temp_range,
                'desc' => $main_desc
            ];
        }

        usort($forecast_data, function ($a, $b) {
            $time_order = ['5 AM' => 1, '10 AM' => 2, '5 PM' => 3, '10 PM' => 4];
            return $time_order[$a['label']] <=> $time_order[$b['label']];
        });
    }
}
$json_forecast_data = json_encode($forecast_data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
// --- FIN: Clima actual y pronóstico para mañana ---

$usage_limits_by_type = [];
$all_garment_types = ['polera', 'camiseta', 'pantalon', 'short', 'zapatillas', 'camisa', 'falda', 'vestido', 'chaqueta', 'abrigo', 'accesorios'];
foreach ($all_garment_types as $type) {
    $limits = getUsageLimitStatus($type, 0);
    $usage_limits_by_type[$type] = $limits['max_uses'];
}
$json_usage_limits_by_type = json_encode($usage_limits_by_type, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Clóset Inteligente</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap JS + Popper -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/echarts/5.4.3/echarts.min.js"></script>

    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .main-container {
            background: rgba(255, 255, 255, 0.95);
            border-radius: 20px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            margin: 20px auto;
            max-width: 1200px;
        }

        .outfit-card.outfit-usado {
            background-color: #f8f9fa;
            border-left: 5px solid #6c757d;
            opacity: 0.9;
        }

        .outfit-card.outfit-nuevo {
            background-color: #ffffff;
            border-left: 5px solid #28a745;
            box-shadow: 0 0 10px rgba(40, 167, 69, 0.3);
        }

        .nav-pills .nav-link {
            border-radius: 25px;
            margin: 0 5px;
            transition: all 0.3s ease;
        }

        .nav-pills .nav-link.active {
            background: linear-gradient(45deg, #667eea, #764ba2);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
        }

        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.08);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        body:not(.modal-open) .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
        }

        .prenda-card {
            background: linear-gradient(135deg, #f8f9ff 0%, #e8f4f8 100%);
            border-left: 4px solid #667eea;
            position: relative;
            overflow: hidden;
        }

        .uso-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            background-color: #667eea;
            color: white;
            border-radius: 50%;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8em;
            font-weight: bold;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.2);
            z-index: 10;
        }

        .uso-badge.high-usage {
            background-color: #dc3545;
        }

        .outfit-card {
            background: linear-gradient(135deg, #fff8f0 0%, #f0f8e8 100%);
            border-left: 4px solid #764ba2;
        }

        .btn-primary {
            background: linear-gradient(45deg, #667eea, #764ba2);
            border: none;
            border-radius: 25px;
            padding: 10px 25px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .badge {
            border-radius: 15px;
            padding: 5px 12px;
            font-size: 0.8em;
        }

        .weather-widget {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
        }

        .stats-card {
            background: linear-gradient(135deg, #fa709a 0%, #fee140 100%);
            color: white;
            text-align: center;
            padding: 25px;
        }

        .form-control,
        .form-select {
            border-radius: 10px;
            border: 2px solid #e9ecef;
            transition: border-color 0.3s ease;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }

        .image-preview {
            max-width: 100px;
            max-height: 100px;
            object-fit: cover;
            border-radius: 10px;
            border: 2px solid #e9ecef;
        }

        .suggestion-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin: 10px 0;
        }

        .clima-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8em;
            margin: 2px;
        }

        .clima-calor {
            background-color: #ff6b35;
            color: white;
        }

        .clima-frio {
            background-color: #4a90e2;
            color: white;
        }

        .clima-lluvia {
            background-color: #6c757d;
            color: white;
        }

        .clima-todo {
            background-color: #28a745;
            color: white;
        }

        .formalidad-casual {
            background-color: #17a2b8;
            color: white;
        }

        .formalidad-semi-formal {
            background-color: #ffc107;
            color: black;
        }

        .formalidad-formal {
            background-color: #6f42c1;
            color: white;
        }

        .tab-pane {
            animation: fadeIn 0.5s ease-in;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .loading {
            display: none;
            text-align: center;
            padding: 20px;
        }

        .loading.show {
            display: block;
        }

        .prenda-card img {
            border-top-left-radius: 0.5rem;
            border-top-right-radius: 0.5rem;
        }

        .form-section {
            background: white;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
            border: 1px solid #e9ecef;
        }

        #outfitFormContainer {
            display: block;
        }

        #toggleOutfitFormBtn {
            display: none;
        }

        @media (max-width: 768px) {
            #outfitFormContainer {
                display: none;
            }

            #toggleOutfitFormBtn {
                display: block;
            }
        }
    </style>
</head>

<body>
    <div class="container-fluid">
        <div class="main-container">
            <!-- Header -->
            <div class="bg-primary text-white p-4">
                <h1 class="mb-0"><i class="fas fa-tshirt me-2"></i>Clóset Inteligente</h1>
                <p class="mb-0">Tu asistente personal de moda</p>
            </div>

            <!-- Navigation -->
            <div class="p-3">
                <ul class="nav nav-pills justify-content-center" id="mainTabs">
                    <li class="nav-item">
                        <a class="nav-link active" data-bs-toggle="pill" href="#home">
                            <i class="fas fa-home me-2"></i>Inicio
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="pill" href="#prendas">
                            <i class="fas fa-tshirt me-2"></i>Prendas
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="pill" href="#outfits">
                            <i class="fas fa-palette me-2"></i>Outfits
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="pill" href="#sugerencias">
                            <i class="fas fa-magic me-2"></i>Sugerencias
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" data-bs-toggle="pill" href="#reportes">
                            <i class="fas fa-chart-pie me-2"></i>Estadísticas
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="gestor_rapido_prendas.php?estado=todos">
                            <i class="fas fa-check-square me-2"></i>Gestión Rápida
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Content -->
            <div class="tab-content p-4">
                <!-- Inicio -->
                <div class="tab-pane fade show active" id="home">
                    <?php
                    $total_prendas = $pdo->query("SELECT COUNT(*) FROM prendas")->fetchColumn() ?? 0;
                    $total_disponibles = $pdo->query("SELECT COUNT(*) FROM prendas WHERE estado = 'disponible'")->fetchColumn();
                    $total_outfits = $pdo->query("SELECT COUNT(*) FROM outfits")->fetchColumn();
                    ?>
                    <div class="row">
                        <div class="col-md-3 mb-4">
                            <div class="card stats-card">
                                <h3><?= $total_prendas ?></h3>
                                <p>Prendas Totales</p>
                            </div>
                        </div>
                        <div class="col-md-3 mb-4">
                            <div class="card stats-card">
                                <h3><?= $total_outfits ?></h3>
                                <p>Outfits Creados</p>
                            </div>
                        </div>
                        <div class="col-md-3 mb-4">
                            <div class="card stats-card">
                                <h3><?= $total_disponibles ?></h3>
                                <p>Disponibles</p>
                            </div>
                        </div>
                        <div class="col-md-3 mb-4">
                            <div class="weather-widget">
                                <?php if ($icon_url): ?>
                                    <img src="<?= htmlspecialchars($icon_url) ?>" alt="Icono clima" style="width:40px; height:40px;">
                                <?php else: ?>
                                    <i class="fas fa-sun fa-2x mb-2"></i>
                                <?php endif; ?>
                                <h5>Clima Hoy</h5>
                                <small id="climaActual"><?= htmlspecialchars($weather_desc) ?><?= $temp_c !== "" ? ", " . htmlspecialchars($temp_c) . "°C" : "" ?></small>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <!-- Columna 1: Prendas Más Usadas -->
                        <div class="col-md-4 mb-4">
                            <div class="card h-100">
                                <div class="card-header">
                                    <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Prendas Más Usadas</h5>
                                </div>
                                <div class="card-body" id="prendasMasUsadas">
                                    <?php
                                    $query = "SELECT * FROM `prendas` ORDER BY `prendas`.`usos_esta_semana` DESC LIMIT 5;";
                                    $resultado = $mysqli_proc->query($query);

                                    if ($resultado && $resultado->num_rows > 0) {
                                        echo '<ul class="list-group list-group-flush">';
                                        while ($fila = $resultado->fetch_assoc()) {
                                            echo '<li class="list-group-item d-flex justify-content-between align-items-center">';
                                            echo htmlspecialchars($fila['nombre']);
                                            echo '<span class="badge bg-primary rounded-pill">' . (int)$fila['usos_esta_semana'] . '</span>';
                                            echo '</li>';
                                        }
                                        echo '</ul>';
                                    } else {
                                        echo '<p class="text-muted">No hay datos de uso disponibles</p>';
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>

                        <!-- Columna 2: Outfit del Día -->
                        <div class="col-md-4 mb-4">
                            <div class="card h-100">
                                <div class="card-header">
                                    <h5 class="mb-0"><i class="fas fa-calendar-day me-2"></i>Outfit del Día</h5>
                                </div>
                                <div class="card-body d-flex flex-column justify-content-center" id="outfitDelDia">
                                    <?php
                                    $sql_outfit_dia = "SELECT id, nombre, contexto, clima_base, fecha_ultimo_uso_outfit
                                        FROM outfits
                                        WHERE fecha_ultimo_uso_outfit = ?
                                        ORDER BY fecha_ultimo_uso_outfit DESC, id DESC LIMIT 1";

                                    if ($stmt_outfit_dia = $mysqli_obj->prepare($sql_outfit_dia)) {
                                        $stmt_outfit_dia->bind_param("s", $fecha_actual);
                                        $stmt_outfit_dia->execute();
                                        $result_outfit_dia = $stmt_outfit_dia->get_result();
                                        $outfit_del_dia = $result_outfit_dia->fetch_assoc();
                                        $stmt_outfit_dia->close();
                                    }

                                    if (!empty($outfit_del_dia)) {
                                        echo '
                                        <div class="suggestion-card text-center">
                                            <h6>' . htmlspecialchars($outfit_del_dia['nombre']) . '</h6>
                                            <p>Este es el outfit que seleccionaste para hoy.</p>
                                            <div class="mt-2">
                                                <span class="badge bg-primary">' . htmlspecialchars($outfit_del_dia['contexto']) . '</span>
                                                <span class="badge clima-' . htmlspecialchars($outfit_del_dia['clima_base']) . '">' . htmlspecialchars($outfit_del_dia['clima_base']) . '</span>
                                            </div>
                                            <a href="detalle_outfit.php?id=' . $outfit_del_dia['id'] . '" class="btn btn-light btn-sm mt-3">
                                                <i class="fas fa-eye me-1"></i>Ver Detalles
                                            </a>
                                        </div>';
                                    } else {
                                        echo '<div class="text-center text-muted">
                                                <i class="fas fa-tshirt fa-3x mb-3"></i>
                                                <p>¡Aún no has seleccionado tu outfit del día!</p>
                                                <p><small>Usa la opción "Usar hoy" en la pestaña de Outfits.</small></p>
                                              </div>';
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>

                        <!-- Columna 3: Pijama de Hoy -->
                        <div class="col-md-4 mb-4">
                            <div class="card h-100">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h5 class="mb-0"><i class="fas fa-moon me-2 text-primary"></i>Pijama de Hoy</h5>
                                    <?php if (!empty($prendas_pijama_actual)): ?>
                                        <?php if ($pijama_usado_hoy): ?>
                                            <span class="badge bg-success"><i class="fas fa-check me-1"></i>Registrada hoy</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning text-dark">Pendiente hoy</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>
                                <div class="card-body d-flex flex-column justify-content-between">
                                    <?php if (!empty($prendas_pijama_actual)): ?>
                                        <div class="mb-3">
                                            <?php foreach ($prendas_pijama_actual as $p_pijama): ?>
                                                <?php $img_p = !empty($p_pijama['foto']) ? htmlspecialchars($p_pijama['foto']) : 'https://via.placeholder.com/45x45?text=Sin+Img'; ?>
                                                <div class="d-flex align-items-center justify-content-between p-2 mb-2 rounded bg-light border">
                                                    <div class="d-flex align-items-center">
                                                        <img src="<?= $img_p ?>" alt="<?= htmlspecialchars($p_pijama['nombre']) ?>" class="rounded me-2" style="width: 42px; height: 42px; object-fit: cover;">
                                                        <div>
                                                            <div class="fw-bold small"><?= htmlspecialchars($p_pijama['nombre']) ?></div>
                                                            <small class="text-muted"><?= htmlspecialchars($p_pijama['tipo']) ?> • <?= htmlspecialchars($p_pijama['color_principal']) ?></small>
                                                        </div>
                                                    </div>
                                                    <div class="text-end">
                                                        <?php if (!$p_pijama['uso_ilimitado']): ?>
                                                            <span class="badge bg-primary rounded-pill" title="Usos esta semana"><?= (int)$p_pijama['usos_esta_semana'] ?> usos</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            <?php endforeach; ?>
                                        </div>

                                        <div class="d-flex gap-2 mt-auto">
                                            <button type="button" class="btn btn-primary flex-grow-1" id="btnUsarPijamaHoy">
                                                <i class="fas fa-bed me-1"></i><?= $pijama_usado_hoy ? 'Usada hoy ✓' : 'Usar hoy' ?>
                                            </button>
                                            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#modalCambiarPijama">
                                                <i class="fas fa-exchange-alt me-1"></i>Cambiar
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <div class="text-center text-muted my-auto py-3">
                                            <i class="fas fa-moon fa-3x mb-3 opacity-50"></i>
                                            <p class="mb-2">No tienes un pijama configurado todavía.</p>
                                            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCambiarPijama">
                                                <i class="fas fa-plus me-1"></i>Elegir prendas de pijama
                                            </button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Prendas -->
                <div class="tab-pane fade" id="prendas">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="card mb-4">
                                <div class="card-header">
                                    <h5 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Agregar Nueva Prenda</h5>
                                </div>
                                <div class="card-body">
                                    <div class="mb-3">
                                        <label class="form-label d-block">¿Cómo quieres agregar tu prenda?</label>
                                        <div class="btn-group w-100" role="group" aria-label="Seleccionar tipo de formulario de prenda">
                                            <input type="radio" class="btn-check" name="prendaAddType" id="addManual" autocomplete="off">
                                            <label class="btn btn-outline-primary" for="addManual"><i class="fas fa-pencil-alt me-2"></i>Manual</label>

                                            <input type="radio" class="btn-check" name="prendaAddType" id="addWithAI" autocomplete="off" checked>
                                            <label class="btn btn-outline-primary" for="addWithAI"><i class="fas fa-robot me-2"></i>Con IA</label>
                                        </div>
                                    </div>

                                    <div id="formManualContainer" style="display:none;">
                                        <h6 class="mb-3 text-muted">Ingresa los detalles manualmente:</h6>
                                        <form id="formPrenda">
                                            <div class="mb-3">
                                                <label class="form-label">Nombre</label>
                                                <input type="text" class="form-control" name="nombre" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Tipo</label>
                                                <select class="form-select" name="tipo" required>
                                                    <option value="">Seleccionar...</option>
                                                    <option value="camisa">Camisa</option>
                                                    <option value="camiseta">Camiseta</option>
                                                    <option value="pantalon">Pantalón</option>
                                                    <option value="falda">Falda</option>
                                                    <option value="vestido">Vestido</option>
                                                    <option value="chaqueta">Chaqueta</option>
                                                    <option value="abrigo">Abrigo</option>
                                                    <option value="zapatos">Zapatos</option>
                                                    <option value="accesorios">Accesorios</option>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Color Principal</label>
                                                <input type="text" class="form-control" name="color_principal">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Tela</label>
                                                <input type="text" class="form-control" name="tela">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Textura</label>
                                                <input type="text" class="form-control" name="textura">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Estampado</label>
                                                <input type="text" class="form-control" name="estampado">
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Clima Apropiado</label>
                                                <select class="form-select" name="clima_apropiado">
                                                    <option value="todo">Todo clima</option>
                                                    <option value="calor">Calor</option>
                                                    <option value="frio">Frío</option>
                                                    <option value="lluvia">Lluvia</option>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Formalidad</label>
                                                <select class="form-select" name="formalidad">
                                                    <option value="casual">Casual</option>
                                                    <option value="semi-formal">Semi-formal</option>
                                                    <option value="formal">Formal</option>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Comentarios</label>
                                                <textarea class="form-control" name="comentarios" rows="3"></textarea>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Foto</label>
                                                <input type="file" class="form-control" name="foto" accept="image/*" onchange="previewImage(this, 'previewPrenda')">
                                                <div class="mt-2">
                                                    <img id="previewPrenda" class="image-preview" style="display: none;">
                                                </div>
                                            </div>
                                            <button type="submit" class="btn btn-primary w-100">
                                                <i class="fas fa-save me-2"></i>Guardar Prenda
                                            </button>
                                        </form>
                                    </div>

                                    <div id="formAIContainer">
                                        <div class="card">
                                            <div class="card-body">
                                                <form id="formPrendaIA" enctype="multipart/form-data">
                                                    <div class="mb-3">
                                                        <label class="form-label fw-bold">1. Sube las Fotos de tus Prendas (Lote)</label>
                                                        <input type="file" class="form-control" id="iaPrendaFoto" name="fotos[]" accept="image/*" multiple required>
                                                        <small class="form-text text-muted">Puedes seleccionar varias fotos a la vez. Se analizarán en el mismo orden.</small>

                                                        <!-- Miniaturas numeradas de las fotos seleccionadas -->
                                                        <div id="previewPrendasLote" class="d-flex flex-wrap gap-2 mt-2 justify-content-center"></div>
                                                    </div>

                                                    <button type="button" class="btn btn-info w-100 mb-3 text-white" id="generarPromptPrendaBtn">
                                                        <i class="fas fa-robot me-2"></i>2. Generar Prompt para el Lote (<span id="contadorFotosIA">0</span> fotos)
                                                    </button>

                                                    <div id="aiDescriptionSection" style="display:none;">
                                                        <div class="form-section mb-3">
                                                            <h6>Prompt para describir el lote con IA:</h6>
                                                            <div class="input-group">
                                                                <textarea id="aiPrendaPrompt" class="form-control" rows="5" readonly></textarea>
                                                                <button class="btn btn-outline-secondary" type="button" id="copyPrendaPromptBtn">
                                                                    <i class="fas fa-copy"></i>
                                                                </button>
                                                            </div>
                                                            <small class="form-text text-muted">Copia el prompt, pégalo en tu IA junto con <strong>todas las fotos seleccionadas en orden</strong>, y pega el JSON resultante abajo.</small>
                                                        </div>

                                                        <div class="form-section mb-3">
                                                            <h6>3. Pega la Respuesta JSON de la IA aquí:</h6>
                                                            <textarea id="aiPrendaResponse" class="form-control" rows="6" placeholder='Pega aquí el arreglo JSON [ { ... }, { ... } ] que te devolvió la IA...'></textarea>
                                                            <small class="form-text text-muted">Cada objeto del JSON rellenará automáticamente su tarjeta correspondiente.</small>
                                                        </div>

                                                        <h6 class="mb-3"><i class="fas fa-layer-group me-2"></i>4. Revisa y Edita cada Prenda antes de Guardar:</h6>

                                                        <!-- Contenedor dinámico donde aparecerá 1 tarjeta editable por cada foto -->
                                                        <div id="contenedorTarjetasPrendasIA"></div>

                                                        <button type="submit" class="btn btn-primary w-100 mt-3" id="guardarPrendaIABtn">
                                                            <i class="fas fa-save me-2"></i>Guardar Todas las Prendas Individualmente
                                                        </button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-8">
                            <div class="card">
                                <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
                                    <h5 class="mb-0 me-3"><i class="fas fa-list me-2"></i>Mi Clóset</h5>
                                    <div class="d-flex align-items-center gap-2 flex-grow-1 justify-content-end">
                                        <input type="text" class="form-control" style="max-width: 200px;" placeholder="Buscar prendas..." id="buscarPrendas" onkeyup="filtrarPrendas()">

                                        <select class="form-select" id="filterPrendaTipo" style="max-width: 150px;" onchange="filtrarPrendas()">
                                            <option value="todos">Todos los Tipos</option>
                                            <?php
                                            $queryCargos2 = "SELECT DISTINCT(tipo) FROM prendas ORDER BY `prendas`.`tipo` ASC";
                                            $resultCargos2 = mysqli_query($mysqli_obj, $queryCargos2);
                                            while ($rowCargos = mysqli_fetch_assoc($resultCargos2)) {
                                                echo "<option value='" . $rowCargos['tipo'] . "'>" . $rowCargos['tipo'] . "</option>";
                                            }
                                            ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="loading" id="loadingPrendas">
                                        <i class="fas fa-spinner fa-spin fa-2x"></i>
                                        <p>Cargando prendas...</p>
                                    </div>

                                    <div class="row">
                                        <?php while ($row = $result_prendas->fetch_assoc()): ?>
                                            <div class="col-md-6 mb-3 prenda-item"
                                                data-nombre-prenda="<?php echo htmlspecialchars(strtolower($row['nombre'])); ?>"
                                                data-prenda-tipo="<?php echo htmlspecialchars(strtolower($row['tipo'])); ?>">
                                                <div class="card prenda-card">

                                                    <?php
                                                    $uso_badge_class = '';
                                                    $current_garment_uses = (int)$row['usos_esta_semana'];
                                                    $garment_type_for_function = $row['tipo'];

                                                    $badgeUsageStatus = getUsageLimitStatus($garment_type_for_function, $current_garment_uses);

                                                    if (!$row['uso_ilimitado'] && $badgeUsageStatus['is_overused']) {
                                                        $uso_badge_class = ' high-usage';
                                                    }

                                                    if (!$row['uso_ilimitado']) {
                                                        echo '<span class="uso-badge' . $uso_badge_class . '">' . $current_garment_uses . '</span>';
                                                    }
                                                    ?>

                                                    <?php if (!empty($row['foto'])): ?>
                                                        <img src="<?php echo $row['foto']; ?>" class="card-img-top" alt="Imagen de <?php echo $row['nombre']; ?>" style="object-fit: cover; max-height: 200px;">
                                                    <?php else: ?>
                                                        <div class="card-img-top d-flex align-items-center justify-content-center bg-secondary text-white" style="height: 200px;">
                                                            <span>Sin imagen</span>
                                                        </div>
                                                    <?php endif; ?>

                                                    <div class="card-body">
                                                        <div class="d-flex justify-content-between align-items-start">
                                                            <div>
                                                                <h6 class="card-title"><?php echo $row['nombre']; ?></h6>
                                                                <p class="card-text">
                                                                    <small class="text-muted"><?php echo $row['tipo']; ?> • <?php echo $row['color_principal']; ?></small><br>
                                                                    <small><?php echo $row['tela']; ?> • <?php echo $row['textura']; ?></small>
                                                                </p>
                                                            </div>
                                                        </div>

                                                        <div class="mt-2">
                                                            <span class="badge clima-<?php echo $row['clima_apropiado']; ?>"><?php echo $row['clima_apropiado']; ?></span>
                                                            <span class="badge formalidad-<?php echo $row['formalidad']; ?>"><?php echo $row['formalidad']; ?></span>
                                                            <span class="badge bg-<?php
                                                                                    echo $row['estado'] === 'disponible' ? 'success' : ($row['estado'] === 'sucio' ? 'danger' : 'warning');
                                                                                    ?>">
                                                                <?php echo $row['estado']; ?></span>
                                                        </div>
                                                        <div class="text-center mt-2">
                                                            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalEditar_<?php echo $row['id']; ?>">
                                                                Editar
                                                            </button>
                                                            <button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#modalEliminar_<?php echo $row['id']; ?>">
                                                                Eliminar
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>

                                        <?php
                                            include('modal_editar.php');
                                            include('modal_eliminar.php');
                                        endwhile; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Outfits -->
                <div class="tab-pane fade" id="outfits">
                    <div class="outfits-toolbar bg-white p-3 rounded-4 shadow-sm border mb-4 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                        <div id="outfitsListHeader" class="d-flex align-items-center gap-2">
                            <div class="rounded-3 d-flex align-items-center justify-content-center text-white" style="width: 38px; height: 38px; background: linear-gradient(135deg, #667eea, #764ba2); flex-shrink: 0;">
                                <i class="fas fa-layer-group"></i>
                            </div>
                            <div>
                                <h4 class="mb-0 fw-bold text-dark fs-5">Lista de Outfits</h4>
                                <small class="text-muted d-none d-sm-inline">Explora, busca por nombre o filtra por prendas</small>
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-2 flex-nowrap" style="min-width: 0;">
                            <!-- Buscador estilizado tipo Pill -->
                            <div class="input-group shadow-sm rounded-pill overflow-hidden border bg-light" style="width: 260px; max-width: 100%;">
                                <span class="input-group-text bg-transparent border-0 ps-3 text-muted">
                                    <i class="fas fa-search"></i>
                                </span>
                                <input type="text" class="form-control bg-transparent border-0 shadow-none ps-1" id="buscarOutfitPorNombre" placeholder="Buscar outfit...">
                                <button class="btn border-0 text-muted pe-3" type="button" id="limpiarBusquedaNombreOutfit" title="Limpiar búsqueda" style="display: none;">
                                    <i class="fas fa-times-circle"></i>
                                </button>
                            </div>

                            <!-- Botón Filtrar por Prendas estilizado -->
                            <button type="button" class="btn rounded-pill px-3 py-2 fw-semibold text-nowrap shadow-sm d-flex align-items-center gap-2"
                                data-bs-toggle="modal" data-bs-target="#searchOutfitModal"
                                style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: #fff; border: none;">
                                <i class="fas fa-sliders-h"></i>
                                <span>Filtrar por Prendas</span>
                            </button>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4">
                            <div class="card mb-4">
                                <div class="card-header d-flex justify-content-between align-items-center">
                                    <h5 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Crear Outfit</h5>
                                    <button class="btn btn-sm btn-outline-secondary" type="button" onclick="toggleOutfitForm()" id="toggleOutfitFormBtn">
                                        <i class="fas fa-eye me-2"></i>Mostrar Formulario
                                    </button>
                                </div>
                                <div class="collapse show d-md-block" id="outfitFormContainer">
                                    <div class="card-body">
                                        <form id="formOutfit">
                                            <div class="mb-3">
                                                <label class="form-label">Nombre del Outfit</label>
                                                <input type="text" class="form-control" name="nombre" required>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Contexto</label>
                                                <select class="form-select" name="contexto" required>
                                                    <option value="">Seleccionar...</option>
                                                    <option value="trabajo">Trabajo</option>
                                                    <option value="universidad">Universidad</option>
                                                    <option value="evento">Evento</option>
                                                    <option value="casa">Casa</option>
                                                    <option value="deporte">Deporte</option>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Clima Base</label>
                                                <select class="form-select" name="clima_base">
                                                    <?php
                                                    if (!isset($climas_outfit)) {
                                                        $climas_outfit = ['todo' => 'Todo clima', 'calor' => 'Calor', 'frio' => 'Frío', 'lluvia' => 'Lluvia'];
                                                    }
                                                    foreach ($climas_outfit as $valor => $texto) {
                                                        echo "<option value=\"$valor\">" . ucfirst($texto) . "</option>";
                                                    }
                                                    ?>
                                                </select>
                                            </div>
                                            <div class="mb-3">
                                                <label class="form-label">Comentarios</label>
                                                <textarea class="form-control" name="comentarios" rows="3"></textarea>
                                            </div>
                                            <div class="mb-3">
                                                <div class="d-flex justify-content-between align-items-center mb-2">
                                                    <label class="form-label fw-bold mb-0">Seleccionar Prendas</label>
                                                    <span class="badge bg-primary rounded-pill" id="contadorPrendasOutfit">0 seleccionadas</span>
                                                </div>

                                                <!-- Barra de filtros rápidos -->
                                                <div class="row g-2 mb-2">
                                                    <div class="col-12">
                                                        <div class="input-group input-group-sm">
                                                            <span class="input-group-text bg-white"><i class="fas fa-search text-muted"></i></span>
                                                            <input type="text" class="form-control" id="buscarPrendasOutfit" placeholder="Buscar por nombre, tipo, color o tela...">
                                                            <button class="btn btn-outline-secondary" type="button" id="limpiarFiltroPrendasOutfit" title="Limpiar filtros">
                                                                <i class="fas fa-times"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <div class="col-6">
                                                        <select class="form-select form-select-sm" id="filtroTipoPrendaOutfit">
                                                            <option value="todos">Todos los tipos</option>
                                                            <?php
                                                            $res_tipos_outfit = $mysqli_obj->query("SELECT DISTINCT(tipo) FROM prendas ORDER BY tipo ASC");
                                                            if ($res_tipos_outfit) {
                                                                while ($t_row = $res_tipos_outfit->fetch_assoc()) {
                                                                    $tipo_val = htmlspecialchars(strtolower($t_row['tipo']));
                                                                    $tipo_lbl = htmlspecialchars(ucfirst($t_row['tipo']));
                                                                    echo "<option value=\"{$tipo_val}\">{$tipo_lbl}</option>";
                                                                }
                                                            }
                                                            ?>
                                                        </select>
                                                    </div>
                                                    <div class="col-6">
                                                        <select class="form-select form-select-sm" id="filtroEstadoPrendaOutfit">
                                                            <option value="todos">Todos los estados</option>
                                                            <option value="disponible" selected>Solo disponibles</option>
                                                            <option value="seleccionadas">Solo marcadas ✓</option>
                                                        </select>
                                                    </div>
                                                </div>

                                                <!-- Lista con scroll controlado -->
                                                <div id="listaPrendasOutfit" style="max-height: 340px; overflow-y: auto; border: 1px solid #dee2e6; border-radius: 10px; padding: 10px; background: #fafafa;">
                                                    <?php
                                                    $sql_prendas_outfit_form = "SELECT id, nombre, tipo, color_principal, tela, estado, foto, uso_ilimitado 
                                    FROM prendas 
                                    ORDER BY FIELD(estado, 'disponible', 'en uso', 'sucio', 'lavando'), nombre ASC";
                                                    $result_prendas_outfit_form = $mysqli_obj->query($sql_prendas_outfit_form);

                                                    if ($result_prendas_outfit_form && $result_prendas_outfit_form->num_rows > 0) {
                                                        while ($prenda = $result_prendas_outfit_form->fetch_assoc()) {
                                                            $imagen_src = !empty($prenda['foto']) ? htmlspecialchars($prenda['foto']) : 'https://via.placeholder.com/50x50?text=Sin+Img';
                                                            $estado_lower = strtolower($prenda['estado']);
                                                            $es_disponible = ($estado_lower === 'disponible' || $prenda['uso_ilimitado']);
                                                            $badge_estado = ($estado_lower === 'disponible') ? 'bg-success' : (($estado_lower === 'sucio') ? 'bg-danger' : 'bg-warning text-dark');

                                                            echo '
                <div class="form-check mb-2 p-2 rounded bg-white border prenda-outfit-item d-flex align-items-center justify-content-between"
                     data-nombre-prenda="' . htmlspecialchars(strtolower($prenda['nombre'])) . '"
                     data-tipo-prenda="' . htmlspecialchars(strtolower($prenda['tipo'])) . '"
                     data-color-prenda="' . htmlspecialchars(strtolower($prenda['color_principal'])) . '"
                     data-tela-prenda="' . htmlspecialchars(strtolower($prenda['tela'] ?? '')) . '"
                     data-estado-prenda="' . ($es_disponible ? 'disponible' : $estado_lower) . '">
                    
                    <div class="d-flex align-items-center flex-grow-1">
                        <input class="form-check-input me-2 checkbox-prenda-outfit" type="checkbox" name="prendas[]" value="' . $prenda['id'] . '" id="prendaOutfit' . $prenda['id'] . '">
                        <label class="form-check-label d-flex align-items-center w-100 cursor-pointer" for="prendaOutfit' . $prenda['id'] . '">
                            <img src="' . $imagen_src . '" alt="' . htmlspecialchars($prenda['nombre']) . '" class="me-2 rounded" style="width: 44px; height: 44px; object-fit: cover;">
                            <div>
                                <strong class="small d-block lh-sm">' . htmlspecialchars($prenda['nombre']) . '</strong>
                                <small class="text-muted" style="font-size: 0.75rem;">' . htmlspecialchars($prenda['tipo']) . ' • ' . htmlspecialchars($prenda['color_principal']) . '</small>
                            </div>
                        </label>
                    </div>
                    <span class="badge ' . $badge_estado . ' rounded-pill ms-1" style="font-size: 0.65rem;">' . htmlspecialchars($prenda['estado']) . '</span>
                </div>';
                                                        }
                                                    } else {
                                                        echo '<p class="text-muted text-center my-3">No hay prendas registradas.</p>';
                                                    }
                                                    ?>
                                                    <div id="sinResultadosPrendasOutfit" class="text-center text-muted py-3" style="display: none;">
                                                        <i class="fas fa-search mb-1"></i>
                                                        <p class="small mb-0">Ninguna prenda coincide con el filtro.</p>
                                                    </div>
                                                </div>
                                            </div>

                                            <button type="submit" class="btn btn-primary w-100">
                                                <i class="fas fa-save me-2"></i>Crear Outfit
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-8">
                            <div class="card">
                                <div class="card-header">
                                    <h5><i class="fas fa-palette me-2"></i>Mis Outfits</h5>
                                </div>
                                <div class="card-body row" id="outfitsListContainer">
                                    <?php
                                    $outfits_por_carga = 20;
                                    $offset_inicial = 0;

                                    $ordenamiento_sql = "
                                        ORDER BY 
                                            o.fecha_ultimo_uso_outfit IS NULL DESC, 
                                            o.fecha_ultimo_uso_outfit DESC,
                                            o.id DESC
                                    ";

                                    $sql = "
                                    SELECT 
                                        o.id, o.nombre, o.contexto, o.clima_base, 
                                        COUNT(ot.prenda_id) AS total_prendas, 
                                        GROUP_CONCAT(ot.prenda_id) AS prendas_ids, 
                                        o.fecha_ultimo_uso_outfit 
                                    FROM outfits o 
                                    LEFT JOIN outfit_prendas ot ON o.id = ot.outfit_id 
                                    GROUP BY o.id, o.nombre, o.contexto, o.clima_base 
                                    {$ordenamiento_sql}
                                    LIMIT {$outfits_por_carga} 
                                    OFFSET {$offset_inicial}; 
                                    ";

                                    $sql_total = "SELECT COUNT(id) AS total FROM outfits;";
                                    $total_outfits_result = $mysqli_obj->query($sql_total)->fetch_assoc();
                                    $total_outfits = $total_outfits_result['total'];

                                    $result = $mysqli_obj->query($sql);

                                    if ($result && $result->num_rows > 0) {
                                        while ($outfit = $result->fetch_assoc()) {
                                            $prendas_ids = $outfit['prendas_ids'] ? explode(',', $outfit['prendas_ids']) : [];
                                            $data_prendas = htmlspecialchars(json_encode($prendas_ids));

                                            $clase_estado_uso = empty($outfit['fecha_ultimo_uso_outfit']) ? 'outfit-nuevo' : '';

                                            echo '
                                            <div class="col-md-6 mb-3">
                                                <div class="card outfit-card ' . $clase_estado_uso . '" data-outfit-id="' . $outfit['id'] . '" data-prendas=\'' . $data_prendas . '\'>
                                                    <div class="card-body">
                                                        <div class="d-flex justify-content-between align-items-start">
                                                            <div>
                                                                <h6 class="card-title"><a style="text-decoration: none;" href="detalle_outfit.php?id=' . $outfit['id'] . '">' . htmlspecialchars($outfit['nombre']) . '</a></h6>
                                                                <p class="card-text">
                                                                    <small class="text-muted">' . htmlspecialchars($outfit['contexto']) . ' • ' . htmlspecialchars($outfit['clima_base']) . '</small><br>
                                                                    <small>' . $outfit['total_prendas'] . ' prendas</small>
                                                                </p>
                                                            </div>
                                                            <div class="dropdown">
                                                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" aria-expanded="false">
                                                                    <i class="fas fa-ellipsis-v"></i>
                                                                </button>
                                                                <ul class="dropdown-menu">
                                                                    <li>
                                                                        <a class="dropdown-item ver-detalles" href="#" data-id="' . $outfit['id'] . '" data-action="ver">
                                                                            <i class="fas fa-eye me-2"></i>Ver detalles
                                                                        </a>
                                                                    </li>
                                                                    <li>
                                                                        <a class="dropdown-item usar-outfit" href="#" data-id="' . $outfit['id'] . '" data-action="usar">
                                                                            <i class="fas fa-play me-2"></i>Usar hoy
                                                                        </a>
                                                                    </li>
                                                                    <li>
                                                                        <a class="dropdown-item eliminar-outfit" href="#" data-id="' . $outfit['id'] . '" data-action="eliminar">
                                                                            <i class="fas fa-trash me-2"></i>Eliminar
                                                                        </a>
                                                                    </li>
                                                                </ul>
                                                            </div>
                                                        </div>
                                                        <div class="mt-2">
                                                            <span class="badge bg-primary">' . htmlspecialchars($outfit['contexto']) . '</span>
                                                            <span class="badge clima-' . htmlspecialchars($outfit['clima_base']) . '">' . htmlspecialchars($outfit['clima_base']) . '</span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>';
                                        }
                                    } else {
                                        echo '<div class="col-12"><p class="text-muted text-center">No hay outfits creados aún</p></div>';
                                    }
                                    ?>
                                </div>
                                <div class="row mt-4">
                                    <div class="col-12 text-center">
                                        <?php if ($total_outfits > $outfits_por_carga): ?>
                                            <button class="btn btn-primary" id="btnCargarMasOutfits" onclick="cargarMasOutfits(<?= $outfits_por_carga ?>)">
                                                <i class="fas fa-arrow-down me-2"></i> Cargar más outfits (20 más)
                                            </button>
                                            <div id="spinnerCarga" class="spinner-border text-primary" role="status" style="display: none;">
                                                <span class="visually-hidden">Cargando...</span>
                                            </div>
                                        <?php endif; ?>
                                        <input type="hidden" id="outfitOffset" value="<?= $outfits_por_carga ?>">
                                        <input type="hidden" id="totalOutfits" value="<?= $total_outfits ?>">
                                    </div>
                                </div>

                                <!-- Modal único -->
                                <div class="modal fade" id="modalAccionOutfit" tabindex="-1" aria-labelledby="modalAccionOutfitLabel" aria-hidden="true">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title" id="modalAccionOutfitLabel">Título modal</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                                            </div>
                                            <div class="modal-body">
                                                Contenido modal...
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                                                <button type="button" class="btn btn-primary" id="btnConfirmarAccion">Confirmar</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sugerencias -->
                <div class="tab-pane fade" id="sugerencias">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="card">
                                <div class="card-header">
                                    <h5><i class="fas fa-cog me-2"></i>Configurar Sugerencia</h5>
                                </div>
                                <div class="card-body">
                                    <form id="formSugerencia">
                                        <div class="mb-3">
                                            <label class="form-label d-block">Contexto</label>
                                            <div class="d-flex flex-wrap gap-2">
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="checkbox" id="contextoTrabajo" name="contexto[]" value="trabajo">
                                                    <label class="form-check-label" for="contextoTrabajo">Trabajo</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="checkbox" id="contextoUniversidad" name="contexto[]" value="universidad">
                                                    <label class="form-check-label" for="contextoUniversidad">Universidad</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="checkbox" id="contextoEvento" name="contexto[]" value="evento">
                                                    <label class="form-check-label" for="contextoEvento">Evento</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="checkbox" id="contextoCasa" name="contexto[]" value="casa">
                                                    <label class="form-check-label" for="contextoCasa">Casa</label>
                                                </div>
                                                <div class="form-check form-check-inline">
                                                    <input class="form-check-input" type="checkbox" id="contextoDeporte" name="contexto[]" value="deporte">
                                                    <label class="form-check-label" for="contextoDeporte">Deporte</label>
                                                </div>
                                            </div>
                                            <small class="form-text text-muted">Selecciona uno o más contextos.</small>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label">Espacio en Mochila</label>
                                            <select class="form-select" name="espacio_mochila">
                                                <option value="limitado">Limitado</option>
                                                <option value="normal">Normal</option>
                                                <option value="amplio">Amplio</option>
                                            </select>
                                        </div>
                                        <div class="mb-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="muda_extra" id="mudaExtra">
                                                <label class="form-check-label" for="mudaExtra">
                                                    ¿Puedo llevar muda extra?
                                                </label>
                                            </div>
                                        </div>

                                        <div class="mb-3">
                                            <label for="reglasEspecificas" class="form-label">Reglas o Requisitos Específicos (opcional)</label>
                                            <textarea class="form-control" id="reglasEspecificas" name="reglas_especificas" rows="3" placeholder="Ej: 'Obligado a usar la chaqueta azul de la empresa', 'No se permiten jeans rotos', 'Debe incluir un sombrero'."></textarea>
                                        </div>
                                        <div class="mb-3">
                                            <label for="pronosticoPersonalizado" class="form-label">Pronóstico del Clima de Mañana (Opcional)</label>
                                            <textarea class="form-control" id="pronosticoPersonalizado" rows="5" placeholder="Ej: '5 AM: 10°C, soleado. 5 PM: 20°C, despejado. 10 PM: 15°C, nublado.'"></textarea>
                                            <small class="form-text text-muted">Si no ingresas un pronóstico, se usará el de Santiago por defecto.</small>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-8">
                            <div class="card">
                                <div class="card-header">
                                    <h5><i class="fas fa-robot me-2"></i>Interacción con IA para Sugerencias</h5>
                                </div>
                                <div class="card-body">
                                    <div class="form-section">
                                        <h6>Prompt para la IA:</h6>
                                        <div class="input-group mb-3">
                                            <textarea id="aiPrompt" class="form-control" rows="8" readonly placeholder="El prompt para la IA aparecerá aquí..."></textarea>
                                            <button class="btn btn-outline-secondary" type="button" id="copyPromptBtn">
                                                <i class="fas fa-copy me-2"></i>Copiar
                                            </button>
                                        </div>
                                        <button type="button" class="btn btn-primary w-100 mb-3" onclick="generarPrompt()">
                                            <i class="fas fa-magic me-2"></i>Generar Prompt para IA
                                        </button>
                                        <button type="button" class="btn btn-info w-100 mb-3" onclick="generarPromptCompra()">
                                            <i class="fas fa-shopping-bag me-2"></i>Recomendaciones de Compra
                                        </button>
                                    </div>

                                    <div class="form-section mt-4">
                                        <h6>Respuesta de la IA:</h6>
                                        <div class="input-group mb-3">
                                            <textarea id="aiResponse" class="form-control" rows="8" placeholder="Pega aquí la respuesta de la IA..."></textarea>
                                            <button class="btn btn-outline-secondary" type="button" id="processResponseBtn">
                                                <i class="fas fa-check-circle me-2"></i>Procesar Respuesta
                                            </button>
                                        </div>
                                        <div id="processedSuggestion" class="mt-3">
                                            <div class="text-center text-muted">
                                                <i class="fas fa-magic fa-3x mb-3"></i>
                                                <p>Pega la respuesta de la IA y haz clic en "Procesar" para ver tu sugerencia.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Reportes -->
                <?php include 'includes/seccion_reportes.php'; ?>
            </div>
        </div>
    </div>

    <?php include('modal_busqueda_prendas.php'); ?>

    <!-- Modal Cambiar Pijama -->
    <div class="modal fade" id="modalCambiarPijama" tabindex="-1" aria-labelledby="modalCambiarPijamaLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content shadow">
                <form id="formCambiarPijama">
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title" id="modalCambiarPijamaLabel"><i class="fas fa-moon me-2"></i>Configurar Pijama Actual</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted mb-2">Selecciona las prendas de tu clóset que estás usando actualmente como pijama:</p>
                        <input type="text" class="form-control mb-2" id="buscarPrendasPijama" placeholder="Buscar prenda por nombre, tipo o color...">

                        <div id="listaPrendasPijama" style="max-height: 320px; overflow-y: auto; border: 1px solid #dee2e6; padding: 10px; border-radius: 8px;">
                            <?php
                            $sql_todas_pijama = "SELECT id, nombre, tipo, color_principal, foto, estado FROM prendas ORDER BY nombre ASC";
                            $res_todas_pijama = $mysqli_obj->query($sql_todas_pijama);
                            if ($res_todas_pijama && $res_todas_pijama->num_rows > 0) {
                                while ($pr = $res_todas_pijama->fetch_assoc()) {
                                    $checked = in_array(intval($pr['id']), $pijama_prendas_ids) ? 'checked' : '';
                                    $img_modal = !empty($pr['foto']) ? htmlspecialchars($pr['foto']) : 'https://via.placeholder.com/40x40?text=Sin+Img';
                                    $estado_pr = strtolower($pr['estado']);
                                    $badge_pr = ($estado_pr === 'disponible') ? 'bg-success' : (($estado_pr === 'sucio') ? 'bg-danger' : 'bg-warning text-dark');

                                    echo '
                                    <div class="form-check mb-2 pijama-prenda-item" 
                                         data-nombre="' . htmlspecialchars(strtolower($pr['nombre'])) . '" 
                                         data-tipo="' . htmlspecialchars(strtolower($pr['tipo'])) . '" 
                                         data-color="' . htmlspecialchars(strtolower($pr['color_principal'])) . '">
                                        <input class="form-check-input" type="checkbox" name="prendas[]" value="' . $pr['id'] . '" id="pijamaCheck' . $pr['id'] . '" ' . $checked . '>
                                        <label class="form-check-label d-flex align-items-center justify-content-between w-100" for="pijamaCheck' . $pr['id'] . '">
                                            <div class="d-flex align-items-center">
                                                <img src="' . $img_modal . '" class="rounded me-2" style="width: 38px; height: 38px; object-fit: cover;">
                                                <div>
                                                    <strong class="small">' . htmlspecialchars($pr['nombre']) . '</strong><br>
                                                    <small class="text-muted">' . htmlspecialchars($pr['tipo']) . ' • ' . htmlspecialchars($pr['color_principal']) . '</small>
                                                </div>
                                            </div>
                                            <span class="badge ' . $badge_pr . ' rounded-pill" style="font-size: 0.7rem;">' . htmlspecialchars($pr['estado']) . '</span>
                                        </label>
                                    </div>';
                                }
                            }
                            ?>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i>Guardar Pijama</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.0/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        function htmlspecialchars(str) {
            if (typeof str !== 'string') return str;

            return str.replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/'/g, '&#39;');
        }

        async function sendCreateOutfitRequest(formData, forceDuplicate = false) {
            if (forceDuplicate) {
                formData.append('force_duplicate', 'true');
            }

            Swal.fire({
                title: 'Creando Outfit...',
                text: 'Por favor espera mientras tu outfit se guarda.',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            try {
                const response = await fetch('crear_outfit.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                Swal.close();

                if (data.success) {
                    Swal.fire('Outfit Creado!', data.message, 'success')
                        .then(() => {
                            location.reload();
                        });
                } else if (data.code === 'DUPLICATE_OUTFIT') {
                    Swal.fire({
                        title: 'Outfit Duplicado Detectado',
                        html: data.message + '<br><br>¿Deseas crear este outfit duplicado de todas formas?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, crear duplicado',
                        cancelButtonText: 'No, cancelar'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            sendCreateOutfitRequest(formData, true);
                        } else {
                            Swal.fire('Creación Cancelada', 'El outfit no ha sido creado.', 'info');
                        }
                    });
                } else {
                    Swal.fire('Error', data.message || 'Error desconocido al crear el outfit.', 'error');
                }
            } catch (error) {
                Swal.close();
                console.error('Error al enviar la solicitud de creación de outfit:', error);
                Swal.fire('Error de Conexión', 'No se pudo comunicar con el servidor para crear el outfit.', 'error');
            }
        }

        async function sendPrendaRequest(formData, endpoint, forceDuplicateName = false) {
            if (forceDuplicateName) {
                formData.append('force_duplicate_name', 'true');
            }

            Swal.fire({
                title: 'Guardando Prenda...',
                text: 'Por favor espera.',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            try {
                const response = await fetch(endpoint, {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();
                Swal.close();

                if (data.success) {
                    Swal.fire('¡Guardada!', data.message, 'success')
                        .then(() => location.reload());
                } else if (data.code === 'DUPLICATE_PRENDA_NAME') {
                    Swal.fire({
                        title: 'Nombre de Prenda Duplicado',
                        html: data.message + '<br><br>¿Deseas guardar la prenda con este nombre duplicado de todas formas?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, guardar de todos modos',
                        cancelButtonText: 'No, cancelar'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            sendPrendaRequest(formData, endpoint, true);
                        } else {
                            Swal.fire('Guardado Cancelado', 'La prenda no ha sido guardada.', 'info');
                        }
                    });
                } else {
                    Swal.fire('Error', data.message || 'Error desconocido al guardar la prenda.', 'error');
                }
            } catch (error) {
                Swal.close();
                console.error('Error al enviar la solicitud de prenda:', error);
                Swal.fire('Error de Conexión', 'No se pudo comunicar con el servidor.', 'error');
            }
        }

        const formPrendaManual = document.getElementById('formPrenda');
        if (formPrendaManual) {
            formPrendaManual.addEventListener('submit', function(e) {
                e.preventDefault();
                const formData = new FormData(this);
                sendPrendaRequest(formData, 'crear_prenda.php');
            });
        }

        document.addEventListener('DOMContentLoaded', () => {

            // --- PERSISTENCIA DE PESTAÑAS EN LA URL ---
            const tabLinks = document.querySelectorAll('#mainTabs a[data-bs-toggle="pill"]');

            // 1. Al cargar o recargar la página: activar la pestaña correspondiente al hash de la URL
            const hashActual = window.location.hash;
            if (hashActual) {
                const tabObjetivo = document.querySelector(`#mainTabs a[href="${hashActual}"]`);
                if (tabObjetivo) {
                    const bsTab = new bootstrap.Tab(tabObjetivo);
                    bsTab.show();
                }
            }

            // 2. Al hacer clic en cualquier pestaña: actualizar la URL sin saltar el scroll
            tabLinks.forEach(tab => {
                tab.addEventListener('shown.bs.tab', function(event) {
                    const nuevoHash = event.target.getAttribute('href');
                    if (nuevoHash && nuevoHash.startsWith('#')) {
                        history.replaceState(null, null, nuevoHash);
                    }
                });
            });

            // 3. Soporte por si el usuario usa los botones Atrás/Adelante del navegador
            window.addEventListener('hashchange', () => {
                const tabDesdeHash = document.querySelector(`#mainTabs a[href="${window.location.hash}"]`);
                if (tabDesdeHash) {
                    new bootstrap.Tab(tabDesdeHash).show();
                }
            });
            // --- FIN PERSISTENCIA DE PESTAÑAS ---

            const addManualRadio = document.getElementById('addManual');
            const addWithAIRadio = document.getElementById('addWithAI');
            const formManualContainer = document.getElementById('formManualContainer');
            const formAIContainer = document.getElementById('formAIContainer');

            function togglePrendaForms() {
                if (addManualRadio.checked) {
                    formManualContainer.style.display = 'block';
                    formAIContainer.style.display = 'none';
                } else {
                    formManualContainer.style.display = 'none';
                    formAIContainer.style.display = 'block';
                }
            }

            addManualRadio.addEventListener('change', togglePrendaForms);
            addWithAIRadio.addEventListener('change', togglePrendaForms);
            togglePrendaForms();

            var collapseElementCreateOutfit = document.getElementById('collapseFormOutfit');
            var collapseButtonCreateOutfitIcon = document.getElementById('createOutfitToggleIcon');

            if (collapseElementCreateOutfit && collapseButtonCreateOutfitIcon) {
                collapseElementCreateOutfit.addEventListener('show.bs.collapse', function() {
                    collapseButtonCreateOutfitIcon.classList.remove('fa-chevron-down');
                    collapseButtonCreateOutfitIcon.classList.add('fa-chevron-up');
                });

                collapseElementCreateOutfit.addEventListener('hide.bs.collapse', function() {
                    collapseButtonCreateOutfitIcon.classList.remove('fa-chevron-up');
                    collapseButtonCreateOutfitIcon.classList.add('fa-chevron-down');
                });
            }

            const formOutfit = document.getElementById('formOutfit');
            if (formOutfit) {
                formOutfit.addEventListener('submit', function(e) {
                    e.preventDefault();
                    const formData = new FormData(this);
                    sendCreateOutfitRequest(formData);
                });
            }

            const reglasEspecificasTextarea = document.getElementById('reglasEspecificas');
            if (reglasEspecificasTextarea) {
                fetch('obtener_reglas_sugerencia.php')
                    .then(response => response.json())
                    .then(data => {
                        if (data.success && data.reglas_especificas) {
                            reglasEspecificasTextarea.value = data.reglas_especificas;
                        } else if (data.message) {
                            console.log(data.message);
                        }
                    })
                    .catch(error => console.error('Error al cargar reglas:', error));
            }

            const guardarReglasBtn = document.getElementById('guardarReglasBtn');
            if (guardarReglasBtn) {
                guardarReglasBtn.addEventListener('click', function() {
                    const reglas = reglasEspecificasTextarea.value;
                    const formData = new FormData();
                    formData.append('reglas_especificas', reglas);

                    fetch('guardar_reglas_sugerencia.php', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                Swal.fire('¡Guardado!', data.message, 'success');
                            } else {
                                Swal.fire('Error', data.message || 'Error al guardar las reglas.', 'error');
                            }
                        })
                        .catch(error => {
                            console.error('Error al guardar reglas:', error);
                            Swal.fire('Error de Conexión', 'No se pudo comunicar con el servidor para guardar las reglas.', 'error');
                        });
                });
            }

            // --- LÓGICA SECCIÓN PIJAMA ---
            const inputBuscarPijama = document.getElementById('buscarPrendasPijama');
            if (inputBuscarPijama) {
                inputBuscarPijama.addEventListener('input', function() {
                    const filtro = this.value.toLowerCase().trim();
                    document.querySelectorAll('#listaPrendasPijama .pijama-prenda-item').forEach(item => {
                        const texto = `${item.dataset.nombre} ${item.dataset.tipo} ${item.dataset.color}`;
                        item.style.display = texto.includes(filtro) ? '' : 'none';
                    });
                });
            }

            const formCambiarPijama = document.getElementById('formCambiarPijama');
            if (formCambiarPijama) {
                formCambiarPijama.addEventListener('submit', async function(e) {
                    e.preventDefault();
                    const formData = new FormData(this);

                    try {
                        const res = await fetch('guardar_pijama.php', {
                            method: 'POST',
                            body: formData
                        });
                        const data = await res.json();

                        if (data.success) {
                            Swal.fire('¡Actualizado!', data.message, 'success').then(() => location.reload());
                        } else {
                            Swal.fire('Atención', data.message, 'warning');
                        }
                    } catch (err) {
                        Swal.fire('Error', 'No se pudo guardar el pijama.', 'error');
                    }
                });
            }

            function ejecutarUsoPijama(flags = {}) {
                const params = new URLSearchParams();
                if (flags.forceDirtyUse) params.append('force_dirty_use', 'true');
                if (flags.forceRepeatDay) params.append('force_repeat_day', 'true');

                fetch('registrar_uso_pijama.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: params.toString()
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire('¡Registrado!', data.message, 'success').then(() => location.reload());
                        } else if (data.code === 'PIJAMA_ALREADY_USED_TODAY') {
                            Swal.fire({
                                title: 'Ya registrado hoy',
                                text: data.message,
                                icon: 'info',
                                showCancelButton: true,
                                confirmButtonText: 'Sí, sumar otro uso',
                                cancelButtonText: 'Cancelar'
                            }).then(r => {
                                if (r.isConfirmed) ejecutarUsoPijama({
                                    ...flags,
                                    forceRepeatDay: true
                                });
                            });
                        } else if (data.code === 'PRENDAS_NO_DISPONIBLES') {
                            Swal.fire({
                                title: 'Prendas no disponibles',
                                text: data.message,
                                icon: 'warning',
                                showCancelButton: true,
                                confirmButtonText: 'Sí, usar igual',
                                cancelButtonText: 'Cancelar'
                            }).then(r => {
                                if (r.isConfirmed) ejecutarUsoPijama({
                                    ...flags,
                                    forceDirtyUse: true
                                });
                            });
                        } else {
                            Swal.fire('Error', data.message || 'No se pudo registrar el pijama.', 'error');
                        }
                    })
                    .catch(() => Swal.fire('Error', 'Error de conexión con el servidor.', 'error'));
            }

            const btnUsarPijamaHoy = document.getElementById('btnUsarPijamaHoy');
            if (btnUsarPijamaHoy) {
                btnUsarPijamaHoy.addEventListener('click', () => ejecutarUsoPijama());
            }
            // --- FIN LÓGICA SECCIÓN PIJAMA ---
        });

        function cargarMasOutfits(limit) {
            const offsetInput = document.getElementById('outfitOffset');
            const totalOutfitsInput = document.getElementById('totalOutfits');
            const container = document.getElementById('outfitsListContainer');
            const loadBtn = document.getElementById('btnCargarMasOutfits');
            const spinner = document.getElementById('spinnerCarga');

            if (loadBtn.disabled) return;

            const currentOffset = parseInt(offsetInput.value);
            const totalOutfits = parseInt(totalOutfitsInput.value);

            loadBtn.disabled = true;
            loadBtn.style.display = 'none';
            spinner.style.display = 'inline-block';

            fetch('cargar_outfits.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `offset=${currentOffset}&limit=${limit}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success && data.outfits.length > 0) {
                        let html = '';

                        data.outfits.forEach(outfit => {
                            html += `
                <div class="col-md-6 mb-3">
                    <div class="card outfit-card" 
                         data-outfit-id="${outfit.id}" 
                         data-prendas='${outfit.data_prendas_json}'>
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6 class="card-title">
                                        <a style="text-decoration: none;" href="detalle_outfit.php?id=${outfit.id}">${outfit.nombre}</a>
                                    </h6>
                                    <p class="card-text">
                                        <small class="text-muted">${outfit.contexto} • ${outfit.clima_base}</small><br>
                                        <small>${outfit.total_prendas} prendas</small>
                                    </p>
                                </div>
                            </div>
                            <div class="mt-2">
                                <span class="badge bg-primary">${outfit.contexto}</span>
                                <span class="badge clima-${outfit.clima_base}">${outfit.clima_base}</span>
                            </div>
                        </div>
                    </div>
                </div>`;
                        });

                        container.insertAdjacentHTML('beforeend', html);
                        const newOffset = currentOffset + data.outfits.length;
                        offsetInput.value = newOffset;

                        // Si hay prendas marcadas en el filtro, reaplicar el filtro a los nuevos outfits
                        // Si hay prendas marcadas en el filtro, reaplicar el filtro a los nuevos outfits
                        const marcadas = document.querySelectorAll('#listaPrendasBusqueda .checkbox-prenda-busqueda:checked');
                        if (marcadas.length > 0) {
                            const selectedIds = Array.from(marcadas).map(cb => cb.value);
                            const modo = document.querySelector('input[name="modoFiltroOutfits"]:checked')?.value || 'todas';
                            mostrarOutfitsFiltrados(selectedIds, modo);
                        }

                        if (newOffset >= totalOutfits) {
                            loadBtn.remove();
                        } else {
                            loadBtn.disabled = false;
                            // Solo mostrar el botón si NO hay un filtro activo
                            if (marcadas.length === 0) {
                                loadBtn.style.display = 'inline-block';
                            }
                        }
                    } else {
                        loadBtn.remove();
                    }
                })
                .catch(error => {
                    console.error('Error al cargar más outfits:', error);
                    loadBtn.disabled = false;
                    loadBtn.style.display = 'inline-block';
                })
                .finally(() => {
                    spinner.style.display = 'none';
                });
        }

        document.addEventListener('DOMContentLoaded', () => {
            const modalElement = document.getElementById('modalAccionOutfit');
            const modal = new bootstrap.Modal(modalElement);
            const titulo = modalElement.querySelector('.modal-title');
            const cuerpo = modalElement.querySelector('.modal-body');
            const btnConfirmar = modalElement.querySelector('#btnConfirmarAccion');
            const outfitsContainer = document.getElementById('outfitsListContainer');

            let outfitIdActual = null;
            let accionActual = null;

            // 1. Delegación de eventos: funciona con los iniciales, los de "Cargar más" y los de "buscar_outfits_por_prendas.php"
            if (outfitsContainer) {
                outfitsContainer.addEventListener('click', e => {
                    const link = e.target.closest('.dropdown-menu a');
                    if (!link) return;

                    e.preventDefault();

                    outfitIdActual = link.getAttribute('data-id');
                    accionActual = link.getAttribute('data-action');

                    switch (accionActual) {
                        case 'ver':
                            titulo.textContent = 'Detalles del Outfit';
                            cuerpo.innerHTML = '<div class="text-center"><i class="fas fa-spinner fa-spin fa-2x"></i><p>Cargando prendas...</p></div>';
                            btnConfirmar.style.display = 'none';

                            fetch(`obtener_prendas_outfit.php?outfit_id=${outfitIdActual}`)
                                .then(response => response.json())
                                .then(data => {
                                    if (data.success) {
                                        let contentHtml = '';

                                        if (data.outfit_details) {
                                            contentHtml += `
                                    <div class="outfit-details-container mb-4">
                                        <div class="outfit-header text-center mb-3">
                                            <h4 class="outfit-title mb-2">
                                                <i class="fas fa-tshirt me-2 text-primary"></i>
                                                ${htmlspecialchars(data.outfit_details.nombre)}
                                            </h4>
                                            <div class="d-flex flex-wrap justify-content-center gap-2 mb-3">
                                                <span class="badge bg-primary px-3 py-2 rounded-pill">
                                                    <i class="fas fa-tag me-1"></i>
                                                    ${htmlspecialchars(data.outfit_details.contexto)}
                                                </span>
                                                <span class="badge clima-${htmlspecialchars(data.outfit_details.clima_base.toLowerCase())} px-3 py-2 rounded-pill">
                                                    <i class="fas fa-cloud-sun me-1"></i>
                                                    ${htmlspecialchars(data.outfit_details.clima_base)}
                                                </span>
                                            </div>
                                        </div>

                                        <div class="text-center mb-1">
                                            <div class="info-card">
                                                <div class="info-label">
                                                    <i class="fas fa-calendar-alt me-2 text-muted"></i>
                                                    <small class="text-muted text-uppercase fw-bold">Último uso</small>
                                                </div>
                                                <div class="info-value">
                                                    <span class="text-muted capitalized">
                                                      ${data.outfit_details.fecha_ultimo_uso_outfit 
                                                        ? (() => {
                                                            let fecha = new Date(data.outfit_details.fecha_ultimo_uso_outfit);
                                                            fecha.setDate(fecha.getDate() + 1);
                                                            return fecha.toLocaleDateString('es-ES', { 
                                                                weekday: 'long', 
                                                                day: '2-digit', 
                                                                month: '2-digit', 
                                                                year: '2-digit' 
                                                            });
                                                        })() 
                                                        : 'No disponible'}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>

                                        ${data.outfit_details.comentarios ? `
                                            <div class="outfit-comments mt-3">
                                                <div class="comment-card">
                                                    <div class="comment-header mb-2">
                                                        <i class="fas fa-quote-left text-primary me-2"></i>
                                                        <span class="comment-label text-muted text-uppercase fw-bold fs-7">Comentarios</span>
                                                    </div>
                                                    <div class="comment-content">
                                                        ${htmlspecialchars(data.outfit_details.comentarios).replace(/\n/g, '<br>')}
                                                    </div>
                                                </div>
                                            </div>
                                        ` : `
                                            <div class="no-comments text-center mt-3">
                                                <i class="fas fa-comment-slash text-muted me-2"></i>
                                                <span class="text-muted fst-italic">Sin detalles adicionales</span>
                                            </div>
                                        `}
                                    </div>`;
                                        }

                                        if (data.prendas && data.prendas.length > 0) {
                                            contentHtml += '<h6 class="mb-3">Prendas que componen este outfit:</h6><div class="row">';
                                            data.prendas.forEach(prenda => {
                                                contentHtml += `
                                        <div class="col-6 col-md-4 mb-3">
                                            <div class="card h-100">
                                                <img src="${prenda.foto}" class="card-img-top" alt="${htmlspecialchars(prenda.nombre)}" style="height: 120px; object-fit: cover;">
                                                <div class="card-body p-2">
                                                    <h6 class="card-title mb-0">${htmlspecialchars(prenda.nombre)}</h6>
                                                    <small class="text-muted">${htmlspecialchars(prenda.tipo)} - ${htmlspecialchars(prenda.color_principal)}</small>
                                                    ${prenda.detalles_adicionales ? `<p class="card-text"><small class="text-muted"><em>"${htmlspecialchars(prenda.detalles_adicionales.substring(0, 50))}..."</em></small></p>` : ''}
                                                </div>
                                            </div>
                                        </div>`;
                                            });
                                            contentHtml += '</div>';
                                        } else {
                                            contentHtml += `<p class="text-muted text-center">${data.message || 'No se encontraron prendas para este outfit.'}</p>`;
                                        }
                                        cuerpo.innerHTML = contentHtml;
                                    } else {
                                        cuerpo.innerHTML = `<p class="text-danger text-center">${data.message || 'Error al obtener los detalles del outfit.'}</p>`;
                                    }
                                })
                                .catch(error => {
                                    console.error('Error al obtener los detalles del outfit:', error);
                                    cuerpo.innerHTML = '<p class="text-danger text-center">Error al cargar los detalles del outfit.</p>';
                                });
                            break;

                        case 'usar':
                            titulo.textContent = 'Usar Outfit #' + outfitIdActual;
                            cuerpo.innerHTML = `<p>¿Quieres usar el outfit <strong>#${outfitIdActual}</strong> hoy?</p>`;
                            btnConfirmar.style.display = 'inline-block';
                            btnConfirmar.className = 'btn btn-primary';
                            btnConfirmar.textContent = 'Usar ahora';
                            break;

                        case 'eliminar':
                            titulo.textContent = 'Eliminar Outfit #' + outfitIdActual;
                            cuerpo.innerHTML = `<p>¿Estás seguro que deseas eliminar el outfit <strong>#${outfitIdActual}</strong>? Esta acción no se puede deshacer.</p>`;
                            btnConfirmar.style.display = 'inline-block';
                            btnConfirmar.className = 'btn btn-danger';
                            btnConfirmar.textContent = 'Eliminar';
                            break;
                    }

                    modal.show();
                });
            }

            // 2. Función con soporte para todas las confirmaciones del backend
            function ejecutarRegistroOutfit(outfitId, flags = {}) {
                const params = new URLSearchParams();
                params.append('outfit_id', outfitId);
                if (flags.forceRepetition) params.append('force_repetition', 'true');
                if (flags.forceDirtyUse) params.append('force_dirty_use', 'true');
                if (flags.forceOverwrite) params.append('force_overwrite', 'true');

                fetch('registrar_uso_outfit.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: params.toString()
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            modal.hide();
                            Swal.fire('¡Outfit Usado!', data.message, 'success')
                                .then(() => location.reload());
                        } else if (data.is_repetition) {
                            Swal.fire({
                                title: '¿Repetir estilo?',
                                html: data.message.replace(/\n/g, '<br>'),
                                icon: 'warning',
                                showCancelButton: true,
                                confirmButtonColor: '#667eea',
                                cancelButtonColor: '#d33',
                                confirmButtonText: 'Sí, usar de todos modos',
                                cancelButtonText: 'No, elegir otro'
                            }).then(result => {
                                if (result.isConfirmed) {
                                    ejecutarRegistroOutfit(outfitId, {
                                        ...flags,
                                        forceRepetition: true
                                    });
                                }
                            });
                        } else if (data.code === 'PRENDAS_NO_DISPONIBLES') {
                            Swal.fire({
                                title: 'Prendas no disponibles',
                                text: data.message,
                                icon: 'warning',
                                showCancelButton: true,
                                confirmButtonColor: '#667eea',
                                cancelButtonColor: '#d33',
                                confirmButtonText: 'Sí, usar de todos modos',
                                cancelButtonText: 'Cancelar'
                            }).then(result => {
                                if (result.isConfirmed) {
                                    ejecutarRegistroOutfit(outfitId, {
                                        ...flags,
                                        forceDirtyUse: true
                                    });
                                }
                            });
                        } else if (data.code === 'ALREADY_USED_TODAY') {
                            Swal.fire({
                                title: 'Ya usaste un outfit hoy',
                                text: data.message,
                                icon: 'warning',
                                showCancelButton: true,
                                confirmButtonColor: '#667eea',
                                cancelButtonColor: '#d33',
                                confirmButtonText: 'Sí, reemplazar',
                                cancelButtonText: 'Cancelar'
                            }).then(result => {
                                if (result.isConfirmed) {
                                    ejecutarRegistroOutfit(outfitId, {
                                        ...flags,
                                        forceOverwrite: true
                                    });
                                }
                            });
                        } else {
                            modal.hide();
                            Swal.fire('Error', data.message || 'Error desconocido al registrar el uso del outfit', 'error');
                        }
                    })
                    .catch(error => {
                        console.error('Error en la solicitud AJAX:', error);
                        modal.hide();
                        Swal.fire('Error de conexión', 'No se pudo comunicar con el servidor.', 'error');
                    });
            }

            // 3. Confirmación de acciones del modal
            btnConfirmar.addEventListener('click', () => {
                if (!outfitIdActual || !accionActual) return;

                if (accionActual === 'usar') {
                    ejecutarRegistroOutfit(outfitIdActual);
                } else if (accionActual === 'eliminar') {
                    fetch('eliminar_outfit.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/x-www-form-urlencoded'
                            },
                            body: `outfit_id=${outfitIdActual}`
                        })
                        .then(response => response.json())
                        .then(data => {
                            modal.hide();
                            if (data.success) {
                                Swal.fire('Eliminado', data.message, 'success')
                                    .then(() => location.reload());
                            } else {
                                Swal.fire('Error', data.message || 'Error desconocido al eliminar el outfit', 'error');
                            }
                        })
                        .catch(error => {
                            console.error('Error en la solicitud AJAX de eliminación:', error);
                            modal.hide();
                            Swal.fire('Error de conexión', 'No se pudo comunicar con el servidor para eliminar el outfit.', 'error');
                        });
                }
            });
        });

        function generarSugerencia(ciudad = 'Santiago') {
            fetch('obtener_sugerencias.php?city=' + encodeURIComponent(ciudad))
                .then(res => res.json())
                .then(sugerenciasDesdePHP => {
                    if (!Array.isArray(sugerenciasDesdePHP) || sugerenciasDesdePHP.length === 0) {
                        document.getElementById('sugerenciaDia').innerHTML = '<p class="text-muted">No hay sugerencias disponibles</p>';
                        return;
                    }

                    const sugerenciaAleatoria = sugerenciasDesdePHP[Math.floor(Math.random() * sugerenciasDesdePHP.length)];

                    const html = `
    <div class="suggestion-card">
        <h6>${sugerenciaAleatoria.titulo}</h6>
        <p>${sugerenciaAleatoria.descripcion}</p>
        <div class="mb-2">
            <strong>Prendas sugeridas:</strong>
            <ul class="mb-2">
                ${sugerenciaAleatoria.prendas.map(prenda => `<li>${prenda.trim()}</li>`).join('')}
            </ul>
        </div>
        <div class="alert alert-light mb-0">
            <i class="fas fa-lightbulb me-2"></i><strong>Tip:</strong> ${sugerenciaAleatoria.tips}
        </div>
    </div>
    `;

                    document.getElementById('sugerenciaDia').innerHTML = html;
                })
                .catch(error => {
                    console.error('Error al obtener sugerencias:', error);
                    document.getElementById('sugerenciaDia').innerHTML = '<p class="text-danger">Error al cargar sugerencias</p>';
                });
        }

        function previewImage(input, previewId) {
            const preview = document.getElementById(previewId);
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

        function filtrarPrendas() {
            const searchTerm = document.getElementById('buscarPrendas').value.toLowerCase().trim();
            const selectedType = document.getElementById('filterPrendaTipo').value;
            const prendaItems = document.querySelectorAll('.prenda-item');

            prendaItems.forEach(item => {
                const nombrePrenda = item.getAttribute('data-nombre-prenda');
                const tipoPrenda = item.getAttribute('data-prenda-tipo');

                const matchesSearch = nombrePrenda.includes(searchTerm);
                const matchesType = (selectedType === 'todos' || tipoPrenda === selectedType);

                if (matchesSearch && matchesType) {
                    item.style.display = '';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        const availableFilteredPrendas = <?php echo $json_prendas_para_sugerencia_ia; ?>;
        const availablePrendas = <?php echo $json_prendas_para_sugerencia_compras; ?>;
        const tomorrowForecast = <?php echo $json_forecast_data; ?>;
        const outfitsUsedHistory = <?php echo $json_outfits_usados_history; ?>;
        const garmentUsageLimits = <?php echo $json_usage_limits_by_type; ?>;

        function generarPrompt() {
            const selectedContexts = Array.from(document.querySelectorAll('#formSugerencia input[name="contexto[]"]:checked'))
                .map(checkbox => checkbox.value);

            let contextoForIA = '';
            if (selectedContexts.length > 0) {
                contextoForIA = selectedContexts.map(c => c.charAt(0).toUpperCase() + c.slice(1)).join(' y ');
            } else {
                contextoForIA = 'General';
            }
            const espacio_mochila = document.querySelector('#formSugerencia select[name="espacio_mochila"]').value;
            const muda_extra = document.getElementById('mudaExtra').checked;
            const reglas_especificas = document.getElementById('reglasEspecificas').value.trim();

            let prendasListForIA = '';

            if (availableFilteredPrendas.length > 0) {
                prendasListForIA = '\n\n### INVENTARIO DE PRENDAS DISPONIBLES (Prioriza variedad y descanso):\n';
                prendasListForIA += 'Utiliza los datos de "Días de descanso" para evitar repetir lo usado recientemente y "Usos totales" para dar rotación al clóset:\n\n';

                availableFilteredPrendas.forEach(prenda => {
                    const comments = prenda.comentarios ? ` | Nota: "${prenda.comentarios}"` : '';
                    const descanso = (prenda.dias_descanso === null || prenda.dias_descanso > 99) ?
                        'Nueva/Sin uso reciente' :
                        `${prenda.dias_descanso} días`;

                    prendasListForIA += `- **${prenda.nombre}** [ID: ${prenda.id}]\n`;
                    prendasListForIA += `  Categoría: ${prenda.tipo} | Color: ${prenda.color}\n`;
                    prendasListForIA += `  Estadísticas: Semanal: ${prenda.usos_esta_semana} | Total: ${prenda.usos_totales} | Descanso: ${descanso}${comments}\n`;
                });

                prendasListForIA += '\n**Instrucción para la IA:** Sugiere un outfit balanceado. Si una prenda tiene muchos "Días de descanso" o pocos "Usos totales", dale prioridad para fomentar la rotación de mi ropa.\n';

            } else {
                prendasListForIA = '\n\n⚠️ No hay prendas disponibles con menos de 3 usos esta semana. Por favor, sugiere qué prendas debería lavar con urgencia o propón un outfit general de respaldo.\n';
            }

            let tomorrowForecastForIA = '';
            const pronosticoPersonalizado = document.getElementById('pronosticoPersonalizado').value.trim();

            if (pronosticoPersonalizado) {
                tomorrowForecastForIA = '\n\nPronóstico del clima de mañana (personalizado por el usuario):\n' + pronosticoPersonalizado + '\n\n';
            } else if (tomorrowForecast.length > 0) {
                tomorrowForecastForIA = '\n\nPronóstico del clima para mañana (basado en Santiago):\n';
                tomorrowForecast.forEach(forecast => {
                    tomorrowForecastForIA += `- ${forecast.label}: ${forecast.temp_range}, ${forecast.desc}\n`;
                });
                tomorrowForecastForIA += '\n';
            } else {
                tomorrowForecastForIA = '\n\nNo se pudo obtener el pronóstico del clima. Considera un clima general para la temporada.\n';
            }

            let outfitsHistoryForIA = '';
            if (outfitsUsedHistory.length > 0) {
                outfitsHistoryForIA = '\n\nMis outfits anteriores que podrías usar como referencia o inspiración:\n';
                outfitsUsedHistory.forEach(outfit => {
                    const lastUsedDate = outfit.fecha_ultimo_uso ? ` (Último uso: ${outfit.fecha_ultimo_uso})` : '';
                    outfitsHistoryForIA += `- Nombre: "${outfit.nombre}"${lastUsedDate}\n`;
                    outfitsHistoryForIA += `  Prendas: ${outfit.prendas}\n`;
                    if (outfit.comentarios) {
                        outfitsHistoryForIA += `  Comentarios: "${outfit.comentarios}"\n`;
                    }
                });
                outfitsHistoryForIA += '\n';
            } else {
                outfitsHistoryForIA = '\n\nNo tengo historial de outfits usados para referencia.\n';
            }

            let prompt = `\nComo experto en moda y estilismo, necesito una sugerencia de outfit detallada para las siguientes condiciones. Me gustaría que la ropa sugerida sea cómoda, adecuada para los cambios de temperatura y el pronóstico detallado. Por favor, sé creativo y proporciona la información de forma estructurada para que pueda ser parseada fácilmente.

            Condiciones para el outfit:
- Contexto: ${contextoForIA}
- Espacio en mochila disponible: ${espacio_mochila.charAt(0).toUpperCase() + espacio_mochila.slice(1)}
- ¿Posibilidad de llevar muda extra?: ${muda_extra ? 'Sí' : 'No'}
            ${tomorrowForecastForIA}

            ${reglas_especificas ? `**Reglas o Requisitos Obligatorios:**\n- ${reglas_especificas}\n\n` : ''}

             **Instrucción Adicional:** Para los 3 outfits que vas a sugerir, **no repitas las prendas superiores** (poleras, camisetas, camisas, abrigos o chaquetas) entre ellos. Asegúrate de que cada outfit tenga una prenda superior única.
            
            ${prendasListForIA}

            ${outfitsHistoryForIA}

           Tu respuesta debe tener el siguiente formato JSON estricto: un **objeto principal** que contenga una clave "type" (que será "outfit_suggestions") y una clave "suggestions" que sea un array de objetos. Proporciona **3 ideas de outfit distintas**. Sin texto adicional antes ni después del JSON. Cada objeto de outfit en el array "suggestions" debe tener las propiedades "titulo", "descripcion", "prendas_sugeridas" (un array de strings concisos) y "tips_adicionales".
            
            **IMPORTANTE: Para las "prendas_sugeridas", por favor, utiliza los nombres EXACTOS de las prendas que te proporcioné en mi lista de clóset, o en su defecto, la combinación 'Tipo de prenda - Color' si no hay un nombre específico.** Por ejemplo, si mi lista tiene 'Camiseta Naranja Salmón (camiseta, Naranja Salmón)', por favor, usa 'Camiseta Naranja Salmón' o 'camiseta - Naranja Salmón'. Si no puedes encontrar una prenda exacta, sugiere una genérica.

            {
              "type": "outfit_suggestions",
              "suggestions": [
                {
                "titulo": "Un título atractivo para el Outfit 1",
                "descripcion": "Una descripción breve y convincente del Outfit 1, explicando por qué es adecuado y cómo se adapta al clima y la comodidad.",
                "prendas_sugeridas": [
                  "Nombre Exacto de Prenda de tu lista 1",
                  "Tipo de prenda - Color (ej. 'pantalon - Azul Claro/Medio')",
                  "Chaqueta Softshell Negra"
                ],
                "tips_adicionales": "Un consejo de estilo o practicidad relacionado con el Outfit 1 (ej. 'No olvides una bufanda ligera para la mañana fría.')"
              },
              {
                "titulo": "Un título atractivo para el Outfit 2",
                "descripcion": "Una descripción breve y convincente del Outfit 2.",
                "prendas_sugeridas": [
                  "Nombre Exacto de Prenda 1", "Nombre Exacto de Prenda 2"
                ],
                "tips_adicionales": "Tip para Outfit 2."
              },
              {
                "titulo": "Un título atractivo para el Outfit 3",
                "descripcion": "Una descripción breve y convincente del Outfit 3.",
                "prendas_sugeridas": [
                  "Nombre Exacto de Prenda X", "Nombre Exacto de Prenda Y"
                ],
                "tips_adicionales": "Tip para Outfit 3."
              }
            ]
        }
`;

            const aiPromptElement = document.getElementById('aiPrompt');
            aiPromptElement.value = prompt;

            aiPromptElement.select();
            aiPromptElement.setSelectionRange(0, 99999);
            try {
                navigator.clipboard.writeText(aiPromptElement.value);
                Swal.fire('¡Copiado!', 'El prompt ha sido copiado al portapapeles.', 'success');
            } catch (err) {
                console.error('No se pudo copiar el prompt al portapapeles:', err);
                Swal.fire('Error', 'No se pudo copiar el prompt automáticamente. Por favor, cópialo manualmente.', 'error');
            }
        }

        function generarPromptCompra() {
            let prendasInventarioForIA = '';
            if (availablePrendas.length > 0) {
                prendasInventarioForIA = '\n\nMi inventario actual de prendas (incluye usos semanales y comentarios):\n';
                availablePrendas.forEach(prenda => {
                    const comments = prenda.comentarios ? ` - Comentarios: "${prenda.comentarios}"` : '';
                    prendasInventarioForIA += `- ${prenda.nombre} (Tipo: ${prenda.tipo}, Color: ${prenda.color}, Usos esta semana: ${prenda.usos_esta_semana}, Uso Ilimitado: ${prenda.uso_ilimitado ? 'No' : 'Sí'})${comments}\n`;
                });
                prendasInventarioForIA += '\n';
            } else {
                prendasInventarioForIA = '\n\nNo tienes prendas registradas en tu clóset. La recomendación será genérica.\n';
            }

            let prendasSobreusadasForIA = '';
            const overusedGarments = availablePrendas.filter(p => {
                const maxUsesForType = garmentUsageLimits[p.tipo.toLowerCase()] || 2;
                return !p.uso_ilimitado && p.usos_esta_semana >= maxUsesForType;
            });

            if (overusedGarments.length > 0) {
                prendasSobreusadasForIA = '\n\nLas siguientes prendas han sido sobreusadas esta semana (quizás necesito más opciones de este tipo o categoría):\n';
                overusedGarments.forEach(prenda => {
                    const maxUsesForDisplay = garmentUsageLimits[prenda.tipo.toLowerCase()] || 2;
                    prendasSobreusadasForIA += `- ${prenda.nombre} (Tipo: ${prenda.tipo}, Usos esta semana: ${prenda.usos_esta_semana}, Límite: ${maxUsesForDisplay})\n`;
                });
                prendasSobreusadasForIA += '\n';
            } else {
                prendasSobreusadasForIA = '\n\nNinguna prenda ha sido sobreusada esta semana.\n';
            }

            let outfitsHistoryForIA = '';
            if (outfitsUsedHistory.length > 0) {
                outfitsHistoryForIA = '\n\nMis outfits anteriores que podrían indicar mi estilo o necesidades:\n';
                outfitsUsedHistory.forEach(outfit => {
                    const lastUsedDate = outfit.fecha_ultimo_uso ? ` (Último uso: ${outfit.fecha_ultimo_uso})` : '';
                    outfitsHistoryForIA += `- Nombre: "${outfit.nombre}"${lastUsedDate}\n`;
                    outfitsHistoryForIA += `  Prendas: ${outfit.prendas}\n`;
                    if (outfit.comentarios) {
                        outfitsHistoryForIA += `  Comentarios: "${outfit.comentarios}"\n`;
                    }
                });
                outfitsHistoryForIA += '\n';
            } else {
                outfitsHistoryForIA = '\n\nNo tengo historial de outfits usados para referencia.\n';
            }

            let prompt = `Como experto en moda, estilismo y optimización de guardarropas, necesito tu ayuda para identificar qué prendas debería considerar comprar para mejorar y complementar mi clóset existente.

            Analiza la información de mi clóset a continuación, incluyendo mi inventario actual, mis patrones de uso semanal y mis outfits anteriores.

            **Mi Objetivo:** Quiero prendas que:
- Rellenen "huecos" en mi guardarropa.
- Reduzcan el sobreuso de ciertas prendas.
- Aumenten la versatilidad de mis outfits.
- Se adapten a mi estilo (inferido de mis outfits anteriores).
- Consideren la comodidad y funcionalidad para mis contextos habituales.

            ${prendasInventarioForIA}
            ${prendasSobreusadasForIA}
            ${outfitsHistoryForIA}

            Tu respuesta debe tener el siguiente formato JSON estricto: un **objeto principal** que contenga una clave "type" (que será "purchase_recommendations") y una clave "recommendations" que sea un array de objetos. Proporciona **hasta 5 recomendaciones de prendas diferentes**. Sin texto adicional antes ni después del JSON.

            {
              "type": "purchase_recommendations",
              "recommendations": [
                {
                  "prenda_sugerida": "Nombre descriptivo de la prenda a comprar (ej. Polera básica de algodón color neutro)",
                  "tipo_recomendado": "Tipo de prenda (ej. polera, pantalon, chaqueta)",
                  "justificacion": "Breve explicación de por qué esta prenda complementaría tu clóset (ej. 'Necesitas otra polera básica para reducir el sobreuso de las que ya tienes.')"
                },
                {
                  "prenda_sugerida": "Zapatillas deportivas para running",
                  "tipo_recomendado": "zapatillas",
                  "justificacion": "Tus zapatillas de skate están sobreusadas para deporte, una opción específica para running sería útil."
                }
              ]
            }
            `;

            const aiPromptElement = document.getElementById('aiPrompt');
            aiPromptElement.value = prompt;

            aiPromptElement.select();
            aiPromptElement.setSelectionRange(0, 99999);
            try {
                navigator.clipboard.writeText(aiPromptElement.value);
                Swal.fire('¡Copiado!', 'El prompt de compra ha sido copiado al portapapeles.', 'success');
            } catch (err) {
                console.error('No se pudo copiar el prompt de compra al portapapeles:', err);
                Swal.fire('Error', 'No se pudo copiar el prompt automáticamente. Por favor, cópialo manualmente.', 'error');
            }
        }

        document.getElementById('copyPromptBtn').addEventListener('click', function() {
            const aiPromptElement = document.getElementById('aiPrompt');
            aiPromptElement.select();
            aiPromptElement.setSelectionRange(0, 99999);
            try {
                navigator.clipboard.writeText(aiPromptElement.value);
                Swal.fire('¡Copiado!', 'El prompt ha sido copiado al portapapeles.', 'success');
            } catch (err) {
                console.error('No se pudo copiar el prompt al portapapeles:', err);
                Swal.fire('Error', 'No se pudo copiar el prompt automáticamente. Por favor, cópialo manualmente.', 'error');
            }
        });

        document.getElementById('processResponseBtn').addEventListener('click', function() {
            const aiResponseText = document.getElementById('aiResponse').value.trim();
            const processedSuggestionDiv = document.getElementById('processedSuggestion');

            processedSuggestionDiv.innerHTML = '';

            if (aiResponseText === '') {
                Swal.fire('Atención', 'Por favor, pega la respuesta JSON de la IA en el campo.', 'info');
                return;
            }

            try {
                const aiResponseData = JSON.parse(aiResponseText);

                if (typeof aiResponseData !== 'object' || aiResponseData === null || !aiResponseData.type) {
                    throw new Error('La respuesta de la IA no es un objeto JSON válido o no contiene una propiedad "type" que indique el tipo de sugerencia.');
                }

                if (aiResponseData.type === 'outfit_suggestions') {
                    if (!Array.isArray(aiResponseData.suggestions) || aiResponseData.suggestions.length === 0) {
                        throw new Error('El tipo es "outfit_suggestions" pero "suggestions" no es un array o está vacío.');
                    }
                    renderOutfitSuggestions(aiResponseData.suggestions);
                } else if (aiResponseData.type === 'purchase_recommendations') {
                    if (!Array.isArray(aiResponseData.recommendations) || aiResponseData.recommendations.length === 0) {
                        throw new Error('El tipo es "purchase_recommendations" pero "recommendations" no es un array o está vacío.');
                    }
                    renderPurchaseRecommendations(aiResponseData.recommendations);
                } else {
                    throw new Error(`Tipo de respuesta de IA no reconocido: "${aiResponseData.type}".`);
                }

                Swal.fire('¡Sugerencias Listas!', 'La respuesta de la IA ha sido procesada.', 'success');

            } catch (e) {
                console.error('Error al procesar la respuesta de la IA:', e);
                processedSuggestionDiv.innerHTML = `
                    <div class="alert alert-danger" role="alert">
                        <h4>Error al procesar la respuesta de la IA:</h4>
                        <p>${htmlspecialchars(e.message)}</p>
                        <p>Asegúrate de que la IA devuelva un **OBJETO JSON válido** con la estructura <code>{"type": "outfit_suggestions", "suggestions": [...] }</code> o <code>{"type": "purchase_recommendations", "recommendations": [...] }</code>.</p>
                        <p>Respuesta recibida: <pre>${htmlspecialchars(aiResponseText)}</pre></p>
                    </div>
                `;
                Swal.fire('Error', 'No se pudo procesar la respuesta. Revisa el formato.', 'error');
            }
        });

        function renderOutfitSuggestions(suggestions) {
            const processedSuggestionDiv = document.getElementById('processedSuggestion');
            let allOutfitsHtml = '';

            suggestions.forEach((suggestion, index) => {
                if (suggestion && suggestion.titulo && suggestion.descripcion && suggestion.prendas_sugeridas && Array.isArray(suggestion.prendas_sugeridas) && suggestion.tips_adicionales) {
                    let prendasListHtml = suggestion.prendas_sugeridas.map(prenda => `<li>${htmlspecialchars(prenda)}</li>`).join('');
                    let suggestionJson = JSON.stringify(suggestion);
                    suggestionJson = suggestionJson.replace(/[\n\r]/g, ' ');
                    const suggestionJsonSeguro = htmlspecialchars(suggestionJson);

                    allOutfitsHtml += `
                        <div class="suggestion-card mb-4 p-3">
                            <h6>Idea de Outfit ${index + 1}: ${htmlspecialchars(suggestion.titulo)}</h6>
                            <p>${htmlspecialchars(suggestion.descripcion)}</p>
                            <div class="mb-2">
                                <strong>Prendas sugeridas:</strong>
                                <ul class="mb-2">
                                    ${prendasListHtml}
                                </ul>
                            </div>
                            <div class="alert alert-light mb-2">
                                <i class="fas fa-lightbulb me-2"></i><strong>Tip:</strong> ${htmlspecialchars(suggestion.tips_adicionales)}
                            </div>
                            <div class="text-center mt-3">
                                <button class="btn btn-success btn-sm crear-outfit-sugerido"
                                        data-index="${index}"
                                        data-outfit-data='${suggestionJsonSeguro}'>
                                    <i class="fas fa-plus-circle me-2"></i>Crear este Outfit
                                </button>
                            </div>
                        </div>
                    `;
                } else {
                    allOutfitsHtml += `
                        <div class="alert alert-warning mb-4" role="alert">
                            <h4>Advertencia: Una de las ideas de outfit no tiene el formato correcto.</h4>
                            <p>Por favor, revisa el formato JSON de cada outfit dentro del array.</p>
                            <pre>${htmlspecialchars(JSON.stringify(suggestion, null, 2))}</pre>
                        </div>
                    `;
                }
            });
            processedSuggestionDiv.innerHTML = allOutfitsHtml;

            document.querySelectorAll('.crear-outfit-sugerido').forEach(button => {
                button.addEventListener('click', function() {
                    try {
                        const outfitData = JSON.parse(this.dataset.outfitData);
                        createOutfitFromSuggestion(outfitData);
                    } catch (e) {
                        console.error("Error al parsear el JSON de data-outfit-data:", e);
                        Swal.fire('Error de Parsing', 'No se pudo leer la información del outfit sugerido. Revisa la consola para más detalles.', 'error');
                    }
                });
            });
        }

        function renderPurchaseRecommendations(recommendations) {
            const processedSuggestionDiv = document.getElementById('processedSuggestion');
            let allRecommendationsHtml = '<h5>Recomendaciones de Compra:</h5><div class="list-group">';

            recommendations.forEach((rec, index) => {
                if (rec && rec.prenda_sugerida && rec.tipo_recomendado && rec.justificacion) {
                    allRecommendationsHtml += `
                        <div class="list-group-item list-group-item-action mb-2 rounded shadow-sm">
                            <h6 class="mb-1">${htmlspecialchars(rec.prenda_sugerida)} 
                                <span class="badge bg-secondary ms-2">${htmlspecialchars(rec.tipo_recomendado)}</span>
                            </h6>
                            <p class="mb-1 text-muted"><small>${htmlspecialchars(rec.justificacion)}</small></p>
                        </div>
                    `;
                } else {
                    allRecommendationsHtml += `
                        <div class="alert alert-warning mb-4" role="alert">
                            <h4>Advertencia: Una recomendación de compra no tiene el formato correcto.</h4>
                            <pre>${htmlspecialchars(JSON.stringify(rec, null, 2))}</pre>
                        </div>
                    `;
                }
            });
            allRecommendationsHtml += '</div>';
            processedSuggestionDiv.innerHTML = allRecommendationsHtml;
        }

        async function createOutfitFromSuggestion(suggestion, forceDuplicate = false) {
            Swal.fire({
                title: 'Crear Outfit Sugerido',
                html: `¿Quieres crear el outfit "${htmlspecialchars(suggestion.titulo)}" en tu clóset?`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                cancelButtonColor: '#dc3545',
                confirmButtonText: 'Sí, Crear Outfit'
            }).then(async (result) => {
                if (result.isConfirmed) {
                    const formData = new FormData();

                    const outfitName = suggestion.titulo;
                    const outfitContextSelect = document.querySelector('#formSugerencia select[name="contexto[]"]');
                    const outfitContextCheckboxes = document.querySelectorAll('#formSugerencia input[name="contexto[]"]:checked');

                    let contextsToUse = [];
                    if (outfitContextCheckboxes.length > 0) {
                        contextsToUse = Array.from(outfitContextCheckboxes).map(cb => cb.value);
                    } else if (outfitContextSelect && outfitContextSelect.selectedOptions) {
                        contextsToUse = Array.from(outfitContextSelect.selectedOptions).map(option => option.value);
                    }

                    const outfitComments = suggestion.descripcion + "<br>" + suggestion.tips_adicionales;

                    const selectedPrendaIds = [];
                    const unmatchedPrendas = [];

                    suggestion.prendas_sugeridas.forEach(aiSuggestedPrenda => {
                        const suggestedLower = aiSuggestedPrenda.toLowerCase();

                        const foundPrenda = availableFilteredPrendas.find(p => {
                            const pNameLower = p.nombre.toLowerCase();
                            const pTypeColorLower = `${p.tipo.toLowerCase()} - ${p.color.toLowerCase()}`;

                            if (suggestedLower === pNameLower) {
                                return true;
                            }
                            if (suggestedLower === pTypeColorLower) {
                                return true;
                            }
                            return suggestedLower.includes(pNameLower) || suggestedLower.includes(pTypeColorLower);
                        });

                        if (foundPrenda) {
                            selectedPrendaIds.push(foundPrenda.id);
                        } else {
                            unmatchedPrendas.push(aiSuggestedPrenda);
                        }
                    });

                    if (selectedPrendaIds.length === 0) {
                        Swal.fire('Atención', 'No se pudieron encontrar prendas existentes en tu clóset para esta sugerencia. El outfit no se puede crear.', 'warning');
                        return;
                    }

                    if (unmatchedPrendas.length > 0) {
                        const confirmProceedUnmatched = await Swal.fire({
                            title: 'Algunas prendas sugeridas no se encontraron',
                            html: `La IA sugirió las siguientes prendas que no se pudieron mapear a tu clóset: <strong>${unmatchedPrendas.join(', ')}</strong>.<br>¿Deseas crear el outfit solo con las prendas encontradas?`,
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonText: 'Sí, crear de todos modos',
                            cancelButtonText: 'No, cancelar'
                        });
                        if (!confirmProceedUnmatched.isConfirmed) {
                            return;
                        }
                    }

                    const nonAvailablePrendas = [];
                    selectedPrendaIds.forEach(prendaId => {
                        const prendaActual = availableFilteredPrendas.find(p => p.id === prendaId);
                        const nonAvailableStates = ['sucio', 'prestado', 'lavando'];

                        if (prendaActual && nonAvailableStates.includes(prendaActual.estado) && !prendaActual.uso_ilimitado) {
                            nonAvailablePrendas.push(prendaActual.nombre);
                        }
                    });

                    if (nonAvailablePrendas.length > 0) {
                        const confirmProceedNonAvailable = await Swal.fire({
                            title: '¡Algunas prendas no están disponibles para usar!',
                            html: `Las siguientes prendas están en un estado que podría impedir su uso inmediato:<br>
                                   <strong>${nonAvailablePrendas.join(', ')}</strong>.<br><br>
                                   ¿Deseas crear el outfit de todos modos?`,
                            icon: 'warning',
                            showCancelButton: true,
                            confirmButtonText: 'Sí, crear de todos modos',
                            cancelButtonText: 'No, cancelar'
                        });
                        if (!confirmProceedNonAvailable.isConfirmed) {
                            return;
                        }
                    }

                    formData.append('nombre', outfitName);
                    formData.append('contexto', contextsToUse.length > 0 ? contextsToUse[0] : 'General');
                    formData.append('clima_base', 'todo');
                    formData.append('comentarios', outfitComments);
                    selectedPrendaIds.forEach(id => {
                        formData.append('prendas[]', id);
                    });

                    await sendCreateOutfitRequest(formData, forceDuplicate);
                }
            });
        }

        // --- FLUJO DE CREACIÓN DE PRENDAS EN LOTE CON IA ---
        let archivosLoteIA = []; // Almacena las fotos en orden exacto

        function renderizarTarjetasPrendasIA(datosIA = []) {
            const contenedor = document.getElementById('contenedorTarjetasPrendasIA');
            contenedor.innerHTML = '';

            archivosLoteIA.forEach((archivo, index) => {
                const item = datosIA[index] || {};
                const imgUrl = URL.createObjectURL(archivo);

                const cardHtml = `
        <div class="card mb-3 border shadow-sm">
            <div class="card-header bg-light d-flex align-items-center justify-content-between py-2">
                <span class="fw-bold text-primary">Prenda #${index + 1}</span>
                <small class="text-muted text-truncate" style="max-width: 150px;">${htmlspecialchars(archivo.name)}</small>
            </div>
            <div class="card-body p-3">
                <div class="text-center mb-2">
                    <img src="${imgUrl}" class="rounded border" style="max-height: 110px; object-fit: cover;">
                </div>
                <div class="mb-2">
                    <label class="form-label small mb-1 fw-bold">Nombre *</label>
                    <input type="text" class="form-control form-control-sm" name="nombre[]" value="${htmlspecialchars(item.nombre || '')}" required>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small mb-1 fw-bold">Tipo *</label>
                        <input type="text" class="form-control form-control-sm" name="tipo[]" value="${htmlspecialchars(item.tipo || '')}" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small mb-1">Color Principal</label>
                        <input type="text" class="form-control form-control-sm" name="color_principal[]" value="${htmlspecialchars(item.color_principal || '')}">
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-4">
                        <label class="form-label small mb-1">Tela</label>
                        <input type="text" class="form-control form-control-sm" name="tela[]" value="${htmlspecialchars(item.tela || '')}">
                    </div>
                    <div class="col-4">
                        <label class="form-label small mb-1">Textura</label>
                        <input type="text" class="form-control form-control-sm" name="textura[]" value="${htmlspecialchars(item.textura || '')}">
                    </div>
                    <div class="col-4">
                        <label class="form-label small mb-1">Estampado</label>
                        <input type="text" class="form-control form-control-sm" name="estampado[]" value="${htmlspecialchars(item.estampado || '')}">
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small mb-1">Clima</label>
                        <input type="text" class="form-control form-control-sm" name="clima_apropiado[]" value="${htmlspecialchars(item.clima_apropiado || 'todo')}">
                    </div>
                    <div class="col-6">
                        <label class="form-label small mb-1">Formalidad</label>
                        <input type="text" class="form-control form-control-sm" name="formalidad[]" value="${htmlspecialchars(item.formalidad || 'casual')}">
                    </div>
                </div>
                <div>
                    <label class="form-label small mb-1">Comentarios</label>
                    <textarea class="form-control form-control-sm" name="comentarios[]" rows="2">${htmlspecialchars(item.comentarios || '')}</textarea>
                </div>
            </div>
        </div>`;

                contenedor.insertAdjacentHTML('beforeend', cardHtml);
            });
        }

        function processPrendaAIResponse() {
            const responseText = document.getElementById('aiPrendaResponse').value.trim();
            if (!responseText) return;

            try {
                // Limpiar posibles bloques markdown ```json ... ``` si la IA los incluye
                const limpio = responseText.replace(/^```json\s*/i, '').replace(/```\s*$/, '').trim();
                let parsed = JSON.parse(limpio);

                // Si la IA devolvió un solo objeto en vez de un array, lo envolvemos en array
                if (!Array.isArray(parsed) && typeof parsed === 'object' && parsed !== null) {
                    parsed = [parsed];
                }

                if (!Array.isArray(parsed)) {
                    throw new Error('El JSON debe ser un arreglo [ {...}, {...} ].');
                }

                renderizarTarjetasPrendasIA(parsed);

                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 3000,
                    icon: 'success',
                    title: `¡${parsed.length} prenda(s) autocompletada(s)!`
                });
            } catch (e) {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    showConfirmButton: false,
                    timer: 4000,
                    icon: 'error',
                    title: 'JSON inválido. Revisa el formato pegado.'
                });
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            const aiPrendaFotoInput = document.getElementById('iaPrendaFoto');
            const previewLoteDiv = document.getElementById('previewPrendasLote');
            const contadorFotosSpan = document.getElementById('contadorFotosIA');
            const generarPromptPrendaBtn = document.getElementById('generarPromptPrendaBtn');
            const aiDescriptionSection = document.getElementById('aiDescriptionSection');
            const aiPrendaPrompt = document.getElementById('aiPrendaPrompt');
            const copyPrendaPromptBtn = document.getElementById('copyPrendaPromptBtn');
            const aiPrendaResponseTextarea = document.getElementById('aiPrendaResponse');
            const formPrendaIA = document.getElementById('formPrendaIA');

            // 1. Previsualizar múltiples fotos numeradas al seleccionarlas
            if (aiPrendaFotoInput) {
                aiPrendaFotoInput.addEventListener('change', function() {
                    archivosLoteIA = Array.from(this.files);
                    previewLoteDiv.innerHTML = '';
                    contadorFotosSpan.textContent = archivosLoteIA.length;

                    archivosLoteIA.forEach((file, idx) => {
                        const reader = new FileReader();
                        reader.onload = function(e) {
                            const thumb = `
                        <div class="position-relative border rounded p-1 bg-white">
                            <span class="badge bg-primary position-absolute top-0 start-0 m-1">#${idx + 1}</span>
                            <img src="${e.target.result}" style="width: 75px; height: 75px; object-fit: cover; border-radius: 6px;">
                        </div>`;
                            previewLoteDiv.insertAdjacentHTML('beforeend', thumb);
                        };
                        reader.readAsDataURL(file);
                    });

                    if (archivosLoteIA.length > 0) {
                        renderizarTarjetasPrendasIA([]);
                    }
                });
            }

            // 2. Generar prompt adaptado a la cantidad de fotos del lote
            if (generarPromptPrendaBtn) {
                generarPromptPrendaBtn.addEventListener('click', async () => {
                    if (archivosLoteIA.length === 0) {
                        Swal.fire('Error', 'Por favor, selecciona al menos una imagen primero.', 'error');
                        return;
                    }

                    const cantidad = archivosLoteIA.length;
                    const prompt = `Actúa como un experto en moda y asistente de clóset. Te voy a subir ${cantidad} imagen(es) de prendas de ropa en orden numerado (de la 1 a la ${cantidad}).
Necesito que analices CADA imagen por separado y devuelvas un ARRAY JSON estricto con exactamente ${cantidad} objeto(s) en el mismo orden en que aparecen las imágenes. Sin texto adicional antes ni después del JSON.

Estructura obligatoria del JSON:
[
  {
    "nombre": "Nombre descriptivo de la prenda 1 (ej. Polera básica negra, Jeans rectos azules)",
    "tipo": "Tipo de prenda en minúsculas (ej. polera, camiseta, camisa, pantalon, short, chaqueta, abrigo, zapatillas, vestido, accesorios)",
    "color_principal": "Color dominante",
    "tela": "Tipo de tela (ej. algodón, mezclilla, poliéster, lana)",
    "textura": "Textura visual (ej. liso, acanalado, punto, rugoso)",
    "estampado": "Estampado (ej. liso, rayas, gráfico, cuadros)",
    "clima_apropiado": "Clima principal (calor, frio, lluvia, todo)",
    "formalidad": "Nivel de formalidad (casual, semi-formal, formal)",
    "comentarios": "Detalles relevantes (corte, uso ideal, etc.)"
  }
]`;

                    aiPrendaPrompt.value = prompt;
                    aiDescriptionSection.style.display = 'block';

                    try {
                        await navigator.clipboard.writeText(prompt);
                        Swal.fire('¡Prompt Copiado!', `Copiado para ${cantidad} prenda(s). Pégalo en tu IA junto con las ${cantidad} fotos en orden.`, 'success');
                    } catch (err) {
                        Swal.fire('Prompt Generado', 'Cópialo manualmente y pégalo en tu IA junto con las fotos.', 'info');
                    }
                });
            }

            if (copyPrendaPromptBtn) {
                copyPrendaPromptBtn.addEventListener('click', async () => {
                    try {
                        await navigator.clipboard.writeText(aiPrendaPrompt.value);
                        Swal.fire('¡Copiado!', 'Prompt copiado al portapapeles.', 'success');
                    } catch (err) {
                        Swal.fire('Error', 'No se pudo copiar automáticamente.', 'error');
                    }
                });
            }

            if (aiPrendaResponseTextarea) {
                aiPrendaResponseTextarea.addEventListener('input', processPrendaAIResponse);
            }

            // 3. Enviar todo el lote al backend para guardar cada prenda individualmente
            if (formPrendaIA) {
                formPrendaIA.addEventListener('submit', async (e) => {
                    e.preventDefault();

                    if (archivosLoteIA.length === 0) {
                        Swal.fire('Error', 'Debes seleccionar al menos una imagen.', 'error');
                        return;
                    }

                    const formData = new FormData(formPrendaIA);
                    // Asegurar que las fotos se envíen en el orden exacto de archivosLoteIA
                    formData.delete('fotos[]');
                    archivosLoteIA.forEach(file => {
                        formData.append('fotos[]', file);
                    });

                    Swal.fire({
                        title: `Guardando ${archivosLoteIA.length} prenda(s)...`,
                        text: 'Creando registros individuales en tu clóset.',
                        allowOutsideClick: false,
                        didOpen: () => Swal.showLoading()
                    });

                    try {
                        const res = await fetch('save_prendas_lote_ai.php', {
                            method: 'POST',
                            body: formData
                        });
                        const data = await res.json();
                        Swal.close();

                        if (data.success) {
                            Swal.fire('¡Lote Guardado!', data.message, 'success').then(() => {
                                location.reload();
                            });
                        } else {
                            Swal.fire('Error', data.message || 'No se pudieron guardar las prendas.', 'error');
                        }
                    } catch (error) {
                        Swal.close();
                        console.error('Error guardando lote:', error);
                        Swal.fire('Error de Conexión', 'No se pudo comunicar con el servidor.', 'error');
                    }
                });
            }
        });


        // --- FILTRADO AVANZADO DE OUTFITS POR PRENDAS ---
        function filterPrendasForSearch() {
            const searchTerm = (document.getElementById('searchPrendasFilter')?.value || '').toLowerCase().trim();
            const tipoFilter = document.getElementById('filtroTipoBusquedaModal')?.value || 'todos';
            const vistaFilter = document.getElementById('filtroVistaBusquedaModal')?.value || 'todas';
            const prendaItems = document.querySelectorAll('#listaPrendasBusqueda .prenda-search-item');
            const msgSinResultados = document.getElementById('sinResultadosBusquedaModal');

            let visibles = 0;

            prendaItems.forEach(item => {
                const checkbox = item.querySelector('.checkbox-prenda-busqueda');
                const nombre = item.dataset.nombrePrenda || '';
                const tipo = item.dataset.tipoPrenda || '';
                const color = item.dataset.colorPrenda || '';
                const tela = item.dataset.telaPrenda || '';
                const estado = item.dataset.estadoPrenda || '';

                const fullText = `${nombre} ${tipo} ${color} ${tela}`;
                const matchesText = searchTerm === '' || fullText.includes(searchTerm);
                const matchesTipo = tipoFilter === 'todos' || tipo === tipoFilter;

                let matchesVista = true;
                if (vistaFilter === 'marcadas') {
                    matchesVista = checkbox && checkbox.checked;
                } else if (vistaFilter === 'disponibles') {
                    matchesVista = estado === 'disponible';
                }

                if (matchesText && matchesTipo && matchesVista) {
                    item.style.display = '';
                    visibles++;
                } else {
                    item.style.display = 'none';
                }
            });

            if (msgSinResultados) {
                msgSinResultados.style.display = (visibles === 0) ? 'block' : 'none';
            }
        }

        function actualizarContadorBusquedaModal() {
            const marcadas = document.querySelectorAll('#listaPrendasBusqueda .checkbox-prenda-busqueda:checked').length;
            const badge = document.getElementById('contadorPrendasBusqueda');
            if (badge) {
                badge.textContent = `${marcadas} prenda${marcadas === 1 ? '' : 's'} seleccionada${marcadas === 1 ? '' : 's'}`;
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            const inputSearchModal = document.getElementById('searchPrendasFilter');
            const selectTipoModal = document.getElementById('filtroTipoBusquedaModal');
            const selectVistaModal = document.getElementById('filtroVistaBusquedaModal');
            const btnLimpiarSearchModal = document.getElementById('limpiarFiltroBusquedaModal');
            const btnDesmarcarTodas = document.getElementById('desmarcarTodasBusquedaBtn');

            if (inputSearchModal) inputSearchModal.addEventListener('input', filterPrendasForSearch);
            if (selectTipoModal) selectTipoModal.addEventListener('change', filterPrendasForSearch);
            if (selectVistaModal) selectVistaModal.addEventListener('change', filterPrendasForSearch);

            if (btnLimpiarSearchModal) {
                btnLimpiarSearchModal.addEventListener('click', () => {
                    inputSearchModal.value = '';
                    selectTipoModal.value = 'todos';
                    selectVistaModal.value = 'todas';
                    filterPrendasForSearch();
                });
            }

            if (btnDesmarcarTodas) {
                btnDesmarcarTodas.addEventListener('click', () => {
                    document.querySelectorAll('#listaPrendasBusqueda .checkbox-prenda-busqueda').forEach(cb => {
                        cb.checked = false;
                        const card = cb.closest('.card-check-busqueda');
                        if (card) {
                            card.classList.remove('border-primary', 'bg-primary-subtle');
                            card.classList.add('bg-white');
                        }
                    });
                    actualizarContadorBusquedaModal();
                    filterPrendasForSearch();
                });
            }

            document.querySelectorAll('#listaPrendasBusqueda .checkbox-prenda-busqueda').forEach(cb => {
                cb.addEventListener('change', () => {
                    actualizarContadorBusquedaModal();
                    const card = cb.closest('.card-check-busqueda');
                    if (card) {
                        card.classList.toggle('border-primary', cb.checked);
                        card.classList.toggle('bg-primary-subtle', cb.checked);
                        card.classList.toggle('bg-white', !cb.checked);
                    }
                    if (selectVistaModal && selectVistaModal.value === 'marcadas') {
                        filterPrendasForSearch();
                    }
                });
            });
        });

        // --- BÚSQUEDA AVANZADA DE OUTFITS EN TODA LA BASE DE DATOS ---
        let htmlOutfitsOriginal = null; // Guarda el estado inicial de #outfitsListContainer

        // --- BÚSQUEDA DE OUTFITS POR NOMBRE (GLOBAL EN BD) ---
        function renderizarTarjetasOutfits(outfits) {
            let htmlResultados = '';
            outfits.forEach(outfit => {
                htmlResultados += `
        <div class="col-md-6 mb-3">
            <div class="card outfit-card ${outfit.clase_estado || ''}" data-outfit-id="${outfit.id}" data-prendas='${outfit.data_prendas_json}'>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <h6 class="card-title">
                                <a style="text-decoration: none;" href="detalle_outfit.php?id=${outfit.id}">${htmlspecialchars(outfit.nombre)}</a>
                            </h6>
                            <p class="card-text">
                                <small class="text-muted">${htmlspecialchars(outfit.contexto)} • ${htmlspecialchars(outfit.clima_base)}</small><br>
                                <small>${outfit.total_prendas} prendas</small>
                            </p>
                        </div>
                        <div class="dropdown">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-ellipsis-v"></i>
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item ver-detalles" href="#" data-id="${outfit.id}" data-action="ver"><i class="fas fa-eye me-2"></i>Ver detalles</a></li>
                                <li><a class="dropdown-item usar-outfit" href="#" data-id="${outfit.id}" data-action="usar"><i class="fas fa-play me-2"></i>Usar hoy</a></li>
                                <li><a class="dropdown-item eliminar-outfit" href="#" data-id="${outfit.id}" data-action="eliminar"><i class="fas fa-trash me-2"></i>Eliminar</a></li>
                            </ul>
                        </div>
                    </div>
                    <div class="mt-2">
                        <span class="badge bg-primary">${htmlspecialchars(outfit.contexto)}</span>
                        <span class="badge clima-${htmlspecialchars(outfit.clima_base)}">${htmlspecialchars(outfit.clima_base)}</span>
                    </div>
                </div>
            </div>
        </div>`;
            });
            return htmlResultados;
        }

        let timerBusquedaNombreOutfit = null;

        async function ejecutarBusquedaOutfitPorNombre(termino) {
            const container = document.getElementById('outfitsListContainer');
            const headerDiv = document.getElementById('outfitsListHeader');
            const btnCargarMas = document.getElementById('btnCargarMasOutfits');

            if (termino === '') {
                resetOutfitsView();
                return;
            }

            if (htmlOutfitsOriginal === null) {
                htmlOutfitsOriginal = container.innerHTML;
            }
            if (btnCargarMas) btnCargarMas.style.display = 'none';

            container.innerHTML = `
        <div class="col-12 text-center py-4">
            <div class="spinner-border text-primary" role="status"></div>
            <p class="text-muted mt-2 mb-0">Buscando "${htmlspecialchars(termino)}"...</p>
        </div>`;

            try {
                const formData = new FormData();
                formData.append('termino', termino);

                const response = await fetch('buscar_outfits_por_nombre.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();

                if (data.success) {
                    const total = data.outfits.length;
                    if (headerDiv) {
                        headerDiv.innerHTML = `
                        <div class="rounded-3 d-flex align-items-center justify-content-center text-white" style="width: 38px; height: 38px; background: linear-gradient(135deg, #667eea, #764ba2); flex-shrink: 0;">
                            <i class="fas fa-search"></i>
                        </div>
                        <div>
                            <h4 class="mb-0 fw-bold text-dark fs-5">
                                Resultados: "${htmlspecialchars(termino)}" <span class="badge bg-primary rounded-pill ms-1">${total}</span>
                                <button class="btn btn-sm btn-outline-secondary rounded-pill ms-2" onclick="limpiarYResetearBusquedaOutfits()">
                                    <i class="fas fa-times me-1"></i>Limpiar
                                </button>
                            </h4>
                        </div>`;
                    }

                    if (total === 0) {
                        container.innerHTML = `
                    <div class="col-12">
                        <div class="alert alert-warning text-center mb-0">
                            <i class="fas fa-search me-2"></i>No se encontraron outfits que coincidan con <strong>"${htmlspecialchars(termino)}"</strong>.
                        </div>
                    </div>`;
                    } else {
                        container.innerHTML = renderizarTarjetasOutfits(data.outfits);
                    }
                }
            } catch (error) {
                console.error('Error al buscar outfit por nombre:', error);
            }
        }

        function limpiarYResetearBusquedaOutfits() {
            const input = document.getElementById('buscarOutfitPorNombre');
            const btnLimpiar = document.getElementById('limpiarBusquedaNombreOutfit');
            if (input) input.value = '';
            if (btnLimpiar) btnLimpiar.style.display = 'none';
            resetOutfitsView();
        }

        // Listeners del buscador por nombre (agregar dentro de DOMContentLoaded)
        document.addEventListener('DOMContentLoaded', () => {
            const inputNombreOutfit = document.getElementById('buscarOutfitPorNombre');
            const btnLimpiarNombre = document.getElementById('limpiarBusquedaNombreOutfit');

            if (inputNombreOutfit) {
                inputNombreOutfit.addEventListener('input', function() {
                    const val = this.value.trim();
                    if (btnLimpiarNombre) {
                        btnLimpiarNombre.style.display = val.length > 0 ? 'inline-block' : 'none';
                    }

                    clearTimeout(timerBusquedaNombreOutfit);
                    timerBusquedaNombreOutfit = setTimeout(() => {
                        ejecutarBusquedaOutfitPorNombre(val);
                    }, 300);
                });
            }

            if (btnLimpiarNombre) {
                btnLimpiarNombre.addEventListener('click', limpiarYResetearBusquedaOutfits);
            }
        });

        async function buscarOutfitsAvanzada() {
            const checkboxes = document.querySelectorAll('#listaPrendasBusqueda .checkbox-prenda-busqueda:checked');
            const selectedIds = Array.from(checkboxes).map(cb => cb.value);
            const modo = document.querySelector('input[name="modoFiltroOutfits"]:checked')?.value || 'todas';

            // Cerrar el modal limpiamente
            const searchModalEl = document.getElementById('searchOutfitModal');
            if (searchModalEl) {
                const searchModal = bootstrap.Modal.getOrCreateInstance(searchModalEl);
                searchModal.hide();
            }
            setTimeout(() => {
                document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
                document.body.classList.remove('modal-open');
                document.body.style.removeProperty('overflow');
                document.body.style.removeProperty('padding-right');
            }, 300);

            if (selectedIds.length === 0) {
                resetOutfitsView();
                return;
            }

            const container = document.getElementById('outfitsListContainer');
            const headerDiv = document.getElementById('outfitsListHeader');
            const btnCargarMas = document.getElementById('btnCargarMasOutfits');

            // Guardar respaldo del HTML original antes de reemplazarlo por resultados filtrados
            if (htmlOutfitsOriginal === null) {
                htmlOutfitsOriginal = container.innerHTML;
            }

            if (btnCargarMas) btnCargarMas.style.display = 'none';

            container.innerHTML = `
        <div class="col-12 text-center py-4">
            <div class="spinner-border text-primary" role="status"></div>
            <p class="text-muted mt-2 mb-0">Buscando en todos tus outfits...</p>
        </div>`;

            try {
                const formData = new FormData();
                selectedIds.forEach(id => formData.append('prendas[]', id));
                formData.append('modo', modo);

                const response = await fetch('buscar_outfits_por_prendas.php', {
                    method: 'POST',
                    body: formData
                });
                const data = await response.json();

                const modoTexto = (modo === 'alguna') ? 'al menos 1 prenda' : 'todas las prendas';

                if (data.success) {
                    const encontrados = data.outfits.length;

                    if (headerDiv) {
                        headerDiv.innerHTML = `<h4 class="mb-0">
                    Outfits filtrados (${encontrados} encontrados • ${modoTexto})
                    <button class="btn btn-sm btn-warning ms-2" onclick="resetOutfitsView()">
                        <i class="fas fa-undo me-1"></i>Borrar Filtro
                    </button>
                </h4>`;
                    }

                    if (encontrados === 0) {
                        container.innerHTML = `
                    <div class="col-12" id="noOutfitsFoundMessage">
                        <div class="alert alert-warning text-center" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i> No se encontraron outfits en todo tu clóset que contengan <strong>${modoTexto}</strong> seleccionadas.
                        </div>
                    </div>`;
                        return;
                    }

                    let htmlResultados = '';
                    data.outfits.forEach(outfit => {
                        htmlResultados += `
                <div class="col-md-6 mb-3">
                    <div class="card outfit-card ${outfit.clase_estado || ''}" data-outfit-id="${outfit.id}" data-prendas='${outfit.data_prendas_json}'>
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h6 class="card-title">
                                        <a style="text-decoration: none;" href="detalle_outfit.php?id=${outfit.id}">${htmlspecialchars(outfit.nombre)}</a>
                                    </h6>
                                    <p class="card-text">
                                        <small class="text-muted">${htmlspecialchars(outfit.contexto)} • ${htmlspecialchars(outfit.clima_base)}</small><br>
                                        <small>${outfit.total_prendas} prendas</small>
                                    </p>
                                </div>
                                <div class="dropdown">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fas fa-ellipsis-v"></i>
                                    </button>
                                    <ul class="dropdown-menu">
                                        <li>
                                            <a class="dropdown-item ver-detalles" href="#" data-id="${outfit.id}" data-action="ver">
                                                <i class="fas fa-eye me-2"></i>Ver detalles
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item usar-outfit" href="#" data-id="${outfit.id}" data-action="usar">
                                                <i class="fas fa-play me-2"></i>Usar hoy
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item eliminar-outfit" href="#" data-id="${outfit.id}" data-action="eliminar">
                                                <i class="fas fa-trash me-2"></i>Eliminar
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                            <div class="mt-2">
                                <span class="badge bg-primary">${htmlspecialchars(outfit.contexto)}</span>
                                <span class="badge clima-${htmlspecialchars(outfit.clima_base)}">${htmlspecialchars(outfit.clima_base)}</span>
                            </div>
                        </div>
                    </div>
                </div>`;
                    });

                    container.innerHTML = htmlResultados;
                } else {
                    Swal.fire('Error', data.message || 'No se pudo realizar la búsqueda.', 'error');
                    resetOutfitsView();
                }
            } catch (error) {
                console.error('Error en búsqueda avanzada:', error);
                Swal.fire('Error de conexión', 'No se pudo consultar el servidor.', 'error');
                resetOutfitsView();
            }
        }

        function mostrarOutfitsFiltrados(selectedIds, modo = 'todas') {
            const outfitCards = document.querySelectorAll('#outfitsListContainer .outfit-card');
            const container = document.getElementById('outfitsListContainer');
            let foundCount = 0;

            outfitCards.forEach(card => {
                const outfitPrendasData = card.getAttribute('data-prendas');
                let outfitPrendasIds = [];

                try {
                    const parsed = JSON.parse(outfitPrendasData);
                    outfitPrendasIds = Array.isArray(parsed) ? parsed.map(String) : [];
                } catch (e) {
                    outfitPrendasIds = [];
                }

                // Evaluar según modo seleccionado (TODAS vs ALGUNA)
                const cumpleFiltro = (modo === 'alguna') ?
                    selectedIds.some(id => outfitPrendasIds.includes(id)) :
                    selectedIds.every(id => outfitPrendasIds.includes(id));

                const parentCol = card.closest('.col-md-6');

                if (cumpleFiltro) {
                    if (parentCol) parentCol.style.display = 'block';
                    else card.style.display = 'block';
                    foundCount++;
                } else {
                    if (parentCol) parentCol.style.display = 'none';
                    else card.style.display = 'none';
                }
            });

            const headerDiv = document.getElementById('outfitsListHeader');
            const modoTexto = (modo === 'alguna') ? 'al menos 1 prenda' : 'todas las prendas';
            if (headerDiv) {
                headerDiv.innerHTML = `<h4 class="mb-0">
            Outfits filtrados (${foundCount} encontrados • ${modoTexto})
            <button class="btn btn-sm btn-warning ms-2" onclick="resetOutfitsView()">
                <i class="fas fa-undo me-1"></i>Borrar Filtro
            </button>
        </h4>`;
            }

            let noResultsMessage = document.getElementById('noOutfitsFoundMessage');
            if (foundCount === 0) {
                const alertaHtml = `<div class="alert alert-warning text-center" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i> No se encontraron outfits que contengan <strong>${modoTexto}</strong> seleccionadas.
        </div>`;

                if (!noResultsMessage) {
                    container.insertAdjacentHTML('beforeend', `<div class="col-12" id="noOutfitsFoundMessage">${alertaHtml}</div>`);
                } else {
                    noResultsMessage.innerHTML = alertaHtml;
                    noResultsMessage.style.display = 'block';
                }
            } else if (noResultsMessage) {
                noResultsMessage.style.display = 'none';
            }

            const btnCargarMas = document.getElementById('btnCargarMasOutfits');
            if (btnCargarMas) btnCargarMas.style.display = 'none';
        }

        function resetOutfitsView() {
            const container = document.getElementById('outfitsListContainer');
            const headerDiv = document.getElementById('outfitsListHeader');
            const btnCargarMas = document.getElementById('btnCargarMasOutfits');

            const inputNombre = document.getElementById('buscarOutfitPorNombre');
            const btnLimpiar = document.getElementById('limpiarBusquedaNombreOutfit');
            if (inputNombre) inputNombre.value = '';
            if (btnLimpiar) btnLimpiar.style.display = 'none';

            if (htmlOutfitsOriginal !== null) {
                container.innerHTML = htmlOutfitsOriginal;
                htmlOutfitsOriginal = null;
            }

            if (headerDiv) {
                headerDiv.innerHTML = `
                <div class="rounded-3 d-flex align-items-center justify-content-center text-white" style="width: 38px; height: 38px; background: linear-gradient(135deg, #667eea, #764ba2); flex-shrink: 0;">
                    <i class="fas fa-layer-group"></i>
                </div>
                <div>
                    <h4 class="mb-0 fw-bold text-dark fs-5">Lista de Outfits</h4>
                    <small class="text-muted d-none d-sm-inline">Explora, busca por nombre o filtra por prendas</small>
                </div>`;
            }

            if (btnCargarMas) {
                btnCargarMas.style.display = 'inline-block';
            }
        }
        // --- FIN FILTRADO AVANZADO DE OUTFITS ---




        document.addEventListener('DOMContentLoaded', () => {
            const generarPromptPrendaBtn = document.getElementById('generarPromptPrendaBtn');
            const aiDescriptionSection = document.getElementById('aiDescriptionSection');
            const aiPrendaPrompt = document.getElementById('aiPrendaPrompt');
            const copyPrendaPromptBtn = document.getElementById('copyPrendaPromptBtn');
            const aiPrendaFotoInput = document.getElementById('iaPrendaFoto');
            const guardarPrendaIABtn = document.getElementById('guardarPrendaIABtn');

            generarPromptPrendaBtn.addEventListener('click', async () => {
                const file = aiPrendaFotoInput.files[0];
                if (!file) {
                    Swal.fire('Error', 'Por favor, selecciona una imagen de la prenda primero.', 'error');
                    return;
                }

                const prompt = `Actúa como un experto en moda y un asistente de clóset. Necesito que describas una prenda de ropa basándote en la imagen que te voy a proporcionar. Por favor, sé extremadamente detallado y proporciona las características exactas para catalogarla en mi clóset inteligente.

                Tu respuesta debe ser un objeto JSON estricto con las siguientes propiedades. Si una característica no es clara en la imagen, omítela o usa "N/A" (No Aplicable):

                {
                "nombre": "Nombre descriptivo de la prenda (ej. Camiseta de algodón básica, Jeans ajustados, Chaqueta impermeable)",
                "tipo": "Tipo de prenda (ej. camiseta, camisa, pantalon, short, chaqueta, abrigo, zapatos, sandalias, vestido, accesorio)",
                "color_principal": "Color dominante (ej. Azul oscuro, Blanco, Negro, Naranja Salmón)",
                "tela": "Tipo de tela (ej. algodón, lino, mezclilla, poliéster, lana)",
                "textura": "Textura visual de la tela (ej. liso, rugoso, acanalado, punto)",
                "estampado": "Descripción del estampado (ej. rayas, flores, lunares, liso, gráfico)",
                "clima_apropiado": "Clima principal para usarla (ej. calor, frio, lluvia, todo)",
                "formalidad": "Nivel de formalidad (ej. casual, semi-formal, formal)",
                "comentarios": "Cualquier detalle adicional relevante (ej. 'mancha frontal', 'corte oversized', 'ideal para correr')"
                }
                `;

                aiPrendaPrompt.value = prompt;
                aiDescriptionSection.style.display = 'block';

                aiPrendaPrompt.select();
                aiPrendaPrompt.setSelectionRange(0, 99999);
                try {
                    await navigator.clipboard.writeText(aiPrendaPrompt.value);
                    Swal.fire('¡Prompt Copiado!', 'Ahora, pega este prompt en tu IA y sube la imagen de la prenda.', 'success');
                } catch (err) {
                    console.error('Error al copiar el prompt:', err);
                    Swal.fire('Error', 'No se pudo copiar el prompt automáticamente. Por favor, cópialo manualmente.', 'error');
                }
            });

            copyPrendaPromptBtn.addEventListener('click', async () => {
                aiPrendaPrompt.select();
                aiPrendaPrompt.setSelectionRange(0, 99999);
                try {
                    await navigator.clipboard.writeText(aiPrendaPrompt.value);
                    Swal.fire('¡Copiado!', 'El prompt ha sido copiado al portapapeles.', 'success');
                } catch (err) {
                    console.error('Error al copiar el prompt:', err);
                    Swal.fire('Error', 'No se pudo copiar el prompt automáticamente. Por favor, cópialo manualmente.', 'error');
                }
            });

            if (guardarPrendaIABtn) {
                guardarPrendaIABtn.addEventListener('click', async (e) => {
                    e.preventDefault();

                    const iaPrendaFotoInput = document.getElementById('iaPrendaFotoAutomatica') || document.getElementById('iaPrendaFoto');
                    const fotoFile = iaPrendaFotoInput.files[0];
                    if (!fotoFile) {
                        Swal.fire('Error', 'Debes seleccionar una imagen de la prenda.', 'error');
                        return;
                    }

                    const iaNombre = document.getElementById('iaNombre').value.trim();
                    const iaTipo = document.getElementById('iaTipo').value.trim();
                    if (!iaNombre || !iaTipo) {
                        Swal.fire('Error', 'Los campos "Nombre" y "Tipo" son obligatorios (autocompletados por IA).', 'error');
                        return;
                    }

                    const formData2 = new FormData();
                    formData2.append('foto', fotoFile);
                    formData2.append('nombre', iaNombre);
                    formData2.append('tipo', iaTipo);
                    formData2.append('color_principal_ia', document.getElementById('iaColorPrincipal').value.trim());
                    formData2.append('tela_ia', document.getElementById('iaTela').value.trim());
                    formData2.append('textura_ia', document.getElementById('iaTextura').value.trim());
                    formData2.append('estampado_ia', document.getElementById('iaEstampado').value.trim());
                    formData2.append('clima_apropiado_ia', document.getElementById('iaClimaApropiado').value.trim());
                    formData2.append('formalidad_ia', document.getElementById('iaFormalidad').value.trim());
                    formData2.append('comentarios_ia', document.getElementById('iaComentarios').value.trim());

                    sendPrendaRequest(formData2, 'save_prenda_from_ai.php');
                });
            }
        });

        // --- FILTRADO AVANZADO DE PRENDAS EN CREAR OUTFIT ---
        function filtrarPrendasCrearOutfit() {
            const texto = (document.getElementById('buscarPrendasOutfit')?.value || '').toLowerCase().trim();
            const tipo = document.getElementById('filtroTipoPrendaOutfit')?.value || 'todos';
            const estado = document.getElementById('filtroEstadoPrendaOutfit')?.value || 'todos';
            const items = document.querySelectorAll('#listaPrendasOutfit .prenda-outfit-item');
            const msgSinResultados = document.getElementById('sinResultadosPrendasOutfit');

            let visibles = 0;

            items.forEach(item => {
                const checkbox = item.querySelector('.checkbox-prenda-outfit');
                const nombre = item.dataset.nombrePrenda || '';
                const itemTipo = item.dataset.tipoPrenda || '';
                const color = item.dataset.colorPrenda || '';
                const tela = item.dataset.telaPrenda || '';
                const itemEstado = item.dataset.estadoPrenda || '';

                const textoCompleto = `${nombre} ${itemTipo} ${color} ${tela}`;
                const coincideTexto = texto === '' || textoCompleto.includes(texto);
                const coincideTipo = tipo === 'todos' || itemTipo === tipo;

                let coincideEstado = true;
                if (estado === 'disponible') {
                    coincideEstado = (itemEstado === 'disponible');
                } else if (estado === 'seleccionadas') {
                    coincideEstado = checkbox && checkbox.checked;
                }

                if (coincideTexto && coincideTipo && coincideEstado) {
                    item.classList.remove('d-none');
                    item.classList.add('d-flex');
                    visibles++;
                } else {
                    item.classList.remove('d-flex');
                    item.classList.add('d-none');
                }
            });

            if (msgSinResultados) {
                msgSinResultados.style.display = (visibles === 0) ? 'block' : 'none';
            }
        }

        function actualizarContadorPrendasOutfit() {
            const totalMarcadas = document.querySelectorAll('#listaPrendasOutfit .checkbox-prenda-outfit:checked').length;
            const badge = document.getElementById('contadorPrendasOutfit');
            if (badge) {
                badge.textContent = `${totalMarcadas} seleccionada${totalMarcadas === 1 ? '' : 's'}`;
            }
        }

        // Listeners del filtro de Crear Outfit
        const inputBuscarOutfit = document.getElementById('buscarPrendasOutfit');
        const selectTipoOutfit = document.getElementById('filtroTipoPrendaOutfit');
        const selectEstadoOutfit = document.getElementById('filtroEstadoPrendaOutfit');
        const btnLimpiarOutfit = document.getElementById('limpiarFiltroPrendasOutfit');

        if (inputBuscarOutfit) inputBuscarOutfit.addEventListener('input', filtrarPrendasCrearOutfit);
        if (selectTipoOutfit) selectTipoOutfit.addEventListener('change', filtrarPrendasCrearOutfit);
        if (selectEstadoOutfit) selectEstadoOutfit.addEventListener('change', filtrarPrendasCrearOutfit);

        if (btnLimpiarOutfit) {
            btnLimpiarOutfit.addEventListener('click', () => {
                inputBuscarOutfit.value = '';
                selectTipoOutfit.value = 'todos';
                selectEstadoOutfit.value = 'disponible';
                filtrarPrendasCrearOutfit();
            });
        }

        document.querySelectorAll('#listaPrendasOutfit .checkbox-prenda-outfit').forEach(cb => {
            cb.addEventListener('change', () => {
                actualizarContadorPrendasOutfit();
                // Resaltar visualmente la tarjeta marcada
                const cardItem = cb.closest('.prenda-outfit-item');
                if (cardItem) {
                    cardItem.classList.toggle('border-primary', cb.checked);
                    cardItem.classList.toggle('bg-primary-subtle', cb.checked);
                    cardItem.classList.toggle('bg-white', !cb.checked);
                }
                if (selectEstadoOutfit && selectEstadoOutfit.value === 'seleccionadas') {
                    filtrarPrendasCrearOutfit();
                }
            });
        });

        // Ejecutar filtro inicial al cargar (muestra 'disponible' por defecto)
        filtrarPrendasCrearOutfit();
        // --- FIN FILTRADO AVANZADO ---

        function toggleOutfitForm() {
            const formContainer = document.getElementById('outfitFormContainer');
            const toggleBtn = document.getElementById('toggleOutfitFormBtn');

            if (formContainer.style.display === 'none') {
                formContainer.style.display = 'block';
                toggleBtn.innerHTML = '<i class="fas fa-eye-slash me-2"></i>Ocultar Formulario';
            } else {
                formContainer.style.display = 'none';
                toggleBtn.innerHTML = '<i class="fas fa-eye me-2"></i>Mostrar Formulario';
            }
        }
    </script>
</body>

</html>