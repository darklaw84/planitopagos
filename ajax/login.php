<?php
/**
 * AJAX: Procesar el login
 *
 * Seguridad:
 *  - Token CSRF obligatorio (lo añade el JS de includes/header.php).
 *  - Máximo LOGIN_MAX_INTENTOS fallidos por IP cada LOGIN_VENTANA_MIN minutos.
 *  - Se regenera el ID de sesión al entrar (evita fijación de sesión).
 *  - Mensajes de error genéricos: no revelan si el usuario existe ni detalles internos.
 */
require_once __DIR__ . '/../includes/app_funciones.php';

const LOGIN_MAX_INTENTOS = 8;
const LOGIN_VENTANA_MIN  = 15;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    jsonResponse(false, 'Método no permitido');
}
if (!csrfValido()) {
    http_response_code(403);
    jsonResponse(false, 'La página ha caducado. Recárgala e inténtalo de nuevo.');
}

$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$ip       = $_SERVER['REMOTE_ADDR'] ?? 'desconocida';

if ($username === '' || $password === '') {
    jsonResponse(false, 'Introduce usuario y contraseña');
}

try {
    // Límite de intentos fallidos por IP
    $st = $pdo->prepare("SELECT COUNT(*) FROM log_actividad
                         WHERE accion = 'LOGIN_FALLIDO' AND ip = ?
                           AND fecha > (NOW() - INTERVAL " . LOGIN_VENTANA_MIN . " MINUTE)");
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= LOGIN_MAX_INTENTOS) {
        http_response_code(429);
        jsonResponse(false, 'Demasiados intentos fallidos. Espera ' . LOGIN_VENTANA_MIN . ' minutos e inténtalo de nuevo.');
    }

    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE username = ? AND activo = 1 LIMIT 1");
    $stmt->execute([$username]);
    $usuario = $stmt->fetch();

    if (!$usuario || !password_verify($password, $usuario['password'])) {
        logActividad('LOGIN_FALLIDO', 'Intento con usuario: ' . mb_substr($username, 0, 50));
        jsonResponse(false, 'Usuario o contraseña incorrectos');
    }

    // Actualizar el hash si PHP recomienda un algoritmo/coste más nuevo
    if (password_needs_rehash($usuario['password'], PASSWORD_DEFAULT)) {
        $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), $usuario['id']]);
    }

    // Nuevo ID de sesión al autenticarse (y nuevo token CSRF)
    session_regenerate_id(true);
    reforzarCookieSesion();   // la cookie nueva también con HttpOnly / SameSite / Secure
    unset($_SESSION['csrf_token']);

    $_SESSION['usuario_id'] = $usuario['id'];
    $_SESSION['username']   = $usuario['username'];
    $_SESSION['nombre']     = $usuario['nombre'];
    $_SESSION['email']      = $usuario['email'];
    $_SESSION['rol']        = $usuario['rol'];

    logActividad('LOGIN', "Usuario {$usuario['username']} ha iniciado sesión");

    $redirect = $usuario['rol'] === 'admin' ? 'admin/index.php' : 'cliente/index.php';

    jsonResponse(true, 'Acceso correcto', ['redirect' => $redirect]);

} catch (Exception $e) {
    error_log('Planito login: ' . $e->getMessage());
    jsonResponse(false, 'No se ha podido iniciar sesión. Inténtalo de nuevo más tarde.');
}
