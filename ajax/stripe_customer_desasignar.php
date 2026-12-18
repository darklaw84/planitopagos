<?php
require_once '../includes/auth.php'; requireAdminAjax(); header('Content-Type: application/json; charset=utf-8');
try {
 $customerId=trim($_POST['stripe_customer_id']??''); if(!$customerId)jsonResponse(false,'Customer requerido.');
 $pdo->beginTransaction();
 $pdo->prepare("DELETE FROM cliente_stripe_customers WHERE stripe_customer_id=?")->execute([$customerId]);
 $pdo->prepare("UPDATE pagos SET cliente_id=NULL WHERE stripe_customer_id=?")->execute([$customerId]);
 $pdo->prepare("UPDATE suscripciones SET cliente_id=NULL WHERE stripe_customer_id=?")->execute([$customerId]);
 $pdo->commit(); logActividad('STRIPE_CUSTOMER_DESASIGNADO',$customerId.' quedó sin asignar'); jsonResponse(true,'Customer desasignado. Sus pagos y suscripciones se conservan sin cliente local.');
} catch(Exception $e){if($pdo->inTransaction())$pdo->rollBack();jsonResponse(false,$e->getMessage());}
