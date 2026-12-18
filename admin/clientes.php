<?php
require_once '../includes/auth.php';
requireAdmin();

$page_title = "Clientes";
$base_path  = "../";

include '../includes/header.php';
include '../includes/sidebar_admin.php';
?>

<div class="main-content">
    <div class="page-header">
        <h1><i class="fas fa-users"></i> Gestión de Clientes</h1>
        <button class="btn btn-primary-custom" onclick="abrirModalCliente()">
            <i class="fas fa-plus me-1"></i> Nuevo cliente
        </button>
    </div>

    <div class="card-custom">
        <table id="tablaClientes" class="table table-hover" style="width:100%">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Usuario</th>
                    <th>Nombre</th>
                    <th>Email</th>
                    <th>Teléfono</th>
                    <th>Suscripciones</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </tr>
            </thead>
        </table>
    </div>
</div>

<!-- Modal Cliente -->
<div class="modal fade" id="modalCliente" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <form id="formCliente">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-user me-2"></i> <span id="modalClienteTitulo">Nuevo Cliente</span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="cliente_id">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Usuario *</label>
                            <input type="text" class="form-control" name="username" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Contraseña <span class="text-soft small">(deja vacío para no cambiar al editar)</span></label>
                            <input type="text" class="form-control" name="password">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nombre completo *</label>
                            <input type="text" class="form-control" name="nombre" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email *</label>
                            <input type="email" class="form-control" name="email" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Teléfono</label>
                            <input type="text" class="form-control" name="telefono">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">CIF / NIF</label>
                            <input type="text" class="form-control" name="cif_nif">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Dirección</label>
                            <input type="text" class="form-control" name="direccion">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light-custom" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary-custom"><i class="fas fa-save me-1"></i> Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include '../includes/footer.php'; ?>
<script src="../assets/js/admin_clientes.js?v=<?php echo @filemtime(__DIR__ . '/../assets/js/admin_clientes.js'); ?>"></script>
<?php if (!empty($_GET['edit']) && ctype_digit($_GET['edit'])): ?>
<script>
// Abrir automáticamente el modal de edición al llegar desde la ficha del cliente
$(document).ready(function() {
    setTimeout(() => editarCliente(<?php echo (int)$_GET['edit']; ?>), 400);
});
</script>
<?php endif; ?>
