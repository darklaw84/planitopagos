<?php
/**
 * Corrige los pagos que tienen fecha_pago rellena pero NO están en estado 'pagado'.
 * Esto pasaba por un bug del webhook que ponía la fecha actual como fecha de pago
 * incluso cuando la factura aún no se había cobrado.
 *
 * Visita una vez:  http://localhost/sistema_pagos/ajax/fix_fechas_pago.php
 * Devuelve JSON con el número de filas corregidas.
 */
require_once __DIR__ . '/../includes/auth.php';
requireAdmin();

// Modifica datos: antes bastaba con abrir la URL (cualquier web podía forzarlo).
// Ahora pide confirmación con un formulario POST protegido con token CSRF.
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrfValido()) {
    header('Content-Type: text/html; charset=UTF-8');
    echo "<div style='font-family:Arial;padding:40px;'><h2>Corregir fechas de pago</h2>"
       . "<p>Quita la fecha de pago a los pagos que no están en estado <em>pagado</em>.</p>"
       . "<form method='post'><input type='hidden' name='_csrf' value='" . htmlspecialchars(csrfToken()) . "'>"
       . "<button type='submit'>Ejecutar corrección</button></form></div>";
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE pagos
                           SET fecha_pago = NULL
                           WHERE estado <> 'pagado'
                             AND fecha_pago IS NOT NULL");
    $stmt->execute();
    $corregidos = $stmt->rowCount();

    logActividad('fix_fechas_pago', "Corregidos $corregidos pagos con fecha errónea.");

    header('Content-Type: text/html; charset=UTF-8');
    echo "<div style='font-family:Arial;padding:40px;background:linear-gradient(135deg,#E0C3FC,#FFD6E0);min-height:100vh;'>";
    echo "<div style='background:white;padding:30px;border-radius:16px;max-width:520px;margin:auto;box-shadow:0 10px 40px rgba(0,0,0,.1);'>";
    echo "<h2 style='color:#7e57c2;'>✅ Limpieza completada</h2>";
    echo "<p>Se han corregido <strong>$corregidos</strong> pago(s) que tenían fecha de pago errónea.</p>";
    echo "<p style='color:#888;font-size:.9em;'>Ahora solo aparecerán con fecha de pago los pagos efectivamente cobrados.</p>";
    echo "<a href='../admin/pagos.php' style='display:inline-block;background:linear-gradient(135deg,#b39ddb,#7e57c2);color:white;padding:10px 20px;border-radius:8px;text-decoration:none;margin-top:10px;'>→ Ver pagos</a>";
    echo "</div></div>";

} catch (Exception $e) {
    jsonResponse(false, $e->getMessage());
}
