<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit();
}

require_once "conexion.php";
$nombreUsuario = $_SESSION['usuario_nombre'] ?? 'Jefe Administrativo Servir';

// Contadores rápidos para mostrar vista previa en cada tarjeta
$totalEquipos = 0;
$resEq = $conn->query("SELECT COUNT(*) AS total FROM equipos");
if ($resEq && $row = $resEq->fetch_assoc()) {
    $totalEquipos = (int)$row['total'];
}

$totalRefacciones = 0;
$piezasTotales = 0;
$resRef = $conn->query("SELECT COUNT(*) AS tipos, COALESCE(SUM(cantidad_disponible), 0) AS piezas FROM cat_refacciones");
if ($resRef && $row = $resRef->fetch_assoc()) {
    $totalRefacciones = (int)$row['tipos'];
    $piezasTotales = (int)$row['piezas'];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Montosa - Selección de Inventario</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --montosa-rojo: #C8102E;
            --montosa-rojo-oscuro: #9B0920;
            --montosa-gris-fondo: #F4F6F9;
        }
        body {
            background-color: var(--montosa-gris-fondo);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .navbar-montosa {
            background-color: var(--montosa-rojo);
            box-shadow: 0 2px 10px rgba(0,0,0,0.15);
        }
        .selector-wrapper {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 30px 15px;
        }
        .card-modulo {
            display: block;
            text-decoration: none;
            color: inherit;
            background: #ffffff;
            border: 3px solid #212529;
            border-radius: 16px;
            padding: 40px 30px;
            text-align: center;
            transition: all 0.25s ease;
            box-shadow: 0 8px 20px rgba(0,0,0,0.06);
            height: 100%;
        }
        .card-modulo:hover {
            transform: translateY(-6px);
            border-color: var(--montosa-rojo);
            box-shadow: 0 14px 30px rgba(200, 16, 46, 0.18);
            color: inherit;
        }
        .icono-modulo {
            width: 85px;
            height: 85px;
            border-radius: 50%;
            background-color: rgba(200, 16, 46, 0.1);
            color: var(--montosa-rojo);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            margin-bottom: 20px;
            transition: all 0.25s ease;
        }
        .card-modulo:hover .icono-modulo {
            background-color: var(--montosa-rojo);
            color: #ffffff;
        }
        .titulo-modulo {
            font-weight: 800;
            letter-spacing: 0.5px;
            color: #212529;
            margin-bottom: 10px;
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark navbar-montosa px-4 py-2">
        <div class="container-fluid">
            <div class="navbar-brand d-flex align-items-center bg-white px-3 py-1 rounded-3 shadow-sm">
                <img src="img/logo_montosa.png" alt="Montosa Logo" height="38" class="me-2" onerror="this.style.display='none'">
                <span class="text-dark fw-bold border-start border-2 border-danger ps-2 ms-1" style="font-size: 0.85rem;">
                    ÁREA SERVIR — PANEL CENTRAL
                </span>
            </div>
            <div class="ms-auto d-flex align-items-center gap-3">
                <span class="text-white d-none d-md-inline fw-semibold">
                    <i class="bi bi-person-badge-fill me-1"></i> <?php echo htmlspecialchars($nombreUsuario); ?>
                </span>
                <a href="logout.php" class="btn btn-outline-light btn-sm fw-bold px-3">
                    <i class="bi bi-box-arrow-right"></i> Salir
                </a>
            </div>
        </div>
    </nav>

    <div class="selector-wrapper">
        <div class="container" style="max-width: 920px;">
            <div class="text-center mb-5">
                <h3 class="fw-bold text-dark mb-1">Selecciona el módulo de control</h3>
                <p class="text-muted mb-0">Elige el inventario que deseas consultar o administrar</p>
            </div>

            <div class="row g-4 justify-content-center">
                <!-- Tarjeta 1: Inventario Taller -->
                <div class="col-md-6">
                    <a href="dashboard.php" class="card-modulo">
                        <div class="icono-modulo">
                            <i class="bi bi-snow2"></i>
                        </div>
                        <h4 class="titulo-modulo">INVENTARIO TALLER</h4>
                        <p class="text-muted mb-4">
                            Control de enfriadores por número de serie, estatus operativos, evidencias fotográficas y bitácora de entradas/salidas.
                        </p>
                        <div class="pt-3 border-top">
                            <span class="badge bg-dark fs-6 px-3 py-2">
                                <i class="bi bi-hdd-stack me-1 text-danger"></i> <?php echo $totalEquipos; ?> equipos registrados
                            </span>
                        </div>
                    </a>
                </div>

                <!-- Tarjeta 2: Inventario Stock -->
                <div class="col-md-6">
                    <a href="stock_refacciones.php" class="card-modulo">
                        <div class="icono-modulo">
                            <i class="bi bi-box-seam-fill"></i>
                        </div>
                        <h4 class="titulo-modulo">INVENTARIO STOCK</h4>
                        <p class="text-muted mb-4">
                            Almacén de refacciones por código de pieza, existencias disponibles, altas/reabastecimiento y control de vales de técnicos.
                        </p>
                        <div class="pt-3 border-top">
                            <span class="badge bg-dark fs-6 px-3 py-2">
                                <i class="bi bi-tools me-1 text-danger"></i> <?php echo $totalRefacciones; ?> códigos (<?php echo $piezasTotales; ?> piezas)
                            </span>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    </div>

</body>
</html>