<?php
/**
 * AJAX: Listar suscripciones (admin)
 *
 * Devuelve también:
 *   - monto_neto: precio aplicando el cupón (porcentaje o cantidad fija)
 *   - tiene_descuento: bool
 */
require_once '../includes/auth.php';
requireAdminAjax();

try {
    // LEFT JOIN: las suscripciones importadas de Stripe sin cliente asignado también se ven
    $sql = "SELECT s.*, COALESCE(u.nombre, '⚠️ Sin asignar') AS cliente_nombre, COALESCE(u.email, '') AS cliente_email
            FROM suscripciones s
            LEFT JOIN usuarios u ON s.cliente_id = u.id
            ORDER BY s.id DESC";
    $stmt = $pdo->query($sql);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $monto = (float)$r['monto'];
        $neto  = $monto;

        $porc = isset($r['descuento_porcentaje']) ? (float)$r['descuento_porcentaje'] : 0;
        $fijo = isset($r['descuento_monto']) ? (float)$r['descuento_monto'] : 0;

        if ($porc > 0) {
            $neto = $monto * (1 - $porc / 100);
        } elseif ($fijo > 0) {
            $neto = max(0, $monto - $fijo);
        }

        // Las pendientes usan el enlace de Checkout propio (también las creadas con Payment Link antiguo)
        if (in_array($r['estado'], ['pendiente', 'incomplete'], true) && empty($r['stripe_subscription_id'])) {
            $r['stripe_payment_link'] = urlPagoSuscripcion($r);
        }

        $r['monto_neto']      = round($neto, 2);
        $r['tiene_descuento'] = ($porc > 0 || $fijo > 0);
    }
    unset($r);

    echo json_encode(['data' => $rows]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage());
}
