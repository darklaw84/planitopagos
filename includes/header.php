<?php
/**
 * Cabecera compartida - Incluye Bootstrap, DataTables, FontAwesome y CSS propio
 *
 * Variables esperadas:
 *  $page_title  -> título de la pestaña
 *  $base_path   -> ruta relativa hacia la raíz (ej. "../")
 */
require_once __DIR__ . '/app_funciones.php';
$base_path = $base_path ?? './';
$page_title = $page_title ?? APP_NAME;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?> | <?php echo APP_NAME; ?></title>
    <meta name="csrf-token" content="<?php echo htmlspecialchars(csrfToken()); ?>">
    <script>
    /* Protección CSRF: añade el token de la sesión a toda petición que no sea GET
       hacia este mismo servidor (fetch y jQuery). No hace falta tocar cada script. */
    (function () {
        var token = document.querySelector('meta[name="csrf-token"]').content;
        window.CSRF_TOKEN = token;
        var fetchOriginal = window.fetch.bind(window);
        window.fetch = function (recurso, opciones) {
            opciones = opciones || {};
            var metodo = (opciones.method || (recurso && recurso.method) || 'GET').toUpperCase();
            var url = new URL(typeof recurso === 'string' ? recurso : recurso.url, window.location.href);
            if (metodo !== 'GET' && metodo !== 'HEAD' && url.origin === window.location.origin) {
                var cabeceras = new Headers(opciones.headers || (typeof recurso !== 'string' ? recurso.headers : undefined) || {});
                cabeceras.set('X-CSRF-Token', token);
                opciones.headers = cabeceras;
            }
            return fetchOriginal(recurso, opciones);
        };
    })();
    </script>

    <!-- Bootstrap 5 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">

    <!-- FontAwesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.bootstrap5.min.css">

    <!-- SweetAlert2 (para alertas bonitas) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

    <!-- CSS Propio -->
    <link rel="stylesheet" href="<?php echo $base_path; ?>assets/css/styles.css?v=<?php echo @filemtime(__DIR__ . '/../assets/css/styles.css'); ?>">
</head>
<body>
