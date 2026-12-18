<?php
/**
 * AJAX: Asignar un pago "Sin asignar" a un cliente (desde la pantalla Pagos).
 *
 * - Asigna ese pago al cliente elegido.
 * - Si el pago tiene Customer de Stripe, vincula ese Customer al cliente: así TODOS
 *   los pagos y suscripciones de ese Customer que estaban sin cliente quedan
 *   asignados, y los próximos cobros llegarán ya asignados por el webhook.
 * - Si el pago es de una suscripción sin cliente, la suscripción también se asigna.
 * - Si el Customer ya pertenece a OTRO cliente, no se mueve en silencio: avisa.
 *
 * Solo compara columnas con parámetros (nunca parámetros con textos fijos),
 * para no fallar con colaciones mezcladas como las de Hostinger.
 */
require_once '../includes/auth.php';
require_once '../stripe/stripe_helper.php';
requireAdminAjax();

$pagoId    = (int)($_POST['pago_id'] ?? 0);
$clienteId = (int)($_POST['cliente_id'] ?? 0);

if ($pagoId <= 0)    jsonResponse(false, 'Pago no válido.');
if ($clienteId <= 0) jsonResponse(false, 'Selecciona un cliente.');

try {
    $st = $pdo->prepare("SELECT id, nombre FROM usuarios WHERE id = ? AND rol = 'cliente'");
    $st->execute([$clienteId]);
    $cliente = $st->fetch();
    if (!$cliente) jsonResponse(false, 'Cliente no encontrado.');

    $st = $pdo->prepare("SELECT id, cliente_id, suscripcion_id, stripe_customer_id FROM pagos WHERE id = ?");
    $st->execute([$pagoId]);
    $pago = $st->fetch();
    if (!$pago) jsonResponse(false, 'Pago no encontrado.');

    $customerId = (string)($pago['stripe_customer_id'] ?? '');

    // ¿El Customer de Stripe ya es de otro cliente?
    if ($customerId !== '') {
        $actual = StripeHelper::clienteIdPorCustomer($customerId);
        if ($actual !== null && $actual !== $clienteId) {
            $st = $pdo->prepare("SELECT nombre FROM usuarios WHERE id = ?");
            $st->execute([$actual]);
            $otro = $st->fetchColumn() ?: "ID $actual";
            jsonResponse(false, "Este pago es del Customer de Stripe $customerId, que ya está asignado a \"$otro\". "
                              . "Si es un error, desasígnalo primero en Asignar Stripe.");
        }
    }

    $pdo->beginTransaction();

    if ($customerId !== '' && strpos($customerId, 'cus_') === 0) {
        // Vincula el Customer y asigna sus pagos/suscripciones que estaban sin cliente
        StripeHelper::vincularCustomer($clienteId, $customerId);
    }

    $pdo->prepare("UPDATE pagos SET cliente_id = ? WHERE id = ?")->execute([$clienteId, $pagoId]);

    if (!empty($pago['suscripcion_id'])) {
        $pdo->prepare("UPDATE suscripciones SET cliente_id = ? WHERE id = ? AND cliente_id IS NULL")
            ->execute([$clienteId, (int)$pago['suscripcion_id']]);
        // Resto de pagos de esa misma suscripción que siguieran sin cliente
        $pdo->prepare("UPDATE pagos SET cliente_id = ? WHERE suscripcion_id = ? AND cliente_id IS NULL")
            ->execute([$clienteId, (int)$pago['suscripcion_id']]);
    }

    $pdo->commit();

    // Cuántos pagos tiene ahora este cliente procedentes del mismo origen (para informar)
    $extra = '';
    if ($customerId !== '') {
        $st = $pdo->prepare("SELECT COUNT(*) FROM pagos WHERE stripe_customer_id = ? AND cliente_id = ?");
        $st->execute([$customerId, $clienteId]);
        $n = (int)$st->fetchColumn();
        if ($n > 1) $extra = " También se han asignado los demás pagos de ese Customer de Stripe ($n en total).";
    }

    logActividad('PAGO_ASIGNADO', "Pago $pagoId asignado a {$cliente['nombre']} (cliente $clienteId)" . ($customerId ? ", Customer $customerId" : ''));
    jsonResponse(true, "Pago asignado a {$cliente['nombre']}." . $extra);

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Planito pago_asignar: ' . $e->getMessage());
    jsonResponse(false, 'No se pudo asignar el pago: ' . $e->getMessage());
}
