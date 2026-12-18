<?php
require_once '../includes/auth.php';
requireCliente();

$page_title = "Mis Pagos";
$base_path  = "../";

include '../includes/header.php';
include '../includes/sidebar_cliente.php';
?>

<div class="main-content">
    <div class="page-header">
        <h1><i class="fas fa-euro-sign"></i> Mis Pagos</h1>
    </div>

    <div class="card-custom">
        <table id="tablaPagos" class="table table-hover" style="width:100%">
            <thead>
                <tr>
                    <th>Nº Factura</th>
                    <th>Suscripción</th>
                    <th>Monto</th>
                    <th>Estado</th>
                    <th>Fecha pago</th>
                    <th>Vencimiento</th>
                    <th>Factura</th>
                </tr>
            </thead>
        </table>
    </div>
</div>

<?php include '../includes/footer.php'; ?>

<script>
$(document).ready(function() {
    $('#tablaPagos').DataTable({
        ajax: { url: '../ajax/pagos_listar.php', dataSrc: 'data' },
        columns: [
            {
                data: 'numero_factura',
                render: d => d ? `<code style="color:#7e57c2;">${d}</code>` : '<span class="text-soft">—</span>'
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
                        const venc = (r.estado !== 'pagado' && fv < hoy) ? 'text-danger' : '';
                        return `<span class="${venc}">${fv.toLocaleDateString('es-ES')}</span>`;
                    }
                    return '<span class="text-soft">—</span>';
                }
            },
            {
                data: 'id',
                orderable: false,
                render: (id, t, r) => {
                    if (r.estado !== 'pagado') return '<span class="text-soft">—</span>';
                    let html = `<a href="../ajax/factura_descargar.php?id=${id}" target="_blank" class="btn btn-icon btn-info-custom" title="Descargar factura PDF"><i class="fas fa-file-pdf"></i></a> `;
                    if (r.hosted_invoice_url) {
                        html += `<a href="${r.hosted_invoice_url}" target="_blank" class="btn btn-icon btn-light-custom" title="Ver factura Stripe"><i class="fas fa-external-link-alt"></i></a>`;
                    }
                    return html;
                }
            }
        ],
        language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json' },
        order: [],
        responsive: true
    });
});
</script>
