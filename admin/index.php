<?php
require_once '../includes/auth.php';
requireAdmin();

$page_title = "Panel Administrador";
$base_path  = "../";

// Estadísticas
$totalClientes = $pdo->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'cliente'")->fetchColumn();
$totalSuscripcionesActivas = $pdo->query("SELECT COUNT(*) FROM suscripciones WHERE estado = 'activa'")->fetchColumn();
$ingresosMes = $pdo->query("
    SELECT COALESCE(SUM(monto), 0) FROM pagos
    WHERE estado='pagado' AND MONTH(fecha_pago) = MONTH(CURRENT_DATE())
    AND YEAR(fecha_pago) = YEAR(CURRENT_DATE())
")->fetchColumn();
$pagosPendientes = $pdo->query("SELECT COUNT(*) FROM pagos WHERE estado = 'pendiente'")->fetchColumn();

// Últimos pagos (LEFT JOIN para incluir también los pagos únicos sin suscripción)
$ultimosPagos = $pdo->query("
    SELECT p.*, COALESCE(u.nombre, '⚠️ Sin asignar') as cliente_nombre,
           COALESCE(s.nombre, CONCAT('Pago único: ', COALESCE(p.descripcion,'—'))) as suscripcion_nombre
    FROM pagos p
    LEFT JOIN usuarios u ON p.cliente_id = u.id
    LEFT JOIN suscripciones s ON p.suscripcion_id = s.id
    ORDER BY COALESCE(p.fecha_pago, p.fecha_creacion) DESC LIMIT 10
")->fetchAll();

include '../includes/header.php';
include '../includes/sidebar_admin.php';
?>

<div class="main-content">
    <div class="page-header">
        <h1><i class="fas fa-chart-line"></i> Panel de Administración</h1>
        <span class="text-soft">Hola, <strong><?php echo htmlspecialchars($_SESSION['nombre']); ?></strong> 👋</span>
    </div>

    <!-- Stats -->
    <div class="row g-3 mb-4">
        <div class="col-md-3 col-sm-6">
            <div class="stat-card lila">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Clientes</div>
                        <div class="stat-value"><?php echo $totalClientes; ?></div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="stat-card verde">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Suscripciones activas</div>
                        <div class="stat-value"><?php echo $totalSuscripcionesActivas; ?></div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-redo-alt"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="stat-card azul">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <div class="stat-label">Ingresos del mes</div>
                        <div class="stat-value"><?php echo number_format($ingresosMes, 2, ',', '.'); ?>€</div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-euro-sign"></i></div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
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

    <!-- Accesos rápidos -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <a href="clientes.php" class="text-decoration-none">
                <div class="card-custom text-center">
                    <i class="fas fa-user-plus fa-2x text-primary-custom mb-2"></i>
                    <h5 class="mb-1">Gestionar clientes</h5>
                    <p class="text-soft mb-0">Crear, editar o eliminar clientes</p>
                </div>
            </a>
        </div>
        <div class="col-md-4">
            <a href="suscripciones.php" class="text-decoration-none">
                <div class="card-custom text-center">
                    <i class="fas fa-paper-plane fa-2x text-primary-custom mb-2"></i>
                    <h5 class="mb-1">Crear suscripción</h5>
                    <p class="text-soft mb-0">Asignar y enviar link de pago</p>
                </div>
            </a>
        </div>
        <div class="col-md-4">
            <a href="configuracion.php" class="text-decoration-none">
                <div class="card-custom text-center">
                    <i class="fas fa-key fa-2x text-primary-custom mb-2"></i>
                    <h5 class="mb-1">Configurar Stripe</h5>
                    <p class="text-soft mb-0">Introduce tu Secret Key</p>
                </div>
            </a>
        </div>
    </div>

    <!-- Últimos pagos -->
    <div class="card-custom">
        <div class="card-header-custom">
            <h3><i class="fas fa-clock me-2 text-primary-custom"></i>Últimos pagos</h3>
            <a href="pagos.php" class="btn btn-light-custom btn-sm">Ver todos</a>
        </div>
        <?php if (empty($ultimosPagos)): ?>
            <p class="text-soft text-center my-4">Aún no hay pagos registrados.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Cliente</th>
                            <th>Suscripción</th>
                            <th>Monto</th>
                            <th>Estado</th>
                            <th>Fecha</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($ultimosPagos as $p): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($p['cliente_nombre']); ?></td>
                                <td><?php echo htmlspecialchars($p['suscripcion_nombre']); ?></td>
                                <td><strong><?php echo number_format($p['monto'], 2, ',', '.'); ?> <?php echo $p['moneda']; ?></strong></td>
                                <td><span class="badge-estado badge-<?php echo $p['estado']; ?>"><?php echo ucfirst($p['estado']); ?></span></td>
                                <td><?php echo $p['fecha_pago'] ? date('d/m/Y H:i', strtotime($p['fecha_pago'])) : '—'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
