<?php
require_once '../includes/auth.php';
requireAdmin();

$cliente_id = (int)($_GET['id'] ?? 0);
if ($cliente_id <= 0) { header('Location: clientes.php'); exit; }

// Cargar datos del cliente
$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ? AND rol = 'cliente'");
$stmt->execute([$cliente_id]);
$cliente = $stmt->fetch();
if (!$cliente) { header('Location: clientes.php'); exit; }

// Estadísticas
$stmt = $pdo->prepare("SELECT
    COALESCE(SUM(CASE WHEN estado = 'pagado' THEN monto ELSE 0 END), 0) AS total_pagado,
    COUNT(CASE WHEN estado = 'pagado' THEN 1 END) AS num_pagados,
    COUNT(CASE WHEN estado = 'pendiente' THEN 1 END) AS num_pendientes,
    COUNT(CASE WHEN estado = 'fallido' THEN 1 END) AS num_fallidos,
    COALESCE(SUM(CASE WHEN estado = 'pendiente' THEN monto ELSE 0 END), 0) AS total_pendiente
    FROM pagos WHERE cliente_id = ?");
$stmt->execute([$cliente_id]);
$stats = $stmt->fetch();

// Suscripciones activas
$stmt = $pdo->prepare("SELECT COUNT(*) FROM suscripciones WHERE cliente_id = ? AND estado = 'activa'");
$stmt->execute([$cliente_id]);
$suscripciones_activas = $stmt->fetchColumn();

$page_title = "Cliente: " . $cliente['nombre'];
$base_path  = "../";
include '../includes/header.php';
include '../includes/sidebar_admin.php';
?>

<div class="main-content">

    <!-- Cabecera con datos del cliente -->
    <div class="card-custom mb-4" style="background: linear-gradient(135deg, #faf7fd, #fff5fa);">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-3">
                <div style="width:80px;height:80px;border-radius:50%;background:linear-gradient(135deg,#b39ddb,#7e57c2);color:white;display:flex;align-items:center;justify-content:center;font-size:2rem;font-weight:700;">
                    <?php echo strtoupper(mb_substr($cliente['nombre'], 0, 1)); ?>
                </div>
                <div>
                    <h2 style="margin:0;color:#4a3268;"><?php echo htmlspecialchars($cliente['nombre']); ?></h2>
                    <div class="text-soft"><i class="fas fa-envelope me-1"></i><?php echo htmlspecialchars($cliente['email']); ?></div>
                    <?php if ($cliente['telefono']): ?>
                        <div class="text-soft"><i class="fas fa-phone me-1"></i><?php echo htmlspecialchars($cliente['telefono']); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <a href="clientes.php" class="btn btn-light-custom"><i class="fas fa-arrow-left me-1"></i> Volver</a>
                <button class="btn btn-info-custom" onclick="editarCliente()"><i class="fas fa-pen me-1"></i> Editar</button>
                <button class="btn btn-warning-custom" onclick="resetPasswordCliente()"><i class="fas fa-key me-1"></i> Reset contraseña</button>
            </div>
        </div>

        <hr class="my-3">

        <div class="row g-2 small">
            <?php if ($cliente['cif_nif']): ?>
                <div class="col-md-3"><strong>CIF/NIF:</strong> <?php echo htmlspecialchars($cliente['cif_nif']); ?></div>
            <?php endif; ?>
            <?php if ($cliente['direccion']): ?>
                <div class="col-md-5"><strong>Dirección:</strong> <?php echo htmlspecialchars($cliente['direccion']); ?></div>
            <?php endif; ?>
            <div class="col-md-2"><strong>Usuario:</strong> <code><?php echo htmlspecialchars($cliente['username']); ?></code></div>
            <div class="col-md-2"><strong>Alta:</strong> <?php echo date('d/m/Y', strtotime($cliente['fecha_creacion'] ?? 'now')); ?></div>
            <?php if ($cliente['stripe_customer_id']): ?>
                <div class="col-md-12"><strong>Stripe ID:</strong> <code><?php echo htmlspecialchars($cliente['stripe_customer_id']); ?></code></div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Stats -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="stat-card verde">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Total cobrado</div>
                        <div class="stat-value"><?php echo number_format($stats['total_pagado'], 2, ',', '.'); ?>€</div>
                        <small class="text-soft"><?php echo $stats['num_pagados']; ?> pago(s)</small>
                    </div>
                    <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card rosa">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Pendiente cobro</div>
                        <div class="stat-value"><?php echo number_format($stats['total_pendiente'], 2, ',', '.'); ?>€</div>
                        <small class="text-soft"><?php echo $stats['num_pendientes']; ?> pago(s)</small>
                    </div>
                    <div class="stat-icon"><i class="fas fa-hourglass-half"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card lila">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Suscripciones activas</div>
                        <div class="stat-value"><?php echo $suscripciones_activas; ?></div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-redo-alt"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card azul">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Pagos fallidos</div>
                        <div class="stat-value"><?php echo $stats['num_fallidos']; ?></div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-exclamation-circle"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Suscripciones del cliente -->
    <div class="card-custom mb-4">
        <h4 style="color:#7e57c2;"><i class="fas fa-redo-alt me-2"></i>Suscripciones</h4>
        <table id="tablaSuscripcionesCliente" class="table table-hover" style="width:100%">
            <thead>
                <tr>
                    <th>ID</th><th>Nombre</th><th>Monto</th><th>Intervalo</th><th>Estado</th><th>Próximo pago</th>
                </tr>
            </thead>
        </table>
    </div>

    <!-- Pagos del cliente -->
    <div class="card-custom">
        <h4 style="color:#7e57c2;"><i class="fas fa-euro-sign me-2"></i>Historial de pagos</h4>
        <table id="tablaPagosCliente" class="table table-hover" style="width:100%">
            <thead>
                <tr>
                    <th>Nº Factura</th><th>Concepto</th><th>Monto</th><th>Estado</th>
                    <th>Fecha pago</th><th>Vencimiento</th><th>Factura</th>
                </tr>
            </thead>
        </table>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
<script>
const CLIENTE_ID = <?php echo $cliente_id; ?>;

$(document).ready(function() {
    // Tabla suscripciones del cliente
    $('#tablaSuscripcionesCliente').DataTable({
        ajax: { url: '../ajax/suscripciones_listar.php', dataSrc: data => data.data.filter(s => s.cliente_id == CLIENTE_ID) },
        columns: [
            { data: 'id', width: '60px' },
            { data: 'nombre' },
            {
                data: null,
                render: r => {
                    const orig = parseFloat(r.monto).toFixed(2);
                    if (r.tiene_descuento) {
                        const neto = parseFloat(r.monto_neto).toFixed(2);
                        return `<strong>${neto} ${r.moneda}</strong> <small class="text-muted" style="text-decoration:line-through;">${orig}</small>` +
                               (r.descuento ? `<br><small class="text-warning"><i class="fas fa-tag me-1"></i>${r.descuento}</small>` : '');
                    }
                    return `<strong>${orig} ${r.moneda}</strong>`;
                }
            },
            {
                data: null,
                render: r => `cada ${r.intervalo_count > 1 ? r.intervalo_count + ' ' : ''}${({day:'día',week:'semana',month:'mes',year:'año'})[r.intervalo] || r.intervalo}`
            },
            {
                data: 'estado',
                render: d => `<span class="badge-estado badge-${d}">${d.charAt(0).toUpperCase() + d.slice(1)}</span>`
            },
            {
                data: 'fecha_proximo_pago',
                render: d => d ? new Date(d).toLocaleDateString('es-ES') : '—'
            }
        ],
        language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json' },
        order: [[0, 'desc']],
        pageLength: 5,
        responsive: true
    });

    // Tabla pagos del cliente
    $('#tablaPagosCliente').DataTable({
        ajax: { url: '../ajax/pagos_listar.php', dataSrc: data => data.data.filter(p => p.cliente_id == CLIENTE_ID) },
        columns: [
            {
                data: 'numero_factura',
                render: d => d ? `<code style="color:#7e57c2;">${d}</code>` : '<span class="text-soft">—</span>'
            },
            { data: 'suscripcion_nombre' },
            {
                data: 'monto',
                render: (d, t, r) => `<strong>${parseFloat(d).toFixed(2)} ${r.moneda}</strong>`
            },
            {
                data: 'estado',
                render: d => `<span class="badge-estado badge-${d}">${d.charAt(0).toUpperCase() + d.slice(1)}</span>`
            },
            {
                data: null,
                render: r => {
                    if (r.estado === 'pagado' && r.fecha_pago) {
                        return `<span class="text-success"><i class="fas fa-check-circle me-1"></i>${new Date(r.fecha_pago).toLocaleString('es-ES')}</span>`;
                    }
                    return '<span class="text-soft">Aún no pagado</span>';
                }
            },
            {
                data: 'fecha_vencimiento',
                render: (d, t, r) => {
                    if (!d) return '<span class="text-soft">—</span>';
                    const fv = new Date(d);
                    const venc = (r.estado !== 'pagado' && fv < new Date()) ? 'text-danger fw-bold' : '';
                    return `<span class="${venc}">${fv.toLocaleDateString('es-ES')}</span>`;
                }
            },
            {
                data: 'id',
                orderable: false,
                render: (id, t, r) => {
                    let html = '';
                    if (r.estado === 'pagado') {
                        html += `<a href="../ajax/factura_descargar.php?id=${id}" target="_blank" class="btn btn-icon btn-info-custom me-1" title="Descargar factura"><i class="fas fa-file-pdf"></i></a>`;
                    }
                    if (r.estado !== 'pagado' && r.hosted_invoice_url) {
                        html += `<a href="${r.hosted_invoice_url}" target="_blank" class="btn btn-icon btn-light-custom" title="Ver enlace de pago"><i class="fas fa-external-link-alt"></i></a>`;
                    }
                    return html || '<span class="text-soft">—</span>';
                }
            }
        ],
        language: { url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json' },
        order: [],
        pageLength: 10,
        responsive: true
    });
});

function editarCliente() {
    // Abre la lista de clientes con el modal de edición ya abierto
    window.location.href = `clientes.php?edit=${CLIENTE_ID}`;
}

function resetPasswordCliente() {
    Swal.fire({
        title: 'Nueva contraseña',
        input: 'text',
        inputPlaceholder: 'Escribe la nueva contraseña (mín. 4 caracteres)',
        text: 'Anótala: tendrás que comunicársela al cliente.',
        showCancelButton: true,
        confirmButtonText: 'Cambiar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#7e57c2',
        inputValidator: v => {
            if (!v) return 'Debes introducir una contraseña';
            if (v.length < 4) return 'Mínimo 4 caracteres';
        }
    }).then(r => {
        if (!r.isConfirmed) return;
        const fd = new FormData();
        fd.append('id', CLIENTE_ID);
        fd.append('password', r.value);
        fetch('../ajax/clientes_reset_password.php', { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                Swal.fire({
                    icon: res.success ? 'success' : 'error',
                    title: res.success ? '¡Listo!' : 'Error',
                    text: res.message
                });
            });
    });
}
</script>
