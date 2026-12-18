<?php
require_once '../includes/auth.php';
requireAdmin();

$page_title = "Suscripciones";
$base_path  = "../";

// Lista de clientes para el select
$clientes = $pdo->query("SELECT id, nombre, email FROM usuarios WHERE rol='cliente' AND activo=1 ORDER BY nombre")->fetchAll();

include '../includes/header.php';
include '../includes/sidebar_admin.php';
?>

<div class="main-content">
    <div class="page-header">
        <h1><i class="fas fa-redo-alt"></i> Suscripciones</h1>
        <button class="btn btn-primary-custom" onclick="abrirModalSuscripcion()">
            <i class="fas fa-plus me-1"></i> Nueva suscripción
        </button>
    </div>

    <div class="card-custom">
        <table id="tablaSuscripciones" class="table table-hover" style="width:100%">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Cliente</th>
                    <th>Nombre</th>
                    <th>Monto</th>
                    <th>Intervalo</th>
                    <th>Estado</th>
                    <th>Próximo pago</th>
                    <th>Acciones</th>
                </tr>
            </thead>
        </table>
    </div>
</div>

<!-- Modal Suscripción -->
<div class="modal fade" id="modalSuscripcion" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="formSuscripcion">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-redo-alt me-2"></i> Nueva Suscripción</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Cliente *</label>
                            <select name="cliente_id" class="form-select" required>
                                <option value="">-- Selecciona --</option>
                                <?php foreach ($clientes as $c): ?>
                                    <option value="<?php echo $c['id']; ?>">
                                        <?php echo htmlspecialchars($c['nombre']) . ' (' . htmlspecialchars($c['email']) . ')'; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nombre del producto *</label>
                            <input type="text" class="form-control" name="nombre" placeholder="Plan Premium" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Descripción</label>
                            <textarea class="form-control" name="descripcion" rows="2"></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Monto *</label>
                            <div class="input-group">
                                <input type="number" step="0.01" min="0" class="form-control" name="monto" required>
                                <select name="moneda" class="form-select" style="max-width:90px">
                                    <option value="EUR">EUR</option>
                                    <option value="USD">USD</option>
                                    <option value="GBP">GBP</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Intervalo *</label>
                            <select name="intervalo" class="form-select" required>
                                <option value="month">Mensual</option>
                                <option value="year">Anual</option>
                                <option value="week">Semanal</option>
                                <option value="day">Diario</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Cada cuántos intervalos</label>
                            <input type="number" min="1" class="form-control" name="intervalo_count" value="1">
                        </div>
                    </div>
                    <div class="alert alert-info mt-3 mb-0 small">
                        <i class="fas fa-info-circle me-1"></i> Al guardar se creará el producto y precio en Stripe, y se generará un <strong>Payment Link</strong> que podrás enviar al cliente.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light-custom" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary-custom"><i class="fas fa-save me-1"></i> Crear y generar link</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Compartir link -->
<div class="modal fade" id="modalLink" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-link me-2"></i> Link de pago</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-soft">Comparte este link con el cliente para que inicie su suscripción:</p>
                <div class="input-group mb-3">
                    <input type="text" id="paymentLinkInput" class="form-control" readonly>
                    <button class="btn btn-primary-custom" onclick="copiarLink()">
                        <i class="fas fa-copy"></i>
                    </button>
                </div>
                <a href="#" target="_blank" id="enviarMailLink" class="btn btn-info-custom w-100">
                    <i class="fas fa-envelope me-1"></i> Enviar por email
                </a>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
<script src="../assets/js/admin_suscripciones.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/admin_suscripciones.js'); ?>"></script>
