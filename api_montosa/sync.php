<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }
header("Content-Type: application/json; charset=UTF-8");

require_once "conexion.php";

// Consulta GET: enviar catálogo actualizado de refacciones a la App Móvil
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $accionGet = $_GET['accion'] ?? '';
    if ($accionGet === 'catalogo_refacciones') {
        $sqlCat = "SELECT id_refaccion, codigo_pieza, nombre_pieza, unidad_medida, familia, cantidad_disponible, stock_minimo 
                   FROM cat_refacciones 
                   ORDER BY (cantidad_disponible > 0) DESC, cantidad_disponible DESC, nombre_pieza ASC";
        $resCat = $conn->query($sqlCat);
        $items = [];
        if ($resCat && $resCat->num_rows > 0) {
            while ($row = $resCat->fetch_assoc()) {
                $row['id_refaccion'] = intval($row['id_refaccion']);
                $row['cantidad_disponible'] = intval($row['cantidad_disponible']);
                $row['stock_minimo'] = intval($row['stock_minimo']);
                $row['unidad_medida'] = $row['unidad_medida'] ?: 'Piezas';
                $row['familia'] = $row['familia'] ?: 'GENERAL';
                $items[] = $row;
            }
        }
        echo json_encode(["status" => "success", "refacciones" => $items]);
        $conn->close();
        exit();
    }

    echo json_encode(["status" => "error", "message" => "Parámetro GET no válido."]);
    $conn->close();
    exit();
}

$json = file_get_contents("php://input");
$datos = json_decode($json, true);

if (!$datos) {
    echo json_encode([
        "status" => "error",
        "message" => "No se recibieron datos o el formato JSON es incorrecto."
    ]);
    exit();
}

$accion = isset($datos['accion']) ? $datos['accion'] : 'equipo';

if ($accion == 'vale_refaccion') {
    $folio_vale      = isset($datos['folio_vale']) ? strtoupper(trim($conn->real_escape_string($datos['folio_vale']))) : '';
    $solicitante     = isset($datos['solicitante']) ? trim($conn->real_escape_string($datos['solicitante'])) : '';
    $rol_solicitante = isset($datos['rol_solicitante']) ? trim($conn->real_escape_string($datos['rol_solicitante'])) : 'Técnico Taller';
    $serie_enfriador = isset($datos['serie_enfriador']) ? strtoupper(trim($conn->real_escape_string($datos['serie_enfriador']))) : '';
    $observaciones   = isset($datos['observaciones']) ? trim($conn->real_escape_string($datos['observaciones'])) : '';

    // Soporta arreglo 'items' (múltiples refacciones en un mismo folio) o una sola pieza (retrocompatibilidad)
    $partidas = [];
    if (isset($datos['items']) && is_array($datos['items']) && count($datos['items']) > 0) {
        foreach ($datos['items'] as $it) {
            $idR = intval($it['id_refaccion'] ?? 0);
            $cant = intval($it['cantidad'] ?? 0);
            if ($idR > 0 && $cant > 0) {
                $partidas[] = ['id_refaccion' => $idR, 'cantidad' => $cant];
            }
        }
    } else {
        $id_refaccion = isset($datos['id_refaccion']) ? intval($datos['id_refaccion']) : 0;
        $cantidad     = isset($datos['cantidad']) ? intval($datos['cantidad']) : 0;
        if ($id_refaccion > 0 && $cantidad > 0) {
            $partidas[] = ['id_refaccion' => $id_refaccion, 'cantidad' => $cantidad];
        }
    }

    if (empty($partidas) || empty($solicitante)) {
        echo json_encode(["status" => "error", "message" => "Faltan datos obligatorios o refacciones en el vale."]);
        $conn->close();
        exit();
    }

    // 1. Validar que TODAS las piezas solicitadas tengan stock disponible antes de descontar
    foreach ($partidas as $p) {
        $idR = $p['id_refaccion'];
        $cant = $p['cantidad'];
        $resStock = $conn->query("SELECT codigo_pieza, nombre_pieza, cantidad_disponible FROM cat_refacciones WHERE id_refaccion = $idR LIMIT 1");
        if (!$resStock || $resStock->num_rows === 0) {
            echo json_encode(["status" => "error", "message" => "Una de las refacciones seleccionadas (ID $idR) no existe en el catálogo."]);
            $conn->close();
            exit();
        }
        $infoP = $resStock->fetch_assoc();
        $dispActual = intval($infoP['cantidad_disponible']);
        if ($dispActual < $cant) {
            echo json_encode([
                "status" => "error",
                "message" => "Stock insuficiente para {$infoP['codigo_pieza']} - {$infoP['nombre_pieza']} (disponibles: $dispActual, solicitadas: $cant)."
            ]);
            $conn->close();
            exit();
        }
    }

    // 2. Descontar stock y registrar cada partida bajo el mismo folio de vale
    $conn->begin_transaction();
    try {
        foreach ($partidas as $p) {
            $idR = $p['id_refaccion'];
            $cant = $p['cantidad'];
            $sqlDesc = "UPDATE cat_refacciones SET cantidad_disponible = cantidad_disponible - $cant WHERE id_refaccion = $idR";
            $sqlVale = "INSERT INTO vales_refacciones 
                        (tipo_movimiento, folio_vale, id_refaccion, cantidad, solicitante, rol_solicitante, serie_enfriador, observaciones) 
                        VALUES 
                        ('SALIDA_VALE', '$folio_vale', $idR, $cant, '$solicitante', '$rol_solicitante', '$serie_enfriador', '$observaciones')";
            if (!$conn->query($sqlDesc) || !$conn->query($sqlVale)) {
                throw new Exception($conn->error);
            }
        }
        $conn->commit();
        echo json_encode([
            "status" => "success",
            "message" => "Vale registrado (" . count($partidas) . " partida(s)) y descontado del inventario."
        ]);
    } catch (Exception $e) {
        $conn->rollback();
        echo json_encode(["status" => "error", "message" => "Error al guardar vale: " . $e->getMessage()]);
    }

} elseif ($accion == 'bitacora') {
    $tipo_movimiento = isset($datos['tipo_movimiento']) ? strtoupper(trim($conn->real_escape_string($datos['tipo_movimiento']))) : 'ENTRADA';
    $numero_serie    = isset($datos['numero_serie']) ? trim($conn->real_escape_string($datos['numero_serie'])) : '';
    $modelo          = isset($datos['modelo']) ? trim($conn->real_escape_string($datos['modelo'])) : '';
    $cliente_id      = isset($datos['cliente_id']) ? trim($conn->real_escape_string($datos['cliente_id'])) : '';
    $origen_destino  = isset($datos['origen_destino']) ? trim($conn->real_escape_string($datos['origen_destino'])) : '';
    $responsable_raw = isset($datos['responsable_traslado']) ? $datos['responsable_traslado'] : (isset($datos['responsable']) ? $datos['responsable'] : '');
    $responsable     = trim($conn->real_escape_string($responsable_raw));
    $observaciones   = isset($datos['observaciones']) ? trim($conn->real_escape_string($datos['observaciones'])) : '';
    $id_usuario      = isset($datos['id_usuario_tecnico']) ? intval($datos['id_usuario_tecnico']) : NULL;

    if (empty($numero_serie)) {
        echo json_encode(["status" => "error", "message" => "El número de serie es obligatorio para la bitácora."]);
        exit();
    }

    $sqlBit = "INSERT INTO bitacora_movimientos 
               (tipo_movimiento, numero_serie, modelo, cliente_id, origen_destino, responsable_traslado, observaciones, id_usuario_tecnico, fecha_movimiento) 
               VALUES 
               ('$tipo_movimiento', '$numero_serie', '$modelo', '$cliente_id', '$origen_destino', '$responsable', '$observaciones', " . ($id_usuario ? $id_usuario : "NULL") . ", NOW())";

    if ($conn->query($sqlBit)) {
        echo json_encode(["status" => "success", "message" => "Movimiento guardado exitosamente en la bitácora."]);
    } else {
        echo json_encode(["status" => "error", "message" => "Error al registrar en bitácora: " . $conn->error]);
    }

} else {
    $id_equipo_req  = isset($datos['id_equipo']) ? intval($datos['id_equipo']) : 0;
    $serie_anterior = isset($datos['serie_anterior']) ? trim($conn->real_escape_string($datos['serie_anterior'])) : '';
    $numero_serie   = isset($datos['numero_serie']) ? trim($conn->real_escape_string($datos['numero_serie'])) : '';
    $modelo         = isset($datos['modelo']) ? trim($conn->real_escape_string($datos['modelo'])) : '';
    $compania       = isset($datos['compania']) ? trim($conn->real_escape_string($datos['compania'])) : '';
    $id_estatus     = isset($datos['id_estatus']) ? intval($datos['id_estatus']) : 1;
    $revisado       = isset($datos['revisado']) ? intval($datos['revisado']) : 0;
    $fecha_equipos  = !empty($datos['fecha_equipos']) ? $conn->real_escape_string($datos['fecha_equipos']) : date('Y-m-d');
    $observaciones  = isset($datos['observaciones_tecnicas']) ? trim($conn->real_escape_string($datos['observaciones_tecnicas'])) : '';
    $registrado_por = isset($datos['registrado_por']) ? trim($conn->real_escape_string($datos['registrado_por'])) : 'Sin especificar';

    // Recibir arreglo de múltiples fotos (máximo 5) con retrocompatibilidad de 1 foto
    $fotos_lista = [];
    if (isset($datos['fotos_evidencia']) && is_array($datos['fotos_evidencia'])) {
        foreach (array_slice($datos['fotos_evidencia'], 0, 5) as $f) {
            if (!empty(trim($f))) {
                $fotos_lista[] = trim($f);
            }
        }
    } elseif (!empty($datos['foto_evidencia'])) {
        $fotos_lista[] = trim($datos['foto_evidencia']);
    }

    $foto_principal_escaped = !empty($fotos_lista[0]) ? $conn->real_escape_string($fotos_lista[0]) : '';

    $ubicaciones_validas = ['Córdoba', 'Orizaba', 'Mega'];
    $ubicacion_raw = isset($datos['ubicacion']) ? trim($datos['ubicacion']) : 'Orizaba';
    $ubicacion = in_array($ubicacion_raw, $ubicaciones_validas) ? $conn->real_escape_string($ubicacion_raw) : 'Orizaba';

    if (empty($numero_serie)) {
        echo json_encode(["status" => "error", "message" => "El número de serie es obligatorio."]);
        exit();
    }

    // Buscar el equipo por ID, por serie anterior (si se corrigió error de dedo) o por serie actual
    $id_equipo = 0;
    if ($id_equipo_req > 0) {
        $resId = $conn->query("SELECT id_equipo FROM equipos WHERE id_equipo = $id_equipo_req LIMIT 1");
        if ($resId && $resId->num_rows > 0) $id_equipo = $id_equipo_req;
    }
    if ($id_equipo === 0 && !empty($serie_anterior)) {
        $resAnt = $conn->query("SELECT id_equipo FROM equipos WHERE numero_serie = '$serie_anterior' LIMIT 1");
        if ($resAnt && $resAnt->num_rows > 0) $id_equipo = intval($resAnt->fetch_assoc()['id_equipo']);
    }
    if ($id_equipo === 0) {
        $checkRes = $conn->query("SELECT id_equipo FROM equipos WHERE numero_serie = '$numero_serie' LIMIT 1");
        if ($checkRes && $checkRes->num_rows > 0) $id_equipo = intval($checkRes->fetch_assoc()['id_equipo']);
    }

    if ($id_equipo > 0) {
        $campo_foto = !empty($foto_principal_escaped) ? ", foto_evidencia = '$foto_principal_escaped'" : "";

        $sql = "UPDATE equipos SET 
                    numero_serie = '$numero_serie',
                    modelo = '$modelo',
                    compania = '$compania',
                    ubicacion = '$ubicacion',
                    registrado_por = '$registrado_por',
                    id_estatus = $id_estatus,
                    revisado = $revisado,
                    fecha_equipos = '$fecha_equipos',
                    observaciones_tecnicas = '$observaciones',
                    fecha_ultima_modificacion = NOW()
                    $campo_foto
                WHERE id_equipo = $id_equipo";

        if ($conn->query($sql)) {
            if (!empty($fotos_lista)) {
                $conn->query("DELETE FROM fotos_equipo WHERE id_equipo = $id_equipo");
                foreach ($fotos_lista as $foto_b64) {
                    $foto_esc = $conn->real_escape_string($foto_b64);
                    $conn->query("INSERT INTO fotos_equipo (id_equipo, ruta_imagen) VALUES ($id_equipo, '$foto_esc')");
                }
            }
            echo json_encode(["status" => "success", "message" => "Equipo actualizado correctamente.", "tipo" => "UPDATE", "id_equipo" => $id_equipo]);
        } else {
            echo json_encode(["status" => "error", "message" => "Error al actualizar: " . $conn->error]);
        }
    } else {
        $valor_foto = !empty($foto_principal_escaped) ? "'$foto_principal_escaped'" : "NULL";

        $sql = "INSERT INTO equipos (numero_serie, modelo, compania, ubicacion, registrado_por, id_estatus, revisado, fecha_equipos, observaciones_tecnicas, foto_evidencia, fecha_registro, fecha_ultima_modificacion) 
                VALUES ('$numero_serie', '$modelo', '$compania', '$ubicacion', '$registrado_por', $id_estatus, $revisado, '$fecha_equipos', '$observaciones', $valor_foto, NOW(), NOW())";

        if ($conn->query($sql)) {
            $id_equipo = intval($conn->insert_id);
            if (!empty($fotos_lista) && $id_equipo > 0) {
                foreach ($fotos_lista as $foto_b64) {
                    $foto_esc = $conn->real_escape_string($foto_b64);
                    $conn->query("INSERT INTO fotos_equipo (id_equipo, ruta_imagen) VALUES ($id_equipo, '$foto_esc')");
                }
            }
            echo json_encode(["status" => "success", "message" => "Equipo registrado exitosamente.", "tipo" => "INSERT", "id_equipo" => $id_equipo]);
        } else {
            echo json_encode(["status" => "error", "message" => "Error al insertar: " . $conn->error]);
        }
    }
}

$conn->close();
?>