<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit(); }
header("Content-Type: application/json; charset=UTF-8");
require_once "conexion.php";

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['foto']) && isset($_POST['numero_serie'])) {
    $serie = trim($conn->real_escape_string($_POST['numero_serie']));

    $resEquipo = $conn->query("SELECT id_equipo FROM equipos WHERE numero_serie = '$serie'");
    if ($resEquipo && $resEquipo->num_rows > 0) {
        $id_equipo = $resEquipo->fetch_assoc()['id_equipo'];

        $tmpName = $_FILES["foto"]["tmp_name"];
        $mimeType = mime_content_type($tmpName);
        $contenido = file_get_contents($tmpName);
        $base64 = "data:" . $mimeType . ";base64," . base64_encode($contenido);
        $base64Escaped = $conn->real_escape_string($base64);

        $conn->query("UPDATE equipos SET foto_evidencia = '$base64Escaped', fecha_ultima_modificacion = NOW() WHERE id_equipo = $id_equipo");
        $conn->query("INSERT INTO fotos_equipo (id_equipo, ruta_imagen) VALUES ($id_equipo, '$base64Escaped')");

        echo json_encode(["status" => "success", "mensaje" => "Foto guardada en la nube con éxito"]);
    } else {
        echo json_encode(["status" => "error", "mensaje" => "Equipo no encontrado"]);
    }
} else {
    echo json_encode(["status" => "error", "mensaje" => "Parámetros incompletos"]);
}
$conn->close();
?>