<?php
/**
 * Webhook de Stripe
 *
 * Recibe eventos en tiempo real y actualiza la base de datos.
 *
 * Configúralo en: Stripe Dashboard → Developers → Webhooks → Add endpoint
 *   URL: https://tu-dominio/planitopagos/stripe/webhook.php
 *   Eventos:
 *     - invoice.paid, invoice.payment_succeeded, invoice.payment_failed
 *     - invoice.finalized, invoice.voided, invoice.marked_uncollectible
 *     - customer.subscription.created / updated / deleted / paused / resumed
 *     - checkout.session.completed
 *     - charge.refunded
 * Copia el "Signing secret" (whsec_...) en Configuración → Stripe: es OBLIGATORIO.
 *
 * Diseño:
 *  - La firma se verifica SIEMPRE; sin secret configurado se rechazan los eventos.
 *  - Cada event.id se registra en `stripe_eventos`: un reenvío no se procesa dos veces.
 *  - Para facturas y suscripciones se vuelve a pedir el objeto a la API. Así:
 *      · da igual el orden en que lleguen los eventos (siempre se guarda el estado actual);
 *      · da igual la versión de API del endpoint (la API responde en la versión fijada).
 */
require_once __DIR__ . '/stripe_helper.php';

function logWebhook($archivo, $linea) {
    $dir = __DIR__ . '/../logs';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    @file_put_contents("$dir/$archivo", date('Y-m-d H:i:s') . " - $linea\n", FILE_APPEND);
}

function responder($codigo, array $cuerpo) {
    http_response_code($codigo);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($cuerpo);
    exit;
}

/**
 * Verifica la firma del webhook según el protocolo de Stripe (cabecera Stripe-Signature).
 */
function verificarFirmaStripe($payload, $sigHeader, $secret, $tolerancia = 300) {
    if ($sigHeader === '' || $secret === '') return false;

    $timestamp = null;
    $firmas = [];
    foreach (explode(',', $sigHeader) as $p) {
        $kv = explode('=', trim($p), 2);
        if (count($kv) !== 2) continue;
        if ($kv[0] === 't')  $timestamp = $kv[1];
        if ($kv[0] === 'v1') $firmas[] = $kv[1];
    }
    if (!$timestamp || !ctype_digit($timestamp) || empty($firmas)) return false;
    if (abs(time() - (int)$timestamp) > $tolerancia) return false;

    $esperada = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
    foreach ($firmas as $firma) {
        if (hash_equals($esperada, $firma)) return true;
    }
    return false;
}

/** Vuelve a pedir la factura/suscripción a Stripe; si falla, usa la del evento. */
function refrescarObjeto($tipo, array $obj) {
    if (empty($obj['id'])) return $obj;
    try {
        $stripe = new StripeHelper();
        return $tipo === 'invoice' ? $stripe->getInvoice($obj['id']) : $stripe->getSubscription($obj['id']);
    } catch (Exception $e) {
        logWebhook('webhook_errors.log', "No se pudo refrescar $tipo {$obj['id']}: " . $e->getMessage());
        return $obj;
    }
}

function procesarCheckout(array $s) {
    global $pdo;
    $meta       = is_array($s['metadata'] ?? null) ? $s['metadata'] : [];
    $susId      = (int)($meta['suscripcion_id'] ?? 0);
    $clienteId  = (int)($meta['cliente_id'] ?? ($s['client_reference_id'] ?? 0));
    $customerId = StripeHelper::idDe($s['customer'] ?? '');
    $subId      = StripeHelper::idDe($s['subscription'] ?? '');
    $pagado     = in_array($s['payment_status'] ?? '', ['paid', 'no_payment_required'], true);

    if ($clienteId > 0 && $customerId !== '') {
        try { StripeHelper::vincularCustomer($clienteId, $customerId); }
        catch (Exception $e) { logWebhook('webhook_errors.log', "Checkout {$s['id']}: " . $e->getMessage()); }
    }

    if ($susId > 0 && $subId !== '') {
        // Checkout propio: sabemos exactamente qué suscripción local es.
        $pdo->prepare("UPDATE suscripciones SET
                           stripe_subscription_id = ?,
                           stripe_customer_id = COALESCE(?, stripe_customer_id),
                           estado = CASE WHEN ? = 1 AND estado IN ('pendiente','incomplete') THEN 'activa' ELSE estado END
                       WHERE id = ? AND (stripe_subscription_id IS NULL OR stripe_subscription_id = '' OR stripe_subscription_id = ?)")
            ->execute([$subId, StripeHelper::nuloSiVacio($customerId), $pagado ? 1 : 0, $susId, $subId]);
    } elseif ($subId !== '') {
        // Payment Link antiguo (sin metadata): lo resuelve la lógica de suscripciones.
        StripeHelper::guardarSuscripcion(refrescarObjeto('subscription', ['id' => $subId]), ['crear_si_no_existe' => true]);
    }
}

function procesarReembolso(array $charge) {
    global $pdo;
    if (empty($charge['refunded'])) {
        // Reembolso parcial: el pago sigue contando como cobrado. Lo dejamos registrado.
        logWebhook('webhook.log', "Reembolso parcial en {$charge['id']}: " . (($charge['amount_refunded'] ?? 0) / 100));
        return;
    }
    $chargeId = (string)($charge['id'] ?? '');
    $piId     = StripeHelper::idDe($charge['payment_intent'] ?? '');
    // La condición "hay PaymentIntent" se decide en PHP (comparar ? <> '' en SQL falla con colaciones mezcladas)
    if ($piId !== '') {
        $pdo->prepare("UPDATE pagos SET estado = 'reembolsado' WHERE stripe_charge_id = ? OR stripe_payment_intent_id = ?")
            ->execute([$chargeId, $piId]);
    } else {
        $pdo->prepare("UPDATE pagos SET estado = 'reembolsado' WHERE stripe_charge_id = ?")
            ->execute([$chargeId]);
    }
}

// =================================================================
// ENTRADA
// =================================================================

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    responder(405, ['error' => 'Método no permitido']);
}

$payload    = (string)file_get_contents('php://input');
$sig_header = (string)($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
$secret     = trim((string)getConfig('stripe_webhook_secret'));

if ($payload === '') {
    responder(400, ['error' => 'Sin payload']);
}
if ($secret === '') {
    logWebhook('webhook_errors.log', 'Evento rechazado: falta el Signing secret (whsec_) en Configuración → Stripe');
    responder(500, ['error' => 'Webhook no configurado']);
}
if (!verificarFirmaStripe($payload, $sig_header, $secret)) {
    logWebhook('webhook_errors.log', 'Firma inválida desde ' . ($_SERVER['REMOTE_ADDR'] ?? '?'));
    responder(400, ['error' => 'Firma inválida']);
}

$event = json_decode($payload, true);
if (!is_array($event) || empty($event['type'])) {
    responder(400, ['error' => 'Evento no válido']);
}

$tipo    = $event['type'];
$eventId = (string)($event['id'] ?? '');
$obj     = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];

logWebhook('webhook.log', "Evento: $tipo - ID: $eventId");

// ¿Ya procesado? (Stripe reintenta y a veces envía el mismo evento varias veces)
$registrado = false;
if ($eventId !== '') {
    try {
        $st = $pdo->prepare("INSERT IGNORE INTO stripe_eventos (event_id, tipo) VALUES (?, ?)");
        $st->execute([$eventId, $tipo]);
        if ($st->rowCount() === 0) {
            responder(200, ['received' => true, 'duplicado' => true]);
        }
        $registrado = true;
    } catch (PDOException $e) {
        logWebhook('webhook_errors.log', 'Tabla stripe_eventos no disponible (ejecuta db/migration_v6_stripe.sql): ' . $e->getMessage());
    }
}

try {
    switch ($tipo) {
        case 'invoice.paid':
        case 'invoice.payment_succeeded':
        case 'invoice.payment_failed':
        case 'invoice.finalized':
        case 'invoice.voided':
        case 'invoice.marked_uncollectible':
            StripeHelper::guardarInvoice(refrescarObjeto('invoice', $obj), [
                'evento_fallido' => ($tipo === 'invoice.payment_failed')
            ]);
            break;

        case 'customer.subscription.created':
        case 'customer.subscription.updated':
        case 'customer.subscription.deleted':
        case 'customer.subscription.paused':
        case 'customer.subscription.resumed':
            StripeHelper::guardarSuscripcion(refrescarObjeto('subscription', $obj), ['crear_si_no_existe' => true]);
            break;

        case 'checkout.session.completed':
            procesarCheckout($obj);
            break;

        case 'charge.refunded':
            procesarReembolso($obj);
            break;

        default:
            // Evento no manejado: respondemos 200 para que Stripe no lo reintente.
            break;
    }

    responder(200, ['received' => true]);

} catch (Exception $e) {
    // Liberamos el evento para que el reintento de Stripe vuelva a procesarlo.
    if ($registrado) {
        try { $pdo->prepare("DELETE FROM stripe_eventos WHERE event_id = ?")->execute([$eventId]); } catch (Exception $e2) {}
    }
    logWebhook('webhook_errors.log', "Error procesando $tipo ($eventId): " . $e->getMessage());
    responder(500, ['error' => 'Error interno']);
}
