<?php
require_once '../includes/auth.php';
require_once '../stripe/stripe_helper.php';
requireAdminAjax();
header('Content-Type: application/json; charset=utf-8');
try {
    $stripe = new StripeHelper();
    $totalSubs=0; $totalInvoices=0; $totalPI=0; $totalCharges=0; $customers=[];

    // 1) Suscripciones: se importan independientemente del cliente local.
    $after=null;
    do {
        $resp=$stripe->listAllSubscriptions('all',100,$after); $data=$resp['data']??[];
        foreach($data as $s){
            $customer=$s['customer']??''; $customerId=is_array($customer)?($customer['id']??''):$customer;
            if(!$customerId) continue; $customers[$customerId]=true;
            $st=$pdo->prepare("SELECT cliente_id FROM cliente_stripe_customers WHERE stripe_customer_id=? LIMIT 1"); $st->execute([$customerId]); $map=$st->fetch(); $mappedClienteId=$map?(int)$map['cliente_id']:null;
            $item=$s['items']['data'][0]??[]; $price=$item['price']??[];
            $productId=is_string($price['product']??null)?$price['product']:(($price['product']['id']??''));
            $productName='Suscripción Stripe'; if($productId){try{$pr=$stripe->getProduct($productId);$productName=$pr['name']??$productName;}catch(Exception $e){}}
            $estadoMap=['active'=>'activa','trialing'=>'activa','past_due'=>'activa','canceled'=>'cancelada','incomplete'=>'incomplete','incomplete_expired'=>'cancelada','unpaid'=>'pausada','paused'=>'pausada'];
            $estado=$estadoMap[$s['status']??'']??'pendiente'; $monto=($price['unit_amount']??0)/100; $moneda=strtoupper($price['currency']??'EUR');
            $intervalo=$price['recurring']['interval']??'month'; $intervalCount=(int)($price['recurring']['interval_count']??1);
            $finPeriodo=StripeHelper::subscriptionPeriodEnd($s); $next=($finPeriodo && $estado!=='cancelada')?date('Y-m-d',$finPeriodo):null; $start=!empty($s['start_date'])?date('Y-m-d',$s['start_date']):null;
            $st=$pdo->prepare("SELECT id,cliente_id FROM suscripciones WHERE stripe_subscription_id=? LIMIT 1"); $st->execute([$s['id']]); $local=$st->fetch();
            // Una sincronización NUNCA debe borrar una asignación manual existente.
            $clienteId=($local && $local['cliente_id']!==null)?(int)$local['cliente_id']:$mappedClienteId;
            $cuponDescripcion=StripeHelper::describirCupon($s); $cuponValores=StripeHelper::valoresCupon($s);
            if($local){$pdo->prepare("UPDATE suscripciones SET cliente_id=?,stripe_customer_id=?,nombre=?,monto=?,descuento=?,descuento_porcentaje=?,descuento_monto=?,moneda=?,intervalo=?,intervalo_count=?,stripe_product_id=?,stripe_price_id=?,estado=?,fecha_inicio=?,fecha_proximo_pago=? WHERE id=?")->execute([$clienteId,$customerId,$productName,$monto,$cuponDescripcion,$cuponValores['porcentaje'],$cuponValores['monto'],$moneda,$intervalo,$intervalCount,$productId,$price['id']??null,$estado,$start,$next,$local['id']]);}
            else {$pdo->prepare("INSERT INTO suscripciones (cliente_id,stripe_customer_id,nombre,descripcion,monto,descuento,descuento_porcentaje,descuento_monto,moneda,intervalo,intervalo_count,stripe_product_id,stripe_price_id,stripe_subscription_id,estado,fecha_inicio,fecha_proximo_pago) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)")->execute([$clienteId,$customerId,$productName,'Importada desde Stripe',$monto,$cuponDescripcion,$cuponValores['porcentaje'],$cuponValores['monto'],$moneda,$intervalo,$intervalCount,$productId,$price['id']??null,$s['id'],$estado,$start,$next]);}
            $totalSubs++;
        }
        $after=!empty($data)?$data[count($data)-1]['id']:null;
    } while(!empty($resp['has_more'])&&$after);

    // 2) PaymentIntents: FUENTE INDEPENDIENTE DE PAGOS. No requiere invoice ni subscription.
    $after=null;
    do {
        $resp=$stripe->listAllPaymentIntents(100,$after); $data=$resp['data']??[];
        foreach($data as $pi){
            $c=$pi['customer']??''; $cid=is_array($c)?($c['id']??''):$c; if($cid)$customers[$cid]=true;
            $totalPI += $stripe->guardarPaymentIntent($pi);
        }
        $after=!empty($data)?$data[count($data)-1]['id']:null;
    } while(!empty($resp['has_more'])&&$after);

    // 3) Charges antiguos sin PaymentIntent, como respaldo.
    $after=null;
    do {
        $resp=$stripe->listAllCharges(100,$after); $data=$resp['data']??[];
        foreach($data as $ch){
            $c=$ch['customer']??''; $cid=is_array($c)?($c['id']??''):$c; if($cid)$customers[$cid]=true;
            $totalCharges += $stripe->guardarChargeSinPaymentIntent($ch);
        }
        $after=!empty($data)?$data[count($data)-1]['id']:null;
    } while(!empty($resp['has_more'])&&$after);

    // 4) Invoices: enriquecen pagos ya importados por PaymentIntent (PDF, nº factura, subscription...).
    $after=null;
    do {
        $resp=$stripe->listAllInvoices(100,$after); $data=$resp['data']??[];
        foreach($data as $inv){$c=$inv['customer']??'';$cid=is_array($c)?($c['id']??''):$c;if($cid)$customers[$cid]=true;}
        $after=!empty($data)?$data[count($data)-1]['id']:null;
    } while(!empty($resp['has_more'])&&$after);
    foreach(array_keys($customers) as $customerId){
        $st=$pdo->prepare("SELECT cliente_id FROM cliente_stripe_customers WHERE stripe_customer_id=? LIMIT 1");$st->execute([$customerId]);$map=$st->fetch();$clienteId=$map?(int)$map['cliente_id']:null;
        $totalInvoices += $stripe->sincronizarPagosCustomer($customerId,$clienteId);
    }

    logActividad('STRIPE_MULTI_SYNC',"Subs:$totalSubs PI:$totalPI Charges:$totalCharges Invoices:$totalInvoices Customers:".count($customers));
    jsonResponse(true,"Stripe sincronizado: $totalPI pagos (PaymentIntents), $totalInvoices invoices, $totalSubs suscripciones y $totalCharges cobros antiguos sin PaymentIntent. Customers detectados: ".count($customers).'.');
} catch(Exception $e){jsonResponse(false,'Error: '.$e->getMessage());}
