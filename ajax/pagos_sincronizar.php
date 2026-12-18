<?php
/**
 * AJAX: Sincronizar pagos y suscripciones desde Stripe a la BD local.
 *
 * Recorre TODOS los Customers vinculados a cada cliente (tabla cliente_stripe_customers),
 * no solo la columna antigua usuarios.stripe_customer_id.
 */
require_once '../includes/auth.php';
require_once '../stripe/stripe_helper.php';
requireAdminAjax();

try {
    $stripe = new StripeHelper();

    $clientes = $pdo->query("SELECT DISTINCT u.id, u.nombre
                             FROM usuarios u
                             JOIN cliente_stripe_customers c ON c.cliente_id = u.id
                             WHERE u.rol = 'cliente'")->fetchAll();

    $total      = 0;
    $errores    = [];
    $okClientes = 0;

    foreach ($clientes as $c) {
        try {
            foreach ($stripe->getCustomerIdsCliente($c['id']) as $customerId) {
                // Suscripciones de este Customer (se localizan por ID de suscripción, no por precio)
                $subs = $stripe->listSubscriptionsByCustomer($customerId);
                foreach ($subs['data'] ?? [] as $s) {
                    StripeHelper::guardarSuscripcion($s);
                }
                // Facturas / pagos
                $total += $stripe->sincronizarPagosCustomer($customerId, $c['id']);
            }
            $okClientes++;
        } catch (Exception $e) {
            $errores[] = $c['nombre'] . ': ' . $e->getMessage();
        }
    }

    // Clientes sin ningún Customer de Stripe vinculado (nunca se sincronizan)
    $sinVincular = $pdo->query("SELECT COUNT(*) FROM usuarios u
                                WHERE u.rol = 'cliente'
                                  AND NOT EXISTS (SELECT 1 FROM cliente_stripe_customers c WHERE c.cliente_id = u.id)")->fetchColumn();

    logActividad('SINCRONIZACION_STRIPE', "Pagos sincronizados: $total. Errores: " . count($errores));

    $msg = "Sincronización completada. $okClientes cliente(s) procesado(s), $total pago(s) actualizados.";
    if ($sinVincular > 0) {
        $msg .= " ⚠️ $sinVincular cliente(s) sin vincular a Stripe (no se han sincronizado).";
    }
    if (!empty($errores)) {
        $msg .= " ⚠️ Errores: " . implode(' | ', array_slice($errores, 0, 3));
        if (count($errores) > 3) $msg .= ' (y ' . (count($errores) - 3) . ' más)';
    }

    jsonResponse(true, $msg);

} catch (Exception $e) {
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
