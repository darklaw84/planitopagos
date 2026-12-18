/**
 * Gestión de pagos (admin)
 */
let tablaPagos;

$(document).ready(function() {
    tablaPagos = $('#tablaPagos').DataTable({
        ajax: { url: '../ajax/pagos_listar.php', dataSrc: 'data' },
        columns: [
            { data: 'id', width: '60px' },
            {
                data: 'numero_factura',
                render: d => d ? `<code style="color:#7e57c2;">${d}</code>` : '<span class="text-soft">—</span>'
            },
            {
                data: 'cliente_nombre',
                render: (d, t, r) => {
                    if (t !== 'display') return d;
                    if (r.cliente_id) return escHtml(d);
                    // Pago sin cliente: botón para asignarlo
                    return `<span class="text-warning fw-semibold">⚠️ Sin asignar</span><br>
                            <button class="btn btn-sm btn-primary-custom mt-1" onclick="asignarPago(${Number(r.id)})" title="Asignar este pago a un cliente">
                                <i class="fas fa-user-plus me-1"></i>Asignar
                            </button>`;
                }
            },
            { data: 'suscripcion_nombre' },
            { data: 'monto', render: (d, t, r) => `<strong>${parseFloat(d).toFixed(2)} ${r.moneda}</strong>` },
            {
                data: 'estado',
                render: d => `<span class="badge-estado badge-${d}">${d.charAt(0).toUpperCase() + d.slice(1)}</span>`
            },
            {
                data: null,
                title: 'Fecha pago',
                render: r => {
                    if (r.estado === 'pagado' && r.fecha_pago) {
                        return `<span class="text-success"><i class="fas fa-check-circle me-1"></i>${new Date(r.fecha_pago).toLocaleString('es-ES')}</span>`;
                    }
                    return '<span class="text-soft">Aún no pagado</span>';
                }
            },
            {
                data: null,
                title: 'Vencimiento',
                render: r => {
                    if (r.fecha_vencimiento) {
                        const fv = new Date(r.fecha_vencimiento);
                        const hoy = new Date();
                        const venc = (r.estado !== 'pagado' && fv < hoy) ? 'text-danger fw-bold' : '';
                        return `<span class="${venc}">${fv.toLocaleDateString('es-ES')}</span>`;
                    }
                    return '<span class="text-soft">—</span>';
                }
            },
            {
                data: 'id',
                orderable: false,
                render: function(id, t, r) {
                    let html = '';
                    // Factura PDF: solo si está pagado
                    if (r.estado === 'pagado') {
                        html += `<a href="../ajax/factura_descargar.php?id=${id}" target="_blank" class="btn btn-icon btn-info-custom me-1" title="Descargar factura"><i class="fas fa-file-pdf"></i></a>`;
                    }
                    // Enlace de pago en Stripe (si pendiente y tiene link)
                    if (r.estado !== 'pagado' && r.hosted_invoice_url) {
                        html += `<a href="${r.hosted_invoice_url}" target="_blank" class="btn btn-icon btn-light-custom me-1" title="Ver/compartir enlace de pago"><i class="fas fa-external-link-alt"></i></a>`;
                    }
                    // Eliminar: solo pagos únicos no pagados
                    if (r.es_pago_unico == 1 && r.estado !== 'pagado') {
                        html += `<button class="btn btn-icon btn-danger-custom" onclick="eliminarPago(${id})" title="Eliminar este pago único"><i class="fas fa-trash"></i></button>`;
                    }
                    return html || '<span class="text-soft">—</span>';
                }
            }
        ],
        language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json' },
        order: [],
        responsive: true
    });

    // Form pago único
    $('#formPagoUnico').on('submit', function(e) {
        e.preventDefault();
        crearPagoUnico(this);
    });
});

function escHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}

/**
 * Asignar un pago "Sin asignar" a un cliente.
 * Si el pago viene de un Customer de Stripe, ese Customer queda vinculado al cliente
 * (sus otros pagos y los próximos también le llegarán).
 */
let clientesParaAsignar = null;
function asignarPago(pagoId) {
    const fila = tablaPagos.rows().data().toArray().find(p => Number(p.id) === Number(pagoId)) || {};
    const cargarClientes = clientesParaAsignar
        ? Promise.resolve(clientesParaAsignar)
        : fetch('../ajax/clientes_listar.php').then(r => r.json()).then(res => (clientesParaAsignar = (res.data || []).filter(c => c.activo == 1 || c.activo === undefined)));

    cargarClientes.then(clientes => {
        if (!clientes.length) { Swal.fire('Sin clientes', 'Primero crea el cliente en la sección Clientes.', 'info'); return; }
        const opciones = {};
        clientes.slice().sort((a, b) => String(a.nombre).localeCompare(String(b.nombre), 'es'))
            .forEach(c => opciones[c.id] = `${c.nombre}${c.email ? ' (' + c.email + ')' : ''}`);

        const detalle = `<div class="text-start small mb-2">
                <div><strong>Pago:</strong> ${escHtml(fila.suscripcion_nombre || '')}</div>
                <div><strong>Importe:</strong> ${parseFloat(fila.monto || 0).toFixed(2)} ${escHtml(fila.moneda || '')} · ${escHtml(fila.estado || '')}</div>
                ${fila.stripe_customer_id ? `<div><strong>Customer Stripe:</strong> <code>${escHtml(fila.stripe_customer_id)}</code><br>
                    <span class="text-muted">Los demás pagos de este Customer también se asignarán a este cliente.</span></div>` : ''}
            </div>`;

        Swal.fire({
            title: 'Asignar pago a un cliente',
            html: detalle,
            input: 'select',
            inputOptions: opciones,
            inputPlaceholder: '— Selecciona cliente —',
            showCancelButton: true,
            confirmButtonText: 'Asignar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#7e57c2',
            inputValidator: v => !v ? 'Selecciona un cliente' : undefined
        }).then(r => {
            if (!r.isConfirmed) return;
            const fd = new FormData();
            fd.append('pago_id', pagoId);
            fd.append('cliente_id', r.value);
            fetch('../ajax/pago_asignar.php', { method: 'POST', body: fd })
                .then(x => x.json())
                .then(res => {
                    Swal.fire({ icon: res.success ? 'success' : 'error', title: res.success ? 'Asignado' : 'No se pudo asignar', text: res.message });
                    if (res.success) tablaPagos.ajax.reload(null, false);
                })
                .catch(err => Swal.fire('Error', err.toString(), 'error'));
        });
    }).catch(err => Swal.fire('Error', 'No se pudo cargar la lista de clientes: ' + err, 'error'));
}

function crearPagoUnico(form) {
    const fd = new FormData(form);

    Swal.fire({
        title: 'Creando factura en Stripe...',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading()
    });

    fetch('../ajax/pago_unico_crear.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.success) {
                Swal.fire('Error', res.message, 'error');
                return;
            }
            // Cerrar modal y resetear
            bootstrap.Modal.getInstance(document.getElementById('modalPagoUnico')).hide();
            form.reset();
            tablaPagos.ajax.reload();

            // Mostrar link para compartir
            const url     = res.data?.hosted_invoice_url || '';
            const enviado = res.data?.enviado_email;
            const numero  = res.data?.numero || '';

            Swal.fire({
                icon: 'success',
                title: 'Factura creada' + (numero ? ` (${numero})` : ''),
                html: `
                    <p>${enviado ? '<strong>Email enviado al cliente</strong> por Stripe.<br>' : ''}
                    Comparte también este enlace de pago:</p>
                    <div class="input-group">
                        <input type="text" class="form-control" id="linkPago" value="${url}" readonly>
                        <button class="btn btn-primary-custom" onclick="copiarLinkPago()" type="button"><i class="fas fa-copy"></i></button>
                    </div>
                    <div class="mt-3">
                        <a href="${url}" target="_blank" class="btn btn-info-custom me-2"><i class="fas fa-external-link-alt me-1"></i> Abrir</a>
                        <a href="mailto:?subject=Tu%20factura&body=Hola%2C%20puedes%20pagar%20tu%20factura%20aqu%C3%AD%3A%20${encodeURIComponent(url)}" class="btn btn-light-custom"><i class="fas fa-envelope me-1"></i> Enviar yo</a>
                    </div>
                `,
                showConfirmButton: true,
                confirmButtonText: 'Cerrar',
                confirmButtonColor: '#7e57c2',
                width: 600
            });
        })
        .catch(err => Swal.fire('Error', err.toString(), 'error'));
}

function copiarLinkPago() {
    const input = document.getElementById('linkPago');
    input.select();
    document.execCommand('copy');
    const btn = event.target.closest('button');
    btn.innerHTML = '<i class="fas fa-check"></i>';
    setTimeout(() => btn.innerHTML = '<i class="fas fa-copy"></i>', 1500);
}

function eliminarPago(id) {
    Swal.fire({
        title: '¿Eliminar este pago único?',
        html: 'Si tiene una factura asociada en Stripe en estado borrador u abierta, se anulará (void).<br><br><strong>Solo se pueden eliminar pagos no cobrados.</strong>',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#e57373'
    }).then(r => {
        if (!r.isConfirmed) return;

        const fd = new FormData();
        fd.append('id', id);

        fetch('../ajax/pago_eliminar.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                Swal.fire({
                    icon: res.success ? 'success' : 'error',
                    title: res.success ? 'Eliminado' : 'Error',
                    text: res.message,
                    timer: res.success ? 2500 : undefined
                });
                if (res.success) tablaPagos.ajax.reload();
            })
            .catch(err => Swal.fire('Error', err.toString(), 'error'));
    });
}

function sincronizarPagos() {
    Swal.fire({
        title: 'Sincronizando con Stripe...',
        text: 'Por favor espera, esto puede tardar unos segundos',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading()
    });

    fetch('../ajax/pagos_sincronizar.php', { method: 'POST' })
        .then(r => r.json())
        .then(res => {
            Swal.close();
            if (res.success) {
                tablaPagos.ajax.reload();
                Swal.fire('Sincronizado', res.message, 'success');
            } else {
                Swal.fire('Error', res.message, 'error');
            }
        });
}

function asignarNumerosFactura() {
    Swal.fire({
        title: '¿Asignar números de factura?',
        html: 'Se asignará número correlativo a todos los pagos <strong>cobrados</strong> que aún no tengan número propio, <strong>en orden cronológico por fecha de pago</strong>.<br><br>Esta operación es segura: no toca los pagos que ya tienen número.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sí, asignar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#7e57c2'
    }).then(r => {
        if (!r.isConfirmed) return;

        Swal.fire({
            title: 'Asignando números...',
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
        });

        fetch('../ajax/numerar_facturas.php', { method: 'POST' })
            .then(r => r.json())
            .then(res => {
                Swal.fire({
                    icon: res.success ? 'success' : 'error',
                    title: res.success ? '¡Hecho!' : 'Error',
                    text: res.message
                });
                if (res.success) tablaPagos.ajax.reload();
            })
            .catch(err => Swal.fire('Error', err.toString(), 'error'));
    });
}
