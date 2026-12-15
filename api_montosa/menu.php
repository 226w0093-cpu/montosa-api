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
            --montosa-naranja: #FF6B00;
        }
        body {
            background: linear-gradient(160deg, #FFF5F5 0%, #FFF6EC 50%, #F8F9FA 100%);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .navbar-montosa {
            background: linear-gradient(90deg, #9B0920 0%, #C8102E 52%, #FF6B00 100%);
            box-shadow: 0 4px 18px rgba(200, 16, 46, 0.25);
        }
        .btn-salir-pill {
            background-color: #ffffff;
            color: var(--montosa-rojo);
            border: none;
            border-radius: 50px;
            font-weight: 700;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .btn-salir-pill:hover {
            background-color: #FFF4EC;
            color: var(--montosa-rojo-oscuro);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }
        .selector-wrapper {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 35px 15px;
        }
        .titulo-gradiente {
            background: linear-gradient(90deg, #9B0920 0%, #C8102E 50%, #FF6B00 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            font-weight: 800;
        }
        .card-modulo {
            display: block;
            text-decoration: none;
            color: inherit;
            background: #ffffff;
            border: 2px solid rgba(200, 16, 46, 0.12);
            border-radius: 24px;
            padding: 40px 30px;
            text-align: center;
            transition: all 0.28s ease;
            box-shadow: 0 12px 30px rgba(200, 16, 46, 0.08);
            height: 100%;
            position: relative;
            overflow: hidden;
        }
        .card-modulo::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 7px;
            background: linear-gradient(90deg, #C8102E 0%, #FF6B00 100%);
        }
        .card-modulo:hover {
            transform: translateY(-8px);
            border-color: var(--montosa-naranja);
            box-shadow: 0 20px 40px rgba(255, 107, 0, 0.22);
            color: inherit;
        }
        .icono-modulo {
            width: 90px;
            height: 90px;
            border-radius: 26px;
            background: linear-gradient(135deg, rgba(200, 16, 46, 0.12) 0%, rgba(255, 107, 0, 0.16) 100%);
            color: var(--montosa-rojo);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 2.6rem;
            margin-bottom: 22px;
            transition: all 0.28s ease;
        }
        .card-modulo:hover .icono-modulo {
            background: linear-gradient(135deg, #C8102E 0%, #FF6B00 100%);
            color: #ffffff;
            transform: scale(1.06) rotate(-3deg);
            box-shadow: 0 10px 22px rgba(200, 16, 46, 0.3);
        }
        .titulo-modulo {
            font-weight: 800;
            letter-spacing: 0.5px;
            color: #212529;
            margin-bottom: 12px;
        }
        .badge-contador-vivo {
            background: linear-gradient(90deg, #C8102E 0%, #FF6B00 100%);
            color: #ffffff;
            border-radius: 50px;
            font-weight: 700;
            box-shadow: 0 4px 12px rgba(200, 16, 46, 0.22);
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark navbar-montosa px-4 py-2">
        <div class="container-fluid">
            <div class="navbar-brand d-flex align-items-center bg-white px-3 py-1 rounded-pill shadow-sm">
                <img src="img/logo_montosa.png" alt="Montosa Logo" height="36" class="me-2" onerror="this.style.display='none'">
                <span class="text-dark fw-bold border-start border-2 border-danger ps-2 ms-1" style="font-size: 0.85rem;">
                    ÁREA SERVIR — PANEL CENTRAL
                </span>
            </div>
            <div class="ms-auto d-flex align-items-center gap-3">
                <span class="text-white d-none d-md-inline fw-semibold">
                    <i class="bi bi-person-badge-fill me-1"></i> <?php echo htmlspecialchars($nombreUsuario); ?>
                </span>
                <a href="logout.php" class="btn btn-salir-pill btn-sm px-3 py-2 shadow-sm">
                    <i class="bi bi-box-arrow-right me-1"></i> Salir
                </a>
            </div>
        </div>
    </nav>

    <div class="selector-wrapper">
        <div class="container" style="max-width: 940px;">
            <div class="text-center mb-5">
                <h2 class="titulo-gradiente mb-2">Selecciona el módulo de control</h2>
                <p class="text-secondary fs-6 mb-0">Elige el inventario que deseas consultar o administrar</p>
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
                            <span class="badge badge-contador-vivo fs-6 px-4 py-2">
                                <i class="bi bi-hdd-stack me-1"></i> <?php echo $totalEquipos; ?> equipos registrados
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
                            <span class="badge badge-contador-vivo fs-6 px-4 py-2">
                                <i class="bi bi-tools me-1"></i> <?php echo $totalRefacciones; ?> códigos (<?php echo $piezasTotales; ?> piezas)
                            </span>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    </div>

</body>
</html>