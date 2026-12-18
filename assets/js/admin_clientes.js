/**
 * Gestión de clientes - DataTables + AJAX
 */
let tablaClientes;

$(document).ready(function() {
    tablaClientes = $('#tablaClientes').DataTable({
        ajax: {
            url: '../ajax/clientes_listar.php',
            dataSrc: 'data'
        },
        columns: [
            { data: 'id', width: '60px' },
            { data: 'username' },
            {
                data: 'nombre',
                render: function(d, t, r) {
                    return `<a href="cliente_detalle.php?id=${r.id}" class="text-decoration-none" style="color:#7e57c2;font-weight:600;">${d}</a>`;
                }
            },
            { data: 'email' },
            { data: 'telefono', defaultContent: '—' },
            { data: 'num_suscripciones', className: 'text-center' },
            {
                data: 'activo',
                render: function(d) {
                    return d == 1
                        ? '<span class="badge-estado badge-activa">Activo</span>'
                        : '<span class="badge-estado badge-inactivo">Inactivo</span>';
                }
            },
            {
                data: 'id',
                orderable: false,
                render: function(id, type, row) {
                    return `
                        <a href="cliente_detalle.php?id=${id}" class="btn btn-icon btn-primary-custom" title="Ver detalle del cliente">
                            <i class="fas fa-eye"></i>
                        </a>
                        <button class="btn btn-icon btn-info-custom" title="Editar" onclick="editarCliente(${id})">
                            <i class="fas fa-edit"></i>
                        </button>
                        <button class="btn btn-icon btn-warning-custom" title="Reset password" onclick="resetPassword(${id}, '${row.nombre}')">
                            <i class="fas fa-key"></i>
                        </button>
                        <button class="btn btn-icon btn-danger-custom" title="Eliminar" onclick="eliminarCliente(${id}, '${row.nombre}')">
                            <i class="fas fa-trash"></i>
                        </button>
                    `;
                }
            }
        ],
        language: {
            url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json'
        },
        order: [[0, 'desc']],
        responsive: true
    });
});

function abrirModalCliente() {
    $('#formCliente')[0].reset();
    $('#cliente_id').val('');
    $('#modalClienteTitulo').text('Nuevo Cliente');
    $('#modalCliente').modal('show');
}

function editarCliente(id) {
    fetch('../ajax/clientes_obtener.php?id=' + id)
        .then(r => r.json())
        .then(res => {
            if (!res.success) { Swal.fire('Error', res.message, 'error'); return; }
            const c = res.data;
            $('#cliente_id').val(c.id);
            $('[name=username]').val(c.username);
            $('[name=password]').val('');
            $('[name=nombre]').val(c.nombre);
            $('[name=email]').val(c.email);
            $('[name=telefono]').val(c.telefono || '');
            $('[name=cif_nif]').val(c.cif_nif || '');
            $('[name=direccion]').val(c.direccion || '');
            $('#modalClienteTitulo').text('Editar Cliente');
            $('#modalCliente').modal('show');
        });
}

$('#formCliente').on('submit', function(e) {
    e.preventDefault();
    const formData = new FormData(this);

    fetch('../ajax/clientes_guardar.php', { method: 'POST', body: formData })
        .then(r => r.json())
        .then(res => {
            if (res.success) {
                $('#modalCliente').modal('hide');
                tablaClientes.ajax.reload();
                Swal.fire({ icon: 'success', title: '¡Listo!', text: res.message, timer: 2000, showConfirmButton: false });
            } else {
                Swal.fire('Error', res.message, 'error');
            }
        });
});

function eliminarCliente(id, nombre) {
    Swal.fire({
        title: '¿Eliminar cliente?',
        text: `Se eliminará a "${nombre}" y todas sus suscripciones/pagos asociados.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#FF7E94'
    }).then(r => {
        if (r.isConfirmed) {
            fetch('../ajax/clientes_eliminar.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'id=' + id
            })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    tablaClientes.ajax.reload();
                    Swal.fire('Eliminado', res.message, 'success');
                } else {
                    Swal.fire('Error', res.message, 'error');
                }
            });
        }
    });
}

function resetPassword(id, nombre) {
    Swal.fire({
        title: 'Nueva contraseña para ' + nombre,
        input: 'text',
        inputPlaceholder: 'Introduce la nueva contraseña',
        showCancelButton: true,
        confirmButtonText: 'Cambiar',
        cancelButtonText: 'Cancelar',
        confirmButtonColor: '#B399E8',
        inputValidator: v => !v && 'Debes introducir una contraseña'
    }).then(r => {
        if (r.isConfirmed) {
            const fd = new FormData();
            fd.append('id', id);
            fd.append('password', r.value);
            fetch('../ajax/clientes_reset_password.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        Swal.fire('¡Listo!', res.message, 'success');
                    } else {
                        Swal.fire('Error', res.message, 'error');
                    }
                });
        }
    });
}
