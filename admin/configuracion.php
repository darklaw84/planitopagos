<?php
require_once '../includes/auth.php';
requireAdmin();

$page_title = "Configuración";
$base_path  = "../";

include '../includes/header.php';
include '../includes/sidebar_admin.php';
?>

<div class="main-content">
    <div class="page-header">
        <h1><i class="fas fa-cog"></i> Configuración</h1>
    </div>

    <ul class="nav nav-tabs mb-4" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-stripe">
                <i class="fab fa-stripe-s me-1"></i> Stripe
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-empresa">
                <i class="fas fa-building me-1"></i> Datos de empresa
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- STRIPE -->
        <div class="tab-pane fade show active" id="tab-stripe">
            <div class="card-custom">
                <div class="card-header-custom">
                    <h3><i class="fab fa-stripe-s me-2"></i> Claves de Stripe</h3>
                    <button class="btn btn-info-custom btn-sm" onclick="probarStripe()">
                        <i class="fas fa-plug me-1"></i> Probar conexión
                    </button>
                </div>

                <div class="alert" style="background:var(--pastel-amarillo);color:#8A6E10;border:none">
                    <i class="fas fa-info-circle me-1"></i>
                    Encuentra tus claves en
                    <a href="https://dashboard.stripe.com/apikeys" target="_blank" class="alert-link">dashboard.stripe.com/apikeys</a>.
                    Usa las de <strong>test</strong> mientras pruebas y las de <strong>live</strong> en producción.
                </div>

                <form id="formStripe">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Modo</label>
                            <select name="stripe_mode" class="form-select">
                                <option value="test" <?php echo getConfig('stripe_mode') === 'test' ? 'selected' : ''; ?>>Test</option>
                                <option value="live" <?php echo getConfig('stripe_mode') === 'live' ? 'selected' : ''; ?>>Live (producción)</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Publishable Key</label>
                            <input type="text" class="form-control" name="stripe_publishable_key"
                                   value="<?php echo htmlspecialchars(getConfig('stripe_publishable_key') ?? ''); ?>"
                                   placeholder="pk_test_...">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Secret Key *</label>
<?php
                            // Las claves secretas nunca se envían al navegador: solo un resumen enmascarado.
                            $enmascarar = function ($v) {
                                $v = (string)$v;
                                return $v === '' ? '' : substr($v, 0, strpos($v, '_', 3) + 1) . '…' . substr($v, -4);
                            };
                            $skActual    = $enmascarar(getConfig('stripe_secret_key'));
                            $whsecActual = $enmascarar(getConfig('stripe_webhook_secret'));
                            ?>
                            <input type="password" class="form-control" name="stripe_secret_key" value="" autocomplete="off"
                                   placeholder="<?php echo $skActual ? 'Guardada: ' . htmlspecialchars($skActual) . ' — escribe una nueva para cambiarla' : 'sk_test_...'; ?>">
                            <div class="form-text"><i class="fas fa-lock me-1"></i> Por seguridad no se muestra. Déjalo vacío para mantener la actual.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Webhook Signing Secret *</label>
                            <input type="password" class="form-control" name="stripe_webhook_secret" value="" autocomplete="off"
                                   placeholder="<?php echo $whsecActual ? 'Guardado: ' . htmlspecialchars($whsecActual) . ' — escribe uno nuevo para cambiarlo' : 'whsec_...'; ?>">
                            <div class="form-text">Obligatorio: sin él, el webhook rechaza los avisos de pago de Stripe. Déjalo vacío para mantener el actual.</div>
                        </div>
                    </div>
                    <hr>
                    <button type="submit" class="btn btn-primary-custom">
                        <i class="fas fa-save me-1"></i> Guardar configuración Stripe
                    </button>
                </form>
            </div>

            <div class="card-custom mt-3">
                <h5><i class="fas fa-link me-2 text-primary-custom"></i> URL del Webhook</h5>
                <p class="text-soft">Configura este endpoint en Stripe Dashboard → Developers → Webhooks:</p>
                <code><?php
                    echo htmlspecialchars(appUrl() . '/stripe/webhook.php');
                ?></code>
            </div>
        </div>

        <!-- DATOS EMPRESA -->
        <div class="tab-pane fade" id="tab-empresa">
            <div class="card-custom">
                <div class="card-header-custom">
                    <h3><i class="fas fa-building me-2"></i> Datos de tu empresa</h3>
                </div>
                <p class="text-soft mb-3">Estos datos aparecerán en las facturas que se generen para tus clientes.</p>

                <form id="formEmpresa">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label">Nombre o Razón Social *</label>
                            <input type="text" class="form-control" name="empresa_nombre"
                                   value="<?php echo htmlspecialchars(getConfig('empresa_nombre') ?? ''); ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">CIF / NIF</label>
                            <input type="text" class="form-control" name="empresa_cif"
                                   value="<?php echo htmlspecialchars(getConfig('empresa_cif') ?? ''); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Dirección</label>
                            <input type="text" class="form-control" name="empresa_direccion"
                                   value="<?php echo htmlspecialchars(getConfig('empresa_direccion') ?? ''); ?>">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Ciudad</label>
                            <input type="text" class="form-control" name="empresa_ciudad"
                                   value="<?php echo htmlspecialchars(getConfig('empresa_ciudad') ?? ''); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Código postal</label>
                            <input type="text" class="form-control" name="empresa_cp"
                                   value="<?php echo htmlspecialchars(getConfig('empresa_cp') ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Teléfono</label>
                            <input type="text" class="form-control" name="empresa_telefono"
                                   value="<?php echo htmlspecialchars(getConfig('empresa_telefono') ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="empresa_email"
                                   value="<?php echo htmlspecialchars(getConfig('empresa_email') ?? ''); ?>">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label">Web</label>
                            <input type="text" class="form-control" name="empresa_web"
                                   value="<?php echo htmlspecialchars(getConfig('empresa_web') ?? ''); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Prefijo factura</label>
                            <input type="text" class="form-control" name="factura_prefijo"
                                   value="<?php echo htmlspecialchars(getConfig('factura_prefijo') ?? 'FAC-'); ?>">
                            <small class="text-soft">Ej: FAC-, INV-</small>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Próximo nº factura</label>
                            <input type="number" min="1" class="form-control" name="factura_proximo_numero"
                                   value="<?php echo htmlspecialchars(getConfig('factura_proximo_numero') ?? '1'); ?>">
                            <small class="text-soft">Se irá incrementando con cada factura emitida</small>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">Dígitos</label>
                            <input type="number" min="1" max="10" class="form-control" name="factura_digitos"
                                   value="<?php echo htmlspecialchars(getConfig('factura_digitos') ?? '4'); ?>">
                            <small class="text-soft">Ej: 4 → 0001</small>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label">IVA %</label>
                            <input type="number" step="0.01" class="form-control" name="factura_iva"
                                   value="<?php echo htmlspecialchars(getConfig('factura_iva') ?? '21'); ?>">
                        </div>
                    </div>
                    <hr>
                    <button type="submit" class="btn btn-primary-custom">
                        <i class="fas fa-save me-1"></i> Guardar datos de empresa
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
<script src="../assets/js/admin_configuracion.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/admin_configuracion.js'); ?>"></script>
