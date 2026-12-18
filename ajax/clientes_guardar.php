<?php
/**
 * AJAX: Guardar (crear o actualizar) cliente
 */
require_once '../includes/auth.php';
require_once '../stripe/stripe_helper.php';
requireAdminAjax();

$id        = intval($_POST['id'] ?? 0);
$username  = trim($_POST['username'] ?? '');
$password  = $_POST['password'] ?? '';
$nombre    = trim($_POST['nombre'] ?? '');
$email     = trim($_POST['email'] ?? '');
$telefono  = trim($_POST['telefono'] ?? '');
$cif_nif   = trim($_POST['cif_nif'] ?? '');
$direccion = trim($_POST['direccion'] ?? '');

if (empty($username) || empty($nombre) || empty($email)) {
    jsonResponse(false, 'Usuario, nombre y email son obligatorios');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(false, 'El email no es válido');
}

try {
    if ($id > 0) {
        // ACTUALIZAR
        $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE username = ? AND id != ?");
        $stmt->execute([$username, $id]);
        if ($stmt->fetch()) jsonResponse(false, 'El nombre de usuario ya existe');

        if (!empty($password)) {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $sql = "UPDATE usuarios SET username=?, password=?, nombre=?, email=?, telefono=?, cif_nif=?, direccion=? WHERE id=? AND rol='cliente'";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$username, $hash, $nombre, $email, $telefono, $cif_nif, $direccion, $id]);
        } else {
            $sql = "UPDATE usuarios SET username=?, nombre=?, email=?, telefono=?, cif_nif=?, direccion=? WHERE id=? AND rol='cliente'";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$username, $nombre, $email, $telefono, $cif_nif, $direccion, $id]);
        }

        // Mantener el Customer principal de Stripe con los mismos datos (no bloqueante)
        $customerPrincipal = StripeHelper::customerPrincipal($id);
        if ($customerPrincipal) {
            try {
                $stripe = new StripeHelper();
                $stripe->updateCustomer($customerPrincipal, ['name' => $nombre, 'email' => $email, 'phone' => $telefono]);
            } catch (Exception $e) { /* los datos locales ya están guardados */ }
        }

        logActividad('CLIENTE_EDITADO', "Cliente ID $id actualizado");
        jsonResponse(true, 'Cliente actualizado correctamente');

    } else {
        // CREAR
        if (empty($password)) jsonResponse(false, 'La contraseña es obligatoria para nuevos clientes');

        $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetch()) jsonResponse(false, 'El nombre de usuario ya existe');

        $hash = password_hash($password, PASSWORD_DEFAULT);

        $sql = "INSERT INTO usuarios (username, password, nombre, email, telefono, cif_nif, direccion, rol)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'cliente')";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$username, $hash, $nombre, $email, $telefono, $cif_nif, $direccion]);
        $nuevoId = (int)$pdo->lastInsertId();

        // Crear el Customer en Stripe y vincularlo como principal (si hay clave configurada).
        // Se guarda en cliente_stripe_customers, que es donde lo busca el webhook.
        $stripeCustomerId = null;
        try {
            $stripe = new StripeHelper();
            $stripeCustomerId = $stripe->asegurarCustomer([
                'id' => $nuevoId, 'nombre' => $nombre, 'email' => $email, 'telefono' => $telefono
            ]);
        } catch (Exception $e) {
            // Continuar sin Stripe - se creará al crear su primera suscripción o pago
        }

        logActividad('CLIENTE_CREADO', "Cliente $nombre creado (ID $nuevoId)");

        $msg = 'Cliente creado correctamente';
        if (!$stripeCustomerId) {
            $msg .= ' (sin vincular a Stripe - configura tu API Key)';
        }
        jsonResponse(true, $msg);
    }

} catch (Exception $e) {
    jsonResponse(false, 'Error: ' . $e->getMessage());
}
