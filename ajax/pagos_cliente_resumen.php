<?php
require_once '../includes/auth.php'; requireAdminAjax(); header('Content-Type: application/json; charset=utf-8');
try{
 $clienteId=(int)($_GET['cliente_id']??0); if(!$clienteId)jsonResponse(false,'Selecciona un cliente.');
 $st=$pdo->prepare("SELECT id,nombre,email,stripe_customer_id FROM usuarios WHERE id=? AND rol='cliente' LIMIT 1");$st->execute([$clienteId]);$cliente=$st->fetch();if(!$cliente)jsonResponse(false,'Cliente no encontrado.');
 $st=$pdo->prepare("SELECT stripe_customer_id FROM cliente_stripe_customers WHERE cliente_id=? ORDER BY es_principal DESC,id");$st->execute([$clienteId]);$cliente['stripe_customers']=array_column($st->fetchAll(),'stripe_customer_id');
 $st=$pdo->prepare("SELECT p.*,COALESCE(s.nombre,p.descripcion,'Pago único') suscripcion_nombre,s.nombre suscripcion_real FROM pagos p LEFT JOIN suscripciones s ON s.id=p.suscripcion_id WHERE p.cliente_id=? ORDER BY COALESCE(p.fecha_pago,p.fecha_vencimiento,p.fecha_creacion) DESC,p.id DESC");$st->execute([$clienteId]);$pagos=$st->fetchAll();
 $st=$pdo->prepare("SELECT id,nombre,monto,moneda,fecha_proximo_pago,estado,stripe_customer_id FROM suscripciones WHERE cliente_id=? AND estado='activa' AND fecha_proximo_pago IS NOT NULL AND fecha_proximo_pago>=CURDATE() ORDER BY fecha_proximo_pago");$st->execute([$clienteId]);$proximos=$st->fetchAll();
 $totales=['pagado'=>[],'pendiente'=>[]];$counts=['pagado'=>0,'pendiente'=>0];foreach($pagos as $p){$e=$p['estado'];$m=strtoupper($p['moneda']);if($e==='pagado'){$totales['pagado'][$m]=($totales['pagado'][$m]??0)+(float)$p['monto'];$counts['pagado']++;}if(in_array($e,['pendiente','vencido'],true)){$totales['pendiente'][$m]=($totales['pendiente'][$m]??0)+(float)$p['monto'];$counts['pendiente']++;}}
 jsonResponse(true,'OK',['cliente'=>$cliente,'pagos'=>$pagos,'proximos'=>$proximos,'totales'=>$totales,'counts'=>$counts]);
}catch(Exception $e){jsonResponse(false,$e->getMessage());}
