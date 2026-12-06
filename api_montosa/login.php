<?php
session_start();
require_once "conexion.php";

if (isset($_SESSION['usuario_id'])) {
    header("Location: dashboard.php");
    exit();
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $user = trim($conn->real_escape_string($_POST['usuario'] ?? ''));
    $pass = trim($_POST['password'] ?? '');

    if (!empty($user) && !empty($pass)) {
        $sql = "SELECT * FROM usuarios WHERE usuario = '$user' LIMIT 1";
        $res = $conn->query($sql);

        if ($res && $res->num_rows === 1) {
            $row = $res->fetch_assoc();
            $dbPass = $row['password'] ?? $row['contrasena'] ?? '';

            if ($pass === $dbPass || password_verify($pass, $dbPass)) {
                $_SESSION['usuario_id'] = $row['id_usuario'];
                $_SESSION['usuario_nombre'] = $row['nombre'] ?? $user;
                header("Location: dashboard.php");
                exit();
            } else {
                $error = "Contraseña incorrecta.";
            }
        } else {
            $error = "El usuario no existe.";
        }
    } else {
        $error = "Por favor ingresa usuario y contraseña.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Montosa - Iniciar Sesión</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <style>
        :root {
            --montosa-rojo: #C8102E;
            --montosa-rojo-oscuro: #9B0920;
        }
        body {
            background: linear-gradient(135deg, #f4f6f9 0%, #e9ecef 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .login-card {
            width: 100%;
            max-width: 400px;
            border: none;
            border-radius: 15px;
            border-top: 6px solid var(--montosa-rojo);
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        .btn-montosa {
            background-color: var(--montosa-rojo);
            color: white;
            font-weight: bold;
            border: none;
        }
        .btn-montosa:hover {
            background-color: var(--montosa-rojo-oscuro);
            color: white;
        }
    </style>
</head>
<body>
    <div class="card login-card bg-white p-4 mx-3">
        <div class="text-center mb-4">
            <img src="img/logo_montosa.png" alt="Montosa Logo" height="55" class="mb-2" onerror="this.style.display='none'">
            <h5 class="fw-bold text-dark mb-0">CONTROL DE TALLER</h5>
            <small class="text-muted">Acceso Administrativo</small>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger py-2 small text-center">
                <i class="bi bi-exclamation-triangle-fill me-1"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <div class="mb-3">
                <label class="form-label fw-semibold small text-secondary">USUARIO</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-person-fill text-danger"></i></span>
                    <input type="text" name="usuario" class="form-control form-control-lg" placeholder="Ingresa tu usuario" required autofocus>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-semibold small text-secondary">CONTRASEÑA</label>
                <div class="input-group">
                    <span class="input-group-text bg-light"><i class="bi bi-lock-fill text-danger"></i></span>
                    <input type="password" name="password" class="form-control form-control-lg" placeholder="••••••••" required>
                </div>
            </div>

            <button type="submit" class="btn btn-montosa btn-lg w-100 py-2 shadow-sm">
                <i class="bi bi-box-arrow-in-right me-1"></i> INICIAR SESIÓN
            </button>
        </form>
    </div>
</body>
</html>