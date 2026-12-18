const API_USUARIOS_URL = 'api/usuarios.php';

const tablaUsuarios = document.getElementById('tabla-usuarios');
const modalUsuario = document.getElementById('modal-usuario');
const formUsuario = document.getElementById('form-usuario');
const modalTitulo = document.getElementById('modal-titulo');
const selectRol = document.getElementById('id_rol_usuario');
const hintRol = document.getElementById('hint-rol');
const selectEntrenador = document.getElementById('id_entrenador');
const inputClave = document.getElementById('clave');
const labelClave = document.getElementById('label-clave');
const hintClave = document.getElementById('hint-clave');

let catalogosCache = { roles: [], entrenadores: [] };
let autocompletadoEntrenador = null;

document.getElementById('btn-nuevo')?.addEventListener('click', () => abrirModal());
document.getElementById('btn-cerrar-modal').addEventListener('click', cerrarModal);
document.getElementById('btn-cancelar').addEventListener('click', cerrarModal);
formUsuario.addEventListener('submit', guardarUsuario);
selectEntrenador.addEventListener('change', autocompletarDatosDesdeEntrenador);

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;
    await cargarCatalogos();
    cargarUsuarios();
});

function claseBadgeRol(rolNombre) 
{
    if (rolNombre === 'Administrador') return 'badge-rol badge-rol-admin';
    if (rolNombre === 'Entrenador') return 'badge-rol badge-rol-entrenador';
    if (rolNombre === 'Asistente') return 'badge-rol badge-rol-asistente';
    return 'badge-rol';
}

async function manejarRespuestaAuth(res) 
{
    if (res.status === 401) 
    {
        window.location.replace('login.html');
        return true;
    }
    if (res.status === 403) 
    {
        alert('No tienes permisos para realizar esta operación.');
        return true;
    }
    return false;
}

async function cargarCatalogos() 
{
    try 
    {
        const res = await fetch(`${API_USUARIOS_URL}?catalogos=1`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('No se pudieron cargar los catálogos');
        catalogosCache = await res.json();
    } 
    catch (err) 
    {
        catalogosCache = { roles: [], entrenadores: [] };
    }
}

function poblarSelectRoles(idSeleccionado = '') 
{
    selectRol.innerHTML = '<option value="">Seleccione un rol...</option>';
    (catalogosCache.roles || []).forEach((rol) => {
        const opt = document.createElement('option');
        opt.value = String(rol.id_rol_usuario);
        opt.textContent = rol.nombre;
        if (String(rol.id_rol_usuario) === String(idSeleccionado)) 
        {
            opt.selected = true;
        }
        selectRol.appendChild(opt);
    });
}

function autocompletarDatosDesdeEntrenador() 
{
    const idUsuarioActual = document.getElementById('id_usuario').value;
    const idEntrenador = selectEntrenador.value ? Number(selectEntrenador.value) : null;
    if (idUsuarioActual) return;

    const inputNombre = document.getElementById('nombre');
    const inputApellido = document.getElementById('apellido');
    const inputEmail = document.getElementById('email');

    if (!idEntrenador) 
    {
        if (autocompletadoEntrenador) 
        {
            if (inputNombre.value.trim() === autocompletadoEntrenador.nombre) inputNombre.value = '';
            if (inputApellido.value.trim() === autocompletadoEntrenador.apellido) inputApellido.value = '';
            if (inputEmail.value.trim() === autocompletadoEntrenador.email) inputEmail.value = '';
            autocompletadoEntrenador = null;
        }
        return;
    }

    const entrenador = (catalogosCache.entrenadores || []).find(
        (ent) => Number(ent.id_entrenador) === idEntrenador
    );
    if (!entrenador) return;

    const nombreEnt = (entrenador.nombre || '').trim();
    const apellidoEnt = (entrenador.apellido || '').trim();
    const emailEnt = (entrenador.email_principal || '').trim();

    if (!inputNombre.value.trim() || inputNombre.value.trim() === (autocompletadoEntrenador?.nombre || '')) 
    {
        inputNombre.value = nombreEnt;
    }
    if (!inputApellido.value.trim() || inputApellido.value.trim() === (autocompletadoEntrenador?.apellido || '')) 
    {
        inputApellido.value = apellidoEnt;
    }
    if ((!inputEmail.value.trim() || inputEmail.value.trim() === (autocompletadoEntrenador?.email || '')) && emailEnt) 
    {
        inputEmail.value = emailEnt;
    }

    autocompletadoEntrenador = {
        nombre: nombreEnt,
        apellido: apellidoEnt,
        email: emailEnt,
    };
}

function poblarSelectEntrenadores(idEntrenadorActual = null, idUsuarioEditando = null) 
{
    selectEntrenador.innerHTML = '<option value="">Sin vinculación</option>';
    let disponibles = 0;

    (catalogosCache.entrenadores || []).forEach((ent) => {
        const vinculadoAOtro =
            ent.id_usuario_vinculado !== null &&
            ent.id_usuario_vinculado !== undefined &&
            Number(ent.id_usuario_vinculado) !== Number(idUsuarioEditando);

        if (vinculadoAOtro) return;

        disponibles += 1;
        const opt = document.createElement('option');
        opt.value = String(ent.id_entrenador);
        opt.textContent = `${ent.nombre} ${ent.apellido} (${ent.nacionalidad}-${ent.dni})`;
        if (idEntrenadorActual !== null && idEntrenadorActual !== undefined && Number(ent.id_entrenador) === Number(idEntrenadorActual)) 
        {
            opt.selected = true;
        }
        selectEntrenador.appendChild(opt);
    });

    const hintEntrenador = document.getElementById('hint-entrenador');
    if (hintEntrenador) 
    {
        hintEntrenador.textContent = disponibles > 0
            ? 'Opcional. Solo entrenadores disponibles.'
            : 'Opcional. No hay entrenadores disponibles sin vincular.';
    }
}

async function cargarUsuarios() 
{
    try 
    {
        const res = await fetch(API_USUARIOS_URL, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('Error al cargar usuarios');

        const data = await res.json();
        tablaUsuarios.innerHTML = '';

        if (!Array.isArray(data) || data.length === 0) 
        {
            tablaUsuarios.innerHTML = '<tr><td colspan="6" class="text-center">No hay usuarios activos.</td></tr>';
            return;
        }

        const idSesion = window.usuarioActual ? Number(window.usuarioActual.id_usuario) : 0;

        data.forEach((usr) => {
            const tr = document.createElement('tr');

            const tdUsuario = document.createElement('td');
            const strongUsr = document.createElement('strong');
            strongUsr.textContent = usr.usuario;
            tdUsuario.appendChild(strongUsr);

            const tdNombre = document.createElement('td');
            tdNombre.textContent = `${usr.nombre} ${usr.apellido}`;

            const tdEmail = document.createElement('td');
            tdEmail.textContent = usr.email;

            const tdRol = document.createElement('td');
            const spanRol = document.createElement('span');
            spanRol.className = claseBadgeRol(usr.rol_nombre);
            spanRol.textContent = usr.rol_nombre;
            tdRol.appendChild(spanRol);

            const tdEntrenador = document.createElement('td');
            if (usr.entrenador_nombre_completo) 
            {
                tdEntrenador.textContent = usr.entrenador_dni
                    ? `${usr.entrenador_nombre_completo} (${usr.entrenador_nacionalidad}-${usr.entrenador_dni})`
                    : usr.entrenador_nombre_completo;
            } 
            else 
            {
                const spanVacio = document.createElement('span');
                spanVacio.style.color = '#94a3b8';
                spanVacio.textContent = 'Sin vinculación';
                tdEntrenador.appendChild(spanVacio);
            }

            const tdAcciones = document.createElement('td');
            tdAcciones.className = 'text-center';

            const btnEditar = document.createElement('button');
            btnEditar.type = 'button';
            btnEditar.className = 'btn btn-sm btn-edit';
            btnEditar.dataset.permiso = 'usuarios:escribir';
            btnEditar.textContent = 'Editar';
            btnEditar.addEventListener('click', () => editarUsuario(usr.id_usuario));
            tdAcciones.appendChild(btnEditar);

            if (Number(usr.id_usuario) !== idSesion) 
            {
                const btnEliminar = document.createElement('button');
                btnEliminar.type = 'button';
                btnEliminar.className = 'btn btn-sm btn-delete';
                btnEliminar.dataset.permiso = 'usuarios:escribir';
                btnEliminar.textContent = 'Eliminar';
                btnEliminar.addEventListener('click', () => eliminarUsuario(usr.id_usuario));
                tdAcciones.appendChild(btnEliminar);
            }

            tr.appendChild(tdUsuario);
            tr.appendChild(tdNombre);
            tr.appendChild(tdEmail);
            tr.appendChild(tdRol);
            tr.appendChild(tdEntrenador);
            tr.appendChild(tdAcciones);

            tablaUsuarios.appendChild(tr);
        });

        if (typeof aplicarPermisosUI === 'function' && window.usuarioActual) 
        {
            aplicarPermisosUI(window.usuarioActual);
        }
    } 
    catch (err) 
    {
        tablaUsuarios.innerHTML = '<tr><td colspan="6" class="text-center" style="color:red">Error al cargar datos.</td></tr>';
    }
}

async function abrirModal(datos = null) 
{
    formUsuario.reset();
    autocompletadoEntrenador = null;
    await cargarCatalogos();

    if (datos) 
    {
        modalTitulo.textContent = 'Editar Usuario';
        document.getElementById('id_usuario').value = datos.id_usuario;
        document.getElementById('usuario').value = datos.usuario;
        document.getElementById('nombre').value = datos.nombre;
        document.getElementById('apellido').value = datos.apellido;
        document.getElementById('email').value = datos.email;

        poblarSelectRoles(datos.id_rol_usuario);
        poblarSelectEntrenadores(datos.id_entrenador, datos.id_usuario);

        const esUsuarioSesion = Boolean(
            window.usuarioActual && Number(datos.id_usuario) === Number(window.usuarioActual.id_usuario)
        );
        selectRol.disabled = esUsuarioSesion;
        if (hintRol) 
        {
            hintRol.textContent = esUsuarioSesion
                ? 'No puedes modificar tu propio rol en sesión. Solo otro administrador puede hacerlo.'
                : '';
            hintRol.hidden = !esUsuarioSesion;
        }

        inputClave.required = false;
        inputClave.value = '';
        inputClave.placeholder = 'Dejar en blanco para mantener actual';
        labelClave.textContent = 'Nueva Contraseña (opcional)';
        hintClave.textContent = 'Déjalo vacío si no deseas cambiar la contraseña.';
    } 
    else 
    {
        modalTitulo.textContent = 'Registrar Usuario';
        document.getElementById('id_usuario').value = '';

        poblarSelectRoles();
        poblarSelectEntrenadores();

        selectRol.disabled = false;
        if (hintRol) 
        {
            hintRol.textContent = '';
            hintRol.hidden = true;
        }

        inputClave.required = true;
        inputClave.value = '';
        inputClave.placeholder = 'Mínimo 6 caracteres';
        labelClave.textContent = 'Contraseña *';
        hintClave.textContent = 'Mínimo 6 caracteres.';
    }

    modalUsuario.classList.add('active');
}

function cerrarModal() 
{
    modalUsuario.classList.remove('active');
}

async function editarUsuario(id) 
{
    try 
    {
        const res = await fetch(`${API_USUARIOS_URL}?id=${id}`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        const data = await res.json();
        if (!res.ok) throw new Error(data.error || 'No se pudo obtener el usuario');
        abrirModal(data);
    } 
    catch (err) 
    {
        alert(err.message);
    }
}

async function guardarUsuario(e) 
{
    e.preventDefault();

    const id = document.getElementById('id_usuario').value;
    const metodo = id ? 'PUT' : 'POST';

    const payload = {
        id_usuario: id ? parseInt(id, 10) : null,
        usuario: document.getElementById('usuario').value.trim(),
        id_rol_usuario: parseInt(selectRol.value, 10) || 0,
        nombre: document.getElementById('nombre').value.trim(),
        apellido: document.getElementById('apellido').value.trim(),
        email: document.getElementById('email').value.trim(),
        id_entrenador: selectEntrenador.value ? parseInt(selectEntrenador.value, 10) : null,
        clave: inputClave.value,
    };

    try 
    {
        const res = await fetch(API_USUARIOS_URL, {
            method: metodo,
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'Ocurrió un error');

        cerrarModal();
        await cargarCatalogos();
        cargarUsuarios();

        // Si el administrador editó su propio usuario, refrescar datos mostrados en el header
        if (id && window.usuarioActual && Number(id) === Number(window.usuarioActual.id_usuario)) 
        {
            window.location.reload();
        }
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}

async function eliminarUsuario(id) 
{
    if (!confirm('¿Estás seguro de eliminar este usuario? (Esta acción aplicará borrado lógico)')) return;

    try 
    {
        const res = await fetch(`${API_USUARIOS_URL}?id=${id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'No se pudo eliminar');

        await cargarCatalogos();
        cargarUsuarios();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}
