<?php
/**
 * AJAX: Cancelar suscripción en Stripe y BD
 */
require_once '../includes/auth.php';
require_once '../stripe/stripe_helper.php';
requireAdminAjax();

$id = intval($_POST['id'] ?? 0);
if (!$id) jsonResponse(false, 'ID no válido');

try {
    $stmt = $pdo->prepare("SELECT * FROM suscripciones WHERE id = ?");
    $stmt->execute([$id]);
    $sus = $stmt->fetch();

    if (!$sus) jsonResponse(false, 'Suscripción no encontrada');

    // Cancelar en Stripe si tiene ID de suscripción
    if (!empty($sus['stripe_subscription_id'])) {
        try {
            $stripe = new StripeHelper();
            $stripe->cancelSubscription($sus['stripe_subscription_id']);
        } catch (Exception $e) {
            // Continuar igualmente para marcarla como cancelada localmente
        }
    }

    $stmt = $pdo->prepare("UPDATE suscripciones SET estado = 'cancelada', fecha_cancelacion = NOW() WHERE id = ?");
    $stmt->execute([$id]);

    logActividad('SUSCRIPCION_CANCELADA', "Suscripción ID $id cancelada");
    jsonResponse(true, 'Suscripción cancelada correctamente');

} catch (Exception $e) {
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
