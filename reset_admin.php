<?php
/**
 * ============================================================
 * RESETEAR LA CONTRASEÑA DEL ADMINISTRADOR
 * ============================================================
 *
 * Úsalo si has olvidado la contraseña del admin o no puedes entrar.
 *
 * CÓMO USARLO
 *   1. Sube este archivo a la raíz del sistema (junto a index.php).
 *   2. Visita en el navegador:
 *        https://tu-dominio/planitopagos/reset_admin.php
 *   3. Elige el usuario, escribe la nueva contraseña y pulsa Guardar.
 *   4. BORRA ESTE ARCHIVO del servidor cuando termines.
 *
 * SEGURIDAD
 *   Este archivo NO pide login (sería inútil si no puedes entrar).
 *   Por eso es imprescindible borrarlo después de usarlo. Mientras exista,
 *   cualquiera que conozca la URL podría cambiar la contraseña.
 *
 *   Como protección extra puedes poner una clave en CLAVE_ACCESO: si la
 *   rellenas, el formulario la pedirá antes de dejarte continuar.
 */

// Opcional: escribe aquí una clave y te la pedirá al entrar. Déjalo vacío para no usarla.
define('CLAVE_ACCESO', '');

require_once __DIR__ . '/config/database.php';

$mensaje = '';
$tipo    = '';
$hecho   = false;

// ---------- Comprobación de la clave de acceso ----------
$claveOk = (CLAVE_ACCESO === '');
if (!$claveOk && isset($_POST['clave_acceso'])) {
    $claveOk = hash_equals(CLAVE_ACCESO, $_POST['clave_acceso']);
    if (!$claveOk) {
        $mensaje = 'Clave de acceso incorrecta.';
        $tipo    = 'error';
    }
}

// ---------- Cargar usuarios administradores ----------
$admins = [];
try {
    $stmt = $pdo->query("SELECT id, username, nombre, email FROM usuarios WHERE rol = 'admin' ORDER BY id");
    $admins = $stmt->fetchAll();
} catch (Exception $e) {
    $mensaje = 'No se pudo conectar con la base de datos: ' . $e->getMessage()
             . ' — comprueba config/database.php y que MySQL esté arrancado.';
    $tipo    = 'error';
}

// ---------- Procesar el cambio ----------
if ($claveOk && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion']) && $_POST['accion'] === 'cambiar') {

    $usuario_id = (int)($_POST['usuario_id'] ?? 0);
    $password   = $_POST['password']   ?? '';
    $password2  = $_POST['password2']  ?? '';
    $crearNuevo = ($usuario_id === -1);

    if (strlen($password) < 6) {
        $mensaje = 'La contraseña debe tener al menos 6 caracteres.';
        $tipo    = 'error';
    } elseif ($password !== $password2) {
        $mensaje = 'Las dos contraseñas no coinciden.';
        $tipo    = 'error';
    } else {
        try {
            $hash = password_hash($password, PASSWORD_BCRYPT);

            if ($crearNuevo) {
                // Crear un administrador nuevo
                $nuevoUser = trim($_POST['nuevo_username'] ?? '');
                if ($nuevoUser === '') {
                    throw new Exception('Escribe un nombre de usuario para el nuevo administrador.');
                }

                $chk = $pdo->prepare("SELECT id FROM usuarios WHERE username = ?");
                $chk->execute([$nuevoUser]);
                if ($chk->fetch()) {
                    throw new Exception("El usuario «$nuevoUser» ya existe. Elígelo de la lista para cambiarle la contraseña.");
                }

                $ins = $pdo->prepare("INSERT INTO usuarios (username, password, nombre, email, rol, activo)
                                      VALUES (?, ?, 'Administrador', ?, 'admin', 1)");
                $ins->execute([$nuevoUser, $hash, $nuevoUser . '@local']);

                $mensaje = "Administrador «$nuevoUser» creado correctamente.";
                $usuarioFinal = $nuevoUser;

            } else {
                // Cambiar la contraseña de un admin existente
                $sel = $pdo->prepare("SELECT username FROM usuarios WHERE id = ? AND rol = 'admin'");
                $sel->execute([$usuario_id]);
                $u = $sel->fetch();
                if (!$u) throw new Exception('Usuario no encontrado.');

                $upd = $pdo->prepare("UPDATE usuarios SET password = ?, activo = 1 WHERE id = ?");
                $upd->execute([$hash, $usuario_id]);

                $mensaje = "Contraseña de «{$u['username']}» actualizada correctamente.";
                $usuarioFinal = $u['username'];
            }

            // Verificar que el hash funciona de verdad
            $ver = $pdo->prepare("SELECT password FROM usuarios WHERE username = ?");
            $ver->execute([$usuarioFinal]);
            $fila = $ver->fetch();
            $verificado = $fila && password_verify($password, $fila['password']);

            $tipo  = $verificado ? 'ok' : 'error';
            $hecho = $verificado;
            if (!$verificado) {
                $mensaje = 'La contraseña se guardó pero la verificación falló. Revisa que la columna `password` sea VARCHAR(255).';
            }

        } catch (Exception $e) {
            $mensaje = $e->getMessage();
            $tipo    = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Resetear contraseña de administrador</title>
<style>
    * { box-sizing: border-box; }
    body {
        font-family: system-ui, -apple-system, 'Segoe UI', Arial, sans-serif;
        background: linear-gradient(135deg, #E0C3FC, #FFD6E0);
        min-height: 100vh; margin: 0; padding: 30px;
        display: flex; align-items: center; justify-content: center;
    }
    .caja {
        background: white; padding: 36px; border-radius: 18px;
        box-shadow: 0 14px 44px rgba(0,0,0,.13);
        width: 100%; max-width: 520px;
    }
    h1 { color: #7e57c2; margin: 0 0 6px; font-size: 1.5rem; }
    .sub { color: #9b8aab; margin-bottom: 26px; font-size: .93rem; }
    label { display: block; font-weight: 600; color: #4a3268; margin: 16px 0 6px; font-size: .9rem; }
    input, select {
        width: 100%; padding: 12px 14px; border: 2px solid #ece6f5;
        border-radius: 10px; font-size: 1rem; background: #fdfbff;
    }
    input:focus, select:focus { outline: none; border-color: #b39ddb; background: white; }
    button {
        width: 100%; margin-top: 24px; padding: 14px;
        background: linear-gradient(135deg, #b39ddb, #7e57c2);
        color: white; border: none; border-radius: 10px;
        font-size: 1.02rem; font-weight: 600; cursor: pointer;
    }
    button:hover { filter: brightness(1.07); }
    .aviso { padding: 14px 16px; border-radius: 10px; margin-bottom: 20px; font-size: .92rem; line-height: 1.5; }
    .aviso.ok    { background: #C8F0D1; color: #245b36; }
    .aviso.error { background: #FFD6E0; color: #8c2440; }
    .peligro {
        margin-top: 26px; padding: 14px 16px; background: #fff6e0;
        border-left: 4px solid #ffb300; border-radius: 8px;
        font-size: .87rem; color: #6b5316; line-height: 1.55;
    }
    .enlace {
        display: inline-block; margin-top: 18px; padding: 12px 22px;
        background: linear-gradient(135deg, #b39ddb, #7e57c2);
        color: white; text-decoration: none; border-radius: 10px; font-weight: 600;
    }
    code { background: #f4eefc; padding: 2px 6px; border-radius: 4px; color: #6a3fa8; }
    .campo-nuevo { display: none; }
</style>
</head>
<body>
<div class="caja">

    <h1>🔑 Resetear contraseña de administrador</h1>
    <div class="sub">Herramienta de recuperación de acceso</div>

    <?php if ($mensaje): ?>
        <div class="aviso <?php echo $tipo; ?>"><?php echo htmlspecialchars($mensaje); ?></div>
    <?php endif; ?>

    <?php if ($hecho): ?>

        <p>Ya puedes entrar con la contraseña que acabas de elegir.</p>
        <a class="enlace" href="index.php">→ Ir al login</a>

        <div class="peligro">
            <strong>⚠️ Último paso importante</strong><br>
            Borra ahora el archivo <code>reset_admin.php</code> del servidor.
            Mientras siga ahí, cualquiera que conozca la dirección puede cambiar la contraseña.
        </div>

    <?php elseif (!$claveOk): ?>

        <form method="post">
            <label for="clave_acceso">Clave de acceso</label>
            <input type="password" id="clave_acceso" name="clave_acceso" required autofocus
                   placeholder="La que configuraste en CLAVE_ACCESO">
            <button type="submit">Continuar</button>
        </form>

    <?php else: ?>

        <form method="post" id="formReset">
            <input type="hidden" name="accion" value="cambiar">
            <?php if (CLAVE_ACCESO !== ''): ?>
                <input type="hidden" name="clave_acceso" value="<?php echo htmlspecialchars($_POST['clave_acceso'] ?? ''); ?>">
            <?php endif; ?>

            <label for="usuario_id">Administrador</label>
            <select name="usuario_id" id="usuario_id" required>
                <?php if (empty($admins)): ?>
                    <option value="-1" selected>➕ Crear un administrador nuevo</option>
                <?php else: ?>
                    <?php foreach ($admins as $a): ?>
                        <option value="<?php echo $a['id']; ?>">
                            <?php echo htmlspecialchars($a['username'] . ' — ' . $a['nombre']); ?>
                        </option>
                    <?php endforeach; ?>
                    <option value="-1">➕ Crear un administrador nuevo</option>
                <?php endif; ?>
            </select>

            <div class="campo-nuevo" id="campoNuevo">
                <label for="nuevo_username">Nombre de usuario nuevo</label>
                <input type="text" id="nuevo_username" name="nuevo_username" placeholder="admin">
            </div>

            <label for="password">Nueva contraseña</label>
            <input type="password" id="password" name="password" required minlength="6"
                   placeholder="Mínimo 6 caracteres">

            <label for="password2">Repite la contraseña</label>
            <input type="password" id="password2" name="password2" required minlength="6">

            <button type="submit">Guardar contraseña</button>
        </form>

        <div class="peligro">
            <strong>Recuerda:</strong> este archivo no pide iniciar sesión, porque está pensado
            para cuando no puedes entrar. <strong>Bórralo del servidor en cuanto termines.</strong>
        </div>

    <?php endif; ?>

</div>

<script>
const sel = document.getElementById('usuario_id');
if (sel) {
    const campo = document.getElementById('campoNuevo');
    const input = document.getElementById('nuevo_username');
    const toggle = () => {
        const nuevo = sel.value === '-1';
        campo.style.display = nuevo ? 'block' : 'none';
        input.required = nuevo;
    };
    sel.addEventListener('change', toggle);
    toggle();
}
</script>
</body>
</html>
