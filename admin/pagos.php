<?php
require_once '../includes/auth.php';
requireAdmin();

$page_title = "Pagos";
$base_path  = "../";

include '../includes/header.php';
include '../includes/sidebar_admin.php';
?>

<div class="main-content">
    <div class="page-header">
        <h1><i class="fas fa-euro-sign"></i> Pagos</h1>
        <div class="d-flex gap-2 flex-wrap">
            <button class="btn btn-success-custom" data-bs-toggle="modal" data-bs-target="#modalPagoUnico">
                <i class="fas fa-plus me-1"></i> Nuevo pago único
            </button>
            <button class="btn btn-info-custom" onclick="asignarNumerosFactura()" title="Asigna número correlativo a los pagos cobrados que aún no lo tengan, en orden cronológico">
                <i class="fas fa-hashtag me-1"></i> Asignar nº factura
            </button>
            <button class="btn btn-primary-custom" onclick="sincronizarPagos()">
                <i class="fas fa-sync me-1"></i> Sincronizar con Stripe
            </button>
        </div>
    </div>

    <div class="card-custom">
        <table id="tablaPagos" class="table table-hover" style="width:100%">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nº Factura</th>
                    <th>Cliente</th>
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

<!-- Modal Pago Único -->
<div class="modal fade" id="modalPagoUnico" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-receipt me-2"></i> Nuevo pago único</h5>
                <button class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="formPagoUnico">
                <div class="modal-body">
                    <div class="alert alert-info-custom">
                        <i class="fas fa-info-circle me-2"></i>
                        Se generará una factura puntual en Stripe asociada al cliente. Recibirás un enlace de pago para compartir con él. <strong>No es una suscripción</strong>: se cobra una sola vez.
                    </div>

                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="form-label">Cliente <span class="text-danger">*</span></label>
                            <select name="cliente_id" class="form-select" required>
                                <option value="">— Selecciona —</option>
                                <?php
                                $stmt = $pdo->query("SELECT id, nombre, email FROM usuarios WHERE rol='cliente' AND activo=1 ORDER BY nombre");
                                foreach ($stmt->fetchAll() as $c) {
                                    echo '<option value="' . $c['id'] . '">' . htmlspecialchars($c['nombre']) . ' (' . htmlspecialchars($c['email']) . ')</option>';
                                }
                                ?>
                            </select>
                        </div>

                        <div class="col-md-12">
                            <label class="form-label">Concepto <span class="text-danger">*</span></label>
                            <input type="text" name="concepto" class="form-control" required maxlength="200"
                                   placeholder="Ej: Servicio de instalación, Mes extra de soporte, etc.">
                            <small class="text-soft">Aparecerá en la factura y en el panel del cliente.</small>
                        </div>

                        <div class="col-md-5">
                            <label class="form-label">Importe <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <input type="number" name="monto" step="0.01" min="0.01" class="form-control" required placeholder="0.00">
                                <select name="moneda" class="form-select" style="max-width: 100px;">
                                    <option value="eur" selected>EUR</option>
                                    <option value="usd">USD</option>
                                    <option value="gbp">GBP</option>
                                </select>
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Días para pagar</label>
                            <input type="number" name="dias_vencimiento" min="0" max="365" value="7" class="form-control">
                            <small class="text-soft">0 = sin vencimiento</small>
                        </div>

                        <div class="col-md-3 d-flex align-items-end">
                            <div class="form-check">
                                <input type="checkbox" name="enviar_email" id="enviar_email" class="form-check-input" checked>
                                <label class="form-check-label" for="enviar_email">
                                    Enviar email al cliente
                                </label>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Métodos de pago permitidos</label>
                            <div class="d-flex flex-wrap gap-3 p-3" style="background:#faf7fd; border-radius:10px;">
                                <div class="form-check">
                                    <input type="checkbox" name="metodos[]" value="card" id="met_card" class="form-check-input" checked>
                                    <label for="met_card" class="form-check-label"><i class="fas fa-credit-card me-1"></i> Tarjeta</label>
                                </div>
                                <div class="form-check">
                                    <input type="checkbox" name="metodos[]" value="sepa_debit" id="met_sepa" class="form-check-input">
                                    <label for="met_sepa" class="form-check-label"><i class="fas fa-university me-1"></i> SEPA</label>
                                </div>
                                <div class="form-check">
                                    <input type="checkbox" name="metodos[]" value="customer_balance" id="met_bt" class="form-check-input">
                                    <label for="met_bt" class="form-check-label"><i class="fas fa-exchange-alt me-1"></i> Transferencia</label>
                                </div>
                                <div class="form-check">
                                    <input type="checkbox" name="metodos[]" value="link" id="met_link" class="form-check-input">
                                    <label for="met_link" class="form-check-label"><i class="fas fa-link me-1"></i> Stripe Link</label>
                                </div>
                            </div>
                            <small class="text-soft d-block mt-1">
                                <i class="fas fa-info-circle me-1"></i> Cada método debe estar también <strong>activado en tu cuenta de Stripe</strong>
                                (Dashboard → Settings → Payment Methods).
                            </small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light-custom" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-success-custom">
                        <i class="fas fa-paper-plane me-1"></i> Crear factura y obtener enlace
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
<script src="../assets/js/admin_pagos.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/admin_pagos.js'); ?>"></script>
