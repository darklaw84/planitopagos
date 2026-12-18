<?php
/**
 * Enlace de pago de una suscripción (sustituye a los Payment Links).
 *
 *   /stripe/checkout.php?s=<id suscripción>&t=<token firmado>
 *
 * Es un enlace permanente que se puede enviar al cliente. Cada vez que se abre
 * crea una Checkout Session de Stripe:
 *   - con el Customer del cliente (así el pago queda vinculado a él, no a un
 *     Customer nuevo como pasaba con los Payment Links);
 *   - con metadata cliente_id / suscripcion_id, que el webhook usa para enlazar
 *     la suscripción de Stripe con la local.
 * No requiere login: lo protege el token (HMAC con app_secret).
 */
require_once __DIR__ . '/stripe_helper.php';

function paginaCheckout($titulo, $mensaje, $codigo = 200) {
    http_response_code($codigo);
    header('Content-Type: text/html; charset=utf-8');
    $app = htmlspecialchars(APP_NAME);
    echo "<!DOCTYPE html><html lang='es'><head><meta charset='utf-8'><meta name='viewport' content='width=device-width,initial-scale=1'>"
       . "<title>$app</title></head><body style=\"font-family:Arial,sans-serif;background:linear-gradient(135deg,#E0C3FC,#FFD6E0);min-height:100vh;margin:0;display:flex;align-items:center;justify-content:center;\">"
       . "<div style='background:#fff;padding:32px;border-radius:16px;max-width:480px;box-shadow:0 10px 40px rgba(0,0,0,.1);text-align:center;'>"
       . "<h2 style='margin-top:0;'>" . htmlspecialchars($titulo) . "</h2><p>" . htmlspecialchars($mensaje) . "</p>"
       . "<p style='color:#888;font-size:.85rem;margin-bottom:0;'>$app</p></div></body></html>";
    exit;
}

$id    = (int)($_GET['s'] ?? 0);
$token = (string)($_GET['t'] ?? '');

if ($id <= 0 || $token === '' || !hash_equals(tokenPagoSuscripcion($id), $token)) {
    paginaCheckout('Enlace no válido', 'Este enlace de pago no es correcto. Pide uno nuevo a tu proveedor.', 404);
}

try {
    $st = $pdo->prepare("SELECT * FROM suscripciones WHERE id=?");
    $st->execute([$id]);
    $sus = $st->fetch();
    if (!$sus) paginaCheckout('Enlace no válido', 'La suscripción ya no existe.', 404);

    if (!in_array($sus['estado'], ['pendiente', 'incomplete'], true) || !empty($sus['stripe_subscription_id'])) {
        $txt = $sus['estado'] === 'cancelada'
            ? 'Esta suscripción está cancelada. Si quieres reactivarla, contacta con tu proveedor.'
            : 'Esta suscripción ya está activa. No tienes que volver a pagarla.';
        paginaCheckout('Suscripción ' . $sus['estado'], $txt);
    }
    if (empty($sus['stripe_price_id']) || empty($sus['cliente_id'])) {
        paginaCheckout('No disponible', 'Esta suscripción todavía no está lista para pagarse. Contacta con tu proveedor.', 409);
    }

    $st = $pdo->prepare("SELECT * FROM usuarios WHERE id=? AND rol='cliente'");
    $st->execute([(int)$sus['cliente_id']]);
    $cliente = $st->fetch();
    if (!$cliente) paginaCheckout('No disponible', 'No se encontró el cliente de esta suscripción.', 409);

    $stripe     = new StripeHelper();
    $customerId = $stripe->asegurarCustomer($cliente);
    $base       = appUrl() . '/stripe/checkout_ok.php';

    $session = $stripe->createCheckoutSuscripcion(
        $customerId,
        $sus['stripe_price_id'],
        $cliente['id'],
        $sus['id'],
        $base . '?session_id={CHECKOUT_SESSION_ID}',
        $base . '?cancelado=1'
    );

    if (empty($session['url'])) {
        throw new Exception('Stripe no devolvió la URL de pago.');
    }

    $pdo->prepare("UPDATE suscripciones SET stripe_customer_id=COALESCE(stripe_customer_id, ?) WHERE id=?")
        ->execute([$customerId, $sus['id']]);

    header('Location: ' . $session['url'], true, 303);
    exit;

} catch (Exception $e) {
    error_log('Planito checkout suscripción ' . $id . ': ' . $e->getMessage());
    paginaCheckout('No se pudo iniciar el pago', 'Ha ocurrido un error al conectar con la pasarela de pago. Inténtalo de nuevo en unos minutos.', 502);
}
