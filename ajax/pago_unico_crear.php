<?php
/**
 * AJAX: Crear un pago único para un cliente.
 *
 * Flujo:
 *   1. Verifica/crea el Customer en Stripe.
 *   2. Crea un InvoiceItem con el concepto y el importe.
 *   3. Crea una Invoice en modo "send_invoice".
 *   4. Finaliza la invoice (genera hosted_invoice_url e invoice_pdf).
 *   5. Opcionalmente, envía email al cliente desde Stripe.
 *   6. Guarda el pago en la BD como 'pendiente'.
 *
 * Devuelve el hosted_invoice_url para compartirlo.
 */
require_once '../includes/auth.php';
requireAdminAjax();
require_once '../stripe/stripe_helper.php';

$cliente_id       = (int)($_POST['cliente_id'] ?? 0);
$concepto         = trim($_POST['concepto'] ?? '');
$monto            = (float)str_replace(',', '.', $_POST['monto'] ?? '0');
$moneda           = strtolower(trim($_POST['moneda'] ?? 'eur'));
$dias_vencimiento = (int)($_POST['dias_vencimiento'] ?? 7);
$enviar_email     = !empty($_POST['enviar_email']);

// Métodos de pago permitidos (vienen como checkbox múltiple)
// (Stripe no ofrece Bizum como método de pago de facturas)
$metodos_permitidos = ['card', 'sepa_debit', 'customer_balance', 'link'];
$metodos = $_POST['metodos'] ?? ['card'];
if (!is_array($metodos)) $metodos = [$metodos];
$metodos = array_values(array_intersect($metodos, $metodos_permitidos));
if (empty($metodos)) $metodos = ['card'];

if ($cliente_id <= 0) jsonResponse(false, 'Selecciona un cliente.');
if ($concepto === '') jsonResponse(false, 'El concepto es obligatorio.');
if ($monto <= 0)      jsonResponse(false, 'El importe debe ser mayor que 0.');
if ($dias_vencimiento < 0) $dias_vencimiento = 0;

try {
    // Cliente
    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE id = ? AND rol = 'cliente'");
    $stmt->execute([$cliente_id]);
    $cliente = $stmt->fetch();
    if (!$cliente) jsonResponse(false, 'Cliente no encontrado.');

    $stripe = new StripeHelper();

    // Customer principal del cliente (se crea y vincula si no existe)
    $stripe_customer_id = $stripe->asegurarCustomer($cliente);

    // 0. Limpiar invoice items huérfanos del customer.
    //    Si quedaron items pendientes de intentos anteriores, Stripe los adjuntaría
    //    automáticamente a esta factura y el importe saldría mal.
    $huerfanosBorrados = 0;
    try {
        $pendientes = $stripe->listPendingInvoiceItems($stripe_customer_id);
        foreach (($pendientes['data'] ?? []) as $it) {
            // Solo los que NO están ya asignados a una factura
            if (empty($it['invoice'])) {
                try {
                    $stripe->deleteInvoiceItem($it['id']);
                    $huerfanosBorrados++;
                } catch (Exception $ex) { /* seguimos */ }
            }
        }
    } catch (Exception $e) {
        // No bloqueante
    }

    // 1. Crear factura draft (sin líneas todavía)
    $invoice = $stripe->createInvoiceUnica($stripe_customer_id, $dias_vencimiento, $concepto, $metodos);
    if (empty($invoice['id'])) {
        jsonResponse(false, 'Stripe no devolvió un ID de factura. Revisa la Secret Key.');
    }

    // 2. Añadir el item ASOCIÁNDOLO explícitamente a esa factura
    $item = $stripe->createInvoiceItem(
        $stripe_customer_id, $monto, $concepto, $moneda, $invoice['id']
    );
    if (empty($item['id']) || (int)($item['amount'] ?? 0) <= 0) {
        // Si el item no se creó con el importe correcto, abortamos
        try { $stripe->voidInvoice($invoice['id']); } catch (Exception $ex) {}
        jsonResponse(false, 'No se pudo añadir el importe a la factura. Importe enviado: ' . $monto);
    }

    // 3. Finalize (genera hosted_invoice_url y total)
    $invoice = $stripe->finalizeInvoice($invoice['id']);

    // Verificación de seguridad: si el total es 0, hay un problema
    $totalFinal = ($invoice['amount_due'] ?? 0) / 100;
    if ($totalFinal <= 0) {
        try { $stripe->voidInvoice($invoice['id']); } catch (Exception $ex) {}
        jsonResponse(false, 'La factura se generó con total 0. Algo falló al asociar el importe.');
    }

    // 4. Enviar email (opcional)
    if ($enviar_email) {
        try {
            $stripe->sendInvoice($invoice['id']);
        } catch (Exception $e) {
            // El envío de email no es crítico; seguimos
        }
    }

    // 5. Guardar en BD (crea o actualiza: el webhook invoice.finalized puede haber
    //    llegado ya durante el finalize y no queremos una fila duplicada)
    $pago_id = StripeHelper::guardarInvoice($invoice, ['cliente_id' => $cliente_id]);
    if ($pago_id) {
        $pdo->prepare("UPDATE pagos SET descripcion = ? WHERE id = ?")->execute([$concepto, $pago_id]);
    }

    logActividad('pago_unico_creado', "Pago único $monto $moneda para cliente {$cliente['nombre']} - $concepto");

    jsonResponse(true,
        "Pago único creado por " . number_format($totalFinal, 2, ',', '.') . " " . strtoupper($moneda) . "."
        . ($huerfanosBorrados > 0 ? " (Se limpiaron $huerfanosBorrados línea(s) pendiente(s) de intentos anteriores.)" : ""),
        [
            'hosted_invoice_url' => $invoice['hosted_invoice_url'] ?? '',
            'invoice_id'         => $invoice['id'],
            'numero'             => $invoice['number'] ?? '',
            'enviado_email'      => $enviar_email
        ]
    );

} catch (Exception $e) {
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
