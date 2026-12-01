
<?php
require_once 'includes/helpers.php';
require_once 'modelo/cuenta.php';

/* Identificar al usuario */
$rol = vendedorActual() ? 'vendedor' : (compradorActual() ? 'comprador' : null);

if (!$rol) {
    $_SESSION['volver'] = 'cuenta.php';
    avisar('Inicia sesión para ver tu cuenta.', 'error');
    ir('login.php');
}

$id = $rol === 'vendedor' ? (int)vendedorActual() : (int)compradorActual();

$cuenta = obtenerCuenta($rol, $id);

if (!$cuenta) {
    ir('logout.php');
}

$titulo_pagina = 'Mi cuenta | Chaska Ruway';
$pagina = 'cuenta';

include 'includes/cabecera.php';
?>

<h1 class="pagina-titulo">Mi cuenta</h1>

<div class="cuenta dos-columnas">

    <section class="caja">
        <h2>Información de la cuenta</h2>

        <div class="campo">
            <label>Nombre</label>
            <p><?= e($cuenta['nombres'] . ' ' . $cuenta['apellidos']) ?></p>
        </div>

        <div class="campo">
            <label>Nombre de usuario</label>
            <p><?= e($cuenta['username']) ?></p>
        </div>

        <div class="campo">
            <label>Correo electrónico</label>
            <p><?= e($cuenta['email']) ?></p>
        </div>

        <p class="ayuda">
            Cuenta creada el <?= fecha($cuenta['fecha_registro']) ?>.
        </p>
    </section>

    <section class="caja">
        <h2>Configuración</h2>

        <div class="campo">
            <h3>Perfil</h3>
            <p class="ayuda">Modifica tus datos personales y la información de tu taller.</p>
            <a href="perfil.php" class="boton">Editar perfil</a>
        </div>

        <div class="campo">
            <h3>Datos de acceso</h3>
            <p class="ayuda">Cambia tu nombre de usuario y correo electrónico.</p>
            <a href="datos-cuenta.php" class="boton">Editar datos de acceso</a>
        </div>

        <div class="campo">
            <h3>Seguridad</h3>
            <p class="ayuda">Actualiza la contraseña de tu cuenta.</p>
            <a href="seguridad.php" class="boton">Cambiar contraseña</a>
        </div>
    </section>

</div>

<?php include 'includes/pie.php'; ?>
