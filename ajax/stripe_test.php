<?php
/**
 * AJAX: Probar conexión con Stripe
 */
require_once '../includes/auth.php';
require_once '../stripe/stripe_helper.php';
requireAdminAjax();

try {
    $stripe = new StripeHelper();
    if ($stripe->testConnection()) {
        jsonResponse(true, 'Conexión con Stripe correcta');
    }
    jsonResponse(false, 'La conexión falló. Revisa la Secret Key.');
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage());
}
