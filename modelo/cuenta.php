<?php
/* Consultas de la cuenta: datos personales y contraseña, para compradores y vendedores */
require_once __DIR__ . '/../includes/helpers.php';

function obtenerCuenta($rol, $id) {
    if ($rol === 'vendedor') {
        return fila("SELECT id_vendedor AS id, username, email, nombres, apellidos, telefono,
                            nombre_taller, departamento, descripcion, fecha_registro
                     FROM Vendedores WHERE id_vendedor = ?", "i", $id);
    }
    return fila("SELECT id_comprador AS id, username, email, nombres, apellidos, telefono, fecha_registro
                 FROM Compradores WHERE id_comprador = ?", "i", $id);
}

/* Los datos del taller solo se guardan si la cuenta es de vendedor */
function guardarDatosCuenta($rol, $id, $nombres, $apellidos, $telefono, $taller = null, $departamento = null, $descripcion = null) {
    if ($rol === 'vendedor') {
        ejecutar("UPDATE Vendedores
                  SET nombres = ?, apellidos = ?, telefono = ?, nombre_taller = ?, departamento = ?, descripcion = ?
                  WHERE id_vendedor = ?", "ssssssi", $nombres, $apellidos, $telefono, $taller, $departamento, $descripcion, $id);
    } else {
        ejecutar("UPDATE Compradores SET nombres = ?, apellidos = ?, telefono = ? WHERE id_comprador = ?",
                 "sssi", $nombres, $apellidos, $telefono, $id);
    }
}

/* Devuelve id y password_hash, que es lo que necesita verificarClave() */
function cuentaParaClave($rol, $id) {
    if ($rol === 'vendedor') {
        return fila("SELECT id_vendedor AS id, password_hash FROM Vendedores WHERE id_vendedor = ?", "i", $id);
    }
    return fila("SELECT id_comprador AS id, password_hash FROM Compradores WHERE id_comprador = ?", "i", $id);
}

function cambiarClaveCuenta($rol, $id, $clave_nueva) {
    $hash = password_hash($clave_nueva, PASSWORD_DEFAULT);
    if ($rol === 'vendedor') {
        ejecutar("UPDATE Vendedores SET password_hash = ? WHERE id_vendedor = ?", "si", $hash, $id);
    } else {
        ejecutar("UPDATE Compradores SET password_hash = ? WHERE id_comprador = ?", "si", $hash, $id);
    }
}


function usernameExiste($rol, $username, $id) {
    if ($rol === 'vendedor') {
        return fila(
            "SELECT id_vendedor FROM Vendedores
             WHERE username = ? AND id_vendedor <> ?",
            "si",
            $username,
            $id
        );
    }

    return fila(
        "SELECT id_comprador FROM Compradores
         WHERE username = ? AND id_comprador <> ?",
        "si",
        $username,
        $id
    );
}

function emailExiste($rol, $email, $id) {
    if ($rol === 'vendedor') {
        return fila(
            "SELECT id_vendedor FROM Vendedores
             WHERE email = ? AND id_vendedor <> ?",
            "si",
            $email,
            $id
        );
    }

    return fila(
        "SELECT id_comprador FROM Compradores
         WHERE email = ? AND id_comprador <> ?",
        "si",
        $email,
        $id
    );
}

function actualizarAccesoCuenta($rol, $id, $username, $email) {
    if ($rol === 'vendedor') {
        ejecutar(
            "UPDATE Vendedores
             SET username = ?, email = ?
             WHERE id_vendedor = ?",
            "ssi",
            $username,
            $email,
            $id
        );
    } else {
        ejecutar(
            "UPDATE Compradores
             SET username = ?, email = ?
             WHERE id_comprador = ?",
            "ssi",
            $username,
            $email,
            $id
        );
    }
}

echo "SE CARGO EL MODELO DE CUENTA";
