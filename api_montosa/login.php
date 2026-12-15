<?php
session_start();
require_once "conexion.php";

if (isset($_SESSION['usuario_id'])) {
    header("Location: menu.php");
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
                header("Location: menu.php");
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
            --montosa-rojo-oscuro: #8E061C;
            --montosa-naranja: #FF6B00;
        }
        body {
            background: linear-gradient(135deg, #8E061C 0%, #C8102E 45%, #FF6B00 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            position: relative;
            overflow: hidden;
        }
        /* Destellos decorativos suaves tipo Canva */
        body::before, body::after {
            content: "";
            position: absolute;
            border-radius: 50%;
            pointer-events: none;
        }
        body::before {
            width: 380px;
            height: 380px;
            background: rgba(255, 255, 255, 0.10);
            top: -120px;
            left: -100px;
        }
        body::after {
            width: 320px;
            height: 320px;
            background: rgba(255, 214, 153, 0.16);
            bottom: -100px;
            right: -80px;
        }
        .login-card {
            width: 100%;
            max-width: 410px;
            border: none;
            border-radius: 24px;
            background: rgba(255, 255, 255, 0.97);
            box-shadow: 0 20px 50px rgba(80, 0, 15, 0.35);
            position: relative;
            z-index: 2;
        }
        .logo-pill {
            display: inline-block;
            background: linear-gradient(135deg, #FFF5F5 0%, #FFF3E8 100%);
            padding: 12px 24px;
            border-radius: 18px;
            border: 1px solid rgba(200, 16, 46, 0.12);
        }
        .form-control:focus {
            border-color: var(--montosa-naranja);
            box-shadow: 0 0 0 0.25rem rgba(255, 107, 0, 0.2);
        }
        .input-group-text {
            background-color: #FFF7F2;
            border-color: #dee2e6;
        }
        .btn-montosa-vivo {
            background: linear-gradient(90deg, #C8102E 0%, #FF6B00 100%);
            color: #ffffff;
            font-weight: 700;
            letter-spacing: 0.5px;
            border: none;
            border-radius: 50px;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .btn-montosa-vivo:hover {
            background: linear-gradient(90deg, #A80B24 0%, #E85D00 100%);
            color: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 10px 22px rgba(200, 16, 46, 0.35);
        }
    </style>
</head>
<body>
    <div class="card login-card p-4 p-sm-5 mx-3">
        <div class="text-center mb-4">
            <div class="logo-pill mb-3">
                <img src="img/logo_montosa.png" alt="Montosa Logo" height="55" onerror="this.style.display='none'">
            </div>
            <h4 class="fw-bolder text-dark mb-1">CONTROL DE TALLER</h4>
            <span class="badge rounded-pill px-3 py-1 fw-semibold" style="background-color: #FFF0E6; color: #D94E00;">
                Acceso Administrativo
            </span>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger rounded-4 py-2 small text-center border-0 shadow-sm">
                <i class="bi bi-exclamation-triangle-fill me-1"></i> <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <div class="mb-3">
                <label class="form-label fw-bold small text-secondary">USUARIO</label>
                <div class="input-group">
                    <span class="input-group-text rounded-start-4"><i class="bi bi-person-fill" style="color: #C8102E;"></i></span>
                    <input type="text" name="usuario" class="form-control form-control-lg rounded-end-4" placeholder="Ingresa tu usuario" required autofocus>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-bold small text-secondary">CONTRASEÑA</label>
                <div class="input-group">
                    <span class="input-group-text rounded-start-4"><i class="bi bi-lock-fill" style="color: #FF6B00;"></i></span>
                    <input type="password" name="password" class="form-control form-control-lg rounded-end-4" placeholder="••••••••" required>
                </div>
            </div>

            <button type="submit" class="btn btn-montosa-vivo btn-lg w-100 py-3 shadow">
                <i class="bi bi-box-arrow-in-right me-1"></i> INICIAR SESIÓN
            </button>
        </form>
    </div>
</body>
</html>