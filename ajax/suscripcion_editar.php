<?php
/**
 * AJAX: Editar manualmente los datos de descuento de una suscripción local.
 *
 * Útil cuando Stripe aplica el cupón al cliente (no a la suscripción) y la
 * importación no lo detecta, o cuando el admin quiere forzar un descuento
 * sin reflejarlo en Stripe.
 *
 * Campos editables:
 *   - monto base
 *   - descuento_porcentaje (0-100)
 *   - descuento_monto (cantidad fija)
 *   - descuento (texto descriptivo opcional)
 *
 * NO toca Stripe; solo actualiza la vista local del sistema.
 */
require_once '../includes/auth.php';
requireAdminAjax();

$id          = (int)($_POST['id'] ?? 0);
$monto       = isset($_POST['monto'])       ? (float)str_replace(',', '.', $_POST['monto'])       : null;
$porcentaje  = isset($_POST['porcentaje'])  ? (float)str_replace(',', '.', $_POST['porcentaje'])  : null;
$descMonto   = isset($_POST['desc_monto'])  ? (float)str_replace(',', '.', $_POST['desc_monto'])  : null;
$descTexto   = trim($_POST['desc_texto'] ?? '');

if ($id <= 0) jsonResponse(false, 'ID inválido.');
if ($monto !== null && $monto < 0) jsonResponse(false, 'El monto no puede ser negativo.');

// Si el porcentaje es 0 lo dejamos como NULL para que se interprete "sin descuento"
if ($porcentaje !== null) {
    if ($porcentaje < 0 || $porcentaje > 100) jsonResponse(false, 'El porcentaje debe estar entre 0 y 100.');
    if ($porcentaje == 0) $porcentaje = null;
}
if ($descMonto !== null && $descMonto <= 0) $descMonto = null;

try {
    $stmt = $pdo->prepare("SELECT * FROM suscripciones WHERE id = ?");
    $stmt->execute([$id]);
    $sus = $stmt->fetch();
    if (!$sus) jsonResponse(false, 'Suscripción no encontrada.');

    // Si no se manda monto, mantenemos el actual
    $montoFinal = $monto !== null ? $monto : $sus['monto'];

    // Si no se especifica texto pero hay descuento, autogeneramos uno descriptivo
    if ($descTexto === '' && ($porcentaje || $descMonto)) {
        if ($porcentaje) {
            $descTexto = 'Descuento ' . rtrim(rtrim(number_format($porcentaje, 2), '0'), '.') . '%';
        } else {
            $descTexto = 'Descuento ' . number_format($descMonto, 2, ',', '.') . ' ' . $sus['moneda'];
        }
    } elseif (!$porcentaje && !$descMonto) {
        // Quitar descuento
        $descTexto = null;
    }

    $stmt = $pdo->prepare("UPDATE suscripciones
                           SET monto = ?, descuento = ?, descuento_porcentaje = ?, descuento_monto = ?
                           WHERE id = ?");
    $stmt->execute([$montoFinal, $descTexto, $porcentaje, $descMonto, $id]);

    logActividad('suscripcion_editada', "Editada suscripción ID $id: monto $montoFinal, descuento " . ($descTexto ?: 'ninguno'));

    jsonResponse(true, 'Suscripción actualizada correctamente.');

} catch (Exception $e) {
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
