<?php
require_once '../includes/auth.php';require_once '../stripe/stripe_helper.php';requireAdminAjax();
try{$clienteId=(int)($_POST['cliente_id']??0);$st=$pdo->prepare("SELECT id,nombre FROM usuarios WHERE id=? AND rol='cliente'");$st->execute([$clienteId]);$c=$st->fetch();if(!$c)jsonResponse(false,'Cliente no encontrado.');
 $st=$pdo->prepare("SELECT stripe_customer_id FROM cliente_stripe_customers WHERE cliente_id=? ORDER BY es_principal DESC,id");$st->execute([$clienteId]);$ids=array_column($st->fetchAll(),'stripe_customer_id');if(!$ids)jsonResponse(false,'Este cliente no tiene Customers de Stripe asignados.');
 $stripe=new StripeHelper();$total=0;foreach($ids as $cid)$total+=$stripe->sincronizarPagosCustomer($cid,$clienteId);logActividad('SINCRONIZACION_STRIPE_CLIENTE',"Cliente {$c['nombre']}: ".count($ids)." Customers, $total invoices procesadas");jsonResponse(true,"{$c['nombre']} sincronizado desde ".count($ids)." Customer(s) Stripe. $total pago(s)/factura(s) procesados.");
}catch(Exception $e){jsonResponse(false,'Error: '.$e->getMessage());}
