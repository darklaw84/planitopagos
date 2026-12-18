<?php
/**
 * Sidebar del panel de administración
 * $current_page -> nombre del archivo actual (para marcar item activo)
 */
$current_page = basename($_SERVER['PHP_SELF']);
?>
<nav class="navbar navbar-expand-lg navbar-custom shadow-sm">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="index.php">
            <img src="<?php echo APP_LOGO; ?>" alt="" class="brand-logo" onerror="this.style.display='none'">
            <span><?php echo APP_NAME; ?> · Admin</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'index.php' ? 'active' : ''; ?>" href="index.php">
                        <i class="fas fa-chart-line me-1"></i> Panel
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'clientes.php' ? 'active' : ''; ?>" href="clientes.php">
                        <i class="fas fa-users me-1"></i> Clientes
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'suscripciones.php' ? 'active' : ''; ?>" href="suscripciones.php">
                        <i class="fas fa-redo-alt me-1"></i> Suscripciones
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'pagos.php' ? 'active' : ''; ?>" href="pagos.php">
                        <i class="fas fa-euro-sign me-1"></i> Pagos
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'pagos_cliente.php' ? 'active' : ''; ?>" href="pagos_cliente.php">
                        <i class="fas fa-user-clock me-1"></i> Pagos por cliente
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'importar_stripe.php' ? 'active' : ''; ?>" href="importar_stripe.php">
                        <i class="fas fa-cloud-download-alt me-1"></i> Importar Stripe
                    </a>
        <a href="stripe_asignaciones.php" class="nav-link <?php echo basename($_SERVER['PHP_SELF']) === 'stripe_asignaciones.php' ? 'active' : ''; ?>">
            <i class="fas fa-link me-1"></i><span>Asignar Stripe</span>
        </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?php echo $current_page === 'configuracion.php' ? 'active' : ''; ?>" href="configuracion.php">
                        <i class="fas fa-cog me-1"></i> Configuración
                    </a>
                </li>
            </ul>
            <ul class="navbar-nav">
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle user-link" href="#" data-bs-toggle="dropdown">
                        <i class="fas fa-user-circle me-1"></i>
                        <?php echo htmlspecialchars($_SESSION['nombre'] ?? 'Usuario'); ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="../logout.php"><i class="fas fa-sign-out-alt me-2"></i>Cerrar sesión</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>
