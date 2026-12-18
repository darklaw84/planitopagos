<?php
require_once '../includes/auth.php';
requireCliente();

$page_title = "Mi Panel";
$base_path  = "../";
$clienteId  = $_SESSION['usuario_id'];

// Estadísticas del cliente
$pagosPendientes = $pdo->prepare("SELECT COUNT(*) FROM pagos WHERE cliente_id = ? AND estado='pendiente'");
$pagosPendientes->execute([$clienteId]);
$pagosPendientes = $pagosPendientes->fetchColumn();

$suscripcionesActivas = $pdo->prepare("SELECT COUNT(*) FROM suscripciones WHERE cliente_id = ? AND estado='activa'");
$suscripcionesActivas->execute([$clienteId]);
$suscripcionesActivas = $suscripcionesActivas->fetchColumn();

// Próximo pago
$proxPago = $pdo->prepare("SELECT s.*, s.nombre as suscripcion_nombre
                           FROM suscripciones s
                           WHERE s.cliente_id = ? AND s.estado = 'activa' AND s.fecha_proximo_pago IS NOT NULL
                           ORDER BY s.fecha_proximo_pago ASC LIMIT 1");
$proxPago->execute([$clienteId]);
$proxPago = $proxPago->fetch();

// Suscripciones pendientes de iniciar (con link)
$pendienteIniciar = $pdo->prepare("SELECT * FROM suscripciones
                                    WHERE cliente_id = ? AND estado = 'pendiente'
                                      AND (stripe_price_id IS NOT NULL OR stripe_payment_link IS NOT NULL)");
$pendienteIniciar->execute([$clienteId]);
$pendienteIniciar = $pendienteIniciar->fetchAll();

include '../includes/header.php';
include '../includes/sidebar_cliente.php';
?>

<div class="main-content">
    <div class="page-header">
        <h1><i class="fas fa-home"></i> Hola, <?php echo htmlspecialchars($_SESSION['nombre']); ?> 👋</h1>
        <span class="text-soft">Aquí tienes el resumen de tus pagos</span>
    </div>

    <?php if (!empty($pendienteIniciar)): ?>
        <div class="card-custom" style="background:linear-gradient(135deg, var(--pastel-amarillo), var(--pastel-melocoton));">
            <h5><i class="fas fa-exclamation-circle me-2"></i> Tienes suscripciones pendientes de iniciar</h5>
            <p class="mb-3">Haz clic en los siguientes botones para configurar tu método de pago e iniciar tu suscripción:</p>
            <?php foreach ($pendienteIniciar as $sus): ?>
                <a href="<?php echo htmlspecialchars(urlPagoSuscripcion($sus)); ?>" target="_blank" class="btn btn-primary-custom me-2 mb-2">
                    <i class="fas fa-credit-card me-1"></i>
                    Iniciar: <?php echo htmlspecialchars($sus['nombre']); ?>
                    (<?php echo number_format($sus['monto'], 2, ',', '.') . ' ' . $sus['moneda']; ?>)
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="stat-card lila">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Suscripciones activas</div>
                        <div class="stat-value"><?php echo $suscripcionesActivas; ?></div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-redo-alt"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="stat-card rosa">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Pagos pendientes</div>
                        <div class="stat-value"><?php echo $pagosPendientes; ?></div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-hourglass-half"></i></div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($proxPago): ?>
        <div class="card-custom">
            <div class="card-header-custom">
                <h3><i class="fas fa-calendar-day me-2 text-primary-custom"></i>Próximo pago</h3>
            </div>
            <div class="row align-items-center">
                <div class="col-md-6">
                    <h5><?php echo htmlspecialchars($proxPago['suscripcion_nombre']); ?></h5>
                    <p class="text-soft mb-0">
                        <?php echo number_format($proxPago['monto'], 2, ',', '.') . ' ' . $proxPago['moneda']; ?>
                        · <?php echo date('d/m/Y', strtotime($proxPago['fecha_proximo_pago'])); ?>
                    </p>
                </div>
                <div class="col-md-6 text-md-end">
                    <a href="pagos.php" class="btn btn-info-custom">
                        <i class="fas fa-list me-1"></i> Ver todos mis pagos
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-md-6">
            <a href="pagos.php" class="text-decoration-none">
                <div class="card-custom text-center">
                    <i class="fas fa-receipt fa-2x text-primary-custom mb-2"></i>
                    <h5>Mis pagos</h5>
                    <p class="text-soft mb-0">Histórico, pendientes y facturas</p>
                </div>
            </a>
        </div>
        <div class="col-md-6">
            <a href="suscripciones.php" class="text-decoration-none">
                <div class="card-custom text-center">
                    <i class="fas fa-redo-alt fa-2x text-primary-custom mb-2"></i>
                    <h5>Mis suscripciones</h5>
                    <p class="text-soft mb-0">Estado de tus suscripciones activas</p>
                </div>
            </a>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
