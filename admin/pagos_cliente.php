<?php
require_once '../includes/auth.php';
requireAdmin();
$page_title = "Pagos por cliente";
$base_path = "../";
include '../includes/header.php';
include '../includes/sidebar_admin.php';

$clientes = $pdo->query("SELECT id,nombre,email,stripe_customer_id FROM usuarios WHERE rol='cliente' AND activo=1 ORDER BY nombre")->fetchAll();
?>
<div class="main-content">
  <div class="page-header">
    <h1><i class="fas fa-user-clock"></i> Pagos por cliente</h1>
  </div>

  <div class="card-custom mb-4">
    <div class="row g-3 align-items-end">
      <div class="col-lg-5">
        <label class="form-label">Cliente</label>
        <select id="cliente_id" class="form-select">
          <option value="">— Selecciona un cliente —</option>
          <?php foreach ($clientes as $c): ?>
            <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['nombre'].' ('.$c['email'].')') ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3 col-lg-2">
        <label class="form-label">Estado</label>
        <select id="estado" class="form-select">
          <option value="todos">Todos</option><option value="pagado">Pagados</option><option value="pendiente">Pendientes</option><option value="proximo">Próximos</option><option value="fallido">Fallidos</option><option value="vencido">Vencidos</option><option value="cancelado">Cancelados</option><option value="reembolsado">Reembolsados</option>
        </select>
      </div>
      <div class="col-md-3 col-lg-2"><label class="form-label">Desde</label><input id="desde" type="date" class="form-control"></div>
      <div class="col-md-3 col-lg-2"><label class="form-label">Hasta</label><input id="hasta" type="date" class="form-control"></div>
      <div class="col-lg-1"><button id="btnLimpiar" class="btn btn-light-custom w-100" title="Limpiar filtros"><i class="fas fa-eraser"></i></button></div>
    </div>
  </div>

  <div id="sinCliente" class="card-custom text-center py-5"><i class="fas fa-user-search fa-3x text-soft mb-3"></i><h5>Selecciona un cliente</h5><p class="text-soft mb-0">Verás su historial, pendientes y próximos cobros.</p></div>

  <div id="contenidoCliente" class="d-none">
    <div class="card-custom mb-4">
      <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
        <div><h4 id="clienteNombre" class="mb-1"></h4><div id="clienteMeta" class="text-soft"></div></div>
        <button id="btnSyncCliente" class="btn btn-primary-custom"><i class="fas fa-sync me-1"></i> Sincronizar este cliente</button>
      </div>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-md-4"><div class="card-custom h-100"><div class="text-soft small">PAGADO</div><h3 id="totalPagado" class="mt-2 mb-1">—</h3><div id="countPagado" class="text-soft"></div></div></div>
      <div class="col-md-4"><div class="card-custom h-100"><div class="text-soft small">PENDIENTE</div><h3 id="totalPendiente" class="mt-2 mb-1">—</h3><div id="countPendiente" class="text-soft"></div></div></div>
      <div class="col-md-4"><div class="card-custom h-100"><div class="text-soft small">PRÓXIMO COBRO</div><h3 id="proximoMonto" class="mt-2 mb-1">—</h3><div id="proximoFecha" class="text-soft"></div></div></div>
    </div>

    <div class="card-custom">
      <table id="tablaPagosCliente" class="table table-hover" style="width:100%">
        <thead><tr><th>Fecha</th><th>Concepto</th><th>Suscripción</th><th>Importe</th><th>Estado</th><th>Factura</th></tr></thead>
      </table>
    </div>
  </div>
</div>
<?php include '../includes/footer.php'; ?>
<script src="../assets/js/admin_pagos_cliente.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/admin_pagos_cliente.js'); ?>"></script>
