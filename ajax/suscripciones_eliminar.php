<?php
/**
 * AJAX: Eliminar suscripción (registro local)
 */
require_once '../includes/auth.php';
requireAdminAjax();

$id = intval($_POST['id'] ?? 0);
if (!$id) jsonResponse(false, 'ID no válido');

try {
    $stmt = $pdo->prepare("DELETE FROM suscripciones WHERE id = ?");
    $stmt->execute([$id]);
    logActividad('SUSCRIPCION_ELIMINADA', "Suscripción ID $id eliminada");
    jsonResponse(true, 'Suscripción eliminada');
} catch (Exception $e) {
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
