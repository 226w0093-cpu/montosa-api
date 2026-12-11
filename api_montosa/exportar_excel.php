<?php
session_start();
if (!isset($_SESSION['usuario_id'])) {
    header("Location: login.php");
    exit();
}

include 'conexion.php';

// Cabeceras para forzar la descarga en formato Excel (.xls)
header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="Reporte_General_Montosa_' . date('Y-m-d') . '.xls"');
header('Pragma: no-cache');
header('Expires: 0');

// Mapeo oficial de IDs de estatus (9 estados)
$catalogo_estatus = [
    1 => 'REPARACIÓN EN PROCESO',
    2 => 'HABILITADO',
    3 => 'GARANTÍA',
    4 => 'CLIENTE',
    5 => 'OBSOLETO',
    6 => 'ALMACÉN',
    7 => 'CONFINAMIENTO',
    8 => 'PRÉSTAMO',
    9 => 'REPARE'
];

// Exportar TODOS los registros de la tabla equipos ordenados del más reciente al más antiguo
$query = "SELECT numero_serie, compania, modelo, ubicacion, registrado_por, id_estatus, revisado, fecha_equipos, observaciones_tecnicas,
                 CASE WHEN foto_evidencia IS NOT NULL AND foto_evidencia != '' THEN 'SÍ' ELSE 'NO' END AS tiene_foto
          FROM equipos 
          ORDER BY fecha_ultima_modificacion DESC, id_equipo DESC";

$result = $conn->query($query);
?>
<meta charset="utf-8">
<table border="1">
    <thead>
        <tr style="background-color: #C8102E; color: white; font-weight: bold;">
            <th>N° SERIE</th>
            <th>COMPAÑÍA</th>
            <th>MODELO</th>
            <th>UBICACIÓN</th>
            <th>ESTATUS ACTUAL</th>
            <th>REVISADO</th>
            <th>FECHA INSPECCIÓN</th>
            <th>REGISTRADO POR</th>
            <th>EVIDENCIA FOTO</th>
            <th>OBSERVACIONES TÉCNICAS</th>
        </tr>
    </thead>
    <tbody>
        <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?php echo htmlspecialchars($row['numero_serie']); ?></td>
                    <td><?php echo htmlspecialchars($row['compania'] ?? 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['modelo'] ?? 'N/A'); ?></td>
                    <td><?php echo htmlspecialchars($row['ubicacion'] ?? 'Orizaba'); ?></td>
                    <td><?php echo htmlspecialchars($catalogo_estatus[$row['id_estatus']] ?? 'REPARACIÓN EN PROCESO'); ?></td>
                    <td><?php echo $row['revisado'] == 1 ? 'SÍ' : 'NO'; ?></td>
                    <td><?php echo htmlspecialchars($row['fecha_equipos'] ?? '-'); ?></td>
                    <td><?php echo htmlspecialchars($row['registrado_por'] ?? 'Sin especificar'); ?></td>
                    <td><?php echo htmlspecialchars($row['tiene_foto'] ?? 'NO'); ?></td>
                    <td><?php echo htmlspecialchars($row['observaciones_tecnicas'] ?? ''); ?></td>
                </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr>
                <td colspan="10" style="text-align: center; font-weight: bold;">
                    No hay registros de equipos en la base de datos.
                </td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>