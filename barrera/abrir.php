<?php
/**
 * API: Abrir barrera manualmente desde la app
 * Método: POST
 * Parámetros: id_usuario
 */

require_once '../db_config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respuestaError('Método no permitido', 405);
}

validarParametros(['id_usuario']);

$id_usuario = intval($_POST['id_usuario']);

$conn = conectarDB();
if (!$conn) {
    respuestaError('Error de conexión a la base de datos', 500);
}

$sql_user = "SELECT nombre, apellido, estado, id_departamento FROM usuarios WHERE id_usuario = ?";
$stmt_user = $conn->prepare($sql_user);
$stmt_user->bind_param("i", $id_usuario);
$stmt_user->execute();
$result_user = $stmt_user->get_result();

if ($result_user->num_rows === 0) {
    $stmt_user->close();
    $conn->close();
    respuestaError('Usuario no encontrado', 404);
}

$usuario = $result_user->fetch_assoc();
if ($usuario['estado'] !== 'ACTIVO') {
    $stmt_user->close();
    $conn->close();
    respuestaError('Usuario no está activo', 403);
}
$stmt_user->close();

// Actualizar estado de la barrera con timestamp único para forzar cambio
$timestamp = time();
$sql_update = "INSERT INTO estado_barrera (id, estado, id_usuario_accion, tipo_accion, ultima_actualizacion)
               VALUES (1, 'ABIERTA', ?, 'APERTURA_MANUAL', NOW())
               ON DUPLICATE KEY UPDATE 
               estado = 'ABIERTA', 
               id_usuario_accion = ?, 
               tipo_accion = 'APERTURA_MANUAL',
               ultima_actualizacion = NOW()";
               
$stmt_update = $conn->prepare($sql_update);
$stmt_update->bind_param("ii", $id_usuario, $id_usuario);

if ($stmt_update->execute()) {
    $stmt_update->close();
    
    // Registrar evento
    registrarEvento($conn, null, $id_usuario, 'APERTURA_MANUAL', 'PERMITIDO', 'APP', 'Apertura manual desde aplicación móvil - Depto: ' . $usuario['id_departamento']);
    
    $conn->close();
    
    respuestaExito([
        'estado_barrera' => 'ABIERTA',
        'usuario' => $usuario['nombre'] . ' ' . $usuario['apellido'],
        'fecha_hora' => date('Y-m-d H:i:s'),
        'timestamp' => $timestamp
    ], 'Barrera abierta exitosamente');
} else {
    $stmt_update->close();
    $conn->close();
    respuestaError('Error al abrir la barrera', 500);
}
?>