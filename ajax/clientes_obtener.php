<?php
/**
 * AJAX: Obtener datos de un cliente
 */
require_once '../includes/auth.php';
requireAdminAjax();

$id = intval($_GET['id'] ?? 0);
if (!$id) jsonResponse(false, 'ID no válido');

$stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ? AND rol = 'cliente'");
$stmt->execute([$id]);
$cliente = $stmt->fetch();

if (!$cliente) jsonResponse(false, 'Cliente no encontrado');

unset($cliente['password']);
jsonResponse(true, '', $cliente);
