<?php
require_once '../includes/auth.php';
requireAdmin();
$page_title = 'Asignar suscripciones Stripe';
$base_path = '../';
include '../includes/header.php';
include '../includes/sidebar_admin.php';
?>
<div class="main-content">
  <div class="page-header">
    <div>
      <h1><i class="fab fa-stripe me-2"></i>Suscripciones Stripe y asignación</h1>
      <p>Asigna la <strong>suscripción</strong> al cliente local. Al guardar, todo el historial de facturas/pagos de esa suscripción queda asociado al mismo cliente y aparecerá en <strong>Pagos por cliente</strong>.</p>
    </div>
  </div>

  <div class="card-custom mb-4">
    <div class="d-flex align-items-center flex-wrap gap-2">
      <button id="btnSync" class="btn btn-primary-custom"><i class="fas fa-sync me-1"></i> Sincronizar Stripe</button>
      <span class="text-soft">Actualiza suscripciones, invoices y pagos sin borrar las asignaciones locales ya realizadas.</span>
    </div>
  </div>

  <div class="card-custom mb-4">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <div><h4 class="mb-1">Suscripciones recurrentes de Stripe</h4><div class="text-soft">Aquí se realiza la asignación. Usa producto, importe, descuento, historial y Customer para identificar cada suscripción.</div></div>
      <div><select id="filtroAsignacion" class="form-select form-select-sm"><option value="sin_asignar">Sin asignar</option><option value="todas">Todas</option><option value="asignadas">Asignadas</option></select></div>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle" id="tablaSuscripcionesStripe">
        <thead><tr><th>Suscripción / Customer</th><th>Producto</th><th>Cobro recurrente</th><th>Historial</th><th>Próximo</th><th>Cliente local</th><th style="min-width:300px">Asignar</th></tr></thead>
        <tbody id="tbodySuscripcionesStripe"></tbody>
      </table>
    </div>
  </div>

  <div class="card-custom">
    <h4 class="mb-1">Pagos sin suscripción</h4>
    <p class="text-soft mb-3">Solo aparecen movimientos que Stripe no relacionó con una suscripción importada. No necesitas usarlos para asignar cobros recurrentes.</p>
    <div class="table-responsive"><table class="table table-hover" id="tablaPagosSueltos"><thead><tr><th>Fecha</th><th>Customer</th><th>Importe</th><th>Estado</th><th>Referencia</th><th>Cliente</th></tr></thead><tbody id="tbodyPagosSueltos"></tbody></table></div>
  </div>
</div>
<script src="../assets/js/admin_stripe_asignaciones.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/admin_stripe_asignaciones.js'); ?>"></script>
<?php include '../includes/footer.php'; ?>
