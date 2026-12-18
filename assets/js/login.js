/**
 * Lógica del login - envío AJAX
 */
document.getElementById('loginForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    const errorBox = document.getElementById('loginError');
    errorBox.classList.add('d-none');

    fetch('ajax/login.php', {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            window.location.href = data.data.redirect;
        } else {
            errorBox.textContent = data.message;
            errorBox.classList.remove('d-none');
        }
    })
    .catch(err => {
        errorBox.textContent = 'Error de conexión: ' + err.message;
        errorBox.classList.remove('d-none');
    });
});
