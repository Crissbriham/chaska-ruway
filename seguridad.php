
<?php
require_once 'includes/helpers.php';
require_once 'modelo/cuenta.php';

/* Identificar al usuario */
$rol = vendedorActual() ? 'vendedor' : (compradorActual() ? 'comprador' : null);

if (!$rol) {
    $_SESSION['volver'] = 'seguridad.php';
    avisar('Inicia sesión para modificar tu contraseña.', 'error');
    ir('login.php');
}

$id = $rol === 'vendedor' ? (int)vendedorActual() : (int)compradorActual();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $actual  = $_POST['clave_actual'] ?? '';
    $nueva   = $_POST['clave_nueva'] ?? '';
    $repetir = $_POST['clave_repetir'] ?? '';

    $f = cuentaParaClave($rol, $id);

    $tabla = $rol === 'vendedor' ? 'Vendedores' : 'Compradores';
    $campo = $rol === 'vendedor' ? 'id_vendedor' : 'id_comprador';

    if (!$f || !verificarClave($tabla, $campo, $f, $actual)) {
        avisar('La contraseña actual no es correcta.', 'error');

    } elseif (strlen($nueva) < 6) {
        avisar('La contraseña nueva debe tener al menos 6 caracteres.', 'error');

    } elseif (strlen($nueva) > 72) {
        avisar('La contraseña nueva puede tener como máximo 72 caracteres.', 'error');

    } elseif ($nueva !== $repetir) {
        avisar('Las contraseñas nuevas no coinciden.', 'error');

    } elseif ($nueva === $actual) {
        avisar('La contraseña nueva debe ser diferente de la actual.', 'error');

    } else {
        cambiarClaveCuenta($rol, $id, $nueva);
        session_regenerate_id(true);
        avisar('Cambiaste tu contraseña correctamente.');
    }

    ir('seguridad.php');
}

$titulo_pagina = 'Seguridad | Chaska Ruway';
$pagina = 'cuenta';

include 'includes/cabecera.php';
?>

<h1 class="pagina-titulo">Seguridad</h1>

<div class="cuenta dos-columnas">

    <form method="post" action="seguridad.php" class="caja">

        <h2>Cambiar contraseña</h2>

        <div class="campo">
            <label for="clave_actual">Contraseña actual</label>
            <input
                type="password"
                id="clave_actual"
                name="clave_actual"
                autocomplete="current-password"
                required
            >
        </div>

        <div class="campo">
            <label for="clave_nueva">Contraseña nueva</label>
            <input
                type="password"
                id="clave_nueva"
                name="clave_nueva"
                minlength="6"
                maxlength="72"
                autocomplete="new-password"
                required
            >
            <p class="ayuda">Mínimo 6 caracteres.</p>
        </div>

        <div class="campo">
            <label for="clave_repetir">Repite la contraseña nueva</label>
            <input
                type="password"
                id="clave_repetir"
                name="clave_repetir"
                minlength="6"
                maxlength="72"
                autocomplete="new-password"
                required
            >
        </div>

        <button class="boton" type="submit">Cambiar contraseña</button>

        <a href="cuenta.php" class="boton">Volver a mi cuenta</a>

    </form>

</div>

<?php include 'includes/pie.php'; ?>
