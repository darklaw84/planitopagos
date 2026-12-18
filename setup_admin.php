<?php
/**
 * SCRIPT DE REPARACIÓN / SETUP INICIAL DEL ADMIN
 *
 * Úsalo si:
 *  - No puedes acceder con admin/admin123 al instalar por primera vez
 *  - Olvidaste la contraseña del administrador
 *  - Quieres cambiar la contraseña del admin sin usar la interfaz
 *
 * INSTRUCCIONES:
 *  1. Asegúrate de tener XAMPP corriendo (Apache + MySQL).
 *  2. Asegúrate de haber importado db/schema.sql.
 *  3. Visita en el navegador: http://localhost/sistema_pagos/setup_admin.php
 *  4. Verás un mensaje confirmando que la contraseña se ha restablecido.
 *  5. Inicia sesión con: admin / admin123
 *  6. ⚠️  BORRA este archivo después de usarlo (por seguridad).
 */

require_once __DIR__ . '/config/database.php';

$username    = 'admin';
$password    = 'admin123';   // Cambia aquí si quieres otra contraseña
$nombre      = 'Administrador';
$email       = 'admin@miempresa.com';

$hash = password_hash($password, PASSWORD_BCRYPT);

try {
    // ¿Existe ya el usuario admin?
    $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE username = ?");
    $stmt->execute([$username]);
    $existe = $stmt->fetch();

    if ($existe) {
        $stmt = $pdo->prepare("UPDATE usuarios SET password = ?, rol = 'admin', activo = 1 WHERE username = ?");
        $stmt->execute([$hash, $username]);
        $msg = "Contraseña del admin <strong>restablecida</strong> correctamente.";
    } else {
        $stmt = $pdo->prepare("INSERT INTO usuarios (username, password, nombre, email, rol, activo)
                               VALUES (?, ?, ?, ?, 'admin', 1)");
        $stmt->execute([$username, $hash, $nombre, $email]);
        $msg = "Usuario admin <strong>creado</strong> correctamente.";
    }

    // Verificar inmediatamente que el hash funciona
    $stmt = $pdo->prepare("SELECT password FROM usuarios WHERE username = ?");
    $stmt->execute([$username]);
    $row = $stmt->fetch();
    $verifica = password_verify($password, $row['password']) ? '✅ OK' : '❌ FALLO';

} catch (Exception $e) {
    die("<h2 style='color:red;font-family:Arial;'>Error: " . htmlspecialchars($e->getMessage()) . "</h2>"
       . "<p>Comprueba que la base de datos <code>gestion_pagos</code> está creada (importa <code>db/schema.sql</code>).</p>");
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Setup admin</title>
    <style>
        body { font-family: Arial; background: linear-gradient(135deg, #E0C3FC, #FFD6E0); min-height: 100vh; margin: 0; display: flex; align-items: center; justify-content: center; }
        .box { background: white; padding: 40px; border-radius: 16px; box-shadow: 0 10px 40px rgba(0,0,0,.1); max-width: 520px; }
        h1 { color: #7e57c2; margin-top: 0; }
        .ok { background: #C8F0D1; padding: 15px; border-radius: 8px; margin: 20px 0; }
        .credenciales { background: #f8f5fc; padding: 15px; border-radius: 8px; font-family: 'Courier New', monospace; }
        .warning { background: #fff3cd; padding: 15px; border-radius: 8px; margin-top: 20px; border-left: 4px solid #ffc107; }
        a.btn { display: inline-block; background: linear-gradient(135deg, #b39ddb, #7e57c2); color: white; padding: 12px 24px; border-radius: 8px; text-decoration: none; margin-top: 15px; }
    </style>
</head>
<body>
    <div class="box">
        <h1>🔧 Setup del administrador</h1>
        <div class="ok"><?php echo $msg; ?></div>

        <p>Verificación del hash: <strong><?php echo $verifica; ?></strong></p>

        <div class="credenciales">
            <strong>Usuario:</strong> <?php echo htmlspecialchars($username); ?><br>
            <strong>Contraseña:</strong> <?php echo htmlspecialchars($password); ?>
        </div>

        <a href="index.php" class="btn">→ Ir al login</a>

        <div class="warning">
            ⚠️ <strong>Importante:</strong> elimina este archivo (<code>setup_admin.php</code>) después de usarlo por motivos de seguridad.
        </div>
    </div>
</body>
</html>
