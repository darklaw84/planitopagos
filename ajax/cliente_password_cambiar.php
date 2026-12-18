<?php
/**
 * Cambiar la contraseña del cliente logueado
 */
require_once __DIR__ . '/../includes/auth.php';
requireLoginAjax();

if (!isCliente()) {
    jsonResponse(false, 'Acción no permitida.');
}

$cliente_id = $_SESSION['usuario_id'];

$actual  = $_POST['actual']  ?? '';
$nueva   = $_POST['nueva']   ?? '';
$repetir = $_POST['repetir'] ?? '';

// Validaciones
if ($actual === '' || $nueva === '' || $repetir === '') {
    jsonResponse(false, 'Todos los campos son obligatorios.');
}

if (strlen($nueva) < 6) {
    jsonResponse(false, 'La nueva contraseña debe tener al menos 6 caracteres.');
}

if ($nueva !== $repetir) {
    jsonResponse(false, 'La nueva contraseña y su repetición no coinciden.');
}

if ($nueva === $actual) {
    jsonResponse(false, 'La nueva contraseña debe ser distinta a la actual.');
}

try {
    // Obtener hash actual
    $stmt = $pdo->prepare("SELECT password FROM usuarios WHERE id = ?");
    $stmt->execute([$cliente_id]);
    $row = $stmt->fetch();

    if (!$row) {
        jsonResponse(false, 'Usuario no encontrado.');
    }

    // Verificar contraseña actual
    if (!password_verify($actual, $row['password'])) {
        jsonResponse(false, 'La contraseña actual no es correcta.');
    }

    // Hashear y guardar nueva
    $nuevo_hash = password_hash($nueva, PASSWORD_BCRYPT);
    $stmt = $pdo->prepare("UPDATE usuarios SET password = ? WHERE id = ?");
    $stmt->execute([$nuevo_hash, $cliente_id]);

    logActividad('password_cambiada', "Cliente cambió su contraseña");

    jsonResponse(true, 'Contraseña actualizada correctamente.');

} catch (PDOException $e) {
    jsonResponse(false, 'Error al cambiar la contraseña: ' . $e->getMessage());
}
