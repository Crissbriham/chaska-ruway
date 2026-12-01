<?php
/* Mi cuenta: la misma página para compradores y vendedores */
require_once 'includes/helpers.php';
require_once 'modelo/cuenta.php';

$rol = vendedorActual() ? 'vendedor' : (compradorActual() ? 'comprador' : null);
if (!$rol) {
    $_SESSION['volver'] = 'cuenta.php';
    avisar('Inicia sesión para ver tu cuenta.', 'error');
    ir('login.php');
}
$id = $rol === 'vendedor' ? (int)vendedorActual() : (int)compradorActual();
$cuenta = obtenerCuenta($rol, $id);
if (!$cuenta) ir('logout.php');   // la cuenta ya no existe

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    /* ---------- Guardar datos personales (y del taller, si es vendedor) ---------- */
    if ($accion === 'datos') {
        $nombres      = trim($_POST['nombres'] ?? '');
        $apellidos    = trim($_POST['apellidos'] ?? '');
        $telefono     = trim($_POST['telefono'] ?? '');
        $taller       = trim($_POST['nombre_taller'] ?? '');
        $departamento = trim($_POST['departamento'] ?? '');
        $descripcion  = trim($_POST['descripcion'] ?? '');

        $errores = [];
        if ($nombres === '' || $apellidos === '') $errores[] = 'Escribe tus nombres y apellidos.';
        if (strlen($nombres) > 100 || strlen($apellidos) > 100) $errores[] = 'Los nombres y apellidos son demasiado largos.';
        if ($telefono !== '' && !preg_match('/^[0-9+() -]{6,20}$/', $telefono)) {
            $errores[] = 'El teléfono solo puede tener números, espacios, +, guion y paréntesis (de 6 a 20 caracteres).';
        }
        if ($rol === 'vendedor') {
            if ($taller === '') $errores[] = 'Escribe el nombre de tu taller.';
            if (strlen($taller) > 150) $errores[] = 'El nombre del taller es demasiado largo.';
            if (!in_array($departamento, DEPARTAMENTOS, true)) $errores[] = 'Elige el departamento de tu taller.';
            if (strlen($descripcion) > 1000) $errores[] = 'La descripción del taller es demasiado larga (máximo 1000 caracteres).';
        }

        if ($errores) {
            $_SESSION['form'] = ['nombres' => $nombres, 'apellidos' => $apellidos, 'telefono' => $telefono,
                                 'nombre_taller' => $taller, 'departamento' => $departamento, 'descripcion' => $descripcion];
            avisar(implode(' ', $errores), 'error');
            ir('cuenta.php');
        }

        guardarDatosCuenta($rol, $id, $nombres, $apellidos, $telefono === '' ? null : $telefono,
                           $taller, $departamento, $descripcion === '' ? null : $descripcion);
        $_SESSION['nombre'] = $nombres;                    // el saludo del menú
        if ($rol === 'vendedor') $_SESSION['taller'] = $taller;
        avisar('Guardamos tus datos.');
        ir('cuenta.php');
    }

    /* ---------- Cambiar la contraseña ---------- */
    if ($accion === 'clave') {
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
            avisar('La contraseña nueva tiene que ser distinta de la actual.', 'error');
        } else {
            cambiarClaveCuenta($rol, $id, $nueva);
            session_regenerate_id(true);
            avisar('Cambiaste tu contraseña.');
        }
        ir('cuenta.php');
    }

    ir('cuenta.php');
}

$viejo = $_SESSION['form'] ?? [];
unset($_SESSION['form']);
$d = array_merge($cuenta, $viejo);   // si hubo un error, se vuelve a mostrar lo que escribió

$titulo_pagina = 'Mi cuenta | Chaska Ruway';
$pagina = 'cuenta';
include 'includes/cabecera.php';
?>
  <h1 class="pagina-titulo">Mi cuenta</h1>

  <div class="cuenta dos-columnas">
    <form method="post" action="cuenta.php" class="caja">
      <input type="hidden" name="accion" value="datos">
      <h2><?= $rol === 'vendedor' ? 'Datos del taller' : 'Mis datos' ?></h2>

      <div class="fila-campos">
        <div class="campo">
          <label for="usuario">Usuario</label>
          <input type="text" id="usuario" value="<?= e($cuenta['username']) ?>" readonly>
        </div>
        <div class="campo">
          <label for="correo">Correo</label>
          <input type="text" id="correo" value="<?= e($cuenta['email']) ?>" readonly>
        </div>
      </div>
      <p class="ayuda" style="margin:-.5rem 0 1.25rem">El usuario y el correo no se pueden cambiar desde aquí. Cuenta creada el <?= fecha($cuenta['fecha_registro']) ?>.</p>

      <div class="fila-campos">
        <div class="campo">
          <label for="nombres">Nombres</label>
          <input type="text" id="nombres" name="nombres" maxlength="100" value="<?= e($d['nombres']) ?>" autocomplete="given-name" required>
        </div>
        <div class="campo">
          <label for="apellidos">Apellidos</label>
          <input type="text" id="apellidos" name="apellidos" maxlength="100" value="<?= e($d['apellidos']) ?>" autocomplete="family-name" required>
        </div>
      </div>

      <div class="campo">
        <label for="telefono">Teléfono (opcional)</label>
        <input type="text" id="telefono" name="telefono" maxlength="20" value="<?= e($d['telefono']) ?>" autocomplete="tel">
      </div>

      <?php if ($rol === 'vendedor'): ?>
        <div class="campo">
          <label for="nombre_taller">Nombre del taller</label>
          <input type="text" id="nombre_taller" name="nombre_taller" maxlength="150" value="<?= e($d['nombre_taller']) ?>" required>
        </div>
        <div class="campo">
          <label for="departamento">Departamento</label>
          <select id="departamento" name="departamento" required>
            <option value="">Elige un departamento</option>
            <?php foreach (DEPARTAMENTOS as $dep): ?>
              <option value="<?= e($dep) ?>" <?= $d['departamento'] === $dep ? 'selected' : '' ?>><?= e($dep) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="campo">
          <label for="descripcion">Sobre tu taller</label>
          <textarea id="descripcion" name="descripcion" maxlength="1000" placeholder="¿Qué piezas hacen y con qué técnica?"><?= e($d['descripcion']) ?></textarea>
          <p class="ayuda">Esto lo ven los compradores en la página de tus productos.</p>
        </div>
      <?php endif; ?>

      <button class="boton" type="submit">Guardar cambios</button>
    </form>

    <form method="post" action="cuenta.php" class="caja">
      <input type="hidden" name="accion" value="clave">
      <h2>Cambiar contraseña</h2>
      <div class="campo">
        <label for="clave_actual">Contraseña actual</label>
        <input type="password" id="clave_actual" name="clave_actual" autocomplete="current-password" required>
      </div>
      <div class="campo">
        <label for="clave_nueva">Contraseña nueva</label>
        <input type="password" id="clave_nueva" name="clave_nueva" minlength="6" maxlength="72" autocomplete="new-password" required>
        <p class="ayuda">Mínimo 6 caracteres.</p>
      </div>
      <div class="campo">
        <label for="clave_repetir">Repite la contraseña nueva</label>
        <input type="password" id="clave_repetir" name="clave_repetir" minlength="6" maxlength="72" autocomplete="new-password" required>
      </div>
      <button class="boton" type="submit">Cambiar contraseña</button>
    </form>
  </div>
<?php include 'includes/pie.php'; ?>