<?php
/**
 * Pie compartido - Scripts JS
 * $base_path -> ruta relativa hacia la raíz
 */
$base_path = $base_path ?? './';
?>

<!-- jQuery (necesario para DataTables) -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script>
    // Token CSRF también para jQuery, pero SOLO en peticiones que modifican datos
    // y van a este mismo servidor (si se añadiera a las del CDN, el navegador las bloquea por CORS).
    $.ajaxPrefilter(function (opciones, original, jqXHR) {
        var metodo = (opciones.type || 'GET').toUpperCase();
        if (!opciones.crossDomain && metodo !== 'GET' && metodo !== 'HEAD') {
            jqXHR.setRequestHeader('X-CSRF-Token', window.CSRF_TOKEN || '');
        }
    });
</script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

<!-- DataTables -->
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>

<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

</body>
</html>
