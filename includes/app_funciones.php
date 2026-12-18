<?php
/**
 * Funciones comunes de la aplicación (seguridad, enlaces de pago, CSRF).
 *
 * Están aquí y NO en config/config.php para no tocar la configuración que ya
 * funciona en el hosting: config.php y database.php quedan exactamente como estaban.
 * Este archivo carga config.php por su cuenta, así que basta con incluir este.
 */
require_once __DIR__ . '/../config/config.php';

if (!function_exists('csrfToken')) {

    /** true si la petición llega desde el propio ordenador (XAMPP en local). */
    function esEntornoLocal() {
        $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? '')));
        return PHP_SAPI === 'cli' || in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true);
    }

    function esHttps() {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    }

    /**
     * Vuelve a enviar la cookie de sesión con atributos seguros:
     *  - HttpOnly: JavaScript no puede leerla;
     *  - SameSite=Lax: otras webs no pueden enviar peticiones con tu sesión;
     *  - Secure: solo viaja por HTTPS cuando el sitio va por HTTPS.
     * (config.php ya ha iniciado la sesión, por eso se reescribe la cookie aquí.)
     */
    function reforzarCookieSesion() {
        if (PHP_SAPI === 'cli' || session_status() !== PHP_SESSION_ACTIVE || headers_sent()) return;
        setcookie(session_name(), session_id(), [
            'expires'  => 0,
            'path'     => '/',
            'secure'   => esHttps(),
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    }

    /**
     * URL pública base de la aplicación (sin barra final).
     * Se puede fijar con la clave `app_url` de la tabla configuracion
     * (ej. https://www.plan-ito.es/planitopagos); si no, se detecta sola.
     */
    function appUrl() {
        $fija = trim((string)getConfig('app_url'));
        if ($fija !== '') return rtrim($fija, '/');

        $host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $raiz    = str_replace('\\', '/', (string)realpath(__DIR__ . '/..'));
        $docRoot = str_replace('\\', '/', (string)realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
        $ruta    = ($docRoot !== '' && stripos($raiz, $docRoot) === 0) ? substr($raiz, strlen($docRoot)) : '';
        $ruta    = trim($ruta, '/');

        return (esHttps() ? 'https' : 'http') . '://' . $host . ($ruta !== '' ? '/' . $ruta : '');
    }

    /** Secreto interno de la app (para firmar enlaces de pago). Se genera la primera vez. */
    function appSecret() {
        $s = getConfig('app_secret');
        if (empty($s)) {
            $s = bin2hex(random_bytes(32));
            setConfig('app_secret', $s);
        }
        return $s;
    }

    /** Token que firma el enlace de pago de una suscripción (no se puede adivinar cambiando el ID). */
    function tokenPagoSuscripcion($suscripcionId) {
        return substr(hash_hmac('sha256', 'suscripcion:' . (int)$suscripcionId, appSecret()), 0, 32);
    }

    /** Enlace de pago permanente de una suscripción (abre un Checkout de Stripe con el Customer del cliente). */
    function linkPagoSuscripcion($suscripcionId) {
        $id = (int)$suscripcionId;
        return appUrl() . '/stripe/checkout.php?s=' . $id . '&t=' . tokenPagoSuscripcion($id);
    }

    /**
     * Enlace que debe mostrarse para pagar una suscripción local:
     *  - con precio de Stripe y cliente → enlace de Checkout propio (vincula bien el pago);
     *  - si no → el Payment Link antiguo guardado (compatibilidad).
     */
    function urlPagoSuscripcion(array $s) {
        if (!empty($s['stripe_price_id']) && !empty($s['cliente_id'])) {
            return linkPagoSuscripcion($s['id']);
        }
        return $s['stripe_payment_link'] ?? '';
    }

    /**
     * Token CSRF de la sesión. Se envía en cada petición POST (cabecera X-CSRF-Token
     * o campo _csrf) para que otra web no pueda hacer acciones en tu nombre.
     */
    function csrfToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    function csrfValido() {
        $t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf'] ?? ($_GET['_csrf'] ?? ''));
        return is_string($t) && $t !== '' && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $t);
    }

    // Errores: en el hosting NO se muestran al visitante (revelan rutas y datos internos);
    // se siguen registrando en el log de PHP. En local (localhost) sí se ven.
    ini_set('display_errors', esEntornoLocal() ? '1' : '0');
    ini_set('log_errors', '1');

    reforzarCookieSesion();
}
