<?php
/**
 * AJAX: Asignar números correlativos a todos los pagos PAGADOS
 *       que aún no tengan número con nuestro prefijo.
 *
 * Se ordenan por fecha_pago ascendente (los más antiguos primero), de modo
 * que la secuencia respeta el orden REAL en que se cobraron los pagos —
 * que es lo que exige Hacienda para una numeración correlativa.
 */
require_once '../includes/auth.php';
requireAdminAjax();

$prefijo = getConfig('factura_prefijo') ?? 'FAC-';
$digitos = (int)(getConfig('factura_digitos') ?: 4);

try {
    $pdo->beginTransaction();

    // 1. Pagos pagados que aún no tienen número con nuestro prefijo
    $stmt = $pdo->prepare("SELECT id
                           FROM pagos
                           WHERE estado = 'pagado'
                             AND (numero_factura IS NULL
                                  OR numero_factura = ''
                                  OR numero_factura NOT LIKE :prefijo)
                           ORDER BY COALESCE(fecha_pago, fecha_creacion) ASC, id ASC
                           FOR UPDATE");
    $stmt->execute([':prefijo' => $prefijo . '%']);
    $pagos = $stmt->fetchAll();

    // 2. Próximo número (con lock para evitar concurrencia)
    $stmt = $pdo->prepare("SELECT valor FROM configuracion
                           WHERE clave = 'factura_proximo_numero' FOR UPDATE");
    $stmt->execute();
    $valor = $stmt->fetchColumn();
    $siguiente = ($valor === false || $valor === null || $valor === '') ? 1 : (int)$valor;

    // 3. Asignar números en orden cronológico
    $upd = $pdo->prepare("UPDATE pagos SET numero_factura = ? WHERE id = ?");
    $count = 0;
    $primero = null;
    $ultimo  = null;

    foreach ($pagos as $p) {
        $numero = $prefijo . str_pad($siguiente, $digitos, '0', STR_PAD_LEFT);
        $upd->execute([$numero, $p['id']]);
        if ($primero === null) $primero = $numero;
        $ultimo = $numero;
        $siguiente++;
        $count++;
    }

    // 4. Guardar contador actualizado
    $stmt = $pdo->prepare("UPDATE configuracion SET valor = ? WHERE clave = 'factura_proximo_numero'");
    $stmt->execute([(string)$siguiente]);
    if ($stmt->rowCount() === 0) {
        $stmt = $pdo->prepare("INSERT INTO configuracion (clave, valor) VALUES ('factura_proximo_numero', ?)");
        $stmt->execute([(string)$siguiente]);
    }

    $pdo->commit();

    logActividad('numerar_facturas', "Numeradas $count facturas. De $primero a $ultimo.");

    if ($count === 0) {
        jsonResponse(true, 'No había facturas pendientes de numerar. Todas las facturas pagadas ya tienen número propio.');
    } else {
        jsonResponse(true,
            "$count factura(s) numerada(s). " .
            ($count > 1 ? "Desde $primero hasta $ultimo. " : "Número asignado: $primero. ") .
            "Próximo número disponible: " . ($siguiente)
        );
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
