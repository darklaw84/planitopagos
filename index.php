<?php
/**
 * Página de Login (raíz del sistema)
 */
require_once 'config/config.php';

// Si ya está logueado, redirigir a su panel
if (isset($_SESSION['usuario_id'])) {
    if ($_SESSION['rol'] === 'admin') {
        header("Location: admin/index.php");
    } else {
        header("Location: cliente/index.php");
    }
    exit;
}

$page_title = "Iniciar Sesión";
$base_path  = "./";
include 'includes/header.php';
?>

<div class="login-wrapper">
    <div class="login-card">
        <div class="login-logo">
            <img src="<?php echo APP_LOGO; ?>" alt="Plan-ito" onerror="this.style.display='none'; document.getElementById('fallbackIcon').style.display='flex';">
        </div>
        <div class="login-icon" id="fallbackIcon" style="display:none;">
            <i class="fas fa-lock"></i>
        </div>
        <h2>Bienvenido</h2>
        <p class="login-subtitle">Inicia sesión en tu cuenta</p>

        <form id="loginForm">
            <div class="mb-3">
                <label class="form-label">
                    <i class="fas fa-user me-1 text-primary-custom"></i> Usuario
                </label>
                <input type="text" class="form-control" name="username" required autofocus>
            </div>

            <div class="mb-3">
                <label class="form-label">
                    <i class="fas fa-key me-1 text-primary-custom"></i> Contraseña
                </label>
                <input type="password" class="form-control" name="password" required>
            </div>

            <div class="d-grid">
                <button type="submit" class="btn btn-primary-custom btn-lg">
                    <i class="fas fa-sign-in-alt me-2"></i> Entrar
                </button>
            </div>

            <div class="alert alert-danger mt-3 d-none" id="loginError"></div>
        </form>

        <hr class="my-4">
        <p class="text-center text-soft small mb-0">
            ¿Problemas para acceder? Contacta con el administrador.
        </p>
    </div>
</div>

<?php include 'includes/footer.php'; ?>

<script src="assets/js/login.js"></script>
