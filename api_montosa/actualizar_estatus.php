<?php
session_start();
require_once "conexion.php";

if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit();
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id_equipo = intval($_POST['id_equipo'] ?? 0);
    $numero_serie = strtoupper(trim($conn->real_escape_string($_POST['numero_serie'] ?? '')));
    $id_estatus = intval($_POST['id_estatus'] ?? 1);
    $revisado = isset($_POST['revisado']) ? 1 : 0;
    $observaciones = trim($conn->real_escape_string($_POST['observaciones_tecnicas'] ?? ''));

    if ($id_equipo > 0 && !empty($numero_serie) && $id_estatus >= 1 && $id_estatus <= 10) {
        $sql = "UPDATE equipos SET 
                    numero_serie = '$numero_serie',
                    id_estatus = $id_estatus,
                    revisado = $revisado,
                    observaciones_tecnicas = '$observaciones',
                    fecha_ultima_modificacion = NOW()
                WHERE id_equipo = $id_equipo";

        if ($conn->query($sql)) {
            header("Location: dashboard.php?msg=actualizado");
            exit();
        }
    }
}

header("Location: dashboard.php?msg=error");
exit();
?>