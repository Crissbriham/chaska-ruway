<?php
/* Endpoint JSON de reseñas.
   El navegador habla solo con este archivo. Aquí se valida la sesión y los permisos
   y recién después se llama a la API REST (Node + MongoDB) desde modelo/resenas.php.

   GET  resenas_api.php?id_producto=15
   POST resenas_api.php   cuerpo JSON: {"accion": "...", "id_producto": 15, ...}
        acciones: crear, responder, editar_resena, editar_respuesta, reaccionar,
                  like_resena, like_respuesta, eliminar_resena, eliminar_respuesta */
require_once 'includes/helpers.php';
require_once 'modelo/productos.php';
require_once 'modelo/resenas.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const MAX_TITULO = 150;
const MAX_COMENTARIO_RESENA = 1000;
const MAX_COMENTARIO_RESPUESTA = 500;

/* ---------- Salidas ---------- */
function salida($datos, $codigo = 200) {
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function fallo($mensaje, $codigo = 400) {
    salida(['ok' => false, 'error' => $mensaje], $codigo);
}
/* Resultado de una escritura en la API */
function terminar($r) {
    if (!$r['ok']) {
        error_log('[resenas_api] ' . $r['error']);
        fallo('No se pudo completar la acción en el servidor de reseñas.', 502);
    }
    salida(['ok' => true]);
}

/* ---------- Utilidades de texto ---------- */
function limpiar($t) { return is_string($t) ? trim($t) : ''; }
function largo($t) { return function_exists('mb_strlen') ? mb_strlen($t) : strlen($t); }
function recortar($t, $n) { return function_exists('mb_substr') ? mb_substr($t, 0, $n) : substr($t, 0, $n); }

/* ---------- Identidad (siempre sale de la sesión, nunca del navegador) ----------
   'clave' distingue compradores y vendedores aunque tengan el mismo número de id. */
function identidad() {
    if (vendedorActual()) {
        $id = (int)vendedorActual();
        return ['tipo' => 'vendedor', 'id' => $id, 'clave' => 'v:' . $id,
                'username' => (string)($_SESSION['taller'] ?? 'Taller'), 'rol' => 'Vendedor'];
    }
    if (compradorActual()) {
        $id = (int)compradorActual();
        return ['tipo' => 'comprador', 'id' => $id, 'clave' => 'c:' . $id,
                'username' => (string)($_SESSION['nombre'] ?? 'Comprador'), 'rol' => 'Comprador'];
    }
    return null;
}

function esDueno($producto, $ident) {
    return $ident && $producto && $ident['tipo'] === 'vendedor'
        && (int)$producto['id_vendedor'] === $ident['id'];
}

/* Un producto oculto solo lo ve su artesano */
function productoVisible($id_producto, $ident) {
    $p = $id_producto > 0 ? obtenerProductoPorId($id_producto) : null;
    if ($p && !$p['visible'] && !esDueno($p, $ident)) return null;
    return $p;
}

function buscarResena($resenas, $id) {
    foreach ($resenas as $r) if ($r['_id'] === $id) return $r;
    return null;
}
function buscarRespuesta($resena, $id_respuesta) {
    $hilos = is_array($resena['hilos_respuesta'] ?? null) ? $resena['hilos_respuesta'] : [];
    foreach ($hilos as $h) {
        if (is_array($h) && (string)($h['id_respuesta'] ?? '') === $id_respuesta) return $h;
    }
    return null;
}
function estadoVisible($r) {
    return ($r['estado_moderacion'] ?? 'Aprobado') === 'Aprobado';
}

/* Ids de una respuesta y de todas las que cuelgan de ella (a cualquier nivel).
   Van de las más profundas a la propia respuesta, para borrar siempre de abajo hacia arriba. */
function idsConDescendientes($resena, $id_respuesta) {
    $hilos = is_array($resena['hilos_respuesta'] ?? null) ? $resena['hilos_respuesta'] : [];
    $ids = [$id_respuesta];
    for ($i = 0; $i < count($ids); $i++) {
        foreach ($hilos as $h) {
            if (!is_array($h) || !is_array($h['responde_a'] ?? null)) continue;
            $hijo = (string)($h['id_respuesta'] ?? '');
            $padre = (string)($h['responde_a']['id_respuesta'] ?? '');
            if ($hijo !== '' && $padre === $ids[$i] && !in_array($hijo, $ids, true)) $ids[] = $hijo;
        }
    }
    return array_reverse($ids);
}

/* ---------- Formato de salida para el navegador (sin datos internos) ---------- */
function prepararRespuesta($h, $ident, $dueno) {
    $autor = (string)($h['id_usuario'] ?? '');
    $mia = $ident && $autor !== '' && $autor === $ident['clave'];
    $likesPor = is_array($h['likes_por'] ?? null) ? $h['likes_por'] : [];
    $a = is_array($h['responde_a'] ?? null) ? $h['responde_a'] : null;

    return [
        'id_respuesta' => (string)($h['id_respuesta'] ?? ''),
        'username'     => (string)($h['username'] ?? 'Usuario'),
        'rol_usuario'  => (string)($h['rol_usuario'] ?? 'Comprador'),
        'comentario'   => (string)($h['comentario'] ?? ''),
        'fecha'        => $h['fecha'] ?? null,
        'likes'        => (int)($h['likes'] ?? 0),
        'dio_like'     => $ident ? in_array($ident['clave'], $likesPor, true) : false,
        'reacciones'   => resumenReacciones($h),
        'mi_reaccion'  => $ident ? reaccionDe($h, $ident['clave']) : null,
        'editado'      => !empty($h['editado']),
        'responde_a'   => $a ? ['id_respuesta' => (string)($a['id_respuesta'] ?? ''), 'username' => (string)($a['username'] ?? '')] : null,
'permisos' => [
    'eliminar' => (bool)($dueno || $mia),
    'editar' => (bool)$mia,
    'dar_like' => (bool)($ident && !$mia),
    'reaccionar' => (bool)($ident && !$mia)
],
];
}

function prepararResena($r, $ident, $dueno) {
    $mia = $ident && $ident['tipo'] === 'comprador' && (int)($r['id_comprador'] ?? 0) === $ident['id'];
    $likesPor = is_array($r['likes_por'] ?? null) ? $r['likes_por'] : [];
    $perfil = is_array($r['perfil_comprador'] ?? null) ? $r['perfil_comprador'] : [];
    $hilos = [];
    foreach (is_array($r['hilos_respuesta'] ?? null) ? $r['hilos_respuesta'] : [] as $h) {
        if (is_array($h)) $hilos[] = prepararRespuesta($h, $ident, $dueno);
    }

    return [
        'id'                => $r['_id'],
        'puntuacion'        => (int)($r['puntuacion'] ?? 0),
        'titulo'            => (string)($r['titulo'] ?? ''),
        'comentario'        => (string)($r['comentario'] ?? ''),
        'fecha_publicacion' => $r['fecha_publicacion'] ?? null,
        'username'          => (string)($perfil['username'] ?? 'Usuario'),
        'etiqueta'          => (string)($perfil['etiqueta'] ?? ''),
        'multimedia'        => is_array($r['multimedia'] ?? null) ? $r['multimedia'] : [],
        'likes'             => (int)($r['likes'] ?? 0),
        'dio_like'          => $ident ? in_array($ident['clave'], $likesPor, true) : false,
        'reacciones'        => resumenReacciones($r),
        'mi_reaccion'       => $ident ? reaccionDe($r, $ident['clave']) : null,
        'editado'           => !empty($r['editado']),
        'respuestas'        => $hilos,
        'total_respuestas'  => count($hilos),
'permisos' => [
    'eliminar' => (bool)($mia || $dueno),
    'editar' => (bool)$mia,
    'dar_like' => (bool)($ident && !$mia),
    'reaccionar' => (bool)($ident && !$mia),
    'responder' => (bool)$ident
],
    ];
}

/* =====================================================================
   GET: listar reseñas de un producto
   ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $idp = (int)($_GET['id_producto'] ?? 0);
    $ident = identidad();
    $p = productoVisible($idp, $ident);
    if (!$p) fallo('Producto no encontrado.', 404);

    $lista = listarResenasProducto($idp);
    if (!$lista['ok']) {
        error_log('[resenas_api] ' . $lista['error']);
        fallo('No se pudo conectar con el servidor de reseñas.', 502);
    }

    $dueno = esDueno($p, $ident);
    $visibles = array_values(array_filter($lista['resenas'], 'estadoVisible'));

$motivo = null;
if (!$ident) $motivo = 'login';
elseif ($ident['tipo'] === 'vendedor') $motivo = 'vendedor';

    salida([
        'ok'                => true,
        'resenas'           => array_map(function ($r) use ($ident, $dueno) { return prepararResena($r, $ident, $dueno); }, $visibles),
        'total'             => count($visibles),
        'promedio'          => promedioResenas($visibles),
        'sesion'            => $ident ? ['tipo' => $ident['tipo'], 'username' => $ident['username']] : null,
        'puede_resenar'     => $motivo === null,
        'motivo_no_resenar' => $motivo,
    ]);
}

/* =====================================================================
   POST: acciones
   ===================================================================== */
if ($_SERVER['REQUEST_METHOD'] !== 'POST') fallo('Método no permitido.', 405);

// Exigir JSON impide que otro sitio dispare estas acciones con un formulario común
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) fallo('Se esperaba JSON.', 415);
$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) fallo('JSON inválido.');

$ident = identidad();
if (!$ident) fallo('Inicia sesión para continuar.', 401);

$accion = limpiar($in['accion'] ?? '');
$idp = (int)($in['id_producto'] ?? 0);
$p = productoVisible($idp, $ident);
if (!$p) fallo('Producto no encontrado.', 404);
$dueno = esDueno($p, $ident);

$lista = listarResenasProducto($idp);
if (!$lista['ok']) {
    error_log('[resenas_api] ' . $lista['error']);
    fallo('No se pudo conectar con el servidor de reseñas.', 502);
}

/* ---------- Publicar reseña ---------- */
if ($accion === 'crear') {
    if ($ident['tipo'] !== 'comprador') fallo('Solo los compradores pueden publicar reseñas.', 403);

    $punt = (int)($in['puntuacion'] ?? 0);
    $titulo = recortar(limpiar($in['titulo'] ?? ''), MAX_TITULO);
    $coment = limpiar($in['comentario'] ?? '');

    if ($punt < 1 || $punt > 5) fallo('Elige de 1 a 5 estrellas.');
    if ($coment === '') fallo('Escribe un comentario.');
    if (largo($coment) > MAX_COMENTARIO_RESENA) fallo('El comentario es demasiado largo (máximo ' . MAX_COMENTARIO_RESENA . ' caracteres).');

$pedido = null;



    terminar(crearResena([
        'id_producto'       => $idp,
        'id_comprador'      => $ident['id'],
'id_pedido'       => null,
'perfil_comprador'  => ['username' => $ident['username'], 'etiqueta' => 'Comprador'],
        'titulo'            => $titulo,
        'comentario'        => $coment,
        'puntuacion'        => $punt,
        'fecha_publicacion' => gmdate('Y-m-d\TH:i:s\Z'),
        'multimedia'        => [],
        'likes'             => 0,
        'likes_por'         => [],
        'hilos_respuesta'   => [],
        'estado_moderacion' => 'Aprobado',
    ]));
}

/* Desde aquí todas las acciones trabajan sobre una reseña existente de este producto */
$id_resena = limpiar($in['id_resena'] ?? '');
if (!preg_match('/^[a-f0-9]{24}$/i', $id_resena)) fallo('Reseña no válida.');
$resena = buscarResena($lista['resenas'], $id_resena);
if (!$resena) fallo('La reseña no existe.', 404);

$id_respuesta = limpiar($in['id_respuesta'] ?? '');
if ($id_respuesta !== '' && !preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id_respuesta)) fallo('Respuesta no válida.');

$mia = $ident['tipo'] === 'comprador' && (int)($resena['id_comprador'] ?? 0) === $ident['id'];
/* ---------- Editar reseña ---------- */
if ($accion === 'editar_resena') {
    if (!$mia) fallo('Solo quien escribió la reseña puede editarla.', 403);

    $titulo = recortar(limpiar($in['titulo'] ?? ''), MAX_TITULO);
    $coment = limpiar($in['comentario'] ?? '');

    if ($coment === '') fallo('Escribe un comentario.');
    if (largo($coment) > MAX_COMENTARIO_RESENA) {
        fallo('El comentario es demasiado largo (máximo ' . MAX_COMENTARIO_RESENA . ' caracteres).');
    }

    terminar(actualizarResena($id_resena, [
        'titulo' => $titulo,
        'comentario' => $coment,
        'editado' => ahoraISO()
    ]));
}

/* ---------- Editar respuesta ---------- */
if ($accion === 'editar_respuesta') {
    $resp = $id_respuesta !== '' ? buscarRespuesta($resena, $id_respuesta) : null;
    if (!$resp) fallo('La respuesta no existe.', 404);

    $autor = (string)($resp['id_usuario'] ?? '') === $ident['clave'];
    if (!$autor) fallo('Solo quien escribió la respuesta puede editarla.', 403);

    $coment = limpiar($in['comentario'] ?? '');

    if ($coment === '') fallo('Escribe una respuesta.');
    if (largo($coment) > MAX_COMENTARIO_RESPUESTA) {
        fallo('La respuesta es demasiado larga (máximo ' . MAX_COMENTARIO_RESPUESTA . ' caracteres).');
    }

    terminar(actualizarRespuesta($resena, $id_respuesta, $coment));
}

/* ---------- Responder (a la reseña o a otra respuesta) ---------- */
if ($accion === 'responder') {
    $coment = limpiar($in['comentario'] ?? '');
    if ($coment === '') fallo('Escribe una respuesta.');
    if (largo($coment) > MAX_COMENTARIO_RESPUESTA) fallo('La respuesta es demasiado larga (máximo ' . MAX_COMENTARIO_RESPUESTA . ' caracteres).');
    if ($ident['tipo'] === 'vendedor' && !$dueno) fallo('Solo el taller dueño de este producto puede responder como vendedor.', 403);

    // Si responde a otra respuesta, se guarda a cuál (de ahí sale el árbol del hilo)
    $responde_a = null;
    $objetivo = limpiar($in['responde_a'] ?? '');
    if ($objetivo !== '') {
        $destino = preg_match('/^[A-Za-z0-9_-]{1,64}$/', $objetivo) ? buscarRespuesta($resena, $objetivo) : null;
        if (!$destino) fallo('La respuesta a la que quieres contestar ya no existe.', 404);
        $responde_a = ['id_respuesta' => (string)$destino['id_respuesta'], 'username' => (string)($destino['username'] ?? '')];
    }

    terminar(agregarRespuesta($resena, [
        'id_usuario'  => $ident['clave'],
        'username'    => $ident['username'],
        'rol_usuario' => $ident['rol'],
        'comentario'  => $coment,
        'responde_a'  => $responde_a,
    ]));
}

/* ---------- Reacciones (una por persona; se puede cambiar o quitar) ----------
   reaccionar: tipo = me_gusta | me_encanta | me_divierte | me_asombra | me_entristece | me_enoja, o '' para quitarla.
   like_resena / like_respuesta: botón rápido, pone "me gusta" o quita la reacción que haya. */
if (in_array($accion, ['reaccionar', 'like_resena', 'like_respuesta'], true)) {
    if ($accion === 'like_respuesta' && $id_respuesta === '') fallo('Respuesta no válida.');
    $resp = null;
    if ($id_respuesta !== '') {
        $resp = buscarRespuesta($resena, $id_respuesta);
        if (!$resp) fallo('La respuesta no existe.', 404);
        $propia = (string)($resp['id_usuario'] ?? '') === $ident['clave'];
    } else {
        $propia = $mia;
    }
    if ($propia) fallo('No puedes reaccionar a lo que tú escribiste.', 403);

    $actual = reaccionDe($resp ?? $resena, $ident['clave']);
    if ($accion === 'reaccionar') {
        $tipo = limpiar($in['tipo'] ?? '');
        if ($tipo !== '' && !in_array($tipo, REACCIONES, true)) fallo('Reacción no válida.');
    } else {
        $tipo = $actual ? '' : 'me_gusta';
    }
    terminar($resp
        ? reaccionarRespuesta($resena, $id_respuesta, $ident['clave'], $tipo)
        : reaccionarResena($resena, $ident['clave'], $tipo));
}

if ($accion === 'eliminar_resena') {
    if (!$mia && !$dueno) {
        fallo('Solo quien escribió la reseña o el taller dueño del producto puede eliminarla.', 403);
    }

    terminar(eliminarResena($id_resena));
}

if ($accion === 'eliminar_respuesta') {
    $resp = $id_respuesta !== '' ? buscarRespuesta($resena, $id_respuesta) : null;
    if (!$resp) fallo('La respuesta no existe.', 404);
    $autor = (string)($resp['id_usuario'] ?? '') === $ident['clave'];
    if (!$autor && !$dueno) fallo('No tienes permiso para eliminar esta respuesta.', 403);

    // Se elimina el comentario junto con todas sus respuestas anidadas
    terminar(eliminarRespuestas($resena, idsConDescendientes($resena, $id_respuesta)));
}

fallo('Acción no reconocida.');