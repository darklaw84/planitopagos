<?php
/**
 * AJAX: Crear suscripción - genera Product + Price + Payment Link en Stripe
 */
require_once '../includes/auth.php';
require_once '../stripe/stripe_helper.php';
requireAdminAjax();

$cliente_id      = intval($_POST['cliente_id'] ?? 0);
$nombre          = trim($_POST['nombre'] ?? '');
$descripcion     = trim($_POST['descripcion'] ?? '');
$monto           = floatval($_POST['monto'] ?? 0);
$moneda          = strtolower(trim($_POST['moneda'] ?? 'eur'));
$intervalo       = trim($_POST['intervalo'] ?? 'month');
$intervalo_count = max(1, intval($_POST['intervalo_count'] ?? 1));

if (!in_array($intervalo, ['day', 'week', 'month', 'year'], true)) {
    jsonResponse(false, 'Intervalo no válido');
}
if (!$cliente_id || empty($nombre) || $monto <= 0) {
    jsonResponse(false, 'Todos los campos obligatorios deben rellenarse');
}

try {
    // Verificar que el cliente existe
    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ? AND rol = 'cliente'");
    $stmt->execute([$cliente_id]);
    $cliente = $stmt->fetch();
    if (!$cliente) jsonResponse(false, 'Cliente no encontrado');

    $stripe = new StripeHelper();

    // Customer principal del cliente (se crea y vincula si no existe)
    $stripe_customer_id = $stripe->asegurarCustomer($cliente);

    // 1. Crear producto en Stripe
    $product = $stripe->createProduct($nombre, $descripcion);

    // 2. Crear precio recurrente
    $price = $stripe->createPrice($product['id'], $monto, $moneda, $intervalo, $intervalo_count);

    // 3. Guardar en BD
    $sql = "INSERT INTO suscripciones
            (cliente_id, stripe_customer_id, nombre, descripcion, monto, moneda, intervalo, intervalo_count,
             stripe_product_id, stripe_price_id, estado)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pendiente')";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        $cliente_id, $stripe_customer_id, $nombre, $descripcion, $monto, strtoupper($moneda),
        $intervalo, $intervalo_count,
        $product['id'], $price['id']
    ]);
    $suscripcion_id = (int)$pdo->lastInsertId();

    // 4. Enlace de pago propio: abre un Checkout de Stripe con el Customer del cliente
    //    (los Payment Links creaban un Customer nuevo y el pago no se asociaba al cliente).
    $link = linkPagoSuscripcion($suscripcion_id);
    $pdo->prepare("UPDATE suscripciones SET stripe_payment_link = ? WHERE id = ?")->execute([$link, $suscripcion_id]);

    logActividad('SUSCRIPCION_CREADA', "Suscripción '$nombre' para cliente {$cliente['nombre']}");

    jsonResponse(true, 'Suscripción creada. Comparte el link con el cliente.', [
        'payment_link'   => $link,
        'cliente_email'  => $cliente['email']
    ]);

} catch (Exception $e) {
    jsonResponse(false, 'Error al crear la suscripción: ' . $e->getMessage());
}
