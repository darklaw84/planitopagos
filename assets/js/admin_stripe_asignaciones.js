let clientesStripe = [];
let suscripcionesStripe = [];

document.addEventListener('DOMContentLoaded', () => {
  cargar();
  document.getElementById('filtroAsignacion').addEventListener('change', renderSuscripciones);
  document.getElementById('btnSync').addEventListener('click', sincronizar);
});

function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
function fecha(s){if(!s)return '—';const x=String(s).substring(0,10).split('-');return x.length===3?`${x[2]}/${x[1]}/${x[0]}`:esc(s);}
function dinero(v,m){try{return new Intl.NumberFormat('es-ES',{style:'currency',currency:String(m||'EUR').toUpperCase()}).format(Number(v||0));}catch(_){return `${Number(v||0).toFixed(2)} ${esc(m||'EUR')}`;}}
function estadoBadge(e){return `<span class="badge-estado badge-${esc(e||'pendiente')}">${esc(e||'pendiente')}</span>`;}

function cargar(){
  fetch('../ajax/stripe_objetos_listar.php').then(r=>r.json()).then(res=>{
    if(!res.success) throw new Error(res.message);
    clientesStripe=res.data.clientes||[];
    suscripcionesStripe=res.data.suscripciones||[];
    renderSuscripciones();
    renderSueltos(res.data.pagos_sin_suscripcion||[]);
  }).catch(e=>Swal.fire('Error',e.message,'error'));
}

function renderSuscripciones(){
  const filtro=document.getElementById('filtroAsignacion').value;
  const rows=suscripcionesStripe.filter(s=>filtro==='todas'||(filtro==='sin_asignar'&&!s.cliente_id)||(filtro==='asignadas'&&s.cliente_id));
  let h='';
  rows.forEach((s,i)=>{
    let opts='<option value="">— Selecciona cliente —</option>';
    clientesStripe.forEach(c=>opts+=`<option value="${c.id}" ${String(c.id)===String(s.cliente_id)?'selected':''}>${esc(c.nombre)} (${esc(c.email)})</option>`);
    const descuento=s.descuento?`<div class="small text-success"><strong>Descuento:</strong> ${esc(s.descuento)}</div>`:'';
    const efectivo=Number(s.descuento_monto||0)>0?`<div class="small"><strong>Estimado tras ajuste:</strong> ${dinero(s.monto_efectivo_estimado,s.moneda)}</div>`:'';
    const hist=`<div><strong>${Number(s.pagos_pagados||0)}</strong> pagado(s) · ${dinero(s.total_pagado,s.moneda)}</div>`+
      `<div class="small">${Number(s.pagos_pendientes||0)} pendiente(s) · ${Number(s.pagos_vencidos||0)} vencido(s)</div>`+
      `<button class="btn btn-sm btn-outline-secondary mt-1 ver-historial" data-i="${i}"><i class="fas fa-receipt me-1"></i>Ver historial (${Number(s.pagos_total||0)})</button>`;
    h+=`<tr data-assigned="${s.cliente_id?'1':'0'}">
      <td><code>${esc(s.stripe_subscription_id)}</code><br><small class="text-muted">Customer: ${esc(s.stripe_customer_id||'—')}</small><br>${estadoBadge(s.estado)}</td>
      <td><strong>${esc(s.nombre)}</strong>${s.descripcion?`<br><small>${esc(s.descripcion)}</small>`:''}</td>
      <td><strong>${dinero(s.monto,s.moneda)}</strong> / ${esc(s.intervalo_count||1)} ${esc(s.intervalo||'month')}${descuento}${efectivo}</td>
      <td>${hist}${s.ultimo_pago?`<div class="small text-muted mt-1">Último pago: ${fecha(s.ultimo_pago)}</div>`:''}</td>
      <td>${s.fecha_proximo_pago?`<strong>${fecha(s.fecha_proximo_pago)}</strong>`:'—'}</td>
      <td>${s.cliente_nombre?`<strong>${esc(s.cliente_nombre)}</strong><br><small>${esc(s.cliente_email||'')}</small>`:'<span class="badge bg-warning text-dark">Sin asignar</span>'}</td>
      <td><select class="form-select form-select-sm sel-cliente mb-2" data-sub="${esc(s.stripe_subscription_id)}">${opts}</select><button class="btn btn-sm btn-primary-custom asignar-sub" data-sub="${esc(s.stripe_subscription_id)}"><i class="fas fa-link me-1"></i>${s.cliente_id?'Actualizar asignación':'Asignar e importar historial'}</button></td>
    </tr>`;
  });
  const tbody = document.getElementById('tbodySuscripcionesStripe');
  if (!tbody) { throw new Error('No se encontró el contenedor de suscripciones. Recarga la página sin caché.'); }
  tbody.innerHTML=h||'<tr><td colspan="7" class="text-center text-soft py-4">No hay suscripciones para este filtro.</td></tr>';
  document.querySelectorAll('.ver-historial').forEach(b=>b.onclick=verHistorial);
  document.querySelectorAll('.asignar-sub').forEach(b=>b.onclick=asignar);
}

function verHistorial(e){
  const visible=suscripcionesStripe.filter(s=>{const f=document.getElementById('filtroAsignacion').value;return f==='todas'||(f==='sin_asignar'&&!s.cliente_id)||(f==='asignadas'&&s.cliente_id)});
  const s=visible[Number(e.currentTarget.dataset.i)]; if(!s)return;
  const p=s.pagos_detalle||[];
  const html=p.length?`<div class="table-responsive"><table class="table table-sm text-start"><thead><tr><th>Fecha</th><th>Importe</th><th>Estado</th><th>Factura / descripción</th></tr></thead><tbody>${p.map(x=>`<tr><td>${fecha(x.fecha_pago||x.fecha_vencimiento||x.fecha_creacion)}</td><td><strong>${dinero(x.monto,x.moneda)}</strong></td><td>${estadoBadge(x.estado)}</td><td>${esc(x.numero_factura||'—')}<br><small>${esc(x.descripcion||x.stripe_invoice_id||x.stripe_payment_intent_id||'')}</small></td></tr>`).join('')}</tbody></table></div>`:'Todavía no hay facturas/pagos importados para esta suscripción.';
  Swal.fire({title:esc(s.nombre),html,width:950,confirmButtonText:'Cerrar'});
}

function asignar(e){
  const sub=e.currentTarget.dataset.sub;
  const sel=document.querySelector(`.sel-cliente[data-sub="${CSS.escape(sub)}"]`);
  const cid=sel?sel.value:'';
  if(!cid){Swal.fire('Selecciona un cliente','Debes seleccionar el cliente local al que pertenece esta suscripción.','warning');return;}
  const nombre=sel.options[sel.selectedIndex].text;
  Swal.fire({title:'Asignar suscripción',html:`Se asignará esta suscripción a <strong>${esc(nombre)}</strong> y se asociará todo su historial de invoices/pagos al mismo cliente.`,icon:'question',showCancelButton:true,confirmButtonText:'Asignar',cancelButtonText:'Cancelar'}).then(r=>{
    if(!r.isConfirmed)return;
    Swal.fire({title:'Asignando e importando historial...',allowOutsideClick:false,didOpen:()=>Swal.showLoading()});
    const fd=new FormData();fd.append('cliente_id',cid);fd.append('stripe_subscription_id',sub);
    fetch('../ajax/stripe_importar_asignar.php',{method:'POST',body:fd}).then(x=>x.json()).then(res=>{
      if(!res.success){Swal.fire('Error',res.message,'error');return;}
      Swal.fire('Asignación completada',res.message,'success').then(cargar);
    }).catch(err=>Swal.fire('Error',err.message,'error'));
  });
}

function renderSueltos(rows){
  let h='';
  rows.forEach(p=>{const ref=p.stripe_invoice_id||p.stripe_payment_intent_id||p.stripe_charge_id||'—';h+=`<tr><td>${fecha(p.fecha_pago||p.fecha_vencimiento||p.fecha_creacion)}</td><td><code>${esc(p.stripe_customer_id||'—')}</code></td><td><strong>${dinero(p.monto,p.moneda)}</strong></td><td>${estadoBadge(p.estado)}</td><td><code>${esc(ref)}</code></td><td>${esc(p.cliente_nombre||'Sin asignar')}</td></tr>`});
  const tbody = document.getElementById('tbodyPagosSueltos');
  if (!tbody) { throw new Error('No se encontró el contenedor de pagos sin suscripción. Recarga la página sin caché.'); }
  tbody.innerHTML=h||'<tr><td colspan="6" class="text-center text-soft">No hay pagos sin suscripción.</td></tr>';
}

function sincronizar(){
  Swal.fire({title:'Sincronizando Stripe...',html:'Actualizando suscripciones, PaymentIntents e invoices. Las asignaciones locales de suscripciones se conservarán.',allowOutsideClick:false,didOpen:()=>Swal.showLoading()});
  fetch('../ajax/stripe_multi_sincronizar.php',{method:'POST'}).then(r=>r.json()).then(res=>{Swal.fire(res.success?'Sincronizado':'Error',res.message,res.success?'success':'error');if(res.success)cargar();}).catch(e=>Swal.fire('Error',e.message,'error'));
}
