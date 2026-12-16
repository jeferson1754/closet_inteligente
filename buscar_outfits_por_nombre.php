<?php
include_once 'bd.php';

header('Content-Type: application/json');

$response = ['success' => false, 'outfits' => [], 'message' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $termino = trim($_POST['termino'] ?? '');

    if ($termino === '') {
        $response['message'] = 'Término de búsqueda vacío.';
        echo json_encode($response);
        exit;
    }

    $like = '%' . $termino . '%';

    $sql = "
        SELECT 
            o.id,
            o.nombre,
            o.contexto,
            o.clima_base,
            o.fecha_ultimo_uso_outfit,
            COUNT(DISTINCT op.prenda_id) AS total_prendas,
            GROUP_CONCAT(DISTINCT op.prenda_id) AS prendas_ids
        FROM outfits o
        LEFT JOIN outfit_prendas op ON o.id = op.outfit_id
        WHERE o.nombre LIKE ? OR o.contexto LIKE ? OR o.comentarios LIKE ?
        GROUP BY o.id, o.nombre, o.contexto, o.clima_base, o.fecha_ultimo_uso_outfit
        ORDER BY 
            o.fecha_ultimo_uso_outfit IS NULL DESC,
            o.fecha_ultimo_uso_outfit DESC,
            o.id DESC
    ";

    if ($stmt = $mysqli_obj->prepare($sql)) {
        $stmt->bind_param('sss', $like, $like, $like);
        $stmt->execute();
        $result = $stmt->get_result();

        $outfits = [];
        while ($row = $result->fetch_assoc()) {
            $ids_arr = $row['prendas_ids'] ? explode(',', $row['prendas_ids']) : [];
            $row['data_prendas_json'] = json_encode($ids_arr);
            $row['clase_estado'] = empty($row['fecha_ultimo_uso_outfit']) ? 'outfit-nuevo' : '';
            $outfits[] = $row;
        }

        $stmt->close();
        $response['success'] = true;
        $response['outfits'] = $outfits;
    } else {
        $response['message'] = 'Error en la consulta: ' . $mysqli_obj->error;
    }
} else {
    $response['message'] = 'Método no permitido.';
}

echo json_encode($response);
