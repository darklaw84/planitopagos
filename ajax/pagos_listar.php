<?php
/**
 * AJAX: Listar pagos
 *  - Admin: ve todos
 *  - Cliente: solo los suyos
 */
require_once '../includes/auth.php';
requireLoginAjax();

try {
    if (isAdmin()) {
        // LEFT JOIN: los pagos de Customers de Stripe sin asignar también se ven (marcados),
        // para poder asignarlos desde "Asignar Stripe".
        $sql = "SELECT p.*, COALESCE(u.nombre, '⚠️ Sin asignar') AS cliente_nombre,
                       COALESCE(s.nombre, CONCAT('Pago único: ', COALESCE(p.descripcion, '—'))) AS suscripcion_nombre,
                       (s.id IS NULL) AS es_pago_unico
                FROM pagos p
                LEFT JOIN usuarios u ON p.cliente_id = u.id
                LEFT JOIN suscripciones s ON p.suscripcion_id = s.id
                ORDER BY COALESCE(p.fecha_pago, p.fecha_vencimiento, p.fecha_creacion) DESC,
                         p.id DESC";
        $stmt = $pdo->query($sql);
    } else {
        $sql = "SELECT p.*, u.nombre AS cliente_nombre,
                       COALESCE(s.nombre, CONCAT('Pago único: ', p.descripcion)) AS suscripcion_nombre,
                       (s.id IS NULL) AS es_pago_unico
                FROM pagos p
                JOIN usuarios u ON p.cliente_id = u.id
                LEFT JOIN suscripciones s ON p.suscripcion_id = s.id
                WHERE p.cliente_id = ?
                ORDER BY COALESCE(p.fecha_pago, p.fecha_vencimiento, p.fecha_creacion) DESC,
                         p.id DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$_SESSION['usuario_id']]);
    }
    echo json_encode(['data' => $stmt->fetchAll()]);
} catch (Exception $e) {
    jsonResponse(false, $e->getMessage());
}
