<?php
require_once __DIR__ . '/includes/helpers.php';

$archivo = __DIR__ . '/modelo/cuenta.php';

var_dump($archivo);
var_dump(file_exists($archivo));

require_once $archivo;

var_dump(function_exists('usernameExiste'));
exit;
var_dump(function_exists('usernameExiste'));
exit;
$rol = vendedorActual() ? 'vendedor' : (compradorActual() ? 'comprador' : null);

if (!$rol) {
    $_SESSION['volver'] = 'datos_cuenta.php';
    avisar('Inicia sesión para modificar tus datos.', 'error');
    ir('login.php');
}

$id = $rol === 'vendedor' ? (int)vendedorActual() : (int)compradorActual();

$cuenta = obtenerCuenta($rol, $id);

if (!$cuenta) {
    ir('logout.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');

    $errores = [];

    if ($username === '' || strlen($username) > 50) {
        $errores[] = 'El nombre de usuario es obligatorio y debe tener como máximo 50 caracteres.';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
        $errores[] = 'Escribe un correo electrónico válido de máximo 150 caracteres.';
    }

    if (!$errores && usernameExiste($rol, $username, $id)) {
        $errores[] = 'Ese nombre de usuario ya está registrado.';
    }

    if (!$errores && emailExiste($rol, $email, $id)) {
        $errores[] = 'Ese correo electrónico ya está registrado.';
    }

    if ($errores) {
        $_SESSION['form'] = [
            'username' => $username,
            'email' => $email
        ];

        avisar(implode(' ', $errores), 'error');
        ir('datos_cuenta.php');
    }

    try {
        actualizarAccesoCuenta($rol, $id, $username, $email);
        avisar('Tus datos de acceso fueron actualizados.');
    } catch (mysqli_sql_exception $e) {
        avisar('No se pudieron guardar los cambios. Comprueba que el usuario y el correo no estén registrados.', 'error');
    }

    ir('datos_cuenta.php');
}

$viejo = $_SESSION['form'] ?? [];
unset($_SESSION['form']);

$d = array_merge($cuenta, $viejo);

$titulo_pagina = 'Datos de acceso | Chaska Ruway';
$pagina = 'cuenta';

include 'includes/cabecera.php';
?>

<h1 class="pagina-titulo">Datos de acceso</h1>

<div class="cuenta dos-columnas">

    <form method="post" action="datos_cuenta.php" class="caja">

        <h2>Modificar usuario y correo</h2>

        <div class="campo">
            <label for="username">Nombre de usuario</label>
            <input
                type="text"
                id="username"
                name="username"
                maxlength="50"
                value="<?= e($d['username']) ?>"
                required
            >
        </div>

        <div class="campo">
            <label for="email">Correo electrónico</label>
            <input
                type="email"
                id="email"
                name="email"
                maxlength="150"
                value="<?= e($d['email']) ?>"
                required
            >
        </div>

        <button class="boton" type="submit">Guardar cambios</button>

        <a href="cuenta.php" class="boton">Volver a mi cuenta</a>

    </form>

</div>

<?php include 'includes/pie.php'; ?>
