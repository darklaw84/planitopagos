let tablaPC=null, datosPC=null;
$(function(){
  $('#cliente_id').on('change', cargarCliente); $('#estado,#desde,#hasta').on('change', aplicarFiltros);
  $('#btnLimpiar').on('click',()=>{$('#estado').val('todos');$('#desde,#hasta').val('');aplicarFiltros();});
  $('#btnSyncCliente').on('click', sincronizarCliente);
});
function dinero(v,m){return new Intl.NumberFormat('es-ES',{style:'currency',currency:(m||'EUR').toUpperCase()}).format(Number(v||0));}
function totalesTexto(obj){let a=Object.entries(obj||{}); return a.length?a.map(([m,v])=>dinero(v,m)).join(' + '):dinero(0,'EUR');}
function fecha(v){if(!v)return '—'; const s=String(v).substring(0,10).split('-'); return s.length===3?`${s[2]}/${s[1]}/${s[0]}`:v;}
function cargarCliente(){
 const id=$('#cliente_id').val(); if(!id){$('#contenidoCliente').addClass('d-none');$('#sinCliente').removeClass('d-none');return;}
 fetch(`../ajax/pagos_cliente_resumen.php?cliente_id=${encodeURIComponent(id)}`).then(r=>r.json()).then(res=>{
  if(!res.success){Swal.fire('Error',res.message,'error');return;} datosPC=res.data;
  $('#sinCliente').addClass('d-none');$('#contenidoCliente').removeClass('d-none');
  $('#clienteNombre').text(datosPC.cliente.nombre); $('#clienteMeta').text(`${datosPC.cliente.email} · Stripe: ${datosPC.cliente.stripe_customer_id||'Sin vincular'}`);
  $('#totalPagado').text(totalesTexto(datosPC.totales.pagado)); $('#countPagado').text(`${datosPC.counts.pagado} pago(s)`);
  $('#totalPendiente').text(totalesTexto(datosPC.totales.pendiente)); $('#countPendiente').text(`${datosPC.counts.pendiente} pago(s) pendiente(s)/vencido(s)`);
  const p=datosPC.proximos[0]; $('#proximoMonto').text(p?dinero(p.monto,p.moneda):'—'); $('#proximoFecha').text(p?`${fecha(p.fecha_proximo_pago)} · ${p.nombre}`:'Sin próximo cobro registrado');
  construirTabla();
 }).catch(e=>Swal.fire('Error',e.toString(),'error'));
}
function filas(){
 let r=(datosPC?.pagos||[]).map(p=>({...p,tipo:'pago',fecha_orden:(p.fecha_pago||p.fecha_vencimiento||p.fecha_creacion||'').substring(0,10),concepto:p.descripcion||p.suscripcion_nombre}));
 (datosPC?.proximos||[]).forEach(p=>r.push({id:'next-'+p.id,tipo:'proximo',fecha_orden:p.fecha_proximo_pago,fecha_proximo_pago:p.fecha_proximo_pago,concepto:'Próximo cobro',suscripcion_nombre:p.nombre,monto:p.monto,moneda:p.moneda,estado:'proximo'})); return r;
}
function construirTabla(){
 if(tablaPC){tablaPC.clear().rows.add(filas()).draw(); aplicarFiltros(); return;}
 tablaPC=$('#tablaPagosCliente').DataTable({data:filas(),columns:[
  {data:'fecha_orden',render:d=>fecha(d)}, {data:'concepto',defaultContent:'—'}, {data:'suscripcion_nombre',defaultContent:'—'},
  {data:null,render:r=>`<strong>${dinero(r.monto,r.moneda)}</strong>`},
  {data:'estado',render:d=>`<span class="badge-estado badge-${d}">${d==='proximo'?'Próximo':d.charAt(0).toUpperCase()+d.slice(1)}</span>`},
  {data:null,orderable:false,render:r=>{if(r.tipo==='proximo')return '<span class="text-soft">—</span>'; let h=''; if(r.estado==='pagado')h+=`<a href="../ajax/factura_descargar.php?id=${r.id}" target="_blank" class="btn btn-icon btn-info-custom me-1" title="Factura"><i class="fas fa-file-pdf"></i></a>`; if(r.estado!=='pagado'&&r.hosted_invoice_url)h+=`<a href="${r.hosted_invoice_url}" target="_blank" class="btn btn-icon btn-light-custom" title="Abrir en Stripe"><i class="fas fa-external-link-alt"></i></a>`; return h||'<span class="text-soft">—</span>';}}
 ],language:{url:'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'},order:[[0,'desc']],responsive:true}); aplicarFiltros();
}
$.fn.dataTable.ext.search.push(function(settings,data,index,row){
 if(settings.nTable.id!=='tablaPagosCliente')return true; const e=$('#estado').val(),d=$('#desde').val(),h=$('#hasta').val(); const r=row||tablaPC.row(index).data();
 if(e&&e!=='todos'&&r.estado!==e)return false; const f=r.fecha_orden||''; if(d&&f<d)return false; if(h&&f>h)return false; return true;
});
function aplicarFiltros(){if(tablaPC)tablaPC.draw();}
function sincronizarCliente(){const id=$('#cliente_id').val();if(!id)return; Swal.fire({title:'Sincronizando cliente...',allowOutsideClick:false,didOpen:()=>Swal.showLoading()}); const fd=new FormData();fd.append('cliente_id',id);fetch('../ajax/pagos_cliente_sincronizar.php',{method:'POST',body:fd}).then(r=>r.json()).then(res=>{if(!res.success){Swal.fire('Error',res.message,'error');return;} cargarCliente();Swal.fire('Sincronizado',res.message,'success');}).catch(e=>Swal.fire('Error',e.toString(),'error'));}
