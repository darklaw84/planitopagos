/**
 * Gestión de suscripciones - DataTables + AJAX
 */
let tablaSuscripciones;

$(document).ready(function() {
    tablaSuscripciones = $('#tablaSuscripciones').DataTable({
        ajax: { url: '../ajax/suscripciones_listar.php', dataSrc: 'data' },
        columns: [
            { data: 'id', width: '60px' },
            { data: 'cliente_nombre' },
            { data: 'nombre' },
            {
                data: null,
                title: 'Monto',
                render: function(r) {
                    const moneda = r.moneda || 'EUR';
                    const orig   = parseFloat(r.monto).toFixed(2);

                    if (r.tiene_descuento) {
                        const neto = parseFloat(r.monto_neto).toFixed(2);
                        const desc = r.descuento ? ` <small class="text-warning d-block"><i class="fas fa-tag me-1"></i>${r.descuento}</small>` : '';
                        return `<strong>${neto} ${moneda}</strong>
                                <small class="text-muted ms-1" style="text-decoration: line-through;">${orig}</small>
                                ${desc}`;
                    }
                    return `<strong>${orig} ${moneda}</strong>`;
                }
            },
            {
                data: 'intervalo',
                render: function(d, t, r) {
                    const map = { day: 'día', week: 'semana', month: 'mes', year: 'año' };
                    return `cada ${r.intervalo_count > 1 ? r.intervalo_count : ''} ${map[d] || d}${r.intervalo_count > 1 ? 's' : ''}`;
                }
            },
            {
                data: 'estado',
                render: d => `<span class="badge-estado badge-${d}">${d.charAt(0).toUpperCase() + d.slice(1)}</span>`
            },
            {
                data: 'fecha_proximo_pago',
                render: d => d ? new Date(d).toLocaleDateString('es-ES') : '—'
            },
            {
                data: 'id',
                orderable: false,
                render: function(id, type, row) {
                    let acciones = '';
                    acciones += `<button class="btn btn-icon btn-info-custom me-1" title="Editar monto y descuento" onclick="editarSuscripcion(${id})"><i class="fas fa-pen"></i></button>`;
                    if (row.stripe_payment_link) {
                        acciones += `<button class="btn btn-icon btn-info-custom me-1" title="Compartir link" onclick="verLink('${row.stripe_payment_link}', '${row.cliente_email}')"><i class="fas fa-link"></i></button>`;
                    }
                    if (row.estado === 'activa') {
                        acciones += `<button class="btn btn-icon btn-danger-custom me-1" title="Cancelar suscripción" onclick="cancelarSuscripcion(${id})"><i class="fas fa-ban"></i></button>`;
                    }
                    acciones += `<button class="btn btn-icon btn-warning-custom" title="Eliminar" onclick="eliminarSuscripcion(${id})"><i class="fas fa-trash"></i></button>`;
                    return acciones;
                }
            }
        ],
        language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json' },
        order: [[0, 'desc']],
        responsive: true
    });
});

function abrirModalSuscripcion() {
    $('#formSuscripcion')[0].reset();
    $('#modalSuscripcion').modal('show');
}

$('#formSuscripcion').on('submit', function(e) {
    e.preventDefault();
    Swal.fire({
        title: 'Creando suscripción y link de pago...',
        text: 'Conectando con Stripe',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading()
    });

    fetch('../ajax/suscripciones_guardar.php', { method: 'POST', body: new FormData(this) })
        .then(r => r.json())
        .then(res => {
            Swal.close();
            if (res.success) {
                $('#modalSuscripcion').modal('hide');
                tablaSuscripciones.ajax.reload();
                if (res.data && res.data.payment_link) {
                    verLink(res.data.payment_link, res.data.cliente_email || '');
                }
                Swal.fire({ icon: 'success', title: '¡Listo!', text: res.message });
            } else {
                Swal.fire('Error', res.message, 'error');
            }
        });
});

function verLink(url, email) {
    $('#paymentLinkInput').val(url);
    const asunto = encodeURIComponent('Tu link de pago para la suscripción');
    const cuerpo = encodeURIComponent('Hola,\n\nPuedes iniciar tu suscripción en este enlace:\n' + url + '\n\nUn saludo');
    $('#enviarMailLink').attr('href', `mailto:${email}?subject=${asunto}&body=${cuerpo}`);
    $('#modalLink').modal('show');
}

function copiarLink() {
    const input = document.getElementById('paymentLinkInput');
    input.select();
    document.execCommand('copy');
    Swal.fire({ icon: 'success', title: 'Copiado', timer: 1000, showConfirmButton: false });
}

function cancelarSuscripcion(id) {
    Swal.fire({
        title: '¿Cancelar suscripción?',
        text: 'La suscripción se cancelará en Stripe y dejará de cobrarse al cliente.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, cancelar',
        cancelButtonText: 'Volver',
        confirmButtonColor: '#FF7E94'
    }).then(r => {
        if (r.isConfirmed) {
            const fd = new FormData();
            fd.append('id', id);
            fetch('../ajax/suscripciones_cancelar.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        tablaSuscripciones.ajax.reload();
                        Swal.fire('Cancelada', res.message, 'success');
                    } else {
                        Swal.fire('Error', res.message, 'error');
                    }
                });
        }
    });
}

function eliminarSuscripcion(id) {
    Swal.fire({
        title: '¿Eliminar registro?',
        text: 'Esto elimina la suscripción local y sus pagos. La suscripción en Stripe seguirá existiendo si no la cancelaste antes.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#FF7E94'
    }).then(r => {
        if (r.isConfirmed) {
            const fd = new FormData();
            fd.append('id', id);
            fetch('../ajax/suscripciones_eliminar.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        tablaSuscripciones.ajax.reload();
                        Swal.fire('Eliminado', res.message, 'success');
                    } else Swal.fire('Error', res.message, 'error');
                });
        }
    });
}

function editarSuscripcion(id) {
    // Buscar la fila en la tabla
    const row = tablaSuscripciones.rows().data().toArray().find(r => r.id == id);
    if (!row) return;

    const monto       = parseFloat(row.monto).toFixed(2);
    const porcentaje  = row.descuento_porcentaje || '';
    const descMonto   = row.descuento_monto || '';

    Swal.fire({
        title: 'Editar suscripción',
        html: `
            <div class="text-start">
                <div class="mb-3">
                    <label class="form-label fw-bold">Cliente</label>
                    <div class="text-muted">${row.cliente_nombre}</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Suscripción</label>
                    <div class="text-muted">${row.nombre}</div>
                </div>
                <hr>
                <div class="mb-3">
                    <label class="form-label">Monto base (${row.moneda})</label>
                    <input type="number" step="0.01" min="0" id="edMonto" class="form-control" value="${monto}">
                    <small class="text-muted">Precio bruto del producto en Stripe.</small>
                </div>
                <hr>
                <div class="mb-2 fw-bold">Descuento (uno de los dos)</div>
                <div class="mb-3">
                    <label class="form-label">Porcentaje (%)</label>
                    <input type="number" step="0.01" min="0" max="100" id="edPorc" class="form-control" value="${porcentaje}" placeholder="Ej: 20">
                </div>
                <div class="mb-3">
                    <label class="form-label">— ó importe fijo (${row.moneda})</label>
                    <input type="number" step="0.01" min="0" id="edDescMonto" class="form-control" value="${descMonto}" placeholder="Ej: 5.00">
                </div>
                <div class="mb-3">
                    <label class="form-label">Etiqueta (opcional)</label>
                    <input type="text" id="edDescTexto" class="form-control" value="${row.descuento || ''}" placeholder="Se autogenerará si lo dejas vacío" maxlength="200">
                </div>
                <small class="text-muted"><i class="fas fa-info-circle me-1"></i>Para quitar el descuento, deja los dos campos numéricos en blanco o a 0.</small>
            </div>
        `,
        width: 520,
        showCancelButton: true,
        confirmButtonText: 'Guardar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#7e57c2',
        preConfirm: () => {
            return {
                monto:       document.getElementById('edMonto').value,
                porcentaje:  document.getElementById('edPorc').value,
                desc_monto:  document.getElementById('edDescMonto').value,
                desc_texto:  document.getElementById('edDescTexto').value
            };
        }
    }).then(r => {
        if (!r.isConfirmed) return;

        const fd = new FormData();
        fd.append('id', id);
        Object.keys(r.value).forEach(k => fd.append(k, r.value[k]));

        fetch('../ajax/suscripcion_editar.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                Swal.fire({
                    icon: res.success ? 'success' : 'error',
                    title: res.success ? 'Guardado' : 'Error',
                    text: res.message,
                    timer: res.success ? 2000 : undefined
                });
                if (res.success) tablaSuscripciones.ajax.reload();
            });
    });
}
