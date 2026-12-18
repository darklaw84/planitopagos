<?php
require_once '../includes/auth.php'; requireAdminAjax(); header('Content-Type: application/json; charset=utf-8');
try {
    $customerId=trim($_POST['stripe_customer_id']??''); $clienteId=(int)($_POST['cliente_id']??0);
    if(!$customerId || strpos($customerId,'cus_')!==0) jsonResponse(false,'Customer Stripe no válido.');
    if(!$clienteId) jsonResponse(false,'Selecciona un cliente.');
    $st=$pdo->prepare("SELECT id,nombre FROM usuarios WHERE id=? AND rol='cliente'"); $st->execute([$clienteId]); $cli=$st->fetch(); if(!$cli) jsonResponse(false,'Cliente no encontrado.');
    $st=$pdo->prepare("SELECT cliente_id FROM cliente_stripe_customers WHERE stripe_customer_id=? LIMIT 1"); $st->execute([$customerId]); $actual=$st->fetch();
    if($actual && (int)$actual['cliente_id']!==$clienteId) jsonResponse(false,'Ese Customer ya está asignado a otro cliente. Desasígnalo primero.');
    $pdo->beginTransaction();
    $pdo->prepare("INSERT IGNORE INTO cliente_stripe_customers(cliente_id,stripe_customer_id) VALUES(?,?)")->execute([$clienteId,$customerId]);
    $pdo->prepare("UPDATE pagos SET cliente_id=? WHERE stripe_customer_id=?")->execute([$clienteId,$customerId]);
    $pdo->prepare("UPDATE suscripciones SET cliente_id=? WHERE stripe_customer_id=?")->execute([$clienteId,$customerId]);
    $pdo->commit();
    logActividad('STRIPE_CUSTOMER_ASIGNADO',"$customerId asignado a {$cli['nombre']}");
    jsonResponse(true,"$customerId asignado a {$cli['nombre']}. Pagos y suscripciones relacionados quedaron vinculados.");
} catch(Exception $e){ if($pdo->inTransaction())$pdo->rollBack(); jsonResponse(false,$e->getMessage()); }
