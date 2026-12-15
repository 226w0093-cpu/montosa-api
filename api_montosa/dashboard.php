<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit();
}

require_once "conexion.php";
$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Jefe Administrativo Servir';

// Procesar actualización administrativa del equipo directamente
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST['accion'] ?? '') === 'actualizar_equipo') {
    $idEquipo   = intval($_POST['id_equipo'] ?? 0);
    $serie      = strtoupper(trim($conn->real_escape_string($_POST['numero_serie'] ?? '')));
    $ubicacion  = trim($conn->real_escape_string($_POST['ubicacion'] ?? 'Orizaba'));
    $compania   = strtoupper(trim($conn->real_escape_string($_POST['compania'] ?? '')));
    $modelo     = strtoupper(trim($conn->real_escape_string($_POST['modelo'] ?? '')));
    $fechaEq    = trim($conn->real_escape_string($_POST['fecha_equipos'] ?? ''));
    $registrado = trim($conn->real_escape_string($_POST['registrado_por'] ?? ''));
    $idEstatus  = intval($_POST['id_estatus'] ?? 1);
    $revisado   = isset($_POST['revisado']) ? 1 : 0;
    $obs        = trim($conn->real_escape_string($_POST['observaciones_tecnicas'] ?? ''));

    if ($idEquipo > 0 && !empty($serie) && !empty($modelo)) {
        $fechaSql = !empty($fechaEq) ? "'$fechaEq'" : "fecha_equipos";
        $sqlUpdate = "UPDATE equipos SET 
                        numero_serie = '$serie',
                        ubicacion = '$ubicacion',
                        compania = '$compania',
                        modelo = '$modelo',
                        fecha_equipos = $fechaSql,
                        registrado_por = '$registrado',
                        id_estatus = $idEstatus,
                        revisado = $revisado,
                        observaciones_tecnicas = '$obs',
                        fecha_ultima_modificacion = NOW()
                      WHERE id_equipo = $idEquipo";
        if ($conn->query($sqlUpdate)) {
            header("Location: dashboard.php?msg=actualizado");
            exit();
        } else {
            header("Location: dashboard.php?msg=error");
            exit();
        }
    }
}

// Consulta para obtener resumen de los 10 estatus oficiales
$sqlEstatus = "SELECT c.id_estatus, c.nombre_estatus, COUNT(e.id_equipo) as total 
               FROM cat_estatus c 
               LEFT JOIN equipos e ON c.id_estatus = e.id_estatus 
               WHERE c.id_estatus BETWEEN 1 AND 10
               GROUP BY c.id_estatus, c.nombre_estatus
               ORDER BY c.id_estatus ASC";
$resEstatus = $conn->query($sqlEstatus);

// Consulta general de equipos
$sqlEquipos = "SELECT e.id_equipo, e.numero_serie, e.modelo, e.compania, e.ubicacion, e.registrado_por, 
                      e.fecha_equipos, e.revisado, e.id_estatus, s.nombre_estatus, 
                      e.observaciones_tecnicas, e.foto_evidencia, e.fecha_ultima_modificacion 
               FROM equipos e
               LEFT JOIN cat_estatus s ON e.id_estatus = s.id_estatus
               ORDER BY e.fecha_ultima_modificacion DESC";
$resEquipos = $conn->query($sqlEquipos);

// Cargar galería múltiple desde fotos_equipo agrupada por id_equipo
$galeriaPorEquipo = [];
$resFotos = $conn->query("SELECT id_equipo, ruta_imagen FROM fotos_equipo ORDER BY id_foto ASC");
if ($resFotos && $resFotos->num_rows > 0) {
    while ($f = $resFotos->fetch_assoc()) {
        $idEq = (int)$f['id_equipo'];
        if (!isset($galeriaPorEquipo[$idEq])) {
            $galeriaPorEquipo[$idEq] = [];
        }
        if (!empty($f['ruta_imagen'])) {
            $galeriaPorEquipo[$idEq][] = $f['ruta_imagen'];
        }
    }
}

// Consulta para obtener la Bitácora de Entradas y Salidas (Libreta Digital)
$sqlBitacora = "SELECT b.*, u.nombre as nombre_tecnico 
                 FROM bitacora_movimientos b
                 LEFT JOIN usuarios u ON b.id_usuario_tecnico = u.id_usuario
                 ORDER BY b.fecha_movimiento DESC LIMIT 15";
$resBitacora = $conn->query($sqlBitacora);

function badgeEstatus($id, $nombre) {
    $texto = htmlspecialchars(strtoupper($nombre ?? 'REPARACIÓN EN PROCESO'));
    switch ((int)$id) {
        case 2:
            return "<span class='badge rounded-pill bg-success bg-opacity-10 text-success border border-success px-2 py-1'>$texto</span>";
        case 3:
            return "<span class='badge rounded-pill bg-warning bg-opacity-10 text-dark border border-warning px-2 py-1'>$texto</span>";
        case 4:
            return "<span class='badge rounded-pill bg-primary bg-opacity-10 text-primary border border-primary px-2 py-1'>$texto</span>";
        case 5:
            return "<span class='badge rounded-pill bg-secondary bg-opacity-10 text-secondary border border-secondary px-2 py-1'>$texto</span>";
        case 6:
            return "<span class='badge rounded-pill bg-info bg-opacity-10 text-dark border border-info px-2 py-1'>$texto</span>";
        case 7:
            return "<span class='badge rounded-pill bg-dark text-white px-2 py-1'>$texto</span>";
        case 8:
            return "<span class='badge rounded-pill text-white px-2 py-1' style='background-color: #6f42c1;'>$texto</span>";
        case 9:
            return "<span class='badge rounded-pill text-white px-2 py-1' style='background-color: #fd7e14;'>$texto</span>";
        case 10:
            return "<span class='badge rounded-pill text-white px-2 py-1' style='background-color: #6c2c3e;'>$texto</span>";
        default:
            return "<span class='badge rounded-pill bg-danger bg-opacity-10 text-danger border border-danger px-2 py-1'>$texto</span>";
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Montosa - Control de Taller</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    
    <style>
        :root {
            --montosa-rojo: #C8102E;
            --montosa-rojo-oscuro: #9B0920;
            --montosa-naranja: #FF6B00;
        }
        body { 
            background: linear-gradient(160deg, #FFF5F5 0%, #FFF7EE 45%, #F8F9FA 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .navbar-montosa { 
            background: linear-gradient(90deg, #9B0920 0%, #C8102E 52%, #FF6B00 100%);
            box-shadow: 0 4px 18px rgba(200, 16, 46, 0.25);
        }
        .titulo-gradiente {
            background: linear-gradient(90deg, #9B0920 0%, #C8102E 50%, #FF6B00 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            font-weight: 800;
        }
        .card-counter { 
            border-radius: 18px; 
            border: 2px solid rgba(200, 16, 46, 0.10); 
            box-shadow: 0 8px 20px rgba(200, 16, 46, 0.06);
            transition: all 0.25s ease;
            cursor: pointer;
            user-select: none;
            position: relative;
            overflow: hidden;
        }
        .card-counter::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 5px;
            background: linear-gradient(90deg, #C8102E 0%, #FF6B00 100%);
        }
        .card-counter:hover { 
            transform: translateY(-4px); 
            border-color: var(--montosa-naranja);
            box-shadow: 0 12px 26px rgba(255, 107, 0, 0.18);
        }
        .numero-gradiente {
            background: linear-gradient(135deg, #C8102E 0%, #FF6B00 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .card-panel-vivo {
            border-radius: 20px;
            border: 1px solid rgba(200, 16, 46, 0.10);
            box-shadow: 0 12px 30px rgba(200, 16, 46, 0.07);
            overflow: hidden;
        }
        .btn-montosa-vivo {
            background: linear-gradient(90deg, #C8102E 0%, #FF6B00 100%);
            color: #ffffff;
            border: none;
            border-radius: 50px;
            font-weight: 700;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .btn-montosa-vivo:hover {
            background: linear-gradient(90deg, #A80B24 0%, #E85D00 100%);
            color: #ffffff;
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(200, 16, 46, 0.3);
        }
        .btn-nav-pill {
            border-radius: 50px;
            font-weight: 700;
            transition: transform 0.2s ease;
        }
        .btn-nav-pill:hover {
            transform: translateY(-1px);
        }
        .table-header-montosa {
            background: linear-gradient(90deg, #212529 0%, #343A40 100%);
            color: white;
        }
        .table-header-montosa th {
            border: none;
            font-size: 0.8rem;
            letter-spacing: 0.4px;
            padding-top: 13px;
            padding-bottom: 13px;
        }
        .table-hover tbody tr:hover {
            background-color: rgba(255, 107, 0, 0.04);
        }
        .text-montosa { color: var(--montosa-rojo); }
        #buscador {
            border-radius: 50px;
            padding-left: 16px;
            padding-right: 16px;
            border: 2px solid rgba(200, 16, 46, 0.2);
        }
        #buscador:focus {
            border-color: var(--montosa-naranja);
            box-shadow: 0 0 0 0.2rem rgba(255, 107, 0, 0.18);
        }
        .modal-header-vivo {
            background: linear-gradient(90deg, #9B0920 0%, #C8102E 52%, #FF6B00 100%);
            color: white;
        }
        .galeria-modal-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 12px;
        }
        .galeria-modal-item img {
            width: 100%;
            height: 220px;
            object-fit: cover;
            border-radius: 14px;
            border: 2px solid #FFF0E6;
            cursor: zoom-in;
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .galeria-modal-item img:hover {
            transform: scale(1.02);
            box-shadow: 0 8px 20px rgba(200, 16, 46, 0.18);
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark navbar-montosa mb-4 px-4 py-2">
        <div class="container-fluid">
            <a class="navbar-brand d-flex align-items-center bg-white px-3 py-1 rounded-pill shadow-sm" href="menu.php">
                <img src="img/logo_montosa.png" alt="Montosa Logo" height="36" class="me-2" onerror="this.style.display='none'">
                <span class="text-dark fw-bold border-start border-2 border-danger ps-2 ms-1" style="font-size: 0.85rem;">
                    TALLER DE REFRIGERACIÓN
                </span>
            </a>
            <div class="ms-auto d-flex flex-wrap align-items-center gap-2">
                <span class="text-white me-2 d-none d-lg-inline fw-semibold">
                    <i class="bi bi-person-badge-fill me-1"></i> <?php echo htmlspecialchars($nombreUsuario); ?>
                </span>
                <a href="menu.php" class="btn btn-outline-light btn-sm btn-nav-pill px-3">
                    <i class="bi bi-grid-fill me-1"></i> Menú
                </a>
                <a href="stock_refacciones.php" class="btn btn-dark btn-sm btn-nav-pill px-3 shadow-sm">
                    <i class="bi bi-box-seam-fill text-warning me-1"></i> Ir a Stock
                </a>
                <a href="exportar_excel.php" class="btn btn-light btn-sm btn-nav-pill text-danger border-0 shadow-sm px-3">
                    <i class="bi bi-file-earmark-excel-fill text-success me-1"></i> Exportar a Excel
                </a>
                <a href="logout.php" class="btn btn-outline-light btn-sm btn-nav-pill px-3" title="Cerrar Sesión">
                    <i class="bi bi-box-arrow-right"></i> Salir
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid px-4">

        <?php if (isset($_GET['msg']) && $_GET['msg'] === 'actualizado'): ?>
            <div class="alert alert-success alert-dismissible fade show rounded-4 border-0 shadow-sm" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i> <strong>¡Equipo actualizado!</strong> Los cambios del enfriador se guardaron correctamente en la nube.
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
            </div>
        <?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'error'): ?>
            <div class="alert alert-danger alert-dismissible fade show rounded-4 border-0 shadow-sm" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i> No se pudo actualizar el equipo (verifica que el número de serie no esté duplicado).
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
            </div>
        <?php endif; ?>
        
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h5 class="m-0 titulo-gradiente"><i class="bi bi-speedometer2 me-1"></i> RESUMEN OPERATIVO DEL TALLER</h5>
            <span class="badge rounded-pill px-3 py-2 fw-semibold" style="background-color: #FFF0E6; color: #D94E00;">
                <i class="bi bi-funnel-fill me-1"></i> Clic en una tarjeta para filtrar por estatus
            </span>
        </div>

        <div class="row mb-4">
            <?php if($resEstatus && $resEstatus->num_rows > 0): ?>
                <?php while($row = $resEstatus->fetch_assoc()): 
                    $idEstCard = (int)$row['id_estatus'];
                    $nombreEstCard = strtoupper($row['nombre_estatus']);
                ?>
                    <div class="col-xl col-md-3 col-sm-4 col-6 mb-3">
                        <div class="card card-counter bg-white p-3 text-center h-100"
                             role="button"
                             tabindex="0"
                             data-estatus-card="<?php echo $idEstCard; ?>"
                             data-estatus-nombre="<?php echo htmlspecialchars($nombreEstCard); ?>"
                             onclick="toggleFiltroEstatus(<?php echo $idEstCard; ?>, '<?php echo htmlspecialchars($nombreEstCard, ENT_QUOTES, 'UTF-8'); ?>')">
                            <small class="text-secondary fw-bold d-block text-truncate mt-1" title="<?php echo htmlspecialchars($nombreEstCard); ?>">
                                <?php echo htmlspecialchars($nombreEstCard); ?>
                            </small>
                            <h2 class="fw-bolder mb-0 numero-gradiente mt-1"><?php echo $row['total']; ?></h2>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>

        <div class="card card-panel-vivo bg-white mb-5">
            <div class="card-header bg-white py-3 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <h5 class="m-0 fw-bolder text-dark"><i class="bi bi-journal-check text-montosa me-2"></i> Control de Equipos en Taller</h5>
                    
                    <!-- Píldora Bootstrap de Filtro de Estatus Activo -->
                    <div id="indicadorFiltroEstatus" class="d-none align-items-center gap-2">
                        <span class="badge rounded-pill fs-6 px-3 py-2 d-inline-flex align-items-center gap-2" style="background: linear-gradient(90deg, #C8102E 0%, #FF6B00 100%);">
                            <i class="bi bi-funnel-fill"></i>
                            <span id="textoFiltroEstatus"></span>
                            <button type="button" class="btn-close btn-close-white" style="font-size: 0.65rem;" onclick="limpiarFiltroEstatus()" title="Quitar filtro"></button>
                        </span>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill fw-semibold px-3" onclick="limpiarFiltroEstatus()">
                            Ver todos
                        </button>
                    </div>
                </div>

                <div style="min-width: 290px;">
                    <input type="text" id="buscador" class="form-control form-control-sm" placeholder="🔍 Buscar serie, ubicación, técnico o estatus...">
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="tablaEquipos">
                        <thead class="table-header-montosa">
                            <tr>
                                <th class="ps-4">FECHA</th>
                                <th>UBICACIÓN</th>
                                <th>COMPAÑÍA</th>
                                <th>MODELO</th>
                                <th>N° SERIE</th>
                                <th>ESTATUS ACTUAL</th>
                                <th>REGISTRADO POR</th>
                                <th class="text-center">REV.</th>
                                <th>OBSERVACIONES</th>
                                <th>ACTUALIZACIÓN</th>
                                <th class="text-center pe-3">ACCIONES / FOTOS</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($resEquipos && $resEquipos->num_rows > 0): ?>
                                <?php while($e = $resEquipos->fetch_assoc()): 
                                    $idEq = (int)$e['id_equipo'];
                                    $fotosEq = $galeriaPorEquipo[$idEq] ?? [];
                                    if (empty($fotosEq) && !empty($e['foto_evidencia'])) {
                                        $fotosEq = [$e['foto_evidencia']];
                                    }
                                    $cantFotos = count($fotosEq);
                                    $fotosJson = htmlspecialchars(json_encode($fotosEq), ENT_QUOTES, 'UTF-8');
                                    $fechaIso = !empty($e['fecha_equipos']) ? date('Y-m-d', strtotime($e['fecha_equipos'])) : '';
                                    $modeloUpper = strtoupper($e['modelo'] ?? '');
                                ?>
                                    <tr data-estatus="<?php echo (int)$e['id_estatus']; ?>">
                                        <td class="ps-4"><small class="fw-semibold"><?php echo !empty($e['fecha_equipos']) ? date('d/m/Y', strtotime($e['fecha_equipos'])) : '-'; ?></small></td>
                                        <td>
                                            <span class="badge rounded-pill bg-dark text-white px-2 py-1">
                                                <i class="bi bi-geo-alt-fill text-warning me-1"></i><?php echo htmlspecialchars($e['ubicacion'] ?? 'Orizaba'); ?>
                                            </span>
                                        </td>
                                        <td><span class="badge rounded-pill text-dark border text-uppercase px-2 py-1" style="background-color: #FFF7F2;"><?php echo htmlspecialchars($e['compania'] ?? 'N/A'); ?></span></td>
                                        <td class="fw-semibold text-uppercase"><?php echo htmlspecialchars($modeloUpper); ?></td>
                                        <td class="fw-bold text-montosa"><?php echo htmlspecialchars($e['numero_serie']); ?></td>
                                        <td><?php echo badgeEstatus($e['id_estatus'], $e['nombre_estatus']); ?></td>
                                        <td>
                                            <small class="fw-semibold text-dark">
                                                <i class="bi bi-person-fill text-secondary me-1"></i><?php echo htmlspecialchars($e['registrado_por'] ?? 'Sin especificar'); ?>
                                            </small>
                                        </td>
                                        <td class="text-center">
                                            <?php if (!empty($e['revisado'])): ?>
                                                <i class="bi bi-check-circle-fill text-success fs-5" title="Revisado"></i>
                                            <?php else: ?>
                                                <i class="bi bi-circle text-muted fs-5" title="Pendiente de revisión"></i>
                                            <?php endif; ?>
                                        </td>
                                        <td><small class="text-muted"><?php echo htmlspecialchars($e['observaciones_tecnicas'] ?: 'Sin observaciones'); ?></small></td>
                                        <td><small class="text-muted"><?php echo date('d/m/Y h:i A', strtotime($e['fecha_ultima_modificacion'])); ?></small></td>
                                        <td class="text-center pe-3">
                                            <button type="button"
                                                class="btn btn-sm <?php echo $cantFotos > 0 ? 'btn-montosa-vivo' : 'btn-outline-dark rounded-pill fw-semibold'; ?> px-3"
                                                onclick="verDetalleEquipo(this)"
                                                data-id="<?php echo $idEq; ?>"
                                                data-serie="<?php echo htmlspecialchars($e['numero_serie']); ?>"
                                                data-modelo="<?php echo htmlspecialchars($modeloUpper); ?>"
                                                data-compania="<?php echo htmlspecialchars($e['compania'] ?? ''); ?>"
                                                data-ubicacion="<?php echo htmlspecialchars($e['ubicacion'] ?? 'Orizaba'); ?>"
                                                data-idestatus="<?php echo (int)$e['id_estatus']; ?>"
                                                data-revisado="<?php echo (int)$e['revisado']; ?>"
                                                data-registrado="<?php echo htmlspecialchars($e['registrado_por'] ?? ''); ?>"
                                                data-fechaiso="<?php echo $fechaIso; ?>"
                                                data-obs="<?php echo htmlspecialchars($e['observaciones_tecnicas'] ?? ''); ?>"
                                                data-fotos="<?php echo $fotosJson; ?>">
                                                <?php if ($cantFotos > 0): ?>
                                                    <i class="bi bi-pencil-square me-1"></i> Editar / Fotos (<?php echo $cantFotos; ?>)
                                                <?php else: ?>
                                                    <i class="bi bi-pencil-square me-1"></i> Editar / Ver
                                                <?php endif; ?>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="11" class="text-center py-5 text-muted">
                                        <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary"></i>
                                        No hay refrigeradores registrados. Los datos aparecerán cuando el técnico sincronice desde la App Móvil.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card card-panel-vivo bg-white mb-5">
            <div class="card-header bg-white py-3 px-4 d-flex justify-content-between align-items-center border-bottom">
                <h5 class="m-0 fw-bolder text-dark">
                    <i class="bi bi-journal-bookmark-fill text-montosa me-2"></i> Bitácora Digital (Entradas y Salidas del Taller)
                </h5>
                <span class="badge rounded-pill px-3 py-2 text-white" style="background: linear-gradient(90deg, #C8102E 0%, #FF6B00 100%);">
                    Historial de Movimientos
                </span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-header-montosa">
                            <tr>
                                <th class="ps-4">MOVIMIENTO</th>
                                <th>FECHA / HORA</th>
                                <th>N° SERIE</th>
                                <th>MODELO</th>
                                <th>CLIENTE ID</th>
                                <th>ORIGEN / DESTINO</th>
                                <th>RESPONSABLE TRASLADO</th>
                                <th class="pe-3">OBSERVACIONES</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($resBitacora && $resBitacora->num_rows > 0): ?>
                                <?php while($b = $resBitacora->fetch_assoc()): ?>
                                    <tr>
                                        <td class="ps-4">
                                            <?php if(strtoupper($b['tipo_movimiento']) == 'ENTRADA'): ?>
                                                <span class="badge rounded-pill bg-success px-3 py-1"><i class="bi bi-box-arrow-in-down me-1"></i> ENTRADA</span>
                                            <?php else: ?>
                                                <span class="badge rounded-pill bg-danger px-3 py-1"><i class="bi bi-box-arrow-up-right me-1"></i> SALIDA</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><small class="fw-bold"><?php echo date('d/m/Y h:i A', strtotime($b['fecha_movimiento'])); ?></small></td>
                                        <td class="fw-bold text-montosa"><?php echo htmlspecialchars($b['numero_serie']); ?></td>
                                        <td><small class="fw-semibold text-uppercase"><?php echo htmlspecialchars(strtoupper($b['modelo'] ?? '')); ?></small></td>
                                        <td><span class="badge rounded-pill bg-light text-dark border px-2"><?php echo htmlspecialchars($b['cliente_id']); ?></span></td>
                                        <td><small><?php echo htmlspecialchars($b['origen_destino']); ?></small></td>
                                        <td><small class="text-muted"><i class="bi bi-truck me-1"></i><?php echo htmlspecialchars($b['responsable_traslado']); ?></small></td>
                                        <td class="pe-3"><small class="text-muted text-truncate d-block" style="max-width: 200px;"><?php echo htmlspecialchars($b['observaciones']); ?></small></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center py-4 text-muted">
                                        <i class="bi bi-journal-x fs-3 d-block text-secondary mb-1"></i>
                                        No hay registros en la bitácora todavía. Se registrarán cuando los técnicos guarden entradas o salidas desde la app.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para editar todos los datos del equipo y visualizar galería fotográfica -->
    <div class="modal fade" id="modalDetalleEquipo" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 rounded-4 shadow-lg overflow-hidden">
                <div class="modal-header modal-header-vivo border-0 px-4 py-3">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-snow2 me-2"></i>Control y Detalle de Equipo: <span id="modalSerie"></span>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body p-4">
                    <!-- Formulario Administrativo Completo -->
                    <form method="POST" action="dashboard.php" class="p-4 rounded-4 border mb-4" style="background: linear-gradient(160deg, #FFF7F5 0%, #FFF9F2 100%); border-color: rgba(200, 16, 46, 0.18) !important;">
                        <h6 class="fw-bold titulo-gradiente mb-3">
                            <i class="bi bi-shield-lock-fill me-1"></i> ACTUALIZACIÓN ADMINISTRATIVA DEL EQUIPO
                        </h6>
                        <input type="hidden" name="accion" value="actualizar_equipo">
                        <input type="hidden" name="id_equipo" id="editIdEquipo">

                        <!-- Fila 1: Ubicación, Compañía, Modelo, Fecha Inspección -->
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <label class="form-label fw-bold small text-secondary">UBICACIÓN</label>
                                <select name="ubicacion" id="editUbicacion" class="form-select rounded-3 fw-semibold" required>
                                    <option value="Córdoba">Córdoba</option>
                                    <option value="Orizaba">Orizaba</option>
                                    <option value="Mega">Mega</option>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-bold small text-secondary">COMPAÑÍA</label>
                                <select name="compania" id="editCompania" class="form-select rounded-3 fw-semibold text-uppercase" required>
                                    <option value="CERVEZA">CERVEZA</option>
                                    <option value="BONAFONT">BONAFONT</option>
                                    <option value="PEÑAFIEL">PEÑAFIEL</option>
                                    <option value="NOVOHIELO">NOVOHIELO</option>
                                    <option value="RED BULL">RED BULL</option>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-bold small text-secondary">MODELO</label>
                                <input type="text" name="modelo" id="editModelo" class="form-control rounded-3 fw-semibold text-uppercase" placeholder="Ej: CCV320, CBH-60" required>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-bold small text-secondary">FECHA INSPECCIÓN</label>
                                <input type="date" name="fecha_equipos" id="editFechaEquipos" class="form-control rounded-3 fw-semibold" required>
                            </div>
                        </div>

                        <!-- Fila 2: Número de Serie, Registrado Por, Estatus, Revisado -->
                        <div class="row g-3 align-items-end mb-3">
                            <div class="col-md-3">
                                <label class="form-label fw-bold small text-secondary">NÚMERO DE SERIE</label>
                                <input type="text" name="numero_serie" id="editNumeroSerie" class="form-control rounded-3 fw-bold text-uppercase" required>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-bold small text-secondary">REGISTRADO POR</label>
                                <input type="text" name="registrado_por" id="editRegistradoPor" class="form-control rounded-3 fw-semibold" placeholder="Nombre del técnico / responsable" required>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label fw-bold small text-secondary">ESTATUS DEL ENFRIADOR</label>
                                <select name="id_estatus" id="editIdEstatus" class="form-select rounded-3 fw-semibold" required>
                                    <option value="1">REPARACIÓN EN PROCESO</option>
                                    <option value="2">HABILITADO</option>
                                    <option value="3">GARANTÍA</option>
                                    <option value="9">REPARE</option>
                                    <option value="4">CLIENTE</option>
                                    <option value="5">OBSOLETO</option>
                                    <option value="6">ALMACÉN</option>
                                    <option value="7">CONFINAMIENTO</option>
                                    <option value="8">PRÉSTAMO</option>
                                    <option value="10">MERMA</option>
                                </select>
                            </div>

                            <div class="col-md-3">
                                <div class="form-check form-switch p-2 bg-white rounded-3 border">
                                    <input class="form-check-input ms-0 me-2" type="checkbox" name="revisado" id="editRevisado" value="1">
                                    <label class="form-check-label fw-bold small" for="editRevisado">
                                        MARCAR REVISADO
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Fila 3: Observaciones y Botón Guardar -->
                        <div class="row g-3 align-items-end">
                            <div class="col-md-10">
                                <label class="form-label fw-bold small text-secondary">OBSERVACIONES TÉCNICAS / ADMINISTRATIVAS</label>
                                <textarea name="observaciones_tecnicas" id="editObs" class="form-control rounded-3" rows="2" placeholder="Escribe observaciones o motivo del cambio (ej. cliente al que se presta)..."></textarea>
                            </div>

                            <div class="col-md-2">
                                <button type="submit" class="btn btn-montosa-vivo w-100 py-2 shadow-sm">
                                    <i class="bi bi-save-fill me-1"></i> Guardar
                                </button>
                            </div>
                        </div>
                    </form>

                    <div class="border-top pt-3">
                        <small class="text-secondary d-block fw-bold mb-3 text-center" id="tituloGaleriaModal">EVIDENCIA FOTOGRÁFICA</small>
                        <div id="modalGaleriaGrid" class="galeria-modal-grid d-none"></div>
                        <div id="modalSinFoto" class="py-4 text-center text-muted rounded-4 border d-none" style="background-color: #FFF9F5;">
                            <i class="bi bi-camera-video-off fs-2 d-block mb-1 text-danger opacity-75"></i>
                            Este equipo aún no tiene fotografías adjuntas.
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4 fw-semibold" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        if (window.location.search.includes('msg=')) {
            window.history.replaceState({}, document.title, window.location.pathname);
        }

        // Restaurar posición exacta del scroll después de actualizarse automáticamente
        const scrollGuardado = sessionStorage.getItem('montosa_scroll_y');
        if (scrollGuardado !== null) {
            window.scrollTo(0, parseInt(scrollGuardado, 10));
            sessionStorage.removeItem('montosa_scroll_y');
        }

        let modalAbierto = false;
        let estatusActivo = null;
        const modalEl = document.getElementById('modalDetalleEquipo');
        modalEl.addEventListener('shown.bs.modal', () => { modalAbierto = true; });
        modalEl.addEventListener('hidden.bs.modal', () => { modalAbierto = false; });

        function abrirFotoCompleta(src) {
            const win = window.open();
            win.document.write(`<body style="margin:0;background:#111;display:flex;align-items:center;justify-content:center;height:100vh;"><img src="${src}" style="max-width:100%;max-height:100%;"></body>`);
        }

        function setSelectValue(selectEl, val) {
            if (!val) return;
            const existe = Array.from(selectEl.options).some(opt => opt.value === val);
            if (!existe) {
                selectEl.add(new Option(val, val));
            }
            selectEl.value = val;
        }

        function verDetalleEquipo(btn) {
            document.getElementById('modalSerie').textContent = btn.dataset.serie;

            // Llenar formulario completo de edición administrativa
            document.getElementById('editIdEquipo').value = btn.dataset.id;
            setSelectValue(document.getElementById('editUbicacion'), btn.dataset.ubicacion || 'Orizaba');
            setSelectValue(document.getElementById('editCompania'), (btn.dataset.compania || 'CERVEZA').toUpperCase());
            document.getElementById('editModelo').value = (btn.dataset.modelo || '').toUpperCase();
            document.getElementById('editFechaEquipos').value = btn.dataset.fechaiso || '';
            document.getElementById('editNumeroSerie').value = btn.dataset.serie || '';
            document.getElementById('editRegistradoPor').value = btn.dataset.registrado || '';
            document.getElementById('editIdEstatus').value = btn.dataset.idestatus || 1;
            document.getElementById('editRevisado').checked = parseInt(btn.dataset.revisado) === 1;
            document.getElementById('editObs').value = btn.dataset.obs || '';

            let fotos = [];
            try {
                fotos = JSON.parse(btn.dataset.fotos || '[]');
            } catch (e) {
                fotos = [];
            }

            const gridEl = document.getElementById('modalGaleriaGrid');
            const sinFotoEl = document.getElementById('modalSinFoto');
            const tituloGaleria = document.getElementById('tituloGaleriaModal');

            if (fotos.length > 0) {
                tituloGaleria.textContent = `EVIDENCIA FOTOGRÁFICA (${fotos.length} ${fotos.length === 1 ? 'FOTO' : 'FOTOS'}) — Clic para ampliar`;
                gridEl.innerHTML = fotos.map((src, idx) => `
                    <div class="galeria-modal-item">
                        <img src="${src}" alt="Evidencia ${idx + 1}" onclick="abrirFotoCompleta(this.src)">
                    </div>
                `).join('');
                gridEl.classList.remove('d-none');
                sinFotoEl.classList.add('d-none');
            } else {
                tituloGaleria.textContent = 'EVIDENCIA FOTOGRÁFICA';
                gridEl.innerHTML = '';
                gridEl.classList.add('d-none');
                sinFotoEl.classList.remove('d-none');
            }

            const modal = new bootstrap.Modal(modalEl);
            modal.show();
        }

        function quitarAcentos(str) {
            return str.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();
        }

        function aplicarFiltrosTabla() {
            const filter = quitarAcentos(document.getElementById('buscador').value);
            const rows = document.querySelectorAll('#tablaEquipos tbody tr');

            rows.forEach(row => {
                // 1. Validar filtro por estatus (si hay tarjeta activa)
                const rowEstatus = parseInt(row.dataset.estatus || '0', 10);
                const coincideEstatus = (estatusActivo === null) || (rowEstatus === estatusActivo);

                // 2. Validar buscador de texto (ignorando OBSERVACIONES [8] y ACCIONES [10])
                const textoFiltrable = Array.from(row.cells)
                    .filter((_, idx) => idx !== 8 && idx !== 10)
                    .map(td => td.textContent)
                    .join(' ');
                const coincideTexto = quitarAcentos(textoFiltrable).includes(filter);

                row.style.display = (coincideEstatus && coincideTexto) ? '' : 'none';
            });
        }

        function toggleFiltroEstatus(idEstatus, nombreEstatus) {
            if (estatusActivo === idEstatus) {
                limpiarFiltroEstatus();
                return;
            }

            estatusActivo = idEstatus;

            // Resaltar con clases Bootstrap la tarjeta seleccionada
            document.querySelectorAll('[data-estatus-card]').forEach(card => {
                const esActiva = parseInt(card.dataset.estatusCard, 10) === idEstatus;
                card.classList.toggle('bg-white', !esActiva);
                card.classList.toggle('bg-danger-subtle', esActiva);
                card.classList.toggle('border-danger', esActiva);
                card.classList.toggle('shadow', esActiva);
            });

            // Mostrar píldora Bootstrap de filtro activo junto al título de la tabla
            const indicador = document.getElementById('indicadorFiltroEstatus');
            document.getElementById('textoFiltroEstatus').textContent = nombreEstatus;
            indicador.classList.remove('d-none');
            indicador.classList.add('d-flex');

            aplicarFiltrosTabla();
        }

        function limpiarFiltroEstatus() {
            estatusActivo = null;

            document.querySelectorAll('[data-estatus-card]').forEach(card => {
                card.classList.add('bg-white');
                card.classList.remove('bg-danger-subtle', 'border-danger', 'shadow');
            });

            const indicador = document.getElementById('indicadorFiltroEstatus');
            indicador.classList.add('d-none');
            indicador.classList.remove('d-flex');

            aplicarFiltrosTabla();
        }

        document.getElementById('buscador').addEventListener('keyup', aplicarFiltrosTabla);

        // Actualizar cada 60 segundos conservando la posición exacta donde estás viendo
        setInterval(function() {
            const buscador = document.getElementById('buscador');
            if (!modalAbierto && estatusActivo === null && document.activeElement !== buscador && buscador.value.trim() === '') {
                sessionStorage.setItem('montosa_scroll_y', window.scrollY);
                window.location.href = 'dashboard.php';
            }
        }, 60000);
    </script>
</body>
</html>