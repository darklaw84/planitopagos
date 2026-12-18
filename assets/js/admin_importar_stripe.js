/**
 * Importar suscripciones de Stripe
 */
let tabla = null;
let clientesDisponibles = [];

$(document).ready(function() {

    $('#btnCargarStripe').on('click', cargarSuscripciones);
    $('#filtroOcultarImportadas').on('change', function() {
        if (tabla) tabla.draw();
    });

    // Filtro personalizado de DataTables
    $.fn.dataTable.ext.search.push(function(settings, data, dataIndex) {
        if (settings.nTable.id !== 'tablaImportar') return true;
        if (!$('#filtroOcultarImportadas').is(':checked')) return true;
        const row = tabla.row(dataIndex).data();
        return !row.ya_importada;
    });

});

function cargarSuscripciones() {
    Swal.fire({
        title: 'Conectando con Stripe...',
        html: 'Cargando suscripciones, esto puede tardar unos segundos.',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading()
    });

    fetch('../ajax/stripe_importar_listar.php')
        .then(r => r.json())
        .then(res => {
            Swal.close();
            if (!res.success) {
                Swal.fire('Error', res.message || 'No se pudieron cargar las suscripciones.', 'error');
                return;
            }

            clientesDisponibles = res.clientes || [];
            $('#mensajeInicial').hide();
            $('#contenedorTabla').show();
            $('#contadorTotal').html(`<i class="fas fa-list"></i> <strong>${res.total}</strong> suscripciones encontradas en Stripe`);

            if (tabla) {
                tabla.clear().rows.add(res.data).draw();
            } else {
                construirTabla(res.data);
            }
        })
        .catch(err => {
            Swal.close();
            Swal.fire('Error', 'Error de red: ' + err, 'error');
        });
}

function construirTabla(datos) {
    tabla = $('#tablaImportar').DataTable({
        data: datos,
        columns: [
            // Producto
            {
                data: null,
                render: function(r) {
                    return `<div><strong>${escapar(r.producto)}</strong></div>
                            <small class="text-soft">${escapar(r.stripe_subscription_id)}</small>`;
                }
            },
            // Customer Stripe
            {
                data: null,
                render: function(r) {
                    const nombre = r.customer_name || '<em class="text-soft">(sin nombre)</em>';
                    return `<div>${escapar(r.customer_name) || '<em class="text-soft">(sin nombre)</em>'}</div>
                            <small><i class="fas fa-envelope text-soft me-1"></i>${escapar(r.customer_email) || '—'}</small>`;
                }
            },
            // Importe + intervalo + cupón
            {
                data: null,
                render: function(r) {
                    const intervalo = `cada ${r.intervalo_count > 1 ? r.intervalo_count + ' ' : ''}${traducirIntervalo(r.intervalo)}`;
                    let html = `<strong>${parseFloat(r.monto).toFixed(2)} ${r.moneda}</strong>
                                <br><small class="text-soft">${intervalo}</small>`;
                    if (r.cupon) {
                        html += `<br><span class="badge bg-warning text-dark" style="font-size:.7rem;" title="Cupón aplicado"><i class="fas fa-tag me-1"></i>${escapar(r.cupon)}</span>`;
                    }
                    return html;
                }
            },
            // Estado Stripe
            {
                data: 'estado_stripe',
                render: function(d) {
                    const colores = {
                        active: 'success', trialing: 'info', past_due: 'warning',
                        canceled: 'danger', incomplete: 'secondary',
                        incomplete_expired: 'danger', unpaid: 'warning', paused: 'secondary'
                    };
                    return `<span class="badge bg-${colores[d] || 'secondary'}">${d}</span>`;
                }
            },
            // Selector de cliente
            {
                data: null,
                orderable: false,
                render: function(r) {
                    if (r.ya_importada) {
                        const c = clientesDisponibles.find(c => c.id == r.cliente_asignado_id);
                        return `<span class="badge bg-success"><i class="fas fa-check me-1"></i>Ya importada</span>
                                <br><small>${c ? escapar(c.nombre) : '—'}</small>`;
                    }
                    let opts = '<option value="">— Selecciona cliente —</option>';
                    clientesDisponibles.forEach(c => {
                        const selected = c.id == r.sugerencia_cliente_id ? ' selected' : '';
                        opts += `<option value="${c.id}"${selected}>${escapar(c.nombre)} (${escapar(c.email)})</option>`;
                    });
                    const claseAuto = r.sugerencia_cliente_id ? 'border-success' : '';
                    return `<select class="form-select form-select-sm selector-cliente ${claseAuto}"
                                    data-sub="${escapar(r.stripe_subscription_id)}">${opts}</select>
                            ${r.sugerencia_cliente_id ? '<small class="text-success"><i class="fas fa-magic me-1"></i>Detectado por email</small>' : ''}`;
                }
            },
            // Botón asignar
            {
                data: null,
                orderable: false,
                render: function(r) {
                    if (r.ya_importada) {
                        return `<button class="btn btn-sm btn-light-custom btn-reasignar"
                                        data-sub="${escapar(r.stripe_subscription_id)}">
                                <i class="fas fa-edit me-1"></i> Reasignar</button>`;
                    }
                    return `<button class="btn btn-sm btn-primary-custom btn-asignar"
                                    data-sub="${escapar(r.stripe_subscription_id)}">
                                <i class="fas fa-link me-1"></i> Asignar</button>`;
                }
            }
        ],
        language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json' },
        order: [[3, 'asc']],
        pageLength: 25,
        responsive: true
    });

    // Listeners delegados
    $('#tablaImportar tbody').on('click', '.btn-asignar, .btn-reasignar', function() {
        const subId = $(this).data('sub');
        const fila  = $(this).closest('tr');
        const clienteId = fila.find('.selector-cliente').val();

        if (!clienteId) {
            Swal.fire('Atención', 'Debes seleccionar un cliente del desplegable primero.', 'warning');
            return;
        }
        asignar(subId, clienteId);
    });
}

function asignar(subId, clienteId) {
    const fd = new FormData();
    fd.append('stripe_subscription_id', subId);
    fd.append('cliente_id', clienteId);

    Swal.fire({
        title: 'Importando...',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading()
    });

    fetch('../ajax/stripe_importar_asignar.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            Swal.fire({
                icon: res.success ? 'success' : 'error',
                title: res.success ? '¡Hecho!' : 'Error',
                text: res.message,
                timer: res.success ? 2800 : undefined,
                showConfirmButton: !res.success
            });
            if (res.success) cargarSuscripciones();   // refrescar tabla
        })
        .catch(err => Swal.fire('Error', err.toString(), 'error'));
}

// Helpers
function escapar(s) {
    if (s === null || s === undefined) return '';
    return String(s).replace(/[&<>"']/g, c => ({
        '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'
    }[c]));
}

function traducirIntervalo(i) {
    const map = { day: 'día', week: 'semana', month: 'mes', year: 'año' };
    return map[i] || i;
}
