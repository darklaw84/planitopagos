<?php
require_once '../includes/auth.php';
requireAdminAjax();
header('Content-Type: application/json; charset=utf-8');

try {
    $clientes = $pdo->query("SELECT id,nombre,email FROM usuarios WHERE rol='cliente' AND activo=1 ORDER BY nombre")->fetchAll();

    // La pantalla de asignaciones se centra en SUSCRIPCIONES, no en Customers sueltos.
    // No usamos UNION ni comparaciones <> '' para evitar conflictos de collation.
    $subs = $pdo->query("SELECT s.*,u.nombre AS cliente_nombre,u.email AS cliente_email
                         FROM suscripciones s
                         LEFT JOIN usuarios u ON u.id=s.cliente_id
                         WHERE s.stripe_subscription_id IS NOT NULL
                         ORDER BY CASE WHEN s.cliente_id IS NULL THEN 0 ELSE 1 END,
                                  CASE WHEN s.estado='activa' THEN 0 ELSE 1 END,
                                  s.fecha_inicio DESC,s.id DESC")->fetchAll();

    $stPagos = $pdo->prepare("SELECT id,fecha_pago,fecha_vencimiento,fecha_creacion,monto,moneda,estado,
                                      numero_factura,descripcion,stripe_invoice_id,stripe_payment_intent_id,
                                      hosted_invoice_url
                               FROM pagos
                               WHERE suscripcion_id=?
                               ORDER BY COALESCE(fecha_pago,fecha_vencimiento,fecha_creacion) DESC,id DESC");

    foreach ($subs as &$s) {
        $stPagos->execute([(int)$s['id']]);
        $historial = $stPagos->fetchAll();
        $s['pagos_detalle'] = $historial;
        $s['pagos_total'] = count($historial);
        $s['pagos_pagados'] = 0;
        $s['pagos_pendientes'] = 0;
        $s['pagos_vencidos'] = 0;
        $s['total_pagado'] = 0.0;
        $s['ultimo_pago'] = null;
        foreach ($historial as $p) {
            if ($p['estado'] === 'pagado') {
                $s['pagos_pagados']++;
                $s['total_pagado'] += (float)$p['monto'];
                if ($s['ultimo_pago'] === null && !empty($p['fecha_pago'])) $s['ultimo_pago'] = $p['fecha_pago'];
            } elseif ($p['estado'] === 'vencido') {
                $s['pagos_vencidos']++;
            } elseif ($p['estado'] === 'pendiente') {
                $s['pagos_pendientes']++;
            }
        }
        $s['monto_efectivo_estimado'] = max(0, (float)$s['monto'] - (float)($s['descuento_monto'] ?? 0));
    }
    unset($s);

    // Pagos realmente sin suscripción: sección secundaria y accionable solo como diagnóstico.
    $sinSub = $pdo->query("SELECT p.*,u.nombre AS cliente_nombre
                           FROM pagos p LEFT JOIN usuarios u ON u.id=p.cliente_id
                           WHERE p.suscripcion_id IS NULL
                           ORDER BY COALESCE(p.fecha_pago,p.fecha_vencimiento,p.fecha_creacion) DESC,p.id DESC
                           LIMIT 100")->fetchAll();

    jsonResponse(true,'OK',['suscripciones'=>$subs,'clientes'=>$clientes,'pagos_sin_suscripcion'=>$sinSub]);
} catch (Exception $e) {
    jsonResponse(false,$e->getMessage());
}
