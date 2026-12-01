<?php
require_once 'includes/helpers.php';
require_once 'modelo/cuenta.php';

/* Identificar quién inició sesión */
$rol = vendedorActual() ? 'vendedor' : (compradorActual() ? 'comprador' : null);

if (!$rol) {
    $_SESSION['volver'] = 'perfil.php';
    avisar('Inicia sesión para modificar tu perfil.', 'error');
    ir('login.php');
}

$id = $rol === 'vendedor' ? (int)vendedorActual() : (int)compradorActual();

$cuenta = obtenerCuenta($rol, $id);

if (!$cuenta) {
    ir('logout.php');
}

/* Procesar el formulario */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nombres      = trim($_POST['nombres'] ?? '');
    $apellidos    = trim($_POST['apellidos'] ?? '');
    $telefono     = trim($_POST['telefono'] ?? '');
    $taller       = trim($_POST['nombre_taller'] ?? '');
    $departamento = trim($_POST['departamento'] ?? '');
    $descripcion  = trim($_POST['descripcion'] ?? '');

    $errores = [];

    if ($nombres === '' || $apellidos === '') {
        $errores[] = 'Escribe tus nombres y apellidos.';
    }

    if (strlen($nombres) > 100 || strlen($apellidos) > 100) {
        $errores[] = 'Los nombres y apellidos son demasiado largos.';
    }

    if ($telefono !== '' && !preg_match('/^[0-9+() -]{6,20}$/', $telefono)) {
        $errores[] = 'El teléfono no tiene un formato válido.';
    }

    if ($rol === 'vendedor') {
        if ($taller === '') {
            $errores[] = 'Escribe el nombre de tu taller.';
        }

        if (strlen($taller) > 150) {
            $errores[] = 'El nombre del taller es demasiado largo.';
        }

        if (!in_array($departamento, DEPARTAMENTOS, true)) {
            $errores[] = 'Elige el departamento de tu taller.';
        }

        if (strlen($descripcion) > 1000) {
            $errores[] = 'La descripción del taller es demasiado larga.';
        }
    }

    if ($errores) {
        $_SESSION['form'] = [
            'nombres' => $nombres,
            'apellidos' => $apellidos,
            'telefono' => $telefono,
            'nombre_taller' => $taller,
            'departamento' => $departamento,
            'descripcion' => $descripcion
        ];

        avisar(implode(' ', $errores), 'error');
        ir('perfil.php');
    }

    guardarDatosCuenta(
        $rol,
        $id,
        $nombres,
        $apellidos,
        $telefono === '' ? null : $telefono,
        $taller,
        $departamento,
        $descripcion === '' ? null : $descripcion
    );

    $_SESSION['nombre'] = $nombres;

    if ($rol === 'vendedor') {
        $_SESSION['taller'] = $taller;
    }

    avisar('Guardamos tus datos.');
    ir('perfil.php');
}

/* Recuperar datos escritos si hubo errores */
$viejo = $_SESSION['form'] ?? [];
unset($_SESSION['form']);

$d = array_merge($cuenta, $viejo);

$titulo_pagina = 'Mi perfil | Chaska Ruway';
$pagina = 'cuenta';

include 'includes/cabecera.php';
?>

<h1 class="pagina-titulo">Mi perfil</h1>

<div class="cuenta dos-columnas perfil-edicion">

    <form method="post" action="perfil.php" class="caja">

        <h2><?= $rol === 'vendedor' ? 'Datos personales y del taller' : 'Mis datos personales' ?></h2>

        <div class="fila-campos">
            <div class="campo">
                <label for="nombres">Nombres</label>
                <input
                    type="text"
                    id="nombres"
                    name="nombres"
                    maxlength="100"
                    value="<?= e($d['nombres']) ?>"
                    autocomplete="given-name"
                    required
                >
            </div>

            <div class="campo">
                <label for="apellidos">Apellidos</label>
                <input
                    type="text"
                    id="apellidos"
                    name="apellidos"
                    maxlength="100"
                    value="<?= e($d['apellidos']) ?>"
                    autocomplete="family-name"
                    required
                >
            </div>
        </div>

        <div class="campo">
            <label for="telefono">Teléfono (opcional)</label>
            <input
                type="text"
                id="telefono"
                name="telefono"
                maxlength="20"
                value="<?= e($d['telefono']) ?>"
                autocomplete="tel"
            >
        </div>

        <?php if ($rol === 'vendedor'): ?>

            <div class="campo">
                <label for="nombre_taller">Nombre del taller</label>
                <input
                    type="text"
                    id="nombre_taller"
                    name="nombre_taller"
                    maxlength="150"
                    value="<?= e($d['nombre_taller']) ?>"
                    required
                >
            </div>

            <div class="campo">
                <label for="departamento">Departamento</label>
                <select id="departamento" name="departamento" required>
                    <option value="">Elige un departamento</option>

                    <?php foreach (DEPARTAMENTOS as $dep): ?>
                        <option
                            value="<?= e($dep) ?>"
                            <?= $d['departamento'] === $dep ? 'selected' : '' ?>
                        >
                            <?= e($dep) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="campo">
                <label for="descripcion">Sobre tu taller</label>
                <textarea
                    id="descripcion"
                    name="descripcion"
                    maxlength="1000"
                    placeholder="¿Qué piezas hacen y con qué técnica?"
                ><?= e($d['descripcion']) ?></textarea>

                <p class="ayuda">
                    Esto lo ven los compradores en la página de tus productos.
                </p>
            </div>

        <?php endif; ?>

        <button class="boton" type="submit">Guardar cambios</button>
        <a href="cuenta.php" class="boton">Volver a mi cuenta</a>

    </form>

</div>

<?php include 'includes/pie.php'; ?>
