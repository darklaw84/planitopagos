<?php
/**
 * Configuración general del sistema
 */

// Iniciar sesión si no está iniciada
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Zona horaria
date_default_timezone_set('Europe/Madrid');

// Mostrar errores en desarrollo (cambiar a 0 en producción)
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Nombre de la aplicación
define('APP_NAME', 'Plan-ito Pagos');

// URL del logo (puede ser una URL externa o una ruta local relativa)
// Para usarlo en local, sustituye por: assets/img/logo.png (y guarda el archivo ahí)
define('APP_LOGO', 'https://www.plan-ito.es/logo.png');

// Cargar conexión a la base de datos
require_once __DIR__ . '/database.php';

/**
 * Obtener un valor de configuración desde la BD
 */
function getConfig($clave) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT valor FROM configuracion WHERE clave = ?");
    $stmt->execute([$clave]);
    $row = $stmt->fetch();
    return $row ? $row['valor'] : null;
}

/**
 * Guardar un valor de configuración
 */
function setConfig($clave, $valor) {
    global $pdo;
    $stmt = $pdo->prepare("INSERT INTO configuracion (clave, valor) VALUES (?, ?)
                           ON DUPLICATE KEY UPDATE valor = VALUES(valor)");
    return $stmt->execute([$clave, $valor]);
}

/**
 * Registrar actividad en el log
 */
function logActividad($accion, $descripcion = '') {
    global $pdo;
    $usuario_id = $_SESSION['usuario_id'] ?? null;
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'CLI';
    $stmt = $pdo->prepare("INSERT INTO log_actividad (usuario_id, accion, descripcion, ip)
                           VALUES (?, ?, ?, ?)");
    $stmt->execute([$usuario_id, $accion, $descripcion, $ip]);
}

/**
 * Respuesta JSON estandarizada
 */
function jsonResponse($success, $message = '', $data = []) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data'    => $data
    ]);
    exit;
}

/**
 * Devuelve el siguiente número correlativo de factura (e incrementa el contador)
 * Atómico: usa SELECT ... FOR UPDATE dentro de una transacción.
 * IMPORTANTE: el caller debe estar dentro de una transacción.
 */
function generarSiguienteNumeroFactura() {
    global $pdo;
    $prefijo = getConfig('factura_prefijo') ?? 'FAC-';
    $digitos = (int)(getConfig('factura_digitos') ?: 4);

    $stmt = $pdo->prepare("SELECT valor FROM configuracion WHERE clave = 'factura_proximo_numero' FOR UPDATE");
    $stmt->execute();
    $valor = $stmt->fetchColumn();
    $siguiente = ($valor === false || $valor === null || $valor === '') ? 1 : (int)$valor;

    $numero = $prefijo . str_pad($siguiente, $digitos, '0', STR_PAD_LEFT);

    $upd = $pdo->prepare("UPDATE configuracion SET valor = ? WHERE clave = 'factura_proximo_numero'");
    $upd->execute([(string)($siguiente + 1)]);
    if ($upd->rowCount() === 0) {
        $ins = $pdo->prepare("INSERT INTO configuracion (clave, valor) VALUES ('factura_proximo_numero', ?)");
        $ins->execute([(string)($siguiente + 1)]);
    }

    return $numero;
}

/**
 * Asigna número de factura a un pago si todavía no lo tiene (con nuestro prefijo).
 * Devuelve el número final del pago (ya sea el nuevo o el que ya tenía).
 * Si el pago no está en estado 'pagado', no se asigna número.
 */
function asignarNumeroFacturaSiPagado($pago_id) {
    global $pdo;
    $prefijo = getConfig('factura_prefijo') ?? 'FAC-';

    $stmt = $pdo->prepare("SELECT numero_factura, estado FROM pagos WHERE id = ?");
    $stmt->execute([$pago_id]);
    $row = $stmt->fetch();
    if (!$row || $row['estado'] !== 'pagado') return null;

    if (!empty($row['numero_factura']) && strpos($row['numero_factura'], $prefijo) === 0) {
        return $row['numero_factura'];
    }

    // Necesita asignación
    $iniciada = false;
    if (!$pdo->inTransaction()) {
        $pdo->beginTransaction();
        $iniciada = true;
    }
    try {
        $nuevo = generarSiguienteNumeroFactura();
        $stmt = $pdo->prepare("UPDATE pagos SET numero_factura = ? WHERE id = ?");
        $stmt->execute([$nuevo, $pago_id]);
        if ($iniciada) $pdo->commit();
        return $nuevo;
    } catch (Exception $e) {
        if ($iniciada && $pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
