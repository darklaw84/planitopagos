<?php
/**
 * AJAX: Guardar configuración
 *
 * Solo se aceptan las claves de la lista CLAVES_CONFIG (antes se guardaba cualquier
 * campo recibido, incluso claves internas como app_secret).
 * Las claves secretas de Stripe solo se cambian si se escribe un valor nuevo:
 * si el campo llega vacío, se conserva la guardada.
 */
require_once '../includes/auth.php';
requireAdminAjax();

const CLAVES_CONFIG = [
    'stripe_mode', 'stripe_publishable_key', 'stripe_secret_key', 'stripe_webhook_secret',
    'empresa_nombre', 'empresa_cif', 'empresa_direccion', 'empresa_ciudad', 'empresa_cp',
    'empresa_telefono', 'empresa_email', 'empresa_web',
    'factura_prefijo', 'factura_iva', 'factura_proximo_numero', 'factura_digitos'
];
const CLAVES_SECRETAS = ['stripe_secret_key', 'stripe_webhook_secret'];

try {
    $guardar = [];
    foreach (CLAVES_CONFIG as $clave) {
        if (!array_key_exists($clave, $_POST) || is_array($_POST[$clave])) continue;
        $valor = trim((string)$_POST[$clave]);

        if (in_array($clave, CLAVES_SECRETAS, true) && $valor === '') continue; // conservar la actual

        switch ($clave) {
            case 'stripe_secret_key':
                if (!preg_match('/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/', $valor)) jsonResponse(false, 'La Secret Key debe empezar por sk_test_, sk_live_, rk_test_ o rk_live_.');
                break;
            case 'stripe_webhook_secret':
                if (!preg_match('/^whsec_[A-Za-z0-9]+$/', $valor)) jsonResponse(false, 'El Webhook Signing Secret debe empezar por whsec_.');
                break;
            case 'stripe_publishable_key':
                if ($valor !== '' && !preg_match('/^pk_(test|live)_[A-Za-z0-9]+$/', $valor)) jsonResponse(false, 'La Publishable Key debe empezar por pk_test_ o pk_live_.');
                break;
            case 'stripe_mode':
                if (!in_array($valor, ['test', 'live'], true)) jsonResponse(false, 'Modo de Stripe no válido.');
                break;
            case 'factura_iva':
                if (!is_numeric(str_replace(',', '.', $valor))) jsonResponse(false, 'El IVA debe ser un número.');
                $valor = str_replace(',', '.', $valor);
                break;
            case 'factura_proximo_numero':
            case 'factura_digitos':
                if (!ctype_digit($valor) || (int)$valor < 1) jsonResponse(false, 'Los campos de numeración deben ser números enteros positivos.');
                break;
            case 'empresa_email':
                if ($valor !== '' && !filter_var($valor, FILTER_VALIDATE_EMAIL)) jsonResponse(false, 'El email de empresa no es válido.');
                break;
        }
        $guardar[$clave] = mb_substr($valor, 0, 500);
    }

    foreach ($guardar as $clave => $valor) {
        setConfig($clave, $valor);
    }

    // En el log solo los nombres de las claves, nunca los valores
    logActividad('CONFIG_ACTUALIZADA', 'Claves: ' . implode(', ', array_keys($guardar)));
    jsonResponse(true, count($guardar) . ' valores guardados correctamente');

} catch (Exception $e) {
    error_log('Planito configuracion_guardar: ' . $e->getMessage());
    jsonResponse(false, 'No se pudo guardar la configuración.');
}
