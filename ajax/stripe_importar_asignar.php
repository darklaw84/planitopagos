<?php
require_once __DIR__ . '/../includes/auth.php';
requireAdminAjax();
require_once __DIR__ . '/../stripe/stripe_helper.php';

$clienteId = (int)($_POST['cliente_id'] ?? 0);
$subscriptionId = trim((string)($_POST['stripe_subscription_id'] ?? ''));
if ($clienteId <= 0 || $subscriptionId === '') jsonResponse(false,'Cliente y suscripción son obligatorios.');

try {
    $st=$pdo->prepare("SELECT id,nombre,email FROM usuarios WHERE id=? AND rol='cliente' LIMIT 1");
    $st->execute([$clienteId]); $cliente=$st->fetch();
    if(!$cliente) jsonResponse(false,'Cliente no encontrado.');

    $stripe=new StripeHelper();
    $sub=$stripe->getSubscription($subscriptionId);
    if(empty($sub['id'])) jsonResponse(false,'La suscripción no existe en Stripe.');

    $customer=$sub['customer'] ?? '';
    $stripeCustomerId=is_array($customer) ? ($customer['id'] ?? '') : $customer;
    $customerEmail=is_array($customer) ? ($customer['email'] ?? null) : null;
    $customerName=is_array($customer) ? ($customer['name'] ?? null) : null;
    if($stripeCustomerId==='') jsonResponse(false,'Stripe no devolvió el Customer de esta suscripción.');

    $item=$sub['items']['data'][0] ?? [];
    $price=$item['price'] ?? [];
    $priceId=$price['id'] ?? '';
    $product=$price['product'] ?? '';
    $productId=is_array($product) ? ($product['id'] ?? '') : $product;
    $nombreProducto='Suscripción Stripe';
    if(is_array($product) && !empty($product['name'])) $nombreProducto=$product['name'];
    elseif($productId!==''){try{$pr=$stripe->getProduct($productId);$nombreProducto=$pr['name']??$nombreProducto;}catch(Exception $e){}}

    $monto=(float)($price['unit_amount'] ?? 0)/100;
    $moneda=strtoupper((string)($price['currency'] ?? 'EUR'));
    $intervalo=$price['recurring']['interval'] ?? 'month';
    $intervalCount=(int)($price['recurring']['interval_count'] ?? 1);
    $cuponDescripcion=StripeHelper::describirCupon($sub);
    $cuponValores=StripeHelper::valoresCupon($sub);
    $estadoMap=['active'=>'activa','trialing'=>'activa','past_due'=>'activa','canceled'=>'cancelada','incomplete'=>'incomplete','incomplete_expired'=>'cancelada','unpaid'=>'pausada','paused'=>'pausada'];
    $estado=$estadoMap[$sub['status'] ?? ''] ?? 'pendiente';
    $inicio=!empty($sub['start_date'])?date('Y-m-d',(int)$sub['start_date']):null;
    $finPeriodo=StripeHelper::subscriptionPeriodEnd($sub);
    $proximo=($finPeriodo && $estado!=='cancelada')?date('Y-m-d',$finPeriodo):null;

    $pdo->beginTransaction();

    // Un Customer de Stripe puede ser uno de varios Customers del mismo cliente local.
    // Si ya está asignado a OTRO cliente, no lo movemos silenciosamente.
    $st=$pdo->prepare("SELECT id,cliente_id FROM cliente_stripe_customers WHERE stripe_customer_id=? LIMIT 1");
    $st->execute([$stripeCustomerId]); $map=$st->fetch();
    if($map && (int)$map['cliente_id']!==$clienteId){
        $pdo->rollBack();
        jsonResponse(false,'Este Stripe Customer ya está asignado a otro cliente local. Desasígnalo primero si realmente deseas moverlo.');
    }
    if($map){
        $pdo->prepare("UPDATE cliente_stripe_customers SET email_stripe=?,nombre_stripe=? WHERE id=?")
            ->execute([$customerEmail,$customerName,$map['id']]);
    }else{
        $pdo->prepare("INSERT INTO cliente_stripe_customers (cliente_id,stripe_customer_id,email_stripe,nombre_stripe,es_principal) VALUES (?,?,?,?,0)")
            ->execute([$clienteId,$stripeCustomerId,$customerEmail,$customerName]);
    }

    // Mantener usuarios.stripe_customer_id como compatibilidad; no sobreescribir otro Customer existente.
    $pdo->prepare("UPDATE usuarios SET stripe_customer_id=? WHERE id=? AND stripe_customer_id IS NULL")
        ->execute([$stripeCustomerId,$clienteId]);

    $st=$pdo->prepare("SELECT id FROM suscripciones WHERE stripe_subscription_id=? LIMIT 1");
    $st->execute([$subscriptionId]); $local=$st->fetch();
    if($local){
        $suscripcionLocalId=(int)$local['id'];
        $pdo->prepare("UPDATE suscripciones SET cliente_id=?,stripe_customer_id=?,nombre=?,monto=?,descuento=?,descuento_porcentaje=?,descuento_monto=?,moneda=?,intervalo=?,intervalo_count=?,stripe_product_id=?,stripe_price_id=?,estado=?,fecha_inicio=?,fecha_proximo_pago=? WHERE id=?")
            ->execute([$clienteId,$stripeCustomerId,$nombreProducto,$monto,$cuponDescripcion,$cuponValores['porcentaje'],$cuponValores['monto'],$moneda,$intervalo,$intervalCount,$productId,$priceId,$estado,$inicio,$proximo,$suscripcionLocalId]);
    }else{
        $pdo->prepare("INSERT INTO suscripciones (cliente_id,stripe_customer_id,nombre,descripcion,monto,descuento,descuento_porcentaje,descuento_monto,moneda,intervalo,intervalo_count,stripe_product_id,stripe_price_id,stripe_subscription_id,estado,fecha_inicio,fecha_proximo_pago) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")
            ->execute([$clienteId,$stripeCustomerId,$nombreProducto,'Importada desde Stripe',$monto,$cuponDescripcion,$cuponValores['porcentaje'],$cuponValores['monto'],$moneda,$intervalo,$intervalCount,$productId,$priceId,$subscriptionId,$estado,$inicio,$proximo]);
        $suscripcionLocalId=(int)$pdo->lastInsertId();
    }

    // Reparación inmediata de pagos YA importados: este era el problema de Buena Hornada.
    $st=$pdo->prepare("UPDATE pagos SET cliente_id=?,stripe_customer_id=? WHERE suscripcion_id=?");
    $st->execute([$clienteId,$stripeCustomerId,$suscripcionLocalId]);
    $reparados=$st->rowCount();
    $pdo->commit();

    // Importar/refrescar TODAS las invoices de esta suscripción, con paginación.
    $procesados=0; $after=null;
    do{
        $resp=$stripe->listInvoices(null,$subscriptionId,$after);
        $invoices=$resp['data'] ?? [];
        foreach($invoices as $inv){
            // Misma lógica que el webhook: estado, importe y numeración de factura coherentes
            if(StripeHelper::guardarInvoice($inv,['cliente_id'=>$clienteId,'suscripcion_id'=>$suscripcionLocalId])) $procesados++;
        }
        $after=!empty($invoices)?$invoices[count($invoices)-1]['id']:null;
    }while(!empty($resp['has_more']) && $after);

    logActividad('stripe_asignar_suscripcion',"$subscriptionId asignada a {$cliente['nombre']} (cliente $clienteId). Pagos reparados: $reparados; invoices procesadas: $procesados.");
    jsonResponse(true,"Suscripción asignada a {$cliente['nombre']}. Se asociaron $reparados pago(s) que ya estaban importados y se procesaron $procesados invoice(s) de Stripe. Ya puedes revisarlos en Pagos por cliente.");
}catch(Exception $e){
    if($pdo->inTransaction())$pdo->rollBack();
    jsonResponse(false,'Error: '.$e->getMessage());
}
