<?php
/**
 * Restablecer la contraseña de un usuario (por ejemplo, el administrador).
 *
 * Sustituye a reset_admin.php / setup_admin.php, que se podían abrir desde el
 * navegador SIN login y permitían a cualquiera cambiar la contraseña del admin.
 * Este script SOLO funciona desde la línea de comandos del servidor:
 *
 *   php tools/reset_admin.php                → lista los administradores
 *   php tools/reset_admin.php admin          → pide la nueva contraseña
 *   php tools/reset_admin.php admin --crear  → crea el usuario admin si no existe
 *
 * En XAMPP (Windows):  C:\xampp3\php\php.exe tools\reset_admin.php admin
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';

$usuario = $argv[1] ?? '';
$crear   = in_array('--crear', $argv, true);

if ($usuario === '') {
    echo "Administradores:\n";
    foreach ($pdo->query("SELECT id, username, nombre, email FROM usuarios WHERE rol='admin' ORDER BY id") as $a) {
        echo "  [{$a['id']}] {$a['username']} — {$a['nombre']} <{$a['email']}>\n";
    }
    echo "\nUso: php tools/reset_admin.php <usuario> [--crear]\n";
    exit(0);
}

$st = $pdo->prepare("SELECT id, rol FROM usuarios WHERE username = ?");
$st->execute([$usuario]);
$fila = $st->fetch();
if (!$fila && !$crear) {
    fwrite(STDERR, "No existe el usuario '$usuario'. Usa --crear para crearlo como administrador.\n");
    exit(1);
}

/** Lee una línea sin mostrarla en pantalla cuando es posible (Linux/Mac). */
function leerOculto($pregunta) {
    echo $pregunta;
    if (DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN)) {
        system('stty -echo');
        $v = trim((string)fgets(STDIN));
        system('stty echo');
        echo "\n";
        return $v;
    }
    return trim((string)fgets(STDIN));
}

$pass1 = leerOculto("Nueva contraseña para '$usuario' (mínimo 10 caracteres): ");
$pass2 = leerOculto("Repítela: ");
if ($pass1 !== $pass2) { fwrite(STDERR, "Las contraseñas no coinciden.\n"); exit(1); }
if (strlen($pass1) < 10) { fwrite(STDERR, "La contraseña debe tener al menos 10 caracteres.\n"); exit(1); }

$hash = password_hash($pass1, PASSWORD_DEFAULT);
if ($fila) {
    $pdo->prepare("UPDATE usuarios SET password = ?, activo = 1 WHERE id = ?")->execute([$hash, $fila['id']]);
    echo "Contraseña de '$usuario' actualizada.\n";
} else {
    $pdo->prepare("INSERT INTO usuarios (username, password, nombre, email, rol, activo) VALUES (?, ?, 'Administrador', 'admin@localhost', 'admin', 1)")
        ->execute([$usuario, $hash]);
    echo "Administrador '$usuario' creado.\n";
}
// Desbloquear posibles intentos fallidos de login acumulados
$pdo->exec("DELETE FROM log_actividad WHERE accion = 'LOGIN_FALLIDO'");
