<?php
/**
 * Diagnóstico de pagos: lista TODAS las invoices recientes de Stripe y
 * muestra cuáles existen en la BD local y cuáles no. Permite:
 *   - Vincular un customer de Stripe a un cliente local
 *   - Importar las invoices que falten
 *
 * Visita en el navegador como admin:
 *   http://tu-dominio/sistema_pagos/ajax/diagnostico_pagos.php
 *   ?accion=importar_todo  → importa las que faltan
 *   ?cliente_filtro=ID     → filtra invoices de un cliente concreto
 */
require_once '../includes/auth.php';
requireAdmin();
require_once '../stripe/stripe_helper.php';

$accion = $_GET['accion'] ?? 'ver';
// Importar modifica datos: exige el token CSRF en el enlace (otra web no puede lanzarlo)
if ($accion === 'importar_todo' && !csrfValido()) {
    $accion = 'ver';
}

try {
    $stripe = new StripeHelper();
    $resp = $stripe->listAllInvoices(100);
    $invoices = $resp['data'] ?? [];

    // Pre-cargar clientes locales por stripe_customer_id y por email
    $stmt = $pdo->query("SELECT id, nombre, email, stripe_customer_id FROM usuarios WHERE rol='cliente' ORDER BY nombre");
    $clientesPorCustomer = [];
    $clientesPorEmail    = [];
    $todosClientes       = [];
    foreach ($stmt->fetchAll() as $u) {
        $todosClientes[] = $u;
        if (!empty($u['stripe_customer_id'])) {
            $clientesPorCustomer[$u['stripe_customer_id']] = $u;
        }
        if (!empty($u['email'])) {
            $clientesPorEmail[strtolower(trim($u['email']))] = $u;
        }
    }

    // Pagos existentes en BD
    $stmt = $pdo->query("SELECT id, stripe_invoice_id, estado FROM pagos WHERE stripe_invoice_id IS NOT NULL AND stripe_invoice_id <> ''");
    $pagosBD = [];
    foreach ($stmt->fetchAll() as $p) {
        $pagosBD[$p['stripe_invoice_id']] = $p;
    }

    $resultados = [];
    $importados = 0;

    foreach ($invoices as $inv) {
        $invoiceId  = $inv['id'];
        $customer   = $inv['customer'] ?? null;
        if (is_string($customer)) $customer = ['id' => $customer, 'email' => null, 'name' => null];

        $customerId    = $customer['id']    ?? '';
        $customerEmail = $customer['email'] ?? '';
        $customerName  = $customer['name']  ?? '';

        $cliente = $clientesPorCustomer[$customerId] ?? null;

        // Sugerencia por email (si no hay match por customer_id)
        $sugerido = null;
        if (!$cliente && $customerEmail) {
            $sug = $clientesPorEmail[strtolower(trim($customerEmail))] ?? null;
            if ($sug) $sugerido = $sug;
        }

        $existeBD = isset($pagosBD[$invoiceId]);
        $monto    = (($inv['amount_paid'] ?? $inv['amount_due'] ?? 0) / 100);
        $status   = $inv['status'] ?? '';
        $estaPagada = ($status === 'paid') || !empty($inv['paid']);

        $diagnostico = '';
        $accionBtn   = '';

        if (!$cliente) {
            $diagnostico = '⚠️ Sin vincular';
            $sugSelected = $sugerido ? $sugerido['id'] : '';
            $accionBtn = '<button class="btn-vincular" data-customer="' . htmlspecialchars($customerId) . '" data-suggested="' . $sugSelected . '">' .
                         '<i class="fas fa-link"></i> Asignar cliente</button>';
        } elseif (!$existeBD) {
            $diagnostico = '❌ NO está en BD';

            // Auto importar
            if ($accion === 'importar_todo') {
                $estadoPago = $estaPagada ? 'pagado'
                             : ($status === 'void' ? 'cancelado'
                             : ($status === 'uncollectible' ? 'fallido' : 'pendiente'));

                $fechaPago = null;
                if ($estaPagada) {
                    if (!empty($inv['status_transitions']['paid_at'])) {
                        $fechaPago = date('Y-m-d H:i:s', $inv['status_transitions']['paid_at']);
                    } elseif (!empty($inv['created'])) {
                        $fechaPago = date('Y-m-d H:i:s', $inv['created']);
                    }
                }
                $fechaVenc = !empty($inv['due_date']) ? date('Y-m-d', $inv['due_date']) : null;

                $subId = $inv['subscription'] ?? '';
                $suscripcion_id = null;
                if (!empty($subId)) {
                    $stmt = $pdo->prepare("SELECT id FROM suscripciones WHERE stripe_subscription_id = ?");
                    $stmt->execute([$subId]);
                    $sub = $stmt->fetch();
                    if ($sub) $suscripcion_id = $sub['id'];
                }

                $descripcion = $inv['description']
                    ?? ($inv['lines']['data'][0]['description'] ?? 'Pago único');

                $ins = $pdo->prepare("INSERT INTO pagos
                    (suscripcion_id, cliente_id, stripe_invoice_id, stripe_payment_intent_id,
                     stripe_charge_id, numero_factura, monto, moneda, estado,
                     fecha_pago, fecha_vencimiento, hosted_invoice_url, invoice_pdf_url, descripcion)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $ins->execute([
                    $suscripcion_id, $cliente['id'], $invoiceId,
                    $inv['payment_intent'] ?? '',
                    $inv['charge']         ?? '',
                    $inv['number']         ?? '',
                    $monto,
                    strtoupper($inv['currency'] ?? 'EUR'),
                    $estadoPago, $fechaPago, $fechaVenc,
                    $inv['hosted_invoice_url'] ?? null,
                    $inv['invoice_pdf']        ?? null,
                    $descripcion
                ]);

                if ($estadoPago === 'pagado' && function_exists('asignarNumeroFacturaSiPagado')) {
                    try { asignarNumeroFacturaSiPagado($pdo->lastInsertId()); } catch (Exception $e) {}
                }
                $diagnostico = '✅ Importado ahora';
                $importados++;
            }
        } else {
            $diagnostico = '✅ Ya está · ' . ($pagosBD[$invoiceId]['estado'] ?? '?');
        }

        // Texto del customer
        if ($cliente) {
            $clienteTxt = '<strong>' . htmlspecialchars($cliente['nombre']) . '</strong>'
                        . '<br><small class="text-muted">' . htmlspecialchars($cliente['email']) . '</small>';
        } else {
            $clienteTxt = '<strong>' . htmlspecialchars($customerName ?: '(sin nombre)') . '</strong>'
                        . '<br><small class="text-muted">' . htmlspecialchars($customerEmail ?: '(sin email)') . '</small>'
                        . '<br><small><code style="font-size:.75em;">' . htmlspecialchars($customerId) . '</code></small>';
            if ($sugerido) {
                $clienteTxt .= '<br><small class="text-success"><i class="fas fa-magic"></i> Sugerido: ' . htmlspecialchars($sugerido['nombre']) . '</small>';
            }
        }

        $resultados[] = [
            'invoice'   => $invoiceId,
            'numero'    => $inv['number'] ?? '—',
            'cliente'   => $clienteTxt,
            'monto'     => number_format($monto, 2, ',', '.') . ' ' . strtoupper($inv['currency'] ?? 'EUR'),
            'status'    => $status,
            'sub'       => $inv['subscription'] ? '🔁 Suscripción' : '💳 Pago único',
            'diag'      => $diagnostico,
            'accion'    => $accionBtn,
            'fecha'     => isset($inv['created']) ? date('d/m/Y H:i', $inv['created']) : '—',
            'no_vinculado' => !$cliente
        ];
    }

} catch (Exception $e) {
    die("<h2 style='color:red;font-family:Arial;padding:20px;'>Error: " . htmlspecialchars($e->getMessage()) . "</h2>");
}

logActividad('diagnostico_pagos', "Diagnóstico ejecutado. Acción: $accion. Importados: $importados");

$base_path = "../";
$page_title = "Diagnóstico de pagos";
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Diagnóstico de pagos</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
<link href="../assets/css/styles.css" rel="stylesheet">
<style>
    body { background:#faf7fd; padding:30px; }
    h1 { color:#7e57c2; }
    .resumen { background:white; padding:20px; border-radius:14px; margin-bottom:20px; box-shadow:0 4px 16px rgba(0,0,0,.06); }
    table.diag { width:100%; border-collapse: collapse; background:white; box-shadow:0 4px 16px rgba(0,0,0,.08); border-radius:14px; overflow:hidden; }
    table.diag th { background:linear-gradient(135deg,#b39ddb,#7e57c2); color:white; padding:12px; text-align:left; font-size: .85em; }
    table.diag td { padding:12px; border-bottom:1px solid #eee; font-size: .85em; vertical-align: middle; }
    table.diag tr:hover { background:#faf7fd; }
    .toolbar { margin-bottom: 20px; display:flex; gap: 10px; flex-wrap: wrap; }
    .btn-vincular { background:linear-gradient(135deg,#FFD6E0,#E0C3FC); border:none; padding:6px 12px; border-radius:8px; cursor:pointer; font-size:.85em; color:#4a3268; font-weight:600; }
    .btn-vincular:hover { transform: translateY(-1px); box-shadow: 0 3px 8px rgba(0,0,0,.1); }
    .row-warn { background: #fff8e7 !important; }
</style>
</head>
<body>
<h1>🔍 Diagnóstico de pagos</h1>

<div class="resumen">
    <strong>Invoices encontradas en Stripe:</strong> <?php echo count($resultados); ?><br>
    <strong>En la BD:</strong> <span class="text-success"><?php echo count(array_filter($resultados, fn($r) => str_starts_with($r['diag'], '✅'))); ?></span>
    &nbsp;·&nbsp;
    <strong>NO en la BD:</strong> <span class="text-danger"><?php echo count(array_filter($resultados, fn($r) => str_starts_with($r['diag'], '❌'))); ?></span>
    &nbsp;·&nbsp;
    <strong>Sin cliente vinculado:</strong> <span class="text-warning"><?php echo count(array_filter($resultados, fn($r) => str_starts_with($r['diag'], '⚠️'))); ?></span>
    <?php if ($importados > 0): ?>
        <br><strong style="color:#2e7d32;">✅ Importadas ahora: <?php echo $importados; ?></strong>
    <?php endif; ?>
</div>

<div class="toolbar">
    <a href="?accion=ver" class="btn btn-primary-custom"><i class="fas fa-sync me-1"></i> Recargar</a>
    <a href="?accion=importar_todo&amp;_csrf=<?php echo urlencode(csrfToken()); ?>" class="btn btn-warning-custom"
       onclick="return confirm('¿Importar todas las invoices que falten y tengan cliente vinculado?')">
       <i class="fas fa-download me-1"></i> Importar todas las que faltan
    </a>
    <a href="../admin/pagos.php" class="btn btn-light-custom"><i class="fas fa-arrow-left me-1"></i> Volver a pagos</a>
</div>

<div class="alert alert-info-custom small mb-3">
    <i class="fas fa-info-circle me-1"></i>
    Para las filas <strong>"Sin vincular"</strong>: pulsa <strong>"Asignar cliente"</strong> para enlazar el customer de Stripe con un cliente local.
    Después podrás importar el pago pulsando <strong>"Importar todas las que faltan"</strong>.
</div>

<table class="diag">
<thead>
    <tr>
        <th>Fecha</th>
        <th>Cliente Stripe</th>
        <th>Tipo</th>
        <th>Monto</th>
        <th>Status</th>
        <th>Diagnóstico</th>
        <th>Acción</th>
    </tr>
</thead>
<tbody>
<?php foreach ($resultados as $r): ?>
    <tr <?php echo $r['no_vinculado'] ? 'class="row-warn"' : ''; ?>>
        <td><?php echo $r['fecha']; ?></td>
        <td><?php echo $r['cliente']; ?></td>
        <td><?php echo $r['sub']; ?></td>
        <td><strong><?php echo $r['monto']; ?></strong></td>
        <td><?php echo htmlspecialchars($r['status']); ?></td>
        <td><?php echo $r['diag']; ?></td>
        <td><?php echo $r['accion']; ?></td>
    </tr>
<?php endforeach; ?>
</tbody>
</table>

<!-- Datos de clientes para usar en el modal de vincular -->
<script>
const CLIENTES_DISPONIBLES = <?php echo json_encode(array_map(fn($u) => [
    'id' => $u['id'], 'nombre' => $u['nombre'], 'email' => $u['email'],
    'tiene_customer' => !empty($u['stripe_customer_id'])
], $todosClientes)); ?>;
</script>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
document.querySelectorAll('.btn-vincular').forEach(btn => {
    btn.addEventListener('click', function() {
        const customer  = this.dataset.customer;
        const sugerido  = this.dataset.suggested;

        let opciones = '<option value="">— Selecciona cliente —</option>';
        CLIENTES_DISPONIBLES.forEach(c => {
            const sel = (c.id == sugerido) ? ' selected' : '';
            const aviso = c.tiene_customer ? ' ⚠️ (ya tiene customer)' : '';
            opciones += `<option value="${c.id}"${sel}>${c.nombre} — ${c.email}${aviso}</option>`;
        });

        Swal.fire({
            title: 'Vincular customer Stripe',
            html: `
                <div class="text-start">
                    <p>Customer Stripe: <code>${customer}</code></p>
                    <label class="form-label">Asignar a cliente local:</label>
                    <select id="vincSelect" class="form-select form-select-lg">${opciones}</select>
                    ${sugerido ? '<small class="text-success d-block mt-2"><i class="fas fa-magic"></i> Sugerencia automática por email</small>' : ''}
                </div>
            `,
            width: 600,
            showCancelButton: true,
            confirmButtonText: 'Vincular',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#7e57c2',
            preConfirm: () => {
                const v = document.getElementById('vincSelect').value;
                if (!v) {
                    Swal.showValidationMessage('Debes seleccionar un cliente');
                    return false;
                }
                return v;
            }
        }).then(r => {
            if (!r.isConfirmed) return;

            const fd = new FormData();
            fd.append('cliente_id', r.value);
            fd.append('stripe_customer_id', customer);
            fd.append('_csrf', <?php echo json_encode(csrfToken()); ?>);

            fetch('vincular_customer.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    Swal.fire({
                        icon: res.success ? 'success' : 'error',
                        title: res.success ? 'Vinculado' : 'Error',
                        text: res.message
                    }).then(() => {
                        if (res.success) location.reload();
                    });
                });
        });
    });
});
</script>
</body>
</html>
