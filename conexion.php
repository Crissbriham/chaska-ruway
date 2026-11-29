<?php
$servidor = "68.155.144.232";
$usuario = "chaska_web";
$password = "Chaska2026!";
$base_datos = "tienda_artesanias";

$conexion = new mysqli($servidor, $usuario, $password, $base_datos);

if ($conexion->connect_error) {
    die("<h1 style='color:red;'>Error de conexión: " . $conexion->connect_error . "</h1>");
}

$conexion->set_charset('utf8mb4');
?>

define('API_RESENAS_URL', 'http://158.23.24.60:3000/api/resenas');
define('API_RESENAS_KEY', 'una-clave-larga-y-secreta');
