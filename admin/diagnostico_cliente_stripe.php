<?php
/** Diagnóstico Stripe avanzado por cliente. SOLO LECTURA. */
require_once '../includes/auth.php';
requireAdmin();
require_once '../config/config.php';

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function stripeRawGet($secretKey, $endpoint, array $params = []) {
    $url = 'https://api.stripe.com/v1/' . ltrim($endpoint, '/');
    if ($params) $url .= '?' . http_build_query($params);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $secretKey,
            'Stripe-Version: 2023-10-16'
        ],
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HEADER => true,
    ]);
    $raw = curl_exec($ch);
    $curlError = curl_error($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    if ($raw === false) return ['status'=>0,'curl_error'=>$curlError,'headers'=>'','body'=>'','json'=>null];
    $headers = substr($raw, 0, $headerSize);
    $body = substr($raw, $headerSize);
    $json = json_decode($body, true);
    return ['status'=>$status,'curl_error'=>$curlError,'headers'=>$headers,'body'=>$body,'json'=>$json];
}
function reqId($headers){ return preg_match('/^request-id:\s*([^\r\n]+)/mi',$headers,$m) ? trim($m[1]) : ''; }
function summary($r){
    $j=$r['json'];
    if (!is_array($j)) return $r['curl_error'] ?: 'Respuesta no JSON';
    if (isset($j['error'])) return ($j['error']['type']??'error').': '.($j['error']['message']??'Error Stripe');
    if (array_key_exists('data',$j) && is_array($j['data'])) return count($j['data']).' registro(s)'.(!empty($j['has_more'])?' · has_more=true':'');
    return isset($j['id']) ? 'OK · '.($j['object']??'objeto').' · '.$j['id'] : 'OK';
}
function itemRows($r,$type){
    $data = is_array($r['json']['data']??null) ? $r['json']['data'] : [];
    $out=[];
    foreach($data as $x){
        $amount = null; $status=$x['status']??''; $created=$x['created']??null; $currency=$x['currency']??'';
        if($type==='invoice') $amount=$x['amount_paid']??$x['amount_due']??null;
        elseif($type==='payment_intent') $amount=$x['amount_received']??$x['amount']??null;
        elseif($type==='charge') $amount=$x['amount']??null;
        elseif($type==='subscription') { $amount=$x['items']['data'][0]['price']['unit_amount']??null; $currency=$x['items']['data'][0]['price']['currency']??''; }
        $out[]=['id'=>$x['id']??'','created'=>$created,'status'=>$status,'amount'=>$amount,'currency'=>$currency];
    }
    return $out;
}

$clientes=$pdo->query("SELECT id,nombre,email,stripe_customer_id FROM usuarios WHERE rol='cliente' ORDER BY nombre")->fetchAll(PDO::FETCH_ASSOC);
$clienteId=(int)($_GET['cliente_id']??0); $cliente=null;
foreach($clientes as $c) if((int)$c['id']===$clienteId){$cliente=$c;break;}
$results=[]; $fatal=''; $mode='';
if($cliente && !empty($cliente['stripe_customer_id'])){
    try{
        $key=(string)getConfig('stripe_secret_key');
        if(!$key) throw new Exception('La Secret Key de Stripe no está configurada.');
        $mode=strpos($key,'sk_live_')===0?'LIVE':(strpos($key,'sk_test_')===0?'TEST':'DESCONOCIDO');
        $cid=$cliente['stripe_customer_id'];
        $results['Customer']=stripeRawGet($key,'customers/'.rawurlencode($cid));
        $results['Subscriptions']=stripeRawGet($key,'subscriptions',['customer'=>$cid,'status'=>'all','limit'=>100]);
        $results['Invoices']=stripeRawGet($key,'invoices',['customer'=>$cid,'limit'=>100]);
        $results['PaymentIntents']=stripeRawGet($key,'payment_intents',['customer'=>$cid,'limit'=>100]);
        $results['Charges']=stripeRawGet($key,'charges',['customer'=>$cid,'limit'=>100]);
    }catch(Throwable $e){$fatal=$e->getMessage();}
}
?>
<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Diagnóstico Stripe avanzado</title>
<style>body{font-family:Arial,sans-serif;background:#f6f7fb;color:#24242d;margin:0;padding:24px}.box{background:#fff;border-radius:12px;padding:20px;margin-bottom:16px;box-shadow:0 2px 10px #0001}h1,h2{margin-top:0}select,button{padding:10px 12px;border:1px solid #ccc;border-radius:8px}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:12px}.card{border:1px solid #e5e5ec;border-radius:10px;padding:14px}.ok{color:#137333}.bad{color:#b42318}.warn{color:#9a6700}.muted{color:#6d6d78}code{word-break:break-all}table{width:100%;border-collapse:collapse;font-size:13px;margin-top:10px}th,td{padding:8px;border-bottom:1px solid #eee;text-align:left}th{background:#f2effa}.pill{display:inline-block;padding:4px 8px;border-radius:20px;background:#eee;font-weight:700}.live{background:#e8f5e9;color:#137333}.test{background:#fff3cd;color:#8a6500}.raw{white-space:pre-wrap;max-height:260px;overflow:auto;background:#f7f7f9;padding:10px;border-radius:8px;font-size:12px}</style></head><body>
<div class="box"><h1>Diagnóstico Stripe avanzado</h1><p class="muted">Solo lectura. Comprueba directamente Customer, Subscriptions, Invoices, PaymentIntents y Charges. No muestra la Secret Key.</p><form method="get"><select name="cliente_id" required><option value="">Selecciona cliente…</option><?php foreach($clientes as $c):?><option value="<?=h($c['id'])?>" <?=((int)$c['id']===$clienteId?'selected':'')?>><?=h($c['nombre'])?> — <?=h($c['email'])?></option><?php endforeach;?></select> <button>Diagnosticar</button></form></div>
<?php if($fatal):?><div class="box bad"><b>Error:</b> <?=h($fatal)?></div><?php endif;?>
<?php if($cliente && !$fatal):?>
<div class="box"><b>Cliente:</b> <?=h($cliente['nombre'])?> &nbsp; <b>Customer ID:</b> <code><?=h($cliente['stripe_customer_id'])?></code> &nbsp; <b>Modo de la API key:</b> <span class="pill <?=strtolower($mode)?>"><?=h($mode)?></span></div>
<div class="box"><h2>Resumen de llamadas directas a Stripe</h2><div class="grid">
<?php foreach($results as $name=>$r): $good=$r['status']>=200&&$r['status']<300; ?>
<div class="card"><b><?=h($name)?></b><p>HTTP: <span class="<?=($good?'ok':'bad')?>"><b><?=h($r['status'])?></b></span></p><p><?=h(summary($r))?></p><small class="muted">Request-Id: <code><?=h(reqId($r['headers']))?></code></small></div>
<?php endforeach;?></div></div>
<?php foreach(['Subscriptions'=>'subscription','Invoices'=>'invoice','PaymentIntents'=>'payment_intent','Charges'=>'charge'] as $name=>$type): $rr=$results[$name]; $items=itemRows($rr,$type); ?>
<div class="box"><h2><?=h($name)?> (<?=count($items)?>)</h2><?php if($items):?><table><thead><tr><th>Fecha</th><th>ID</th><th>Estado</th><th>Importe</th></tr></thead><tbody><?php foreach($items as $x):?><tr><td><?=h($x['created']?date('d/m/Y H:i:s',(int)$x['created']):'—')?></td><td><code><?=h($x['id'])?></code></td><td><?=h($x['status']?:'—')?></td><td><?=($x['amount']!==null?number_format($x['amount']/100,2,',','.').' '.strtoupper(h($x['currency'])):'—')?></td></tr><?php endforeach;?></tbody></table><?php else:?><p class="warn">Stripe no devolvió registros para este customer en este recurso.</p><?php endif;?></div>
<?php endforeach;?>
<div class="box"><h2>Interpretación rápida</h2><?php $cust=$results['Customer']; $inv=$results['Invoices']; $pi=$results['PaymentIntents']; $ch=$results['Charges']; ?>
<?php if($cust['status']===404):?><p class="bad"><b>Clave:</b> este Customer ID no existe para la API key/modo actual. Revisa si el cliente pertenece a otra cuenta o a LIVE/TEST diferente.</p>
<?php elseif($cust['status']>=200&&$cust['status']<300 && count(itemRows($inv,'invoice'))===0 && (count(itemRows($pi,'payment_intent'))>0 || count(itemRows($ch,'charge'))>0)):?><p class="warn"><b>Clave:</b> el customer existe y tiene cobros, pero no invoices. La sincronización actual basada solo en Invoices no puede importar esos pagos; habrá que ampliar el sincronizador a PaymentIntents/Charges.</p>
<?php elseif($cust['status']>=200&&$cust['status']<300 && count(itemRows($inv,'invoice'))===0):?><p class="warn"><b>Clave:</b> el customer existe, pero Stripe no devuelve invoices ni se confirma aquí que haya cobros asociados. Compara el modo <?=h($mode)?> y la cuenta conectada con el Dashboard donde ves los pagos.</p>
<?php else:?><p class="ok"><b>Stripe sí devuelve invoices.</b> En ese caso el siguiente análisis debe centrarse en la lógica local de importación.</p><?php endif;?></div>
<?php endif;?></body></html>
