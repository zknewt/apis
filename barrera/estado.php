<?php
header('Content-Type: application/json');

$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "smartaccess_db"; // Cambiar si tu BD tiene otro nombre

$conn = new mysqli($servername, $username, $password, $dbname);

// Si hay error al conectar
if ($conn->connect_error) {
    die(json_encode([
        "status" => "error",
        "message" => "Error de conexión"
    ]));
}

// Consulta el último estado registrado
$sql = "SELECT estado FROM acceso_barrera ORDER BY id DESC LIMIT 1";
$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {

    $row = $result->fetch_assoc();
    $estado = trim($row['estado']);

    // Si hay registro pero viene vacío
    if ($estado == "" || $estado == null) {
        $estado = "CERRADO";
    }

} else {
    // Si no existen registros
    $estado = "CERRADO";
}

// Respuesta hacia la app
echo json_encode([
    "status" => "success",
    "estado" => $estado
]);

$conn->close();
