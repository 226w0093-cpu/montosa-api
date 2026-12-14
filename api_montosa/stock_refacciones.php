<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit();
}

require_once "conexion.php";
$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Jefe Administrativo Servir';

// Procesar acciones del formulario administrativo (Alta, Sumar/Editar Stock, Vale manual)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $accion = $_POST['accion'] ?? '';

    // 1. Alta de nueva refacción en catálogo
    if ($accion === 'alta_pieza') {
        $codigo   = strtoupper(trim($conn->real_escape_string($_POST['codigo_pieza'] ?? '')));
        $nombre   = trim($conn->real_escape_string($_POST['nombre_pieza'] ?? ''));
        $unidad   = trim($conn->real_escape_string($_POST['unidad_medida'] ?? 'Piezas'));
        $precio   = max(0, floatval($_POST['precio_unitario'] ?? 0));
        $familia  = strtoupper(trim($conn->real_escape_string($_POST['familia'] ?? 'GENERAL')));
        $cantidad = max(0, intval($_POST['cantidad_inicial'] ?? 0));
        $minimo   = max(0, intval($_POST['stock_minimo'] ?? 2));

        if (!empty($codigo) && !empty($nombre)) {
            $sqlAlta = "INSERT INTO cat_refacciones (codigo_pieza, nombre_pieza, unidad_medida, precio_unitario, familia, cantidad_disponible, stock_minimo) 
                        VALUES ('$codigo', '$nombre', '$unidad', $precio, '$familia', $cantidad, $minimo)";
            if ($conn->query($sqlAlta)) {
                $idRef = intval($conn->insert_id);
                if ($cantidad > 0 && $idRef > 0) {
                    $userEsc = $conn->real_escape_string($nombreUsuario);
                    $conn->query("INSERT INTO vales_refacciones (tipo_movimiento, folio_vale, id_refaccion, cantidad, solicitante, rol_solicitante, observaciones) 
                                  VALUES ('ENTRADA_STOCK', 'ALTA-INICIAL', $idRef, $cantidad, '$userEsc', 'Administrativo', 'Inventario inicial al dar de alta la pieza')");
                }
                header("Location: stock_refacciones.php?msg=alta_ok");
                exit();
            } else {
                header("Location: stock_refacciones.php?msg=duplicado");
                exit();
            }
        }
    }

    // 2. Sumar nuevas piezas o editar cantidad/datos/precio de una refacción existente
    if ($accion === 'actualizar_stock') {
        $idRef         = intval($_POST['id_refaccion'] ?? 0);
        $tipoAjuste    = $_POST['tipo_ajuste'] ?? 'sumar';
        $cantidadInput = max(0, intval($_POST['cantidad_ajuste'] ?? 0));
        $nombreEdit    = trim($conn->real_escape_string($_POST['nombre_pieza'] ?? ''));
        $unidadEdit    = trim($conn->real_escape_string($_POST['unidad_medida'] ?? 'Piezas'));
        $precioEdit    = max(0, floatval($_POST['precio_unitario'] ?? 0));
        $familiaEdit   = strtoupper(trim($conn->real_escape_string($_POST['familia'] ?? 'GENERAL')));
        $minimoEdit    = max(0, intval($_POST['stock_minimo'] ?? 2));
        $motivo        = trim($conn->real_escape_string($_POST['observaciones'] ?? ''));

        if ($idRef > 0 && !empty($nombreEdit)) {
            $resActual = $conn->query("SELECT cantidad_disponible FROM cat_refacciones WHERE id_refaccion = $idRef LIMIT 1");
            if ($resActual && $rowAct = $resActual->fetch_assoc()) {
                $stockAnterior = intval($rowAct['cantidad_disponible']);
                $userEsc = $conn->real_escape_string($nombreUsuario);

                if ($tipoAjuste === 'sumar') {
                    $nuevoStock = $stockAnterior + $cantidadInput;
                    $conn->query("UPDATE cat_refacciones 
                                  SET nombre_pieza = '$nombreEdit', unidad_medida = '$unidadEdit', precio_unitario = $precioEdit, familia = '$familiaEdit', cantidad_disponible = $nuevoStock, stock_minimo = $minimoEdit 
                                  WHERE id_refaccion = $idRef");
                    if ($cantidadInput > 0) {
                        $obsFinal = !empty($motivo) ? $motivo : 'Ingreso de piezas nuevas a almacén';
                        $conn->query("INSERT INTO vales_refacciones (tipo_movimiento, folio_vale, id_refaccion, cantidad, solicitante, rol_solicitante, observaciones) 
                                      VALUES ('ENTRADA_STOCK', 'REABASTO', $idRef, $cantidadInput, '$userEsc', 'Administrativo', '$obsFinal')");
                    }
                } else {
                    $nuevoStock = $cantidadInput;
                    $conn->query("UPDATE cat_refacciones 
                                  SET nombre_pieza = '$nombreEdit', unidad_medida = '$unidadEdit', precio_unitario = $precioEdit, familia = '$familiaEdit', cantidad_disponible = $nuevoStock, stock_minimo = $minimoEdit 
                                  WHERE id_refaccion = $idRef");
                    $obsFinal = !empty($motivo) ? $motivo : "Ajuste manual de inventario (antes: $stockAnterior, ahora: $nuevoStock)";
                    $conn->query("INSERT INTO vales_refacciones (tipo_movimiento, folio_vale, id_refaccion, cantidad, solicitante, rol_solicitante, observaciones) 
                                  VALUES ('AJUSTE', 'AJUSTE-FISICO', $idRef, $nuevoStock, '$userEsc', 'Administrativo', '$obsFinal')");
                }
                header("Location: stock_refacciones.php?msg=stock_ok");
                exit();
            }
        }
    }

    // 3. Registrar salida por vale desde la web (soporta múltiples refacciones bajo un mismo folio)
    if ($accion === 'registrar_vale_web') {
        $folio       = strtoupper(trim($conn->real_escape_string($_POST['folio_vale'] ?? '')));
        $solicitante = trim($conn->real_escape_string($_POST['solicitante'] ?? ''));
        $rol         = 'Administrativo';
        $serieEq     = strtoupper(trim($conn->real_escape_string($_POST['serie_enfriador'] ?? '')));
        $obs         = trim($conn->real_escape_string($_POST['observaciones'] ?? ''));

        $partidas = [];
        $itemsJson = $_POST['items_vale_json'] ?? '';
        if (!empty($itemsJson)) {
            $decoded = json_decode($itemsJson, true);
            if (is_array($decoded)) {
                foreach ($decoded as $it) {
                    $idR = intval($it['id_refaccion'] ?? 0);
                    $cant = intval($it['cantidad'] ?? 0);
                    if ($idR > 0 && $cant > 0) {
                        $partidas[] = ['id_refaccion' => $idR, 'cantidad' => $cant];
                    }
                }
            }
        }

        if (!empty($partidas) && !empty($solicitante)) {
            $stockOk = true;
            foreach ($partidas as $p) {
                $idR = $p['id_refaccion'];
                $cant = $p['cantidad'];
                $resStock = $conn->query("SELECT cantidad_disponible FROM cat_refacciones WHERE id_refaccion = $idR LIMIT 1");
                if (!$resStock || !($rowS = $resStock->fetch_assoc()) || intval($rowS['cantidad_disponible']) < $cant) {
                    $stockOk = false;
                    break;
                }
            }

            if ($stockOk) {
                $conn->begin_transaction();
                try {
                    foreach ($partidas as $p) {
                        $idR = $p['id_refaccion'];
                        $cant = $p['cantidad'];
                        $conn->query("UPDATE cat_refacciones SET cantidad_disponible = cantidad_disponible - $cant WHERE id_refaccion = $idR");
                        $conn->query("INSERT INTO vales_refacciones (tipo_movimiento, folio_vale, id_refaccion, cantidad, solicitante, rol_solicitante, serie_enfriador, observaciones) 
                                      VALUES ('SALIDA_VALE', '$folio', $idR, $cant, '$solicitante', '$rol', '$serieEq', '$obs')");
                    }
                    $conn->commit();
                    header("Location: stock_refacciones.php?msg=vale_ok");
                    exit();
                } catch (Exception $e) {
                    $conn->rollback();
                    header("Location: stock_refacciones.php?msg=sin_stock");
                    exit();
                }
            } else {
                header("Location: stock_refacciones.php?msg=sin_stock");
                exit();
            }
        }
    }
}

// Consultas para tarjetas de resumen
$totalCodigos = 0;
$codigosConStock = 0;
$totalPiezasDisp = 0;
$valesHoy = 0;

$resResumen = $conn->query("SELECT COUNT(*) AS codigos, 
                                   COALESCE(SUM(CASE WHEN cantidad_disponible > 0 THEN 1 ELSE 0 END), 0) AS con_stock,
                                   COALESCE(SUM(cantidad_disponible), 0) AS piezas
                            FROM cat_refacciones");
if ($resResumen && $r = $resResumen->fetch_assoc()) {
    $totalCodigos = (int)$r['codigos'];
    $codigosConStock = (int)$r['con_stock'];
    $totalPiezasDisp = (int)$r['piezas'];
}

$resValesHoy = $conn->query("SELECT COALESCE(SUM(cantidad), 0) AS sacadas FROM vales_refacciones WHERE tipo_movimiento = 'SALIDA_VALE' AND DATE(fecha_movimiento) = CURDATE()");
if ($resValesHoy && $rv = $resValesHoy->fetch_assoc()) {
    $valesHoy = (int)$rv['sacadas'];
}

// Obtener familias distintas para el filtro desplegable
$familiasUnicas = [];
$resFam = $conn->query("SELECT DISTINCT COALESCE(NULLIF(TRIM(familia), ''), 'GENERAL') AS fam FROM cat_refacciones ORDER BY fam ASC");
if ($resFam && $resFam->num_rows > 0) {
    while ($rf = $resFam->fetch_assoc()) {
        $familiasUnicas[] = $rf['fam'];
    }
}

// Listado de catálogo de refacciones
$resCatalogo = $conn->query("SELECT * FROM cat_refacciones ORDER BY (cantidad_disponible > 0) DESC, cantidad_disponible DESC, nombre_pieza ASC");
$listaCatalogo = [];
$catalogoJsonArr = [];
if ($resCatalogo && $resCatalogo->num_rows > 0) {
    while ($item = $resCatalogo->fetch_assoc()) {
        $listaCatalogo[] = $item;
        $catalogoJsonArr[] = [
            'id'      => (int)$item['id_refaccion'],
            'codigo'  => $item['codigo_pieza'],
            'nombre'  => $item['nombre_pieza'],
            'familia' => !empty(trim($item['familia'] ?? '')) ? strtoupper(trim($item['familia'])) : 'GENERAL',
            'unidad'  => !empty(trim($item['unidad_medida'] ?? '')) ? trim($item['unidad_medida']) : 'Piezas',
            'disp'    => (int)$item['cantidad_disponible']
        ];
    }
}

// Historial de movimientos / vales
$sqlMovs = "SELECT v.*, c.codigo_pieza, c.nombre_pieza, COALESCE(c.unidad_medida, 'Piezas') AS unidad_medida
            FROM vales_refacciones v
            INNER JOIN cat_refacciones c ON v.id_refaccion = c.id_refaccion
            ORDER BY v.fecha_movimiento DESC LIMIT 100";
$resMovs = $conn->query($sqlMovs);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Montosa - Inventario Stock de Refacciones</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --montosa-rojo: #C8102E;
            --montosa-rojo-oscuro: #9B0920;
            --montosa-gris-fondo: #F8F9FA;
        }
        body {
            background-color: var(--montosa-gris-fondo);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .navbar-montosa {
            background-color: var(--montosa-rojo);
            box-shadow: 0 2px 10px rgba(0,0,0,0.15);
        }
        .card-counter {
            border-radius: 8px;
            border: none;
            border-top: 4px solid var(--montosa-rojo);
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .btn-montosa-danger {
            background-color: var(--montosa-rojo);
            color: white;
            border: none;
        }
        .btn-montosa-danger:hover {
            background-color: var(--montosa-rojo-oscuro);
            color: white;
        }
        .text-montosa { color: var(--montosa-rojo); }
        .autocomplete-list {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            z-index: 1060;
            max-height: 240px;
            overflow-y: auto;
            background: #fff;
            border: 1px solid #ced4da;
            border-top: none;
            border-radius: 0 0 8px 8px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.15);
        }
        .autocomplete-item {
            padding: 9px 12px;
            cursor: pointer;
            border-bottom: 1px solid #f1f3f5;
        }
        .autocomplete-item:hover {
            background-color: #fff5f5;
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark navbar-montosa mb-4 px-4 py-2">
        <div class="container-fluid">
            <a class="navbar-brand d-flex align-items-center bg-white px-3 py-1 rounded-3 shadow-sm" href="menu.php">
                <img src="img/logo_montosa.png" alt="Montosa Logo" height="38" class="me-2" onerror="this.style.display='none'">
                <span class="text-dark fw-bold border-start border-2 border-danger ps-2 ms-1" style="font-size: 0.85rem;">
                    ALMACÉN DE REFACCIONES
                </span>
            </a>
            <div class="ms-auto d-flex flex-wrap align-items-center gap-2">
                <span class="text-white me-2 d-none d-lg-inline fw-semibold">
                    <i class="bi bi-person-badge-fill me-1"></i> <?php echo htmlspecialchars($nombreUsuario); ?>
                </span>
                <a href="menu.php" class="btn btn-outline-light btn-sm fw-bold px-3">
                    <i class="bi bi-grid-fill me-1"></i> Menú
                </a>
                <a href="dashboard.php" class="btn btn-light btn-sm fw-bold text-danger px-3">
                    <i class="bi bi-snow2 me-1"></i> Ir a Taller
                </a>
                <a href="logout.php" class="btn btn-outline-light btn-sm fw-bold px-3" title="Cerrar Sesión">
                    <i class="bi bi-box-arrow-right"></i> Salir
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4">

        <!-- Alertas de estado -->
        <?php if (isset($_GET['msg'])): ?>
            <?php if ($_GET['msg'] === 'alta_ok'): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm">
                    <i class="bi bi-check-circle-fill me-2"></i> <strong>¡Refacción agregada!</strong> El código de pieza ya está disponible en almacén y en la App de los técnicos.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif ($_GET['msg'] === 'stock_ok'): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm">
                    <i class="bi bi-check-circle-fill me-2"></i> <strong>¡Catálogo actualizado!</strong> Las existencias y el precio se guardaron correctamente.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif ($_GET['msg'] === 'vale_ok'): ?>
                <div class="alert alert-success alert-dismissible fade show shadow-sm">
                    <i class="bi bi-check-circle-fill me-2"></i> <strong>¡Vale registrado!</strong> Se descontaron todas las refacciones del stock de almacén.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif ($_GET['msg'] === 'duplicado'): ?>
                <div class="alert alert-danger alert-dismissible fade show shadow-sm">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> Ese código/número de serie de refacción ya existe en el catálogo. Usa el botón <strong>Sumar / Editar</strong> en la tabla.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php elseif ($_GET['msg'] === 'sin_stock'): ?>
                <div class="alert alert-danger alert-dismissible fade show shadow-sm">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i> No hay suficientes piezas disponibles en almacén para cubrir alguna de las partidas del vale.
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <!-- Tarjetas de Resumen -->
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <h5 class="m-0 text-secondary fw-bold"><i class="bi bi-box-seam-fill me-1"></i> RESUMEN DE ALMACÉN Y REFACCIONES</h5>
            <div class="d-flex gap-2">
                <button class="btn btn-dark fw-bold btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalValeWeb">
                    <i class="bi bi-receipt-cutoff me-1 text-warning"></i> Registrar Vale Manual
                </button>
                <button class="btn btn-montosa-danger fw-bold btn-sm px-3" data-bs-toggle="modal" data-bs-target="#modalNuevaPieza">
                    <i class="bi bi-plus-circle-fill me-1"></i> Nueva Refacción
                </button>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-md-3 col-6 mb-3">
                <div class="card card-counter bg-white p-3 text-center h-100">
                    <small class="text-muted fw-bold">CATÁLOGO TOTAL</small>
                    <h2 class="fw-bold mb-0 text-dark mt-1"><?php echo number_format($totalCodigos); ?></h2>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-3">
                <div class="card card-counter bg-white p-3 text-center h-100">
                    <small class="text-muted fw-bold">CÓDIGOS CON EXISTENCIA</small>
                    <h2 class="fw-bold mb-0 text-primary mt-1"><?php echo number_format($codigosConStock); ?></h2>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-3">
                <div class="card card-counter bg-white p-3 text-center h-100">
                    <small class="text-muted fw-bold">UNIDADES EN ALMACÉN</small>
                    <h2 class="fw-bold mb-0 text-success mt-1"><?php echo number_format($totalPiezasDisp); ?></h2>
                </div>
            </div>
            <div class="col-md-3 col-6 mb-3">
                <div class="card card-counter bg-white p-3 text-center h-100">
                    <small class="text-muted fw-bold">PIEZAS SACADAS HOY (VALES)</small>
                    <h2 class="fw-bold mb-0 text-montosa mt-1"><?php echo number_format($valesHoy); ?></h2>
                </div>
            </div>
        </div>

        <!-- Tabla 1: Stock Disponible Actual -->
        <div class="card shadow-sm border-0 rounded-3 mb-5">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
                <div class="d-flex align-items-center gap-2">
                    <h5 class="m-0 fw-bold text-dark"><i class="bi bi-boxes text-montosa me-2"></i> Catálogo y Existencias</h5>
                    <span class="badge bg-secondary" id="contadorFilasStock"><?php echo count($listaCatalogo); ?></span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="form-check form-switch me-2">
                        <input class="form-check-input" type="checkbox" id="filtroSoloStock">
                        <label class="form-check-label small fw-bold text-dark" for="filtroSoloStock">Solo con existencias (&gt;0)</label>
                    </div>
                    <select id="filtroFamilia" class="form-select form-select-sm border-2" style="max-width: 210px;">
                        <option value="">Todas las Familias</option>
                        <?php foreach ($familiasUnicas as $fam): ?>
                            <option value="<?php echo htmlspecialchars($fam); ?>"><?php echo htmlspecialchars($fam); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div style="min-width: 260px;">
                        <input type="text" id="buscadorStock" class="form-control form-control-sm border-2" placeholder="🔍 Buscar código o descripción...">
                    </div>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive" style="max-height: 620px; overflow-y: auto;">
                    <table class="table table-hover align-middle mb-0" id="tablaStock">
                        <thead class="table-dark sticky-top">
                            <tr>
                                <th class="ps-3">CÓDIGO</th>
                                <th>FAMILIA</th>
                                <th>DESCRIPCIÓN DE REFACCIÓN</th>
                                <th class="text-end">COSTO / PRECIO</th>
                                <th class="text-center">DISPONIBLES</th>
                                <th class="text-center">UNIDAD</th>
                                <th class="text-center">ESTADO</th>
                                <th class="text-center">ACCIONES</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($listaCatalogo)): ?>
                                <?php foreach ($listaCatalogo as $p): 
                                    $disp = (int)$p['cantidad_disponible'];
                                    $min = (int)$p['stock_minimo'];
                                    $precio = floatval($p['precio_unitario'] ?? 0);
                                    $esBajo = ($disp > 0 && $disp <= $min);
                                    $familiaItem = !empty(trim($p['familia'] ?? '')) ? strtoupper(trim($p['familia'])) : 'GENERAL';
                                    $unidadItem = !empty(trim($p['unidad_medida'] ?? '')) ? trim($p['unidad_medida']) : 'Piezas';
                                ?>
                                    <tr data-familia="<?php echo htmlspecialchars($familiaItem); ?>" data-stock="<?php echo $disp; ?>">
                                        <td class="ps-3 fw-bold text-montosa"><?php echo htmlspecialchars($p['codigo_pieza']); ?></td>
                                        <td><span class="badge bg-light text-dark border"><?php echo htmlspecialchars($familiaItem); ?></span></td>
                                        <td class="fw-semibold"><?php echo htmlspecialchars($p['nombre_pieza']); ?></td>
                                        <td class="text-end fw-bold text-dark">$<?php echo number_format($precio, 2); ?></td>
                                        <td class="text-center">
                                            <span class="fs-5 fw-bold <?php echo $disp == 0 ? 'text-muted' : ($esBajo ? 'text-warning' : 'text-success'); ?>">
                                                <?php echo $disp; ?>
                                            </span>
                                        </td>
                                        <td class="text-center text-muted small fw-semibold"><?php echo htmlspecialchars($unidadItem); ?></td>
                                        <td class="text-center">
                                            <?php if ($disp == 0): ?>
                                                <span class="badge bg-secondary bg-opacity-25 text-dark">SIN STOCK</span>
                                            <?php elseif ($esBajo): ?>
                                                <span class="badge bg-warning text-dark">STOCK BAJO</span>
                                            <?php else: ?>
                                                <span class="badge bg-success bg-opacity-10 text-success border border-success">DISPONIBLE</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-outline-dark fw-bold px-3"
                                                onclick="abrirModalEditarStock(this)"
                                                data-id="<?php echo (int)$p['id_refaccion']; ?>"
                                                data-codigo="<?php echo htmlspecialchars($p['codigo_pieza']); ?>"
                                                data-nombre="<?php echo htmlspecialchars($p['nombre_pieza']); ?>"
                                                data-familia="<?php echo htmlspecialchars($familiaItem); ?>"
                                                data-unidad="<?php echo htmlspecialchars($unidadItem); ?>"
                                                data-precio="<?php echo number_format($precio, 2, '.', ''); ?>"
                                                data-cantidad="<?php echo $disp; ?>"
                                                data-minimo="<?php echo $min; ?>">
                                                <i class="bi bi-plus-slash-minus me-1 text-danger"></i> Sumar / Editar
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center py-5 text-muted">
                                        <i class="bi bi-box2 fs-1 d-block mb-2 text-secondary"></i>
                                        Aún no hay refacciones dadas de alta. Haz clic en <strong>"Nueva Refacción"</strong> para agregar la primera.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Tabla 2: Historial de Vales y Movimientos -->
        <div class="card shadow-sm border-0 rounded-3 mb-5">
            <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom border-danger border-2">
                <h5 class="m-0 fw-bold text-dark">
                    <i class="bi bi-receipt text-montosa me-2"></i> Historial de Vales (Piezas Tomadas y Reabastecimientos)
                </h5>
                <div style="min-width: 280px;">
                    <input type="text" id="buscadorVales" class="form-control form-control-sm border-2" placeholder="🔍 Filtrar por folio, técnico, código o serie...">
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tablaVales">
                        <thead class="table-dark">
                            <tr>
                                <th class="ps-3">TIPO</th>
                                <th>FECHA / HORA</th>
                                <th>FOLIO VALE</th>
                                <th>CÓDIGO PIEZA</th>
                                <th>REFACCIÓN</th>
                                <th class="text-center">CANTIDAD</th>
                                <th>SOLICITANTE</th>
                                <th>PUESTO</th>
                                <th>SERIE ENFRIADOR / NOTA</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($resMovs && $resMovs->num_rows > 0): ?>
                                <?php while ($m = $resMovs->fetch_assoc()): ?>
                                    <tr>
                                        <td class="ps-3">
                                            <?php if ($m['tipo_movimiento'] === 'SALIDA_VALE'): ?>
                                                <span class="badge bg-danger"><i class="bi bi-box-arrow-up-right me-1"></i> VALE SALIDA</span>
                                            <?php elseif ($m['tipo_movimiento'] === 'ENTRADA_STOCK'): ?>
                                                <span class="badge bg-success"><i class="bi bi-box-arrow-in-down me-1"></i> INGRESO</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary"><i class="bi bi-sliders me-1"></i> AJUSTE</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><small class="fw-semibold"><?php echo date('d/m/Y h:i A', strtotime($m['fecha_movimiento'])); ?></small></td>
                                        <td><span class="badge bg-light text-dark border fw-bold"><?php echo htmlspecialchars($m['folio_vale'] ?: 'S/F'); ?></span></td>
                                        <td class="fw-bold text-montosa"><?php echo htmlspecialchars($m['codigo_pieza']); ?></td>
                                        <td class="fw-semibold"><?php echo htmlspecialchars($m['nombre_pieza']); ?></td>
                                        <td class="text-center">
                                            <span class="fw-bold fs-6 <?php echo $m['tipo_movimiento'] === 'SALIDA_VALE' ? 'text-danger' : 'text-success'; ?>">
                                                <?php echo ($m['tipo_movimiento'] === 'SALIDA_VALE' ? '-' : '+') . (int)$m['cantidad']; ?>
                                            </span>
                                            <small class="text-muted d-block" style="font-size: 0.7rem;"><?php echo htmlspecialchars($m['unidad_medida']); ?></small>
                                        </td>
                                        <td class="fw-semibold"><?php echo htmlspecialchars($m['solicitante']); ?></td>
                                        <td><span class="badge bg-dark"><?php echo htmlspecialchars($m['rol_solicitante']); ?></span></td>
                                        <td>
                                            <small class="text-muted">
                                                <?php if (!empty($m['serie_enfriador'])): ?>
                                                    <strong class="text-dark">[Eq: <?php echo htmlspecialchars($m['serie_enfriador']); ?>]</strong>
                                                <?php endif; ?>
                                                <?php echo htmlspecialchars($m['observaciones'] ?? ''); ?>
                                            </small>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center py-4 text-muted">
                                        No hay vales o movimientos registrados todavía.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal 1: Alta de Nueva Refacción -->
    <div class="modal fade" id="modalNuevaPieza" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="stock_refacciones.php" class="modal-content border-0 shadow">
                <div class="modal-header text-white" style="background-color: var(--montosa-rojo);">
                    <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle-fill me-2"></i>Dar de Alta Refacción</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="accion" value="alta_pieza">
                    <div class="mb-3">
                        <label class="form-label fw-bold small">CÓDIGO / NÚMERO DE SERIE DE PIEZA (*)</label>
                        <input type="text" name="codigo_pieza" class="form-control text-uppercase fw-bold" placeholder="Ej: 3000699" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold small">NOMBRE / DESCRIPCIÓN DE REFACCIÓN (*)</label>
                        <input type="text" name="nombre_pieza" class="form-control" placeholder="Ej: COMPRESOR 1/3 HP R134A" required>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label fw-bold small">FAMILIA</label>
                            <input type="text" name="familia" list="listaFamiliasDatalist" class="form-control text-uppercase" value="GENERAL" required>
                            <datalist id="listaFamiliasDatalist">
                                <?php foreach ($familiasUnicas as $fam): ?>
                                    <option value="<?php echo htmlspecialchars($fam); ?>">
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label fw-bold small">UNIDAD DE MEDIDA</label>
                            <select name="unidad_medida" class="form-select">
                                <option value="Piezas">Piezas</option>
                                <option value="Metros">Metros</option>
                                <option value="Litros">Litros</option>
                                <option value="Kilos">Kilos</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-4 mb-3">
                            <label class="form-label fw-bold small">COSTO / PRECIO ($)</label>
                            <input type="number" name="precio_unitario" class="form-control fw-bold" min="0" step="0.01" value="0.00" required>
                        </div>
                        <div class="col-4 mb-3">
                            <label class="form-label fw-bold small">CANT. INICIAL (*)</label>
                            <input type="number" name="cantidad_inicial" class="form-control" min="0" value="1" required>
                        </div>
                        <div class="col-4 mb-3">
                            <label class="form-label fw-bold small">STOCK MÍNIMO</label>
                            <input type="number" name="stock_minimo" class="form-control" min="0" value="2" required>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-montosa-danger fw-bold">Guardar Refacción</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 2: Sumar Piezas Nuevas o Editar Stock y Precio -->
    <div class="modal fade" id="modalEditarStock" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="stock_refacciones.php" class="modal-content border-0 shadow">
                <div class="modal-header text-white" style="background-color: var(--montosa-rojo);">
                    <h5 class="modal-title fw-bold"><i class="bi bi-box-arrow-in-down me-2"></i>Actualizar Pieza: <span id="editCodigoTitulo"></span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="accion" value="actualizar_stock">
                    <input type="hidden" name="id_refaccion" id="editIdRefaccion">

                    <div class="alert alert-light border d-flex justify-content-between align-items-center mb-3">
                        <span class="small fw-bold text-muted">EXISTENCIA ACTUAL EN ALMACÉN:</span>
                        <span class="fs-4 fw-bold text-success"><span id="editStockActualLabel">0</span> <small class="fs-6 text-muted" id="editUnidadActualLabel">Piezas</small></span>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">NOMBRE / DESCRIPCIÓN</label>
                        <input type="text" name="nombre_pieza" id="editNombrePieza" class="form-control" required>
                    </div>

                    <div class="row">
                        <div class="col-4 mb-3">
                            <label class="form-label fw-bold small">FAMILIA</label>
                            <input type="text" name="familia" id="editFamiliaPieza" list="listaFamiliasDatalist" class="form-control text-uppercase" required>
                        </div>
                        <div class="col-4 mb-3">
                            <label class="form-label fw-bold small">UNIDAD</label>
                            <select name="unidad_medida" id="editUnidadPieza" class="form-select">
                                <option value="Piezas">Piezas</option>
                                <option value="Metros">Metros</option>
                                <option value="Litros">Litros</option>
                                <option value="Kilos">Kilos</option>
                            </select>
                        </div>
                        <div class="col-4 mb-3">
                            <label class="form-label fw-bold small">COSTO / PRECIO ($)</label>
                            <input type="number" name="precio_unitario" id="editPrecioPieza" class="form-control fw-bold text-primary" min="0" step="0.01" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold small">¿QUÉ DESEAS HACER CON LA CANTIDAD?</label>
                        <select name="tipo_ajuste" id="editTipoAjuste" class="form-select fw-semibold">
                            <option value="sumar">➕ SUMAR unidades nuevas que llegaron al almacén</option>
                            <option value="fijar">✏️ FIJAR cantidad exacta (corregir inventario físico)</option>
                        </select>
                    </div>

                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label fw-bold small" id="labelCantidadAjuste">UNIDADES A SUMAR (*)</label>
                            <input type="number" name="cantidad_ajuste" id="editCantidadAjuste" class="form-control fw-bold" min="0" value="1" required>
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label fw-bold small">STOCK MÍNIMO</label>
                            <input type="number" name="stock_minimo" id="editStockMinimo" class="form-control" min="0" value="2" required>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label fw-bold small">NOTA / OBSERVACIÓN (OPCIONAL)</label>
                        <input type="text" name="observaciones" class="form-control" placeholder="Ej: Llegó pedido de proveedor / Actualización de costo">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-montosa-danger fw-bold">Aplicar Cambio</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal 3: Registrar Vale Manual desde Web (Puesto fijo Administrativo + Autocompletado Inteligente) -->
    <div class="modal fade" id="modalValeWeb" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <form method="POST" action="stock_refacciones.php" id="formModalValeWeb" class="modal-content border-0 shadow">
                <div class="modal-header bg-dark text-white">
                    <h5 class="modal-title fw-bold"><i class="bi bi-receipt-cutoff text-warning me-2"></i>Registrar Salida por Vale</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="accion" value="registrar_vale_web">
                    <input type="hidden" name="items_vale_json" id="itemsValeWebJson">

                    <!-- Datos generales del vale -->
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold small">FOLIO DE VALE (*)</label>
                            <input type="text" name="folio_vale" class="form-control text-uppercase fw-bold" placeholder="Ej: 59942" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold small">QUIÉN SOLICITA (*)</label>
                            <input type="text" name="solicitante" class="form-control" placeholder="Nombre completo" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label fw-bold small">PUESTO / ÁREA (*)</label>
                            <select name="rol_solicitante" class="form-select fw-semibold" required>
                                <option value="Administrativo" selected>Administrativo</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-md-5 mb-3">
                            <label class="form-label fw-bold small">N° SERIE ENFRIADOR (OPCIONAL)</label>
                            <input type="text" name="serie_enfriador" class="form-control text-uppercase" placeholder="Ej: 681140305850">
                        </div>
                        <div class="col-md-7 mb-3">
                            <label class="form-label fw-bold small">OBSERVACIONES / MODELO</label>
                            <input type="text" name="observaciones" class="form-control" placeholder="Ej: CCV 192 - Cambio por falla...">
                        </div>
                    </div>

                    <!-- Buscador Inteligente con Autocompletado -->
                    <div class="p-3 bg-light rounded border mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <label class="form-label fw-bold small text-montosa m-0">
                                <i class="bi bi-search me-1"></i> BUSCAR Y AGREGAR REFACCIÓN AL VALE
                            </label>
                            <div class="form-check form-switch m-0">
                                <input class="form-check-input" type="checkbox" id="soloStockModalWeb" checked onchange="buscarSugerenciasWeb()">
                                <label class="form-check-label small fw-bold text-dark" for="soloStockModalWeb">Solo con existencias (&gt;0)</label>
                            </div>
                        </div>

                        <div class="position-relative mb-2">
                            <div class="input-group">
                                <span class="input-group-text bg-white"><i class="bi bi-upc-scan text-danger"></i></span>
                                <input type="text" id="inputAutoRefaccionWeb" class="form-control fw-semibold"
                                       placeholder="Escribe el nombre (ej. cable alimentacion) o código..."
                                       autocomplete="off"
                                       oninput="buscarSugerenciasWeb()"
                                       onfocus="buscarSugerenciasWeb()">
                                <button type="button" class="btn btn-outline-secondary" onclick="limpiarSeleccionWeb()" title="Limpiar">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                            <div id="listaSugerenciasWeb" class="autocomplete-list d-none"></div>
                        </div>

                        <!-- Tarjeta automática de confirmación de pieza seleccionada -->
                        <div id="tarjetaSeleccionWeb" class="alert alert-success py-2 px-3 mb-2 d-none d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-bold small text-dark" id="selWebTitulo"></div>
                                <small class="text-success fw-bold" id="selWebStock"></small>
                            </div>
                            <span class="badge bg-success"><i class="bi bi-check-lg"></i> Seleccionada</span>
                        </div>

                        <div class="row g-2 align-items-end">
                            <div class="col-md-4 col-5">
                                <label class="form-label fw-bold small mb-1">CANTIDAD</label>
                                <input type="number" id="cantidadPartidaWeb" class="form-control fw-bold text-center" min="1" value="1">
                            </div>
                            <div class="col-md-8 col-7">
                                <button type="button" onclick="agregarPartidaWeb()" class="btn btn-dark w-100 fw-bold">
                                    <i class="bi bi-plus-lg text-warning me-1"></i> Agregar Refacción al Vale
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Tabla previa de partidas agregadas -->
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-bold small text-dark">PARTIDAS EN ESTE VALE:</span>
                            <span class="badge bg-danger" id="contadorPartidasWeb">0 partidas</span>
                        </div>
                        <div class="table-responsive border rounded">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>CÓDIGO</th>
                                        <th>DESCRIPCIÓN</th>
                                        <th class="text-center">CANTIDAD</th>
                                        <th class="text-center" style="width: 60px;">QUITAR</th>
                                    </tr>
                                </thead>
                                <tbody id="tbodyPartidasWeb">
                                    <tr>
                                        <td colspan="4" class="text-center text-muted small py-3">Aún no has agregado refacciones a este vale.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-montosa-danger fw-bold">Registrar Vale y Descontar Stock</button>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const CATALOGO_WEB = <?php echo json_encode($catalogoJsonArr, JSON_UNESCAPED_UNICODE); ?>;
        let refaccionSeleccionadaWeb = null;
        let partidasValeWeb = [];

        if (window.location.search.includes('msg=')) {
            window.history.replaceState({}, document.title, window.location.pathname);
        }

        function abrirModalEditarStock(btn) {
            document.getElementById('editIdRefaccion').value = btn.dataset.id;
            document.getElementById('editCodigoTitulo').textContent = btn.dataset.codigo;
            document.getElementById('editStockActualLabel').textContent = btn.dataset.cantidad;
            document.getElementById('editUnidadActualLabel').textContent = btn.dataset.unidad;
            document.getElementById('editNombrePieza').value = btn.dataset.nombre;
            document.getElementById('editFamiliaPieza').value = btn.dataset.familia;
            document.getElementById('editUnidadPieza').value = btn.dataset.unidad;
            document.getElementById('editPrecioPieza').value = btn.dataset.precio;
            document.getElementById('editStockMinimo').value = btn.dataset.minimo;
            document.getElementById('editTipoAjuste').value = 'sumar';
            document.getElementById('editCantidadAjuste').value = 0;
            document.getElementById('labelCantidadAjuste').textContent = 'UNIDADES A SUMAR (*)';

            const modal = new bootstrap.Modal(document.getElementById('modalEditarStock'));
            modal.show();
        }

        document.getElementById('editTipoAjuste').addEventListener('change', function() {
            const label = document.getElementById('labelCantidadAjuste');
            const input = document.getElementById('editCantidadAjuste');
            if (this.value === 'sumar') {
                label.textContent = 'UNIDADES A SUMAR (*)';
                input.value = 0;
            } else {
                label.textContent = 'NUEVA CANTIDAD EXACTA (*)';
                input.value = document.getElementById('editStockActualLabel').textContent;
            }
        });

        function quitarAcentos(str) {
            return (str || '').normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
        }

        function filtrarTablaStock() {
            const texto = quitarAcentos(document.getElementById('buscadorStock').value);
            const familiaSel = document.getElementById('filtroFamilia').value;
            const soloStock = document.getElementById('filtroSoloStock').checked;
            let visibles = 0;

            document.querySelectorAll('#tablaStock tbody tr').forEach(row => {
                if (!row.dataset.familia) return;
                const matchTexto = quitarAcentos(row.textContent).includes(texto);
                const matchFam = !familiaSel || row.dataset.familia === familiaSel;
                const matchStock = !soloStock || parseInt(row.dataset.stock || '0', 10) > 0;

                if (matchTexto && matchFam && matchStock) {
                    row.style.display = '';
                    visibles++;
                } else {
                    row.style.display = 'none';
                }
            });
            document.getElementById('contadorFilasStock').textContent = visibles;
        }

        document.getElementById('buscadorStock').addEventListener('keyup', filtrarTablaStock);
        document.getElementById('filtroFamilia').addEventListener('change', filtrarTablaStock);
        document.getElementById('filtroSoloStock').addEventListener('change', filtrarTablaStock);

        // --- AUTOCOMPLETADO INTELIGENTE EN MODAL VALE WEB ---
        function obtenerDispRealWeb(item) {
            const yaAgregada = partidasValeWeb.find(p => p.id_refaccion === item.id);
            return Math.max(0, item.disp - (yaAgregada ? yaAgregada.cantidad : 0));
        }

        function buscarSugerenciasWeb() {
            const input = document.getElementById('inputAutoRefaccionWeb');
            const lista = document.getElementById('listaSugerenciasWeb');
            const soloStock = document.getElementById('soloStockModalWeb').checked;
            const q = quitarAcentos(input.value.trim());

            const coincidenciaExacta = CATALOGO_WEB.find(it => quitarAcentos(it.codigo) === q && q.length > 0);
            if (coincidenciaExacta) {
                seleccionarRefaccionWeb(coincidenciaExacta.id);
                return;
            }

            const palabras = q.split(/\s+/).filter(Boolean);
            const resultados = CATALOGO_WEB.filter(it => {
                const disp = obtenerDispRealWeb(it);
                if (soloStock && disp <= 0) return false;
                if (palabras.length === 0) return true;
                const haystack = quitarAcentos(`${it.codigo} ${it.nombre} ${it.familia}`);
                return palabras.every(p => haystack.includes(p));
            }).slice(0, 30);

            if (resultados.length === 0) {
                lista.innerHTML = '<div class="p-3 text-center text-muted small">No se encontraron refacciones con ese texto.</div>';
                lista.classList.remove('d-none');
                return;
            }

            lista.innerHTML = resultados.map(it => {
                const disp = obtenerDispRealWeb(it);
                const badgeDisp = disp > 0
                    ? `<span class="badge bg-success-subtle text-success border border-success">Disp: ${disp} ${it.unidad}</span>`
                    : `<span class="badge bg-secondary">Sin stock</span>`;
                return `
                    <div class="autocomplete-item d-flex justify-content-between align-items-center" onclick="seleccionarRefaccionWeb(${it.id})">
                        <div>
                            <span class="fw-bold text-montosa">${it.codigo}</span> — <span class="fw-semibold text-dark">${it.nombre}</span>
                            <div class="small text-muted" style="font-size: 0.72rem;">Familia: ${it.familia}</div>
                        </div>
                        <div class="ms-2 text-end">${badgeDisp}</div>
                    </div>
                `;
            }).join('');
            lista.classList.remove('d-none');
        }

        function seleccionarRefaccionWeb(id) {
            const item = CATALOGO_WEB.find(it => it.id === id);
            if (!item) return;

            const disp = obtenerDispRealWeb(item);
            if (disp <= 0) {
                alert("⚠️ Esta refacción ya no tiene existencias disponibles en almacén.");
                return;
            }

            refaccionSeleccionadaWeb = item;
            document.getElementById('inputAutoRefaccionWeb').value = `${item.codigo} — ${item.nombre}`;
            document.getElementById('listaSugerenciasWeb').classList.add('d-none');

            const tarjeta = document.getElementById('tarjetaSeleccionWeb');
            document.getElementById('selWebTitulo').textContent = `${item.codigo} — ${item.nombre}`;
            document.getElementById('selWebStock').textContent = `Disponibles en almacén: ${disp} ${item.unidad}`;
            tarjeta.classList.remove('d-none');

            const inputCant = document.getElementById('cantidadPartidaWeb');
            inputCant.max = disp;
            inputCant.value = 1;
            inputCant.focus();
            inputCant.select();
        }

        function limpiarSeleccionWeb() {
            refaccionSeleccionadaWeb = null;
            document.getElementById('inputAutoRefaccionWeb').value = '';
            document.getElementById('tarjetaSeleccionWeb').classList.add('d-none');
            document.getElementById('listaSugerenciasWeb').classList.add('d-none');
            document.getElementById('inputAutoRefaccionWeb').focus();
        }

        document.addEventListener('click', function(e) {
            const input = document.getElementById('inputAutoRefaccionWeb');
            const lista = document.getElementById('listaSugerenciasWeb');
            if (input && lista && !input.contains(e.target) && !lista.contains(e.target)) {
                lista.classList.add('d-none');
            }
        });

        function agregarPartidaWeb() {
            if (!refaccionSeleccionadaWeb) {
                alert("Busca y selecciona una refacción de la lista primero.");
                document.getElementById('inputAutoRefaccionWeb').focus();
                return;
            }

            const dispTotal = obtenerDispRealWeb(refaccionSeleccionadaWeb);
            const cant = parseInt(document.getElementById('cantidadPartidaWeb').value || '0', 10);

            if (cant <= 0 || cant > dispTotal) {
                alert(`Cantidad no válida. Solo hay ${dispTotal} ${refaccionSeleccionadaWeb.unidad} disponibles.`);
                return;
            }

            const yaAgregada = partidasValeWeb.find(p => p.id_refaccion === refaccionSeleccionadaWeb.id);
            if (yaAgregada) {
                yaAgregada.cantidad += cant;
            } else {
                partidasValeWeb.push({
                    id_refaccion: refaccionSeleccionadaWeb.id,
                    codigo: refaccionSeleccionadaWeb.codigo,
                    nombre: refaccionSeleccionadaWeb.nombre,
                    unidad: refaccionSeleccionadaWeb.unidad,
                    cantidad: cant
                });
            }

            limpiarSeleccionWeb();
            renderizarPartidasWeb();
        }

        function quitarPartidaWeb(idx) {
            partidasValeWeb.splice(idx, 1);
            renderizarPartidasWeb();
        }

        function renderizarPartidasWeb() {
            const tbody = document.getElementById('tbodyPartidasWeb');
            const badge = document.getElementById('contadorPartidasWeb');
            const hiddenJson = document.getElementById('itemsValeWebJson');

            badge.textContent = `${partidasValeWeb.length} partida(s)`;
            hiddenJson.value = JSON.stringify(partidasValeWeb.map(p => ({
                id_refaccion: p.id_refaccion,
                cantidad: p.cantidad
            })));

            if (partidasValeWeb.length === 0) {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted small py-3">Aún no has agregado refacciones a este vale.</td></tr>';
                return;
            }

            tbody.innerHTML = partidasValeWeb.map((p, idx) => `
                <tr>
                    <td class="fw-bold text-montosa">${p.codigo}</td>
                    <td class="small fw-semibold">${p.nombre}</td>
                    <td class="text-center fw-bold">${p.cantidad} <small class="text-muted">${p.unidad}</small></td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="quitarPartidaWeb(${idx})">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                </tr>
            `).join('');
        }

        document.getElementById('formModalValeWeb').addEventListener('submit', function(e) {
            if (partidasValeWeb.length === 0 && refaccionSeleccionadaWeb) {
                agregarPartidaWeb();
            }
            if (partidasValeWeb.length === 0) {
                e.preventDefault();
                alert("Agrega al menos una refacción al vale antes de guardar.");
            }
        });

        document.getElementById('buscadorVales').addEventListener('keyup', function() {
            const filter = quitarAcentos(this.value);
            document.querySelectorAll('#tablaVales tbody tr').forEach(row => {
                row.style.display = quitarAcentos(row.textContent).includes(filter) ? '' : 'none';
            });
        });
    </script>
</body>
</html>