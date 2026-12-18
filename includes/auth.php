<?php
/**
 * Helper de autenticación
 * Verifica sesión y rol del usuario
 */

require_once __DIR__ . '/app_funciones.php';

/**
 * Verifica si el usuario está logueado
 */
function isLoggedIn() {
    return isset($_SESSION['usuario_id']);
}

/**
 * Verifica si el usuario es administrador
 */
function isAdmin() {
    return isLoggedIn() && $_SESSION['rol'] === 'admin';
}

/**
 * Verifica si el usuario es cliente
 */
function isCliente() {
    return isLoggedIn() && $_SESSION['rol'] === 'cliente';
}

/**
 * Obliga a estar logueado. Si no, redirige al login
 */
function requireLogin() {
    if (!isLoggedIn()) {
        header("Location: ../index.php");
        exit;
    }
}

/**
 * Requiere rol de administrador
 */
function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        header("Location: ../cliente/index.php");
        exit;
    }
}

/**
 * Requiere rol de cliente
 */
function requireCliente() {
    requireLogin();
    if (!isCliente()) {
        header("Location: ../admin/index.php");
        exit;
    }
}

/**
 * Verifica login para llamadas AJAX (devuelve JSON si no autenticado)
 */
/**
 * Endpoints AJAX que solo LEEN datos: son los únicos que aceptan GET.
 * El resto modifica datos y exige POST con token CSRF.
 */
const AJAX_SOLO_LECTURA = [
    'clientes_listar.php', 'clientes_obtener.php', 'pagos_listar.php', 'suscripciones_listar.php',
    'pagos_cliente_resumen.php', 'stripe_objetos_listar.php', 'stripe_importar_listar.php', 'stripe_test.php'
];

/**
 * Protección CSRF para AJAX: un GET solo a endpoints de lectura; cualquier otra
 * petición debe traer el token de la sesión (lo añade solo el JS de includes/header.php).
 */
function protegerPeticionAjax() {
    $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($metodo === 'GET' || $metodo === 'HEAD') {
        if (!in_array(basename($_SERVER['SCRIPT_NAME'] ?? ''), AJAX_SOLO_LECTURA, true)) {
            http_response_code(405);
            jsonResponse(false, 'Método no permitido.');
        }
        return;
    }
    if (!csrfValido()) {
        http_response_code(403);
        jsonResponse(false, 'La sesión ha caducado o la petición no es válida. Recarga la página e inténtalo de nuevo.');
    }
}

function requireLoginAjax() {
    if (!isLoggedIn()) {
        http_response_code(401);
        jsonResponse(false, 'Sesión no válida. Inicia sesión.');
    }
    protegerPeticionAjax();
}

function requireAdminAjax() {
    requireLoginAjax();
    if (!isAdmin()) {
        jsonResponse(false, 'No tienes permisos para esta acción.');
    }
}
