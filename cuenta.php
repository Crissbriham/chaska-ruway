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


<div class="envoltura">

    <h1 class="pagina-titulo">Mi cuenta</h1>

    <div class="cuenta-panel">

        <!-- Información principal -->
        <section class="cuenta-resumen">

            <div class="cuenta-identidad">
                <div class="cuenta-avatar">
                    <?= e(mb_strtoupper(mb_substr($cuenta['nombres'], 0, 1, 'UTF-8'), 'UTF-8')) ?>
                </div>

                <div>
                    <h2><?= e($cuenta['nombres'] . ' ' . $cuenta['apellidos']) ?></h2>
                    <p>@<?= e($cuenta['username']) ?></p>
                </div>
            </div>

<div class="cuenta-correo">
    <span>Correo electrónico</span>
    <strong><?= e($cuenta['email']) ?></strong>
</div>

<div class="cuenta-correo">
    <span>Teléfono</span>
    <strong>
        <?= !empty($cuenta['telefono']) ? e($cuenta['telefono']) : 'No registrado' ?>
    </strong>
</div>

            <div class="cuenta-fecha">
                Miembro desde <?= fecha($cuenta['fecha_registro']) ?>
            </div>

        </section>

        <!-- Configuración -->
        <section class="cuenta-configuracion">

            <div class="cuenta-encabezado">
                <h2>Configuración de cuenta</h2>
                <p>Administra tu información personal y la seguridad de tu cuenta.</p>
            </div>

            <a href="perfil.php" class="cuenta-opcion">
                <div class="cuenta-icono"><span>01</span></div>
                <div class="cuenta-opcion-texto">
                    <h3>Perfil</h3>
                    <p>Modifica tus datos personales y la información de tu taller.</p>
                </div>
                <span class="cuenta-flecha">›</span>
            </a>

            <a href="datos_cuenta.php" class="cuenta-opcion">
                <div class="cuenta-icono"><span>02</span></div>
                <div class="cuenta-opcion-texto">
                    <h3>Datos de acceso</h3>
                    <p>Cambia tu nombre de usuario y correo electrónico.</p>
                </div>
                <span class="cuenta-flecha">›</span>
            </a>

            <a href="seguridad.php" class="cuenta-opcion">
                <div class="cuenta-icono"><span>03</span></div>
                <div class="cuenta-opcion-texto">
                    <h3>Seguridad</h3>
                    <p>Actualiza la contraseña de tu cuenta.</p>
                </div>
                <span class="cuenta-flecha">›</span>
            </a>

        </section>

    </div>

</div>

<?php include 'includes/pie.php'; ?>

