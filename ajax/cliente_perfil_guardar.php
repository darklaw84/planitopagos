<?php
/**
 * Guardar datos del perfil del cliente logueado
 */
require_once __DIR__ . '/../includes/auth.php';
requireLoginAjax();

if (!isCliente()) {
    jsonResponse(false, 'Acción no permitida.');
}

$cliente_id = $_SESSION['usuario_id'];

$nombre    = trim($_POST['nombre']    ?? '');
$email     = trim($_POST['email']     ?? '');
$telefono  = trim($_POST['telefono']  ?? '');
$cif_nif   = trim($_POST['cif_nif']   ?? '');
$direccion = trim($_POST['direccion'] ?? '');

// Validaciones
if ($nombre === '' || $email === '') {
    jsonResponse(false, 'El nombre y el email son obligatorios.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(false, 'El email no es válido.');
}

try {
    // Verificar que el email no esté duplicado en otro usuario
    $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE email = ? AND id != ?");
    $stmt->execute([$email, $cliente_id]);
    if ($stmt->fetch()) {
        jsonResponse(false, 'Ya existe otro usuario con ese email.');
    }

    // Actualizar datos
    $stmt = $pdo->prepare("UPDATE usuarios
                           SET nombre = ?, email = ?, telefono = ?, cif_nif = ?, direccion = ?
                           WHERE id = ?");
    $stmt->execute([$nombre, $email, $telefono, $cif_nif, $direccion, $cliente_id]);

    // Actualizar Customer en Stripe si existe
    $stmt = $pdo->prepare("SELECT stripe_customer_id FROM usuarios WHERE id = ?");
    $stmt->execute([$cliente_id]);
    $row = $stmt->fetch();

    if ($row && !empty($row['stripe_customer_id'])) {
        try {
            require_once __DIR__ . '/../stripe/stripe_helper.php';
            $stripe = new StripeHelper();
            $stripe->updateCustomer($row['stripe_customer_id'], [
                'name'    => $nombre,
                'email'   => $email,
                'phone'   => $telefono,
                'address' => ['line1' => $direccion]
            ]);
        } catch (Exception $e) {
            // Si falla Stripe, los datos ya quedaron actualizados en BD - continuar silenciosamente
        }
    }

    // Actualizar nombre en sesión
    $_SESSION['nombre'] = $nombre;
    $_SESSION['email'] = $email;

    logActividad('perfil_actualizado', "Cliente actualizó sus datos personales");

    jsonResponse(true, 'Datos actualizados correctamente.');

} catch (PDOException $e) {
    jsonResponse(false, 'Error al actualizar: ' . $e->getMessage());
}
