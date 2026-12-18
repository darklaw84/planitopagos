<?php
/**
 * AJAX: Vincular un Customer de Stripe a un usuario local.
 *
 * Actualiza la columna usuarios.stripe_customer_id del cliente elegido.
 *
 * Si el cliente local ya tenía otro stripe_customer_id, se sobreescribe
 * (con aviso). Esto puede pasar si el admin se equivocó al crear el cliente.
 */
require_once '../includes/auth.php';
requireAdminAjax();

$cliente_id     = (int)($_POST['cliente_id'] ?? 0);
$customer_stripe = trim($_POST['stripe_customer_id'] ?? '');

if ($cliente_id <= 0)              jsonResponse(false, 'Selecciona un cliente local.');
if ($customer_stripe === '')       jsonResponse(false, 'Falta el customer ID de Stripe.');

try {
    // Cliente debe existir
    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ? AND rol = 'cliente'");
    $stmt->execute([$cliente_id]);
    $cliente = $stmt->fetch();
    if (!$cliente) jsonResponse(false, 'Cliente no encontrado.');

    require_once __DIR__ . '/../stripe/stripe_helper.php';

    $aviso = '';
    if (!empty($cliente['stripe_customer_id']) && $cliente['stripe_customer_id'] !== $customer_stripe) {
        $aviso = ' (Pasa a ser el principal; el anterior ' . $cliente['stripe_customer_id'] . ' sigue vinculado)';
    }

    // Vinculación única en cliente_stripe_customers (falla si el Customer es de otro cliente)
    StripeHelper::vincularCustomer($cliente_id, $customer_stripe, true);

    logActividad('vincular_customer', "Customer $customer_stripe vinculado a cliente {$cliente['nombre']} (ID $cliente_id)" . $aviso);

    jsonResponse(true, "Customer Stripe vinculado a {$cliente['nombre']}." . $aviso);

} catch (Exception $e) {
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
