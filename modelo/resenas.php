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
   La API devuelve todas las reseñas en una sola llamada; aquí se agrupan por producto.
   Si la API no responde, los productos quedan como "Sin reseñas aún". Devuelve [id => ['promedio', 'num']] */
function valoracionesDeProductos(array $ids) {
    $ids = array_flip(array_map('intval', $ids));
    if (!$ids) return [];
    $r = apiResenas('GET');
    if (!$r['ok'] || !is_array($r['datos'])) return [];
    $todas = $r['datos']['datos'] ?? $r['datos'];
    if (!is_array($todas)) return [];

    $porProducto = [];
    foreach ($todas as $x) {
        if (!is_array($x) || ($x['estado_moderacion'] ?? 'Aprobado') !== 'Aprobado') continue;
        $id = (int)($x['id_producto'] ?? 0);
        if (isset($ids[$id])) $porProducto[$id][] = $x;
    }
    $resultado = [];
    foreach ($porProducto as $id => $lista) {
        $resultado[$id] = ['promedio' => promedioResenas($lista), 'num' => count($lista)];
    }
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

/* ---------- Respuestas, ediciones y reacciones ----------
   La API (server.js) solo tiene GET, POST, PUT y DELETE sobre la reseña completa.
   Por eso aquí se toma la reseña, se cambia lo necesario y se guarda con PUT. */
/* Cambia campos de una reseña (PUT /api/resenas/:id hace $set) */
function actualizarResena($id_resena, $cambios) {
    return apiResenas('PUT', '/' . rawurlencode($id_resena), $cambios);
}

const REACCIONES = ['me_gusta', 'me_encanta', 'me_divierte', 'me_asombra', 'me_entristece', 'me_enoja'];

function ahoraISO() { return gmdate('Y-m-d\TH:i:s\Z'); }

function hilosDe($resena) {
    return array_values(array_filter(is_array($resena['hilos_respuesta'] ?? null) ? $resena['hilos_respuesta'] : [], 'is_array'));
}
function guardarHilos($id_resena, $hilos) {
    return actualizarResena($id_resena, ['hilos_respuesta' => array_values($hilos)]);
}

function agregarRespuesta($resena, $respuesta) {
    $hilos = hilosDe($resena);
    $hilos[] = $respuesta + [
        'id_respuesta' => 'r' . bin2hex(random_bytes(6)),
        'fecha'        => ahoraISO(),
        'likes'        => 0,
        'likes_por'    => [],
        'reacciones'   => [],
    ];
    return guardarHilos($resena['_id'], $hilos);
}

function actualizarRespuesta($resena, $id_respuesta, $comentario) {
    $hilos = hilosDe($resena);
    foreach ($hilos as &$h) {
        if ((string)($h['id_respuesta'] ?? '') === $id_respuesta) {
            $h['comentario'] = $comentario;
            $h['editado'] = ahoraISO();
        }
    }
    unset($h);
    return guardarHilos($resena['_id'], $hilos);
}

/* Borra varias respuestas de una vez (una respuesta y todas las que cuelgan de ella) */
function eliminarRespuestas($resena, array $ids) {
    $hilos = array_filter(hilosDe($resena), function ($h) use ($ids) {
        return !in_array((string)($h['id_respuesta'] ?? ''), $ids, true);
    });
    return guardarHilos($resena['_id'], $hilos);
}

/* Reacciones guardadas como [{usuario, tipo}]. Los "me gusta" antiguos (likes_por) cuentan como me_gusta. */
function reaccionesDe($doc) {
    if (is_array($doc['reacciones'] ?? null)) {
        $lista = [];
        foreach ($doc['reacciones'] as $x) {
            if (is_array($x) && is_string($x['usuario'] ?? null) && in_array($x['tipo'] ?? '', REACCIONES, true)) {
                $lista[] = ['usuario' => $x['usuario'], 'tipo' => $x['tipo']];
            }
        }
        return $lista;
    }
    $lista = [];
    foreach (is_array($doc['likes_por'] ?? null) ? $doc['likes_por'] : [] as $u) {
        if (is_string($u)) $lista[] = ['usuario' => $u, 'tipo' => 'me_gusta'];
    }
    return $lista;
}

function reaccionDe($doc, $usuario) {
    foreach (reaccionesDe($doc) as $x) if ($x['usuario'] === $usuario) return $x['tipo'];
    return null;
}

/* Pone (o quita, si $tipo es '') la reacción de un usuario. Devuelve los campos a guardar.
   likes y likes_por se mantienen para que lo antiguo siga funcionando. */
function camposConReaccion($doc, $usuario, $tipo) {
    $lista = array_values(array_filter(reaccionesDe($doc), function ($x) use ($usuario) { return $x['usuario'] !== $usuario; }));
    if ($tipo !== '') $lista[] = ['usuario' => $usuario, 'tipo' => $tipo];
    return ['reacciones' => $lista, 'likes' => count($lista), 'likes_por' => array_column($lista, 'usuario')];
}

function reaccionarResena($resena, $usuario, $tipo) {
    return actualizarResena($resena['_id'], camposConReaccion($resena, $usuario, $tipo));
}

function reaccionarRespuesta($resena, $id_respuesta, $usuario, $tipo) {
    $hilos = hilosDe($resena);
    foreach ($hilos as &$h) {
        if ((string)($h['id_respuesta'] ?? '') === $id_respuesta) $h = array_merge($h, camposConReaccion($h, $usuario, $tipo));
    }
    unset($h);
    return guardarHilos($resena['_id'], $hilos);
}

/* Resumen para mostrar: total, cuántas de cada tipo y las 3 más usadas */
function resumenReacciones($doc) {
    $conteo = [];
    foreach (reaccionesDe($doc) as $x) $conteo[$x['tipo']] = ($conteo[$x['tipo']] ?? 0) + 1;
    arsort($conteo);
    return ['total' => array_sum($conteo), 'conteo' => (object)$conteo, 'top' => array_slice(array_keys($conteo), 0, 3)];
}