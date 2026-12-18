<?php
/**
 * AJAX: Eliminar cliente
 */
require_once '../includes/auth.php';
requireAdminAjax();

$id = intval($_POST['id'] ?? 0);
if (!$id) jsonResponse(false, 'ID no válido');

try {
    $stmt = $pdo->prepare("DELETE FROM usuarios WHERE id = ? AND rol = 'cliente'");
    $stmt->execute([$id]);

    if ($stmt->rowCount() === 0) {
        jsonResponse(false, 'Cliente no encontrado');
    }

    logActividad('CLIENTE_ELIMINADO', "Cliente ID $id eliminado");
    jsonResponse(true, 'Cliente eliminado correctamente');

} catch (Exception $e) {
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
