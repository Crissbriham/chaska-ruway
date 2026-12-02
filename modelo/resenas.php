<?php
/* Cliente de la API REST de reseñas (Node.js + MongoDB).
   Solo PHP habla con la API: el navegador nunca la llama directo.

   Necesita en conexion.php (la clave NO se sube a Git):
     define('API_RESENAS_URL', 'http://158.23.24.60:3000/api/resenas');
     define('API_RESENAS_KEY', 'una-clave-larga-y-secreta'); */
require_once __DIR__ . '/../includes/helpers.php';

if (!defined('API_RESENAS_URL')) define('API_RESENAS_URL', 'http://158.23.24.60:3000/api/resenas');
if (!defined('API_RESENAS_KEY')) define('API_RESENAS_KEY', '');

/* Petición genérica a la API.
   Devuelve ['ok' => bool, 'codigo' => int, 'datos' => mixed, 'error' => string|null] */
function apiResenas($metodo, $ruta = '', $cuerpo = null, $consulta = []) {
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'codigo' => 0, 'datos' => null, 'error' => 'La extensión cURL de PHP no está activada.'];
    }

    $url = rtrim(API_RESENAS_URL, '/') . $ruta . ($consulta ? '?' . http_build_query($consulta) : '');
    $cabeceras = ['Accept: application/json', 'X-API-Key: ' . API_RESENAS_KEY];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $metodo,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT        => 8,
    ]);
    if ($cuerpo !== null) {
        $cabeceras[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($cuerpo, JSON_UNESCAPED_UNICODE));
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $cabeceras);

    $texto  = curl_exec($ch);
    $fallo  = curl_error($ch);
    $codigo = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

    if ($texto === false) {
        return ['ok' => false, 'codigo' => 0, 'datos' => null, 'error' => $fallo !== '' ? $fallo : 'Sin respuesta de la API.'];
    }

    $datos = json_decode($texto, true);
    $ok = $codigo >= 200 && $codigo < 300;
    $error = null;
    if (!$ok) {
        $error = is_array($datos) ? ($datos['mensaje'] ?? $datos['error'] ?? null) : null;
        $error = $error ?: 'HTTP ' . $codigo;
    }
    return ['ok' => $ok, 'codigo' => $codigo, 'datos' => $datos, 'error' => $error];
}

/* El _id de Mongo puede llegar como texto o como {"$oid": "..."} */
function idMongo($r) {
    $id = $r['_id'] ?? '';
    if (is_array($id)) $id = $id['$oid'] ?? '';
    return (string)$id;
}

/* Reseñas de un producto, de la más reciente a la más antigua.
   Devuelve ['ok' => bool, 'error' => string|null, 'resenas' => array] */
function listarResenasProducto($id_producto) {
    $r = apiResenas('GET', '', null, ['id_producto' => (int)$id_producto]);
    if (!$r['ok']) return ['ok' => false, 'error' => $r['error'], 'resenas' => []];

    $todas = $r['datos']['datos'] ?? $r['datos'] ?? [];
    if (!is_array($todas)) $todas = [];

    // Se filtra también aquí por si la API devuelve todas las reseñas
    $resenas = [];
    foreach ($todas as $x) {
        if (is_array($x) && (int)($x['id_producto'] ?? 0) === (int)$id_producto) {
            $x['_id'] = idMongo($x);
            $resenas[] = $x;
        }
    }
    usort($resenas, function ($a, $b) {
        $fa = strtotime((string)($a['fecha_publicacion'] ?? '')) ?: 0;
        $fb = strtotime((string)($b['fecha_publicacion'] ?? '')) ?: 0;
        return $fb <=> $fa;
    });
    return ['ok' => true, 'error' => null, 'resenas' => $resenas];
}

/* Reseña que ya publicó este comprador (o null) */
function resenaDeComprador($resenas, $id_comprador) {
    foreach ($resenas as $r) {
        if ((int)($r['id_comprador'] ?? 0) === (int)$id_comprador) return $r;
    }
    return null;
}

function promedioResenas($resenas) {
    if (!$resenas) return null;
    $suma = 0;
    foreach ($resenas as $r) $suma += (float)($r['puntuacion'] ?? 0);
    return round($suma / count($resenas), 1);
}

/* Promedio y número de reseñas de varios productos (para las tarjetas del catálogo).
   Pide a la API las reseñas de cada producto AL MISMO TIEMPO (curl_multi), así la página no se pone lenta.
   Si la API no responde, esos productos quedan como "Sin reseñas aún". Devuelve [id => ['promedio', 'num']] */
function valoracionesDeProductos(array $ids) {
    $ids = array_values(array_unique(array_map('intval', $ids)));
    if (!$ids || !function_exists('curl_multi_init')) return [];

    $multi = curl_multi_init();
    $hilos = [];
    foreach ($ids as $id) {
        $ch = curl_init(rtrim(API_RESENAS_URL, '/') . '?' . http_build_query(['id_producto' => $id]));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT        => 4,
            CURLOPT_HTTPHEADER     => ['Accept: application/json', 'X-API-Key: ' . API_RESENAS_KEY],
        ]);
        curl_multi_add_handle($multi, $ch);
        $hilos[$id] = $ch;
    }
    do {
        $estado = curl_multi_exec($multi, $activos);
        if ($activos) curl_multi_select($multi, 0.5);
    } while ($activos && $estado === CURLM_OK);

    $resultado = [];
    foreach ($hilos as $id => $ch) {
        $codigo = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $datos = json_decode((string)curl_multi_getcontent($ch), true);
        curl_multi_remove_handle($multi, $ch);
        curl_close($ch);
        if ($codigo < 200 || $codigo >= 300 || !is_array($datos)) continue;

        $todas = $datos['datos'] ?? $datos;
        if (!is_array($todas)) continue;
        $propias = array_filter($todas, function ($x) use ($id) {
            return is_array($x) && (int)($x['id_producto'] ?? 0) === $id;
        });
        $resultado[$id] = ['promedio' => promedioResenas($propias), 'num' => count($propias)];
    }
    curl_multi_close($multi);
    return $resultado;
}

/* Pone promedio y num_resenas (de MongoDB) a una lista de productos de MariaDB */
function completarValoraciones(array $productos) {
    $val = valoracionesDeProductos(array_column($productos, 'id_producto'));
    foreach ($productos as &$p) {
        $v = $val[(int)$p['id_producto']] ?? null;
        $p['promedio']    = $v ? $v['promedio'] : null;
        $p['num_resenas'] = $v ? $v['num'] : 0;
    }
    unset($p);
    return $productos;
}

/* ---------- Escritura (cada una devuelve el resultado de apiResenas) ---------- */
function crearResena($documento) {
    return apiResenas('POST', '', $documento);
}

function eliminarResena($id_resena) {
    return apiResenas('DELETE', '/' . rawurlencode($id_resena));
}

function likeResena($id_resena, $usuario) {
    return apiResenas('POST', '/' . rawurlencode($id_resena) . '/like', ['usuario' => $usuario]);
}

function agregarRespuesta($id_resena, $respuesta) {
    return apiResenas('POST', '/' . rawurlencode($id_resena) . '/respuestas', $respuesta);
}
function actualizarResena($id_resena, $cambios) {
    return apiResenas('PUT', '/' . rawurlencode($id_resena), $cambios);
}

function actualizarRespuesta($id_resena, $id_respuesta, $comentario) {
    return apiResenas(
        'PUT',
        '/' . rawurlencode($id_resena) . '/respuestas/' . rawurlencode($id_respuesta),
        ['comentario' => $comentario]
    );
}
function eliminarRespuesta($id_resena, $id_respuesta) {
    return apiResenas('DELETE', '/' . rawurlencode($id_resena) . '/respuestas/' . rawurlencode($id_respuesta));
}

function likeRespuesta($id_resena, $id_respuesta, $usuario) {
    return apiResenas('POST', '/' . rawurlencode($id_resena) . '/respuestas/' . rawurlencode($id_respuesta) . '/like', ['usuario' => $usuario]);
}