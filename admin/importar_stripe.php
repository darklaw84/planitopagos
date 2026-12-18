<?php
require_once '../includes/auth.php';
requireAdmin();

$page_title = "Importar de Stripe";
$base_path  = "../";

include '../includes/header.php';
include '../includes/sidebar_admin.php';
?>

<div class="main-content">
    <div class="page-header">
        <h1><i class="fab fa-stripe-s"></i> Importar suscripciones de Stripe</h1>
        <p class="text-soft">Carga las suscripciones que ya tienes activas en tu cuenta de Stripe y asígnalas al cliente que corresponda dentro del sistema.</p>
    </div>

    <div class="card-custom mb-4" style="background: linear-gradient(135deg, #FFF7E6, #FFE9C7); border: none;">
        <div class="d-flex align-items-start">
            <i class="fas fa-info-circle fa-2x me-3" style="color: #d39e00;"></i>
            <div>
                <strong>Cómo funciona:</strong>
                <ul class="mb-0 mt-2">
                    <li>Las suscripciones con un email coincidente con un cliente del sistema se sugieren automáticamente (marcadas en verde).</li>
                    <li>Para las que no coinciden, elige manualmente el cliente del desplegable.</li>
                    <li>Al asignar, se importan también el historial de facturas/pagos relacionados.</li>
                    <li>Las suscripciones ya importadas aparecen con la etiqueta <span class="badge bg-success">Ya importada</span>.</li>
                </ul>
            </div>
        </div>
    </div>

    <div class="card-custom mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <button class="btn btn-primary-custom" id="btnCargarStripe">
                    <i class="fas fa-cloud-download-alt me-1"></i> Cargar suscripciones de Stripe
                </button>
                <span id="contadorTotal" class="ms-3 text-soft"></span>
            </div>
            <div>
                <label class="form-check-label me-2">
                    <input type="checkbox" id="filtroOcultarImportadas" class="form-check-input" checked>
                    Ocultar ya importadas
                </label>
            </div>
        </div>
    </div>

    <div class="card-custom" id="contenedorTabla" style="display: none;">
        <table id="tablaImportar" class="table table-hover" style="width:100%">
            <thead>
                <tr>
                    <th>Producto</th>
                    <th>Customer Stripe</th>
                    <th>Importe</th>
                    <th>Estado</th>
                    <th>Asignar a cliente</th>
                    <th>Acción</th>
                </tr>
            </thead>
        </table>
    </div>

    <div id="mensajeInicial" class="text-center p-5">
        <i class="fab fa-stripe fa-4x mb-3" style="color: #b39ddb;"></i>
        <h4 class="text-soft">Pulsa "Cargar suscripciones de Stripe" para empezar</h4>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
<script src="../assets/js/admin_importar_stripe.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/admin_importar_stripe.js'); ?>"></script>
