<?php
/**
 * AJAX: Listar todas las suscripciones existentes en Stripe
 *
 * Stripe limita expand a 4 niveles, por eso los productos se obtienen en
 * una segunda fase consultando solo los IDs únicos que aparezcan.
 */
require_once __DIR__ . '/../includes/auth.php';
requireAdminAjax();
require_once __DIR__ . '/../stripe/stripe_helper.php';

try {
    $stripe = new StripeHelper();
    $resp   = $stripe->listAllSubscriptions('all', 100);
    $subs   = $resp['data'] ?? [];

    // Recolectar IDs únicos de productos
    $productosIds = [];
    foreach ($subs as $s) {
        $pid = $s['items']['data'][0]['price']['product'] ?? null;
        if (is_string($pid) && $pid !== '') {
            $productosIds[$pid] = true;
        }
    }

    // Consultar nombres de productos (una llamada por id único)
    $productosMap = [];
    foreach (array_keys($productosIds) as $pid) {
        try {
            $p = $stripe->getProduct($pid);
            $productosMap[$pid] = $p['name'] ?? $pid;
        } catch (Exception $e) {
            $productosMap[$pid] = '(producto no disponible)';
        }
    }

    // Mapa email → cliente local
    $stmt = $pdo->query("SELECT id, nombre, email FROM usuarios WHERE rol = 'cliente'");
    $mapaEmail = [];
    foreach ($stmt->fetchAll() as $u) {
        $mapaEmail[strtolower(trim($u['email']))] = $u;
    }

    // Suscripciones ya importadas
    $stmt = $pdo->query("SELECT stripe_subscription_id, cliente_id, id
                         FROM suscripciones
                         WHERE stripe_subscription_id IS NOT NULL
                           AND stripe_subscription_id <> ''");
    $importadas = [];
    foreach ($stmt->fetchAll() as $row) {
        $importadas[$row['stripe_subscription_id']] = $row;
    }

    $data = [];
    foreach ($subs as $s) {
        $customer = $s['customer'] ?? null;
        if (is_string($customer)) {
            $customer = ['id' => $customer, 'email' => null, 'name' => null];
        }

        $item      = $s['items']['data'][0] ?? [];
        $price     = $item['price'] ?? [];
        $productId = $price['product'] ?? '';

        $nombreProd = is_string($productId) && isset($productosMap[$productId])
                      ? $productosMap[$productId]
                      : '(sin nombre)';

        $monto    = isset($price['unit_amount']) ? ($price['unit_amount'] / 100) : 0;
        $moneda   = strtoupper($price['currency'] ?? 'EUR');
        $interval = $price['recurring']['interval']       ?? 'month';
        $count    = $price['recurring']['interval_count'] ?? 1;

        $emailCust = strtolower(trim($customer['email'] ?? ''));
        $sugerido  = $emailCust && isset($mapaEmail[$emailCust]) ? $mapaEmail[$emailCust] : null;
        $yaImportada = $importadas[$s['id']] ?? null;

        // Detectar cupón / descuento aplicado a la suscripción
        $cuponInfo = StripeHelper::describirCupon($s);

        $data[] = [
            'stripe_subscription_id'    => $s['id'],
            'stripe_customer_id'        => $customer['id']    ?? '',
            'customer_email'            => $customer['email'] ?? '',
            'customer_name'             => $customer['name']  ?? '',
            'producto'                  => $nombreProd,
            'monto'                     => $monto,
            'moneda'                    => $moneda,
            'intervalo'                 => $interval,
            'intervalo_count'           => $count,
            'estado_stripe'             => $s['status'] ?? 'unknown',
            'stripe_price_id'           => $price['id'] ?? '',
            'stripe_product_id'         => is_string($productId) ? $productId : '',
            'fecha_creacion'            => isset($s['created']) ? date('Y-m-d', $s['created']) : null,
            'sugerencia_cliente_id'     => $sugerido['id']     ?? null,
            'sugerencia_cliente_nombre' => $sugerido['nombre'] ?? null,
            'ya_importada'              => $yaImportada ? true : false,
            'cliente_asignado_id'       => $yaImportada['cliente_id'] ?? null,
            'suscripcion_local_id'      => $yaImportada['id']         ?? null,
            'cupon'                     => $cuponInfo,
        ];
    }

    // Lista de clientes para el <select>
    $stmt = $pdo->query("SELECT id, nombre, email FROM usuarios WHERE rol = 'cliente' ORDER BY nombre");
    $clientes = $stmt->fetchAll();

    echo json_encode([
        'success'  => true,
        'data'     => $data,
        'clientes' => $clientes,
        'total'    => count($data),
        'has_more' => $resp['has_more'] ?? false
    ]);

} catch (Exception $e) {
    jsonResponse(false, $e->getMessage());
}
