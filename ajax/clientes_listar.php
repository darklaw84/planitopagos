<?php
/**
 * AJAX: Listar clientes
 */
require_once '../includes/auth.php';
requireAdminAjax();

try {
    // Nunca enviamos el hash de la contraseña al navegador
    $sql = "SELECT u.id, u.username, u.nombre, u.email, u.telefono, u.direccion,
                   u.cif_nif, u.rol, u.stripe_customer_id, u.activo, u.fecha_creacion,
                   (SELECT COUNT(*) FROM suscripciones s WHERE s.cliente_id = u.id) as num_suscripciones
            FROM usuarios u
            WHERE u.rol = 'cliente'
            ORDER BY u.id DESC";

    $stmt = $pdo->query($sql);
    $clientes = $stmt->fetchAll();

    echo json_encode(['data' => $clientes]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage());
}
