<?php
require_once '../includes/auth.php';
requireCliente();

$page_title = "Mi Perfil";
$base_path  = "../";
$clienteId  = $_SESSION['usuario_id'];

$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ?");
$stmt->execute([$clienteId]);
$cliente = $stmt->fetch();

include '../includes/header.php';
include '../includes/sidebar_cliente.php';
?>

<div class="main-content">
    <div class="page-header">
        <h1><i class="fas fa-user-edit"></i> Mi Perfil</h1>
    </div>

    <div class="row g-3">
        <div class="col-md-7">
            <div class="card-custom">
                <div class="card-header-custom"><h3><i class="fas fa-id-card me-2 text-primary-custom"></i>Datos personales</h3></div>
                <form id="formPerfil">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nombre</label>
                            <input type="text" class="form-control" name="nombre" value="<?php echo htmlspecialchars($cliente['nombre']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($cliente['email']); ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Teléfono</label>
                            <input type="text" class="form-control" name="telefono" value="<?php echo htmlspecialchars($cliente['telefono'] ?? ''); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">CIF / NIF</label>
                            <input type="text" class="form-control" name="cif_nif" value="<?php echo htmlspecialchars($cliente['cif_nif'] ?? ''); ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Dirección</label>
                            <input type="text" class="form-control" name="direccion" value="<?php echo htmlspecialchars($cliente['direccion'] ?? ''); ?>">
                        </div>
                    </div>
                    <hr>
                    <button type="submit" class="btn btn-primary-custom"><i class="fas fa-save me-1"></i> Guardar</button>
                </form>
            </div>
        </div>
        <div class="col-md-5">
            <div class="card-custom">
                <div class="card-header-custom"><h3><i class="fas fa-key me-2 text-primary-custom"></i>Cambiar contraseña</h3></div>
                <form id="formPassword">
                    <div class="mb-3">
                        <label class="form-label">Contraseña actual</label>
                        <input type="password" class="form-control" name="actual" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nueva contraseña</label>
                        <input type="password" class="form-control" name="nueva" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Repetir nueva contraseña</label>
                        <input type="password" class="form-control" name="repetir" required>
                    </div>
                    <button type="submit" class="btn btn-primary-custom w-100"><i class="fas fa-shield-alt me-1"></i> Cambiar</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>

<script>
document.getElementById('formPerfil').addEventListener('submit', function(e) {
    e.preventDefault();
    fetch('../ajax/cliente_perfil_guardar.php', { method: 'POST', body: new FormData(this) })
        .then(r => r.json())
        .then(res => {
            res.success
                ? Swal.fire({ icon: 'success', title: '¡Guardado!', text: res.message, timer: 2000, showConfirmButton: false })
                : Swal.fire('Error', res.message, 'error');
        });
});

document.getElementById('formPassword').addEventListener('submit', function(e) {
    e.preventDefault();
    fetch('../ajax/cliente_password_cambiar.php', { method: 'POST', body: new FormData(this) })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                this.reset();
                Swal.fire({ icon: 'success', title: '¡Cambiada!', text: res.message, timer: 2000, showConfirmButton: false });
            } else {
                Swal.fire('Error', res.message, 'error');
            }
        });
});
</script>
