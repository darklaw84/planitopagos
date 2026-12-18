<?php
/**
 * AJAX: Eliminar un pago único creado por error.
 *
 * Reglas:
 *   - Solo se eliminan pagos únicos (suscripcion_id = NULL).
 *   - Solo si NO están pagados todavía. Para revertir un pago ya cobrado
 *     hay que hacer un reembolso desde Stripe, no eliminarlo.
 *   - Si tiene invoice en Stripe en estado draft/open, se hace `void` en Stripe.
 */
require_once '../includes/auth.php';
requireAdminAjax();
require_once '../stripe/stripe_helper.php';

$pago_id = (int)($_POST['id'] ?? 0);
if ($pago_id <= 0) jsonResponse(false, 'ID inválido.');

try {
    // Obtener pago
    $stmt = $pdo->prepare("SELECT * FROM pagos WHERE id = ?");
    $stmt->execute([$pago_id]);
    $pago = $stmt->fetch();
    if (!$pago) jsonResponse(false, 'Pago no encontrado.');

    // Validaciones
    if (!is_null($pago['suscripcion_id'])) {
        jsonResponse(false, 'Solo se pueden eliminar pagos únicos (sin suscripción asociada).');
    }
    if ($pago['estado'] === 'pagado') {
        jsonResponse(false, 'No se puede eliminar un pago ya cobrado. Para revertirlo, haz un reembolso desde Stripe.');
    }

    // Void en Stripe si tiene invoice asociada
    $avisoStripe = '';
    if (!empty($pago['stripe_invoice_id'])) {
        try {
            $stripe = new StripeHelper();
            $stripe->voidInvoice($pago['stripe_invoice_id']);
        } catch (Exception $e) {
            // No bloqueante: puede que la invoice ya esté void o no exista
            $avisoStripe = ' (Aviso Stripe: ' . $e->getMessage() . ')';
        }
    }

    // Eliminar de BD
    $stmt = $pdo->prepare("DELETE FROM pagos WHERE id = ?");
    $stmt->execute([$pago_id]);

    logActividad('pago_eliminado', "Pago único ID $pago_id eliminado. Concepto: {$pago['descripcion']}, importe {$pago['monto']} {$pago['moneda']}.");

    jsonResponse(true, 'Pago único eliminado correctamente.' . $avisoStripe);

} catch (Exception $e) {
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
