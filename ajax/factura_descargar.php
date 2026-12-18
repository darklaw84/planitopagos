<?php
/**
 * Descarga de factura
 *
 * Genera SIEMPRE una factura con los datos de tu empresa (configuración)
 * y aplica numeración correlativa propia.
 *
 * Si el pago aún no tiene número propio asignado (o el que tiene viene de
 * Stripe), se le asigna el siguiente correlativo del contador
 * `factura_proximo_numero` y se incrementa.
 */
require_once __DIR__ . '/../includes/auth.php';
requireLogin();

$pago_id = (int)($_GET['id'] ?? 0);

if ($pago_id <= 0) {
    http_response_code(400);
    die('Pago no válido.');
}

try {
    // Obtener el pago + datos del cliente y suscripción (si tiene)
    $sql = "SELECT p.*, u.nombre AS cliente_nombre, u.email AS cliente_email,
                   u.cif_nif, u.direccion,
                   COALESCE(s.nombre, p.descripcion) AS suscripcion_nombre,
                   s.descuento AS suscripcion_descuento
            FROM pagos p
            INNER JOIN usuarios u    ON p.cliente_id    = u.id
            LEFT  JOIN suscripciones s ON p.suscripcion_id = s.id
            WHERE p.id = ?";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$pago_id]);
    $pago = $stmt->fetch();

    if (!$pago) {
        http_response_code(404);
        die('Factura no encontrada.');
    }

    // Permisos: el cliente solo puede ver sus propias facturas
    if (isCliente() && $pago['cliente_id'] != $_SESSION['usuario_id']) {
        http_response_code(403);
        die('No tienes permiso para acceder a esta factura.');
    }

    if ($pago['estado'] !== 'pagado') {
        die('Aún no hay factura disponible para este pago (estado: ' . $pago['estado'] . ').');
    }

    // ----------------------------------------------------------
    // NÚMERO DE FACTURA CORRELATIVO (fallback)
    //
    // Lo normal es que el número ya esté asignado (al cobrar el pago,
    // vía webhook o mediante "Asignar nº factura" en admin). Aquí solo
    // actuamos como red de seguridad por si llegara una descarga sin número.
    // ----------------------------------------------------------
    $prefijo = getConfig('factura_prefijo') ?? 'FAC-';
    $numActual = $pago['numero_factura'] ?? '';

    if (empty($numActual) || strpos($numActual, $prefijo) !== 0) {
        $nuevo = asignarNumeroFacturaSiPagado($pago_id);
        if ($nuevo) $pago['numero_factura'] = $nuevo;
    }

    logActividad('factura_descargada', "Factura nº {$pago['numero_factura']} (pago ID $pago_id)");

    // ----------------------------------------------------------
    // DATOS DE EMPRESA (siempre desde Configuración)
    // ----------------------------------------------------------
    $empresa_nombre    = getConfig('empresa_nombre')    ?: 'Mi Empresa';
    $empresa_cif       = getConfig('empresa_cif')       ?: '';
    $empresa_direccion = getConfig('empresa_direccion') ?: '';
    $empresa_ciudad    = getConfig('empresa_ciudad')    ?: '';
    $empresa_cp        = getConfig('empresa_cp')        ?: '';
    $empresa_email     = getConfig('empresa_email')     ?: '';
    $empresa_telefono  = getConfig('empresa_telefono')  ?: '';
    $empresa_web       = getConfig('empresa_web')       ?? '';

    // IVA: usamos ?? para que un valor "0" se respete (sería ignorado con ?:)
    $iva_raw = getConfig('factura_iva');
    $factura_iva = ($iva_raw === null || $iva_raw === '') ? 21 : (float)$iva_raw;

    $base    = (float)$pago['monto'] / (1 + $factura_iva / 100);
    $iva_eur = (float)$pago['monto'] - $base;

    $fechaFactura = $pago['fecha_pago'] ? date('d/m/Y', strtotime($pago['fecha_pago'])) : date('d/m/Y');

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    http_response_code(500);
    die('Error al generar la factura: ' . $e->getMessage());
}

header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Factura <?php echo htmlspecialchars($pago['numero_factura']); ?></title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Segoe UI', Arial, sans-serif; padding: 40px; color: #2c2c2c; max-width: 900px; margin: auto; background: white; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 4px solid #b39ddb; padding-bottom: 25px; margin-bottom: 35px; }
        .empresa h1 { color: #7e57c2; margin: 0 0 12px 0; font-size: 1.8em; }
        .empresa div { font-size: 0.95em; color: #555; line-height: 1.6; }
        .factura-box { background: linear-gradient(135deg, #E0C3FC, #FFD6E0); padding: 20px 25px; border-radius: 12px; text-align: right; min-width: 220px; }
        .factura-box h2 { color: #4a3268; margin: 0 0 10px 0; }
        .factura-box .num { font-size: 1.4em; font-weight: bold; color: #4a3268; }
        .factura-box .fecha { color: #555; margin-top: 5px; }
        .cliente-box { background: #faf7fd; padding: 22px; border-radius: 12px; margin-bottom: 30px; border-left: 5px solid #b39ddb; }
        .cliente-box h3 { color: #7e57c2; margin: 0 0 12px 0; font-size: 1em; text-transform: uppercase; letter-spacing: 1px; }
        .cliente-box .nombre { font-weight: 600; font-size: 1.1em; margin-bottom: 5px; }
        .cliente-box div { color: #555; line-height: 1.5; }
        table.conceptos { width: 100%; border-collapse: collapse; margin-bottom: 25px; border-radius: 8px; overflow: hidden; }
        table.conceptos th { background: linear-gradient(135deg, #b39ddb, #7e57c2); color: white; padding: 14px; text-align: left; font-weight: 600; }
        table.conceptos th:last-child, table.conceptos td:last-child { text-align: right; }
        table.conceptos td { padding: 14px; border-bottom: 1px solid #eee; }
        .totales { width: 360px; margin-left: auto; }
        .totales td { padding: 10px 14px; }
        .totales tr.subtotal td { border-bottom: 1px solid #eee; }
        .totales tr.total td { font-weight: bold; font-size: 1.25em; color: white; background: linear-gradient(135deg, #7e57c2, #5e35b1); border-radius: 8px; }
        .totales td:last-child { text-align: right; }
        .footer { margin-top: 60px; padding-top: 20px; border-top: 1px solid #eee; font-size: 0.85em; color: #888; text-align: center; }
        .descuento-line { color: #ff7043; font-style: italic; }
        .btn-print { background: linear-gradient(135deg, #b39ddb, #7e57c2); color: white; border: none; padding: 12px 24px; border-radius: 8px; cursor: pointer; font-size: 1em; box-shadow: 0 4px 12px rgba(126,87,194,.3); }
        .btn-print:hover { transform: translateY(-2px); }
        .no-print { text-align: right; margin-bottom: 20px; }
        @media print {
            .no-print { display: none; }
            body { padding: 20px; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <button class="btn-print" onclick="window.print()"><i>🖨️</i> Imprimir / Guardar como PDF</button>
    </div>

    <div class="header">
        <div class="empresa">
            <div style="margin-bottom: 15px;">
                <img src="<?php echo APP_LOGO; ?>" alt="" style="max-height: 60px; max-width: 220px;" onerror="this.style.display='none'">
            </div>
            <h1><?php echo htmlspecialchars($empresa_nombre); ?></h1>
            <?php if ($empresa_cif): ?><div><strong>CIF/NIF:</strong> <?php echo htmlspecialchars($empresa_cif); ?></div><?php endif; ?>
            <?php if ($empresa_direccion): ?><div><?php echo htmlspecialchars($empresa_direccion); ?></div><?php endif; ?>
            <?php if ($empresa_cp || $empresa_ciudad): ?><div><?php echo htmlspecialchars(trim("$empresa_cp $empresa_ciudad")); ?></div><?php endif; ?>
            <?php if ($empresa_telefono): ?><div>📞 <?php echo htmlspecialchars($empresa_telefono); ?></div><?php endif; ?>
            <?php if ($empresa_email): ?><div>✉️ <?php echo htmlspecialchars($empresa_email); ?></div><?php endif; ?>
            <?php if ($empresa_web): ?><div>🌐 <?php echo htmlspecialchars($empresa_web); ?></div><?php endif; ?>
        </div>
        <div class="factura-box">
            <h2>FACTURA</h2>
            <div class="num"><?php echo htmlspecialchars($pago['numero_factura']); ?></div>
            <div class="fecha"><?php echo $fechaFactura; ?></div>
        </div>
    </div>

    <div class="cliente-box">
        <h3>Facturar a</h3>
        <div class="nombre"><?php echo htmlspecialchars($pago['cliente_nombre']); ?></div>
        <?php if ($pago['cif_nif']):    ?><div><strong>CIF/NIF:</strong> <?php echo htmlspecialchars($pago['cif_nif']); ?></div><?php endif; ?>
        <?php if ($pago['direccion']):  ?><div><?php echo htmlspecialchars($pago['direccion']); ?></div><?php endif; ?>
        <div><?php echo htmlspecialchars($pago['cliente_email']); ?></div>
    </div>

    <table class="conceptos">
        <thead>
            <tr>
                <th>Concepto</th>
                <th style="width: 150px;">Importe</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <strong><?php echo htmlspecialchars($pago['suscripcion_nombre']); ?></strong>
                    <?php if (!empty($pago['descripcion']) && $pago['descripcion'] !== 'Importado desde Stripe'): ?>
                        <br><small style="color:#888;"><?php echo htmlspecialchars($pago['descripcion']); ?></small>
                    <?php endif; ?>
                    <?php if (!empty($pago['suscripcion_descuento'])): ?>
                        <br><span class="descuento-line">🏷️ Descuento aplicado: <?php echo htmlspecialchars($pago['suscripcion_descuento']); ?></span>
                    <?php endif; ?>
                </td>
                <td><?php echo number_format($factura_iva > 0 ? $base : $pago['monto'], 2, ',', '.'); ?> €</td>
            </tr>
        </tbody>
    </table>

    <table class="totales">
        <?php if ($factura_iva > 0): ?>
        <tr class="subtotal">
            <td>Base imponible:</td>
            <td><?php echo number_format($base, 2, ',', '.'); ?> €</td>
        </tr>
        <tr class="subtotal">
            <td>IVA (<?php echo rtrim(rtrim(number_format($factura_iva, 2), '0'), '.'); ?>%):</td>
            <td><?php echo number_format($iva_eur, 2, ',', '.'); ?> €</td>
        </tr>
        <?php else: ?>
        <tr class="subtotal">
            <td>Subtotal:</td>
            <td><?php echo number_format($pago['monto'], 2, ',', '.'); ?> €</td>
        </tr>
        <?php endif; ?>
        <tr class="total">
            <td>TOTAL:</td>
            <td><?php echo number_format($pago['monto'], 2, ',', '.'); ?> <?php echo strtoupper($pago['moneda']); ?></td>
        </tr>
    </table>

    <div class="footer">
        Factura emitida el <?php echo $fechaFactura; ?> · <?php echo htmlspecialchars($empresa_nombre); ?>
        <?php if ($empresa_cif): ?> · CIF <?php echo htmlspecialchars($empresa_cif); ?><?php endif; ?>
    </div>
</body>
</html>
