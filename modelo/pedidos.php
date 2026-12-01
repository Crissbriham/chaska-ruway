<?php
/* Direcciones, métodos de pago, compra y pedidos. Sin HTML. */
require_once __DIR__ . '/../includes/helpers.php';

function obtenerDirecciones($id_comprador) {
    return filas("SELECT d.*, cd.alias, cd.predeterminada FROM Comprador_Direccion cd
                  JOIN Direccion d ON d.id_direccion = cd.id_direccion
                  WHERE cd.id_comprador = ? ORDER BY cd.predeterminada DESC, d.id_direccion", "i", $id_comprador);
}

function obtenerMetodosPago($id_comprador) {
    return filas("SELECT mp.id_metodo, mp.nombre, mp.descripcion, cm.alias, cm.ultimos_digitos, COALESCE(cm.predeterminado, 0) AS predeterminado
                  FROM Metodo_Pago mp
                  LEFT JOIN Comprador_MetodoPago cm ON cm.id_metodo = mp.id_metodo AND cm.id_comprador = ?
                  WHERE mp.activo = 1 ORDER BY predeterminado DESC, mp.id_metodo", "i", $id_comprador);
}

/* Guarda una dirección nueva y la liga al comprador. Devuelve su id. */
function crearDireccion($id_comprador, $d) {
    $tel = $d['telefono'] === '' ? null : $d['telefono'];
    $ref = $d['referencia'] === '' ? null : $d['referencia'];
    $id = ejecutar("INSERT INTO Direccion (destinatario, telefono, departamento, provincia, distrito, direccion, referencia)
                    VALUES (?, ?, ?, ?, ?, ?, ?)", "sssssss",
                    $d['destinatario'], $tel, $d['departamento'], $d['provincia'], $d['distrito'], $d['direccion'], $ref);
    $tiene = (int)fila("SELECT COUNT(*) AS n FROM Comprador_Direccion WHERE id_comprador = ?", "i", $id_comprador)['n'];
    $alias = $d['alias'] !== '' ? $d['alias'] : 'Dirección ' . ($tiene + 1);
    ejecutar("INSERT INTO Comprador_Direccion (id_comprador, id_direccion, alias, predeterminada) VALUES (?, ?, ?, ?)",
             "iisi", $id_comprador, $id, $alias, $tiene ? 0 : 1);
    return $id;
}

/* Llama a ProcesarCompraCarrito(id_comprador, id_metodo, id_direccion).
   El procedimiento crea pedido, detalle, pago, envío e historial, descuenta stock y vacía el carrito.
   Devuelve el id del pedido; si algo falla lanza RuntimeException con un mensaje para mostrar. */
function procesarCompra($id_comprador, $id_metodo, $id_direccion) {
    global $conexion;
    try {
        $stmt = $conexion->prepare("CALL ProcesarCompraCarrito(?, ?, ?)");
        $stmt->bind_param("iii", $id_comprador, $id_metodo, $id_direccion);
        $stmt->execute();
        $res = $stmt->get_result();
        $id_pedido = (int)$res->fetch_assoc()['id_pedido'];
        $res->free();
        while ($stmt->more_results()) { $stmt->next_result(); }
        $stmt->close();
        return $id_pedido;
    } catch (mysqli_sql_exception $ex) {
        // 1644 = error lanzado con SIGNAL dentro del procedimiento (mensaje pensado para el cliente)
        if ($ex->getCode() === 1644) throw new RuntimeException($ex->getMessage());
        throw new RuntimeException('No pudimos registrar tu compra. Intenta de nuevo en un momento.');
    }
}

function obtenerPedidos($id_comprador) {
    return filas("SELECT pe.id_pedido, pe.fecha_pedido, pe.estado_pedido, pe.total_pedido,
                  (SELECT mp.nombre FROM Pago pa JOIN Metodo_Pago mp ON mp.id_metodo = pa.id_metodo
                   WHERE pa.id_pedido = pe.id_pedido ORDER BY pa.id_pago DESC LIMIT 1) AS metodo,
                  en.empresa_envio, en.numero_seguimiento, en.estado AS estado_envio,
                  d.distrito, d.provincia, d.direccion
                  FROM Pedidos pe
                  LEFT JOIN Envio en ON en.id_pedido = pe.id_pedido
                  LEFT JOIN Direccion d ON d.id_direccion = en.id_direccion
                  WHERE pe.id_comprador = ? ORDER BY pe.fecha_pedido DESC, pe.id_pedido DESC", "i", $id_comprador);
}

/* Productos de cada pedido, agrupados por id_pedido */
function obtenerDetallePedidos($id_comprador) {
    $detalle = [];
    foreach (filas("SELECT dp.id_pedido, dp.cantidad, dp.precio_unitario, p.id_producto, p.nombre
                    FROM Detalle_Pedidos dp JOIN Pedidos pe ON pe.id_pedido = dp.id_pedido
                    JOIN Productos p ON p.id_producto = dp.id_producto
                    WHERE pe.id_comprador = ? ORDER BY dp.id_detalle", "i", $id_comprador) as $d) {
        $detalle[$d['id_pedido']][] = $d;
    }
    return $detalle;
}

/* Fecha en que cada pedido llegó a cada estado: [id_pedido][id_estado] = fecha */
function obtenerHistorial($id_comprador) {
    $historial = [];
    foreach (filas("SELECT id_pedido, id_estado, MIN(fecha) AS fecha FROM Historial_Compra
                    WHERE id_comprador = ? GROUP BY id_pedido, id_estado", "i", $id_comprador) as $h) {
        $historial[$h['id_pedido']][(int)$h['id_estado']] = $h['fecha'];
    }
    return $historial;
}

function obtenerPasosPedido() {
    return filas("SELECT id_estado, nombre, orden FROM Estado_Pedido WHERE nombre <> 'Cancelado' ORDER BY orden");
}

function obtenerOrdenEstados() {
    return array_column(filas("SELECT nombre, orden FROM Estado_Pedido"), 'orden', 'nombre');
}


/* ---------- Pago simulado: datos según el método ---------- */

/* Tipo de pantalla de pago según el nombre del método en Metodo_Pago */
function tipoMetodoPago($nombre) {
    $n = mb_strtolower((string)$nombre);
    if (str_contains($n, 'tarjeta') || str_contains($n, 'visa') || str_contains($n, 'mastercard')) return 'tarjeta';
    if (str_contains($n, 'yape') || str_contains($n, 'plin')) return 'billetera';
    if (str_contains($n, 'transfer')) return 'transferencia';
    return 'efectivo';
}

/* Revisa los datos del pago antes de crear el pedido.
   Devuelve ['tipo', 'comentario', 'ultimos'] o lanza RuntimeException con el mensaje para el comprador.
   Nunca recibe el número completo de la tarjeta ni el CVV. */
function validarDatosPago($tipo, $post, $total, $nombre_metodo = '') {
    $txt = fn($k) => trim((string)($post[$k] ?? ''));

    if ($tipo === 'tarjeta') {
        $ultimos = $txt('pago_ultimos');
        $marca = $txt('pago_marca');
        $titular = $txt('pago_titular');
        $vence = $txt('pago_vence');
        if (!preg_match('/^\d{4}$/', $ultimos) || !in_array($marca, ['Visa', 'Mastercard'], true)) {
            throw new RuntimeException('Revisa el número de tarjeta.');
        }
        if ($nombre_metodo !== '' && stripos($nombre_metodo, $marca) === false) {
            throw new RuntimeException('Ese número es de una tarjeta ' . $marca . '. Elige "Tarjeta ' . $marca . '" como método de pago.');
        }
        if ($titular === '' || mb_strlen($titular) > 60) throw new RuntimeException('Escribe el nombre que aparece en la tarjeta.');
        if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $vence, $m)) throw new RuntimeException('Escribe el vencimiento como MM/AA.');
        $fin_mes = mktime(23, 59, 59, (int)$m[1] + 1, 0, 2000 + (int)$m[2]);
        if ($fin_mes < time()) throw new RuntimeException('La tarjeta está vencida.');
        return ['tipo' => $tipo, 'ultimos' => $ultimos,
                'comentario' => 'Pago aprobado con ' . $marca . ' terminada en ' . $ultimos . ' (' . $titular . ')'];
    }

    if ($tipo === 'billetera' || $tipo === 'transferencia') {
        $op = $txt('pago_operacion');
        $max = $tipo === 'billetera' ? 10 : 12;
        if (!preg_match('/^\d{6,' . $max . '}$/', $op)) throw new RuntimeException('Escribe el número de operación (solo números, de 6 a ' . $max . ' dígitos).');
        return ['tipo' => $tipo, 'ultimos' => null,
                'comentario' => ($tipo === 'billetera' ? 'Pago aprobado con ' . ($nombre_metodo !== '' ? $nombre_metodo : 'billetera digital') : 'Transferencia confirmada') . ', operación ' . $op];
    }

    // Efectivo contra entrega
    $con = $txt('pago_efectivo');
    $comentario = 'Pago contra entrega en efectivo';
    if ($con !== '') {
        if (!is_numeric($con) || (float)$con < $total) throw new RuntimeException('El monto en efectivo debe ser igual o mayor al total del pedido.');
        $vuelto = (float)$con - $total;
        $comentario .= ': paga con ' . soles($con) . ($vuelto > 0 ? ', llevar vuelto de ' . soles($vuelto) : ', monto exacto');
    }
    return ['tipo' => 'efectivo', 'ultimos' => null, 'comentario' => $comentario];
}

/* Guarda el detalle en el historial del pedido y, si fue tarjeta, sus últimos 4 dígitos para la próxima compra.
   Si algo falla aquí el pedido ya está creado, así que solo se registra el error. */
function registrarDetallePago($id_comprador, $id_pedido, $id_metodo, $pago) {
    try {
        $estado = $pago['tipo'] === 'efectivo' ? 'Pendiente' : 'Pagado';
        ejecutar("UPDATE Historial_Compra SET comentario = ?
                  WHERE id_pedido = ? AND id_estado = (SELECT id_estado FROM Estado_Pedido WHERE nombre = ?)",
                 "sis", $pago['comentario'], $id_pedido, $estado);
        if ($pago['ultimos']) {
            ejecutar("INSERT INTO Comprador_MetodoPago (id_comprador, id_metodo, ultimos_digitos)
                      VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE ultimos_digitos = VALUES(ultimos_digitos)",
                     "iis", $id_comprador, $id_metodo, $pago['ultimos']);
        }
    } catch (mysqli_sql_exception $ex) {
        error_log('[pago] No se guardó el detalle del pago del pedido ' . $id_pedido . ': ' . $ex->getMessage());
    }
}
