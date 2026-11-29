<?php
/* Recibe los formularios pequeños (favoritos, carrito) y redirige de vuelta. */
require_once 'includes/helpers.php';
require_once 'modelo/productos.php';
require_once 'modelo/carrito.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') ir('index.php');

$accion = $_POST['accion'] ?? '';
$idc = compradorActual();

/* Guardar o quitar de favoritos */
if ($accion === 'favorito') {
    $volver = volverSeguro($_POST['volver'] ?? 'index.php');
    exigirSesion($volver, 'Inicia sesión para guardar favoritos.');
    alternarFavorito($idc, (int)($_POST['id_producto'] ?? 0));
    ir($volver);
}

/* Agregar al carrito (o comprar ahora) */
if ($accion === 'agregar') {
    $idp = (int)($_POST['id_producto'] ?? 0);
    $cant = max(1, (int)($_POST['cantidad'] ?? 1));
    $destino = 'producto.php?id=' . $idp;
    exigirSesion($destino, 'Inicia sesión para agregar productos a tu carrito.');

    $r = agregarAlCarrito($idc, $idp, $cant);
    if (!$r['ok']) {
        avisar($r['mensaje'], 'error');
        ir(isset($_POST['comprar_ya']) && ($r['ya'] ?? 0) > 0 ? 'pagar.php' : $destino);
    }
    if (isset($_POST['comprar_ya'])) ir('pagar.php');
    avisar($r['mensaje']);
    ir($destino);
}

/* Cambiar cantidad o quitar del carrito */
if ($accion === 'cantidad' || $accion === 'quitar') {
    exigirSesion('carrito.php');
    $cant = $accion === 'quitar' ? 0 : (int)($_POST['cantidad'] ?? 0);
    avisar(cambiarCantidad($idc, (int)($_POST['id_detalle'] ?? 0), $cant));
    ir('carrito.php');
}


ir('index.php');
