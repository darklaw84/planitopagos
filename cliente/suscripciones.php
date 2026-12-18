<?php
require_once '../includes/auth.php';
requireCliente();

$page_title = "Mis Suscripciones";
$base_path  = "../";
$clienteId  = $_SESSION['usuario_id'];

$stmt = $pdo->prepare("SELECT * FROM suscripciones WHERE cliente_id = ? ORDER BY id DESC");
$stmt->execute([$clienteId]);
$suscripciones = $stmt->fetchAll();

include '../includes/header.php';
include '../includes/sidebar_cliente.php';
?>

<div class="main-content">
    <div class="page-header">
        <h1><i class="fas fa-redo-alt"></i> Mis Suscripciones</h1>
    </div>

    <?php if (empty($suscripciones)): ?>
        <div class="card-custom text-center">
            <i class="fas fa-inbox fa-3x text-soft mb-3"></i>
            <h5>No tienes suscripciones todavía</h5>
            <p class="text-soft mb-0">Cuando el administrador te asigne una, aparecerá aquí.</p>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($suscripciones as $s): ?>
                <div class="col-md-6 col-lg-4">
                    <div class="card-custom h-100">
                        <div class="d-flex justify-content-between mb-2">
                            <h5 class="mb-0"><?php echo htmlspecialchars($s['nombre']); ?></h5>
                            <span class="badge-estado badge-<?php echo $s['estado']; ?>">
                                <?php echo ucfirst($s['estado']); ?>
                            </span>
                        </div>
                        <?php if ($s['descripcion']): ?>
                            <p class="text-soft small mb-3"><?php echo htmlspecialchars($s['descripcion']); ?></p>
                        <?php endif; ?>
                        <div class="mb-3">
                            <div class="text-soft small">Importe</div>
                            <?php
                                $porc = (float)($s['descuento_porcentaje'] ?? 0);
                                $fijo = (float)($s['descuento_monto'] ?? 0);
                                $neto = (float)$s['monto'];
                                if ($porc > 0)      $neto = $neto * (1 - $porc / 100);
                                elseif ($fijo > 0)  $neto = max(0, $neto - $fijo);
                                $tieneDesc = ($porc > 0 || $fijo > 0);
                            ?>
                            <strong style="font-size:1.4rem;">
                                <?php echo number_format($neto, 2, ',', '.') . ' ' . $s['moneda']; ?>
                            </strong>
                            <?php if ($tieneDesc): ?>
                                <span class="text-soft" style="text-decoration:line-through;font-size:.95rem;">
                                    <?php echo number_format($s['monto'], 2, ',', '.'); ?>
                                </span>
                            <?php endif; ?>
                            <span class="text-soft">/
                                <?php
                                    $map = ['day'=>'día','week'=>'semana','month'=>'mes','year'=>'año'];
                                    echo $map[$s['intervalo']] ?? $s['intervalo'];
                                ?>
                            </span>
                            <?php if ($tieneDesc && !empty($s['descuento'])): ?>
                                <div class="mt-1">
                                    <span class="badge bg-warning text-dark" style="font-size:.75rem;">
                                        <i class="fas fa-tag me-1"></i><?php echo htmlspecialchars($s['descuento']); ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($s['fecha_proximo_pago']): ?>
                            <p class="mb-2"><i class="fas fa-calendar me-2 text-soft"></i> Próximo pago: <strong><?php echo date('d/m/Y', strtotime($s['fecha_proximo_pago'])); ?></strong></p>
                        <?php endif; ?>

                        <?php $urlPago = urlPagoSuscripcion($s); ?>
                        <?php if ($s['estado'] === 'pendiente' && $urlPago): ?>
                            <div class="d-grid">
                                <a href="<?php echo htmlspecialchars($urlPago); ?>" target="_blank" class="btn btn-primary-custom">
                                    <i class="fas fa-credit-card me-1"></i> Iniciar pago
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<?php include '../includes/footer.php'; ?>
