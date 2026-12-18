const API_ROLES_URL = 'api/roles.php';

// Elementos del DOM
const tablaRoles = document.getElementById('tabla-roles');
const modalRol = document.getElementById('modal-rol');
const formRol = document.getElementById('form-rol');
const modalTitulo = document.getElementById('modal-titulo');
const inputNombre = document.getElementById('nombre');
const inputDescripcion = document.getElementById('descripcion');
const grupoAccesoTotal = document.getElementById('grupo-acceso-total');
const checkAccesoTotal = document.getElementById('acceso_total');
const listaModulosPermisos = document.getElementById('lista-modulos-permisos');
const hintPermisos = document.getElementById('hint-permisos');
const btnTodosLeer = document.getElementById('btn-todos-leer');
const btnTodosEscribir = document.getElementById('btn-todos-escribir');
const btnLimpiarPermisos = document.getElementById('btn-limpiar-permisos');

let modulosCatalogo = [];

// Event Listeners
document.getElementById('btn-nuevo')?.addEventListener('click', () => abrirModal());
document.getElementById('btn-cerrar-modal').addEventListener('click', cerrarModal);
document.getElementById('btn-cancelar').addEventListener('click', cerrarModal);
formRol.addEventListener('submit', guardarRol);
checkAccesoTotal.addEventListener('change', actualizarEstadoMatrizPermisos);
btnTodosLeer.addEventListener('click', () => aplicarPresetPermisos('leer'));
btnTodosEscribir.addEventListener('click', () => aplicarPresetPermisos('escribir'));
btnLimpiarPermisos.addEventListener('click', () => aplicarPresetPermisos('ninguno'));

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;

    if (!usuario.acceso_total && grupoAccesoTotal) 
    {
        grupoAccesoTotal.hidden = true;
    }

    await cargarModulosCatalogo();
    cargarRoles();
});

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

function crearCeldaMuted(texto) 
{
    const span = document.createElement('span');
    span.style.color = '#94a3b8';
    span.textContent = texto;
    return span;
}

function claseBadgeRol(rol) 
{
    if (rol.acceso_total || rol.nombre === 'Administrador') return 'badge-rol badge-rol-admin';
    if (rol.nombre === 'Entrenador') return 'badge-rol badge-rol-entrenador';
    if (rol.nombre === 'Asistente') return 'badge-rol badge-rol-asistente';
    return 'badge-rol';
}

async function cargarModulosCatalogo() 
{
    try 
    {
        const res = await fetch(`${API_ROLES_URL}?catalogos=1`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('No se pudieron cargar los módulos');
        const data = await res.json();
        modulosCatalogo = Array.isArray(data.modulos) ? data.modulos : [];
    } 
    catch (err) 
    {
        modulosCatalogo = [];
    }
}

function renderizarMatrizPermisos(permisosActuales = []) 
{
    listaModulosPermisos.innerHTML = '';

    if (modulosCatalogo.length === 0) 
    {
        const vacio = document.createElement('div');
        vacio.className = 'permisos-row';
        vacio.appendChild(crearCeldaMuted('No hay módulos activos configurados.'));
        listaModulosPermisos.appendChild(vacio);
        return;
    }

    const mapaPermisos = {};
    permisosActuales.forEach((p) => {
        mapaPermisos[Number(p.id_modulo)] = Boolean(p.puede_escribir);
    });

    modulosCatalogo.forEach((mod) => {
        const idMod = Number(mod.id_modulo);
        const tieneAcceso = Object.prototype.hasOwnProperty.call(mapaPermisos, idMod);
        const puedeEscribir = tieneAcceso && mapaPermisos[idMod];

        const fila = document.createElement('div');
        fila.className = 'permisos-row';
        fila.dataset.idModulo = String(idMod);

        const info = document.createElement('div');
        info.className = 'permisos-info';

        const titulo = document.createElement('strong');
        titulo.textContent = mod.nombre;
        info.appendChild(titulo);

        if (mod.descripcion) 
        {
            const desc = document.createElement('small');
            desc.textContent = mod.descripcion;
            info.appendChild(desc);
        }

        const checks = document.createElement('div');
        checks.className = 'permisos-checks';

        const labelLeer = document.createElement('label');
        const chkLeer = document.createElement('input');
        chkLeer.type = 'checkbox';
        chkLeer.className = 'perm-leer';
        chkLeer.checked = tieneAcceso;
        labelLeer.appendChild(chkLeer);
        labelLeer.appendChild(document.createTextNode(' Consultar'));

        const labelEscribir = document.createElement('label');
        const chkEscribir = document.createElement('input');
        chkEscribir.type = 'checkbox';
        chkEscribir.className = 'perm-escribir';
        chkEscribir.checked = puedeEscribir;
        labelEscribir.appendChild(chkEscribir);
        labelEscribir.appendChild(document.createTextNode(' Gestionar'));

        // Sincronizar ambos checks: Gestionar implica Consultar; quitar Consultar quita Gestionar
        chkEscribir.addEventListener('change', () => {
            if (chkEscribir.checked) 
            {
                chkLeer.checked = true;
            }
        });
        chkLeer.addEventListener('change', () => {
            if (!chkLeer.checked) 
            {
                chkEscribir.checked = false;
            }
        });

        checks.appendChild(labelLeer);
        checks.appendChild(labelEscribir);

        fila.appendChild(info);
        fila.appendChild(checks);
        listaModulosPermisos.appendChild(fila);
    });

    actualizarEstadoMatrizPermisos();
}

function actualizarEstadoMatrizPermisos() 
{
    const esTotal = checkAccesoTotal.checked;
    listaModulosPermisos.classList.toggle('disabled', esTotal);
    btnTodosLeer.disabled = esTotal;
    btnTodosEscribir.disabled = esTotal;
    btnLimpiarPermisos.disabled = esTotal;

    listaModulosPermisos.querySelectorAll('input[type="checkbox"]').forEach((chk) => {
        chk.disabled = esTotal;
    });

    hintPermisos.textContent = esTotal
        ? 'Este rol tiene acceso total (consulta y gestión) sobre todos los módulos del sistema.'
        : 'Marca "Consultar" para ver el módulo y "Gestionar" para crear, editar y eliminar.';
}

function aplicarPresetPermisos(modo) 
{
    if (checkAccesoTotal.checked) return;

    listaModulosPermisos.querySelectorAll('.permisos-row').forEach((fila) => {
        const chkLeer = fila.querySelector('.perm-leer');
        const chkEscribir = fila.querySelector('.perm-escribir');
        if (!chkLeer || !chkEscribir) return;

        if (modo === 'leer') 
        {
            chkLeer.checked = true;
            chkEscribir.checked = false;
        } 
        else if (modo === 'escribir') 
        {
            chkLeer.checked = true;
            chkEscribir.checked = true;
        } 
        else 
        {
            chkLeer.checked = false;
            chkEscribir.checked = false;
        }
    });
}

// Cargar listado general
async function cargarRoles() 
{
    try 
    {
        const res = await fetch(API_ROLES_URL, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('Error al cargar roles');

        const data = await res.json();
        tablaRoles.innerHTML = '';

        if (!Array.isArray(data) || data.length === 0) 
        {
            tablaRoles.innerHTML = '<tr><td colspan="5" class="text-center">No hay roles activos.</td></tr>';
            return;
        }

        const idRolSesion = window.usuarioActual ? Number(window.usuarioActual.id_rol_usuario) : 0;
        const sesionAccesoTotal = Boolean(window.usuarioActual && window.usuarioActual.acceso_total);

        data.forEach((rol) => {
            const tr = document.createElement('tr');

            const tdNombre = document.createElement('td');
            const badgeRol = document.createElement('span');
            badgeRol.className = claseBadgeRol(rol);
            badgeRol.textContent = rol.nombre;
            tdNombre.appendChild(badgeRol);

            const tdDesc = document.createElement('td');
            if (rol.descripcion) 
            {
                tdDesc.textContent = rol.descripcion;
            } 
            else 
            {
                tdDesc.appendChild(crearCeldaMuted('Sin descripción'));
            }

            const tdModulos = document.createElement('td');
            if (rol.acceso_total) 
            {
                const spanTotal = document.createElement('span');
                spanTotal.className = 'perm-tag perm-tag-total';
                spanTotal.textContent = 'Acceso total a todos los módulos';
                tdModulos.appendChild(spanTotal);
            } 
            else if (Array.isArray(rol.permisos) && rol.permisos.length > 0) 
            {
                const contTags = document.createElement('div');
                contTags.className = 'permisos-tags';
                rol.permisos.forEach((p) => {
                    const tag = document.createElement('span');
                    tag.className = p.puede_escribir
                        ? 'perm-tag perm-tag-write'
                        : 'perm-tag perm-tag-read';
                    tag.textContent = `${p.nombre} (${p.puede_escribir ? 'Gestión' : 'Consulta'})`;
                    contTags.appendChild(tag);
                });
                tdModulos.appendChild(contTags);
            } 
            else 
            {
                tdModulos.appendChild(crearCeldaMuted('Sin módulos asignados'));
            }

            const tdUsuarios = document.createElement('td');
            tdUsuarios.className = 'text-center';
            const badgeUsr = document.createElement('span');
            badgeUsr.className = rol.total_usuarios > 0
                ? 'badge-estado badge-estado-activo'
                : 'badge-estado badge-estado-inactivo';
            badgeUsr.textContent = String(rol.total_usuarios);
            tdUsuarios.appendChild(badgeUsr);

            const tdAcciones = document.createElement('td');
            tdAcciones.className = 'text-center';

            const puedeTocarRol = !rol.acceso_total || sesionAccesoTotal;

            if (puedeTocarRol) 
            {
                const btnEditar = document.createElement('button');
                btnEditar.type = 'button';
                btnEditar.className = 'btn btn-sm btn-edit';
                btnEditar.dataset.permiso = 'roles_usuario:escribir';
                btnEditar.textContent = 'Editar';
                btnEditar.addEventListener('click', () => editarRol(rol.id_rol_usuario));
                tdAcciones.appendChild(btnEditar);

                if (Number(rol.id_rol_usuario) !== idRolSesion) 
                {
                    const btnEliminar = document.createElement('button');
                    btnEliminar.type = 'button';
                    btnEliminar.className = 'btn btn-sm btn-delete';
                    btnEliminar.dataset.permiso = 'roles_usuario:escribir';
                    btnEliminar.textContent = 'Eliminar';
                    btnEliminar.addEventListener('click', () => eliminarRol(rol.id_rol_usuario));
                    tdAcciones.appendChild(btnEliminar);
                }
            }

            tr.appendChild(tdNombre);
            tr.appendChild(tdDesc);
            tr.appendChild(tdModulos);
            tr.appendChild(tdUsuarios);
            tr.appendChild(tdAcciones);

            tablaRoles.appendChild(tr);
        });

        if (typeof aplicarPermisosUI === 'function' && window.usuarioActual) 
        {
            aplicarPermisosUI(window.usuarioActual);
        }
    } 
    catch (err) 
    {
        tablaRoles.innerHTML = '<tr><td colspan="5" class="text-center" style="color:red">Error al cargar datos.</td></tr>';
    }
}

// Abrir Modal para Crear o Editar
async function abrirModal(datos = null) 
{
    formRol.reset();
    if (modulosCatalogo.length === 0) 
    {
        await cargarModulosCatalogo();
    }

    const sesionAccesoTotal = Boolean(window.usuarioActual && window.usuarioActual.acceso_total);
    if (grupoAccesoTotal) 
    {
        grupoAccesoTotal.hidden = !sesionAccesoTotal;
    }

    if (datos) 
    {
        modalTitulo.textContent = 'Editar Rol';
        document.getElementById('id_rol_usuario').value = datos.id_rol_usuario;
        inputNombre.value = datos.nombre || '';
        inputDescripcion.value = datos.descripcion || '';
        checkAccesoTotal.checked = Boolean(datos.acceso_total);
        renderizarMatrizPermisos(datos.permisos || []);
    } 
    else 
    {
        modalTitulo.textContent = 'Registrar Rol';
        document.getElementById('id_rol_usuario').value = '';
        checkAccesoTotal.checked = false;
        renderizarMatrizPermisos([]);
    }

    modalRol.classList.add('active');
}

function cerrarModal() 
{
    modalRol.classList.remove('active');
}

// Cargar y abrir formulario en modo edición
async function editarRol(id) 
{
    try 
    {
        const res = await fetch(`${API_ROLES_URL}?id=${id}`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;

        const data = await res.json();
        if (!res.ok) throw new Error(data.error || 'No se pudo obtener el rol');

        await abrirModal(data);
    } 
    catch (err) 
    {
        alert(err.message);
    }
}

// Guardar (POST o PUT)
async function guardarRol(e) 
{
    e.preventDefault();

    const id = document.getElementById('id_rol_usuario').value;
    const metodo = id ? 'PUT' : 'POST';
    const accesoTotal = Boolean(window.usuarioActual?.acceso_total && checkAccesoTotal.checked);

    const permisos = [];
    if (!accesoTotal) 
    {
        listaModulosPermisos.querySelectorAll('.permisos-row').forEach((fila) => {
            const idMod = parseInt(fila.dataset.idModulo, 10) || 0;
            const chkLeer = fila.querySelector('.perm-leer');
            const chkEscribir = fila.querySelector('.perm-escribir');
            if (idMod > 0 && chkLeer && chkLeer.checked) 
            {
                permisos.push({
                    id_modulo: idMod,
                    puede_escribir: Boolean(chkEscribir && chkEscribir.checked),
                });
            }
        });
    }

    const payload = {
        id_rol_usuario: id ? parseInt(id, 10) : null,
        nombre: inputNombre.value.trim(),
        descripcion: inputDescripcion.value.trim(),
        acceso_total: accesoTotal,
        permisos,
    };

    try 
    {
        const res = await fetch(API_ROLES_URL, {
            method: metodo,
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'Ocurrió un error');

        cerrarModal();
        cargarRoles();

        if (resultado.sesion_actualizada) 
        {
            window.location.reload();
        }
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}

// Borrado Lógico (DELETE)
async function eliminarRol(id) 
{
    if (!confirm('¿Estás seguro de eliminar este rol? (Esta acción aplicará borrado lógico)')) return;

    try 
    {
        const res = await fetch(`${API_ROLES_URL}?id=${id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'No se pudo eliminar');

        cargarRoles();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}
