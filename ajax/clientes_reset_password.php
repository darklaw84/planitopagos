<?php
/**
 * AJAX: Resetear contraseña de un cliente
 */
require_once '../includes/auth.php';
requireAdminAjax();

$id       = intval($_POST['id'] ?? 0);
$password = $_POST['password'] ?? '';

if (!$id) jsonResponse(false, 'ID no válido');
if (strlen($password) < 4) jsonResponse(false, 'La contraseña debe tener al menos 4 caracteres');

try {
    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?");
    $stmt->execute([$hash, $id]);

    logActividad('PASSWORD_RESET', "Reset de contraseña para usuario ID $id");
    jsonResponse(true, 'Contraseña actualizada correctamente');

} catch (Exception $e) {
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
