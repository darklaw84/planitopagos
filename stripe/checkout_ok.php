<?php
/**
 * Página a la que Stripe devuelve al cliente tras el Checkout.
 * Solo informa: el alta real la hace el webhook (checkout.session.completed /
 * customer.subscription.created), que es la fuente fiable.
 */
require_once __DIR__ . '/../config/config.php';

$cancelado = !empty($_GET['cancelado']);
$app = htmlspecialchars(APP_NAME);
$titulo  = $cancelado ? 'Pago cancelado' : '¡Pago recibido!';
$mensaje = $cancelado
    ? 'No se ha realizado ningún cargo. Puedes volver a abrir el enlace de pago cuando quieras.'
    : 'Gracias. Tu suscripción se activará en unos instantes y recibirás el recibo por email.';
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?php echo $app; ?></title>
</head>
<body style="font-family:Arial,sans-serif;background:linear-gradient(135deg,#E0C3FC,#FFD6E0);min-height:100vh;margin:0;display:flex;align-items:center;justify-content:center;">
    <div style="background:#fff;padding:32px;border-radius:16px;max-width:480px;box-shadow:0 10px 40px rgba(0,0,0,.1);text-align:center;">
        <h2 style="margin-top:0;"><?php echo htmlspecialchars($titulo); ?></h2>
        <p><?php echo htmlspecialchars($mensaje); ?></p>
        <p><a href="../index.php">Ir a mi área de cliente</a></p>
        <p style="color:#888;font-size:.85rem;margin-bottom:0;"><?php echo $app; ?></p>
    </div>
</body>
</html>
