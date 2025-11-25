<?php
/**
 * API: Validar acceso por código de sensor RFID
 * Método: GET o POST
 * Parámetros: codigo_sensor
 * USO: NodeMCU enviará el UID leído para validar acceso
 */

require_once '../db_config.php';

// Aceptar GET o POST
$codigo_sensor = null;

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['codigo_sensor'])) {
    $codigo_sensor = $_GET['codigo_sensor'];
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['codigo_sensor'])) {
    $codigo_sensor = $_POST['codigo_sensor'];
} else {
    respuestaError('Parámetro codigo_sensor es requerido');
}

// IMPORTANTE: Decodificar URL si viene con %20 en lugar de espacios
$codigo_sensor = urldecode($codigo_sensor);
$codigo_sensor = strtoupper(trim($codigo_sensor));
$codigo_sensor = str_replace('-', ' ', $codigo_sensor);

// Log para debugging
error_log("RFID Validación - Código recibido: " . $codigo_sensor);

$conn = conectarDB();
if (!$conn) {
    respuestaError('Error de conexión a la base de datos', 500);
}

// Buscar el sensor con el código EXACTO
$sql = "SELECT 
            s.id_sensor,
            s.codigo_sensor,
            s.tipo,
            s.estado,
            s.id_departamento,
            d.numero AS depto_numero,
            d.torre,
            s.id_usuario_registro
        FROM sensores s
        INNER JOIN departamentos d ON s.id_departamento = d.id_departamento
        WHERE UPPER(s.codigo_sensor) = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $codigo_sensor);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    
    error_log("RFID - Sensor NO encontrado: " . $codigo_sensor);
    
    registrarEvento($conn, null, null, 'SENSOR_DESCONOCIDO', 'DENEGADO', 'RFID', "Código sensor desconocido: $codigo_sensor");
    
    $conn->close();
    
    respuestaExito([
        'acceso_permitido' => false,
        'motivo' => 'SENSOR_DESCONOCIDO',
        'codigo_sensor' => $codigo_sensor,
        'accion_led' => 'ROJO',
        'accion_barrera' => 'MANTENER_CERRADA'
    ], 'Sensor no registrado');
}

$sensor = $result->fetch_assoc();
$stmt->close();

error_log("RFID - Sensor encontrado. Estado: " . $sensor['estado']);

// Verificar estado del sensor
$acceso_permitido = false;
$motivo = '';
$accion_led = 'ROJO';
$accion_barrera = 'MANTENER_CERRADA';
$tipo_evento = 'ACCESO_RECHAZADO';
$resultado = 'DENEGADO';

if ($sensor['estado'] === 'ACTIVO') {
    $acceso_permitido = true;
    $motivo = 'SENSOR_ACTIVO';
    $accion_led = 'VERDE';
    $accion_barrera = 'ABRIR_10_SEGUNDOS';
    $tipo_evento = 'ACCESO_VALIDO';
    $resultado = 'PERMITIDO';
    
    // Actualizar estado de barrera
    $sql_barrera = "INSERT INTO estado_barrera (id, estado, tipo_accion, ultima_actualizacion)
                    VALUES (1, 'ABIERTA', 'APERTURA_AUTO', NOW())
                    ON DUPLICATE KEY UPDATE 
                    estado = 'ABIERTA',
                    tipo_accion = 'APERTURA_AUTO',
                    ultima_actualizacion = NOW()";
    $conn->query($sql_barrera);
    
    // Actualizar último uso del sensor
    $sql_uso = "UPDATE sensores SET ultimo_uso = NOW() WHERE id_sensor = ?";
    $stmt_uso = $conn->prepare($sql_uso);
    $stmt_uso->bind_param("i", $sensor['id_sensor']);
    $stmt_uso->execute();
    $stmt_uso->close();
    
    error_log("RFID - Acceso PERMITIDO");
} else {
    switch ($sensor['estado']) {
        case 'INACTIVO':
            $motivo = 'SENSOR_INACTIVO';
            break;
        case 'PERDIDO':
            $motivo = 'SENSOR_PERDIDO';
            break;
        case 'BLOQUEADO':
            $motivo = 'SENSOR_BLOQUEADO';
            $tipo_evento = 'SENSOR_BLOQUEADO';
            break;
    }
    error_log("RFID - Acceso DENEGADO: " . $motivo);
}

// Registrar evento
registrarEvento(
    $conn, 
    $sensor['id_sensor'], 
    $sensor['id_usuario_registro'], 
    $tipo_evento, 
    $resultado, 
    'RFID', 
    "$motivo - Depto: {$sensor['depto_numero']}{$sensor['torre']}"
);

$conn->close();

respuestaExito([
    'acceso_permitido' => $acceso_permitido,
    'motivo' => $motivo,
    'codigo_sensor' => $codigo_sensor,
    'tipo_sensor' => $sensor['tipo'],
    'estado_sensor' => $sensor['estado'],
    'departamento' => $sensor['depto_numero'] . ($sensor['torre'] ? ' - Torre ' . $sensor['torre'] : ''),
    'accion_led' => $accion_led,
    'accion_barrera' => $accion_barrera,
    'tiempo_apertura' => 10
], $acceso_permitido ? 'Acceso permitido' : 'Acceso denegado');