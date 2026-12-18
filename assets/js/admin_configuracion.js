/**
 * Configuración: Stripe + empresa
 */
function enviarFormulario(formId, url, mensajeExito) {
    document.getElementById(formId).addEventListener('submit', function(e) {
        e.preventDefault();
        fetch(url, { method: 'POST', body: new FormData(this) })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    Swal.fire({ icon: 'success', title: mensajeExito, text: res.message, timer: 2000, showConfirmButton: false });
                } else {
                    Swal.fire('Error', res.message, 'error');
                }
            });
    });
}

enviarFormulario('formStripe',  '../ajax/configuracion_guardar.php', '¡Stripe guardado!');
enviarFormulario('formEmpresa', '../ajax/configuracion_guardar.php', '¡Empresa guardada!');

function probarStripe() {
    Swal.fire({ title: 'Probando conexión...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    fetch('../ajax/stripe_test.php')
        .then(r => r.json())
        .then(res => {
            Swal.close();
            if (res.success) {
                Swal.fire('¡Conectado!', 'La conexión con Stripe funciona correctamente.', 'success');
            } else {
                Swal.fire('Sin conexión', res.message, 'error');
            }
        });
}
