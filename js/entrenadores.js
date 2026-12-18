const API_ENTRENADORES_URL = 'api/entrenadores.php';

// Elementos del DOM
const tablaEntrenadores = document.getElementById('tabla-entrenadores');
const modal = document.getElementById('modal-entrenador');
const formEntrenador = document.getElementById('form-entrenador');
const modalTitulo = document.getElementById('modal-titulo');
const listaTelefonos = document.getElementById('lista-telefonos');
const listaEmails = document.getElementById('lista-emails');

let usuariosCache = [];
let autocompletadoUsuario = null;

function obtenerSelectUsuario() 
{
    return document.getElementById('id_usuario_vinculado');
}

// Event Listeners
document.getElementById('btn-nuevo')?.addEventListener('click', () => abrirModal());
document.getElementById('btn-cerrar-modal').addEventListener('click', cerrarModal);
document.getElementById('btn-cancelar').addEventListener('click', cerrarModal);
document.getElementById('btn-add-tel').addEventListener('click', () => agregarFilaTelefono());
document.getElementById('btn-add-eml').addEventListener('click', () => agregarFilaEmail());
obtenerSelectUsuario()?.addEventListener('change', autocompletarDatosDesdeUsuario);
formEntrenador.addEventListener('submit', guardarEntrenador);

// Restringir a solo dígitos los campos marcados con .solo-digitos (cédula, código de área y número)
formEntrenador.addEventListener('input', (e) => {
    if (e.target.classList.contains('solo-digitos')) 
    {
        e.target.value = e.target.value.replace(/\D/g, '');
    }
});

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;
    await cargarCatalogos();
    cargarEntrenadores();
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

// Formateo de cédula: ('V', '20123456') => 'V-20.123.456'
function formatearCedula(nacionalidad, dni) 
{
    if (!dni) return '';
    const conPuntos = String(dni).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return `${nacionalidad}-${conPuntos}`;
}

// Formateo de teléfono: ('0414', '1234567') => '0414-123.45.67'
function formatearTelefono(codigo, numero) 
{
    if (!numero) return '';
    const n = String(numero);
    return `${codigo}-${n.slice(0, 3)}.${n.slice(3, 5)}.${n.slice(5)}`;
}

// Formateo de fecha ISO: '2026-11-28' => '28/11/2026'
function formatearFecha(fechaIso) 
{
    if (!fechaIso || !String(fechaIso).includes('-')) return '-';
    const [anio, mes, dia] = String(fechaIso).split('-');
    if (!anio || !mes || !dia) return fechaIso;
    return `${dia}/${mes}/${anio}`;
}

function crearCeldaMuted(texto) 
{
    const span = document.createElement('span');
    span.style.color = '#94a3b8';
    span.textContent = texto;
    return span;
}

async function cargarCatalogos() 
{
    const puedeGestionarUsuarios = typeof tienePermiso === 'function' && tienePermiso('usuarios', true);
    if (!window.usuarioActual || !puedeGestionarUsuarios || !obtenerSelectUsuario()) 
    {
        usuariosCache = [];
        return;
    }

    try 
    {
        const res = await fetch(`${API_ENTRENADORES_URL}?catalogos=1`, { credentials: 'same-origin' });
        if (res.status === 401) 
        {
            window.location.replace('login.html');
            return;
        }
        if (!res.ok) throw new Error('No se pudieron cargar los catálogos');
        const data = await res.json();
        usuariosCache = Array.isArray(data.usuarios) ? data.usuarios : [];
    } 
    catch (err) 
    {
        usuariosCache = [];
    }
}

function poblarSelectUsuarios(idUsuarioActual = null, idEntrenadorEditando = null) 
{
    const selectUsuario = obtenerSelectUsuario();
    if (!selectUsuario) return;

    selectUsuario.innerHTML = '<option value="">Sin vinculación</option>';
    let disponibles = 0;

    usuariosCache.forEach((usr) => {
        const vinculadoAOtro =
            usr.id_entrenador !== null &&
            usr.id_entrenador !== undefined &&
            Number(usr.id_entrenador) !== Number(idEntrenadorEditando);

        if (vinculadoAOtro) return;

        disponibles += 1;
        const opt = document.createElement('option');
        opt.value = String(usr.id_usuario);
        opt.textContent = `${usr.usuario} — ${usr.nombre} ${usr.apellido} (${usr.rol_nombre})`;
        if (idUsuarioActual !== null && idUsuarioActual !== undefined && Number(usr.id_usuario) === Number(idUsuarioActual)) 
        {
            opt.selected = true;
        }
        selectUsuario.appendChild(opt);
    });

    const hintUsuario = document.getElementById('hint-usuario');
    if (hintUsuario) 
    {
        hintUsuario.textContent = disponibles > 0
            ? 'Opcional. Solo cuentas de usuario disponibles sin entrenador asignado.'
            : 'Opcional. No hay cuentas de usuario disponibles sin entrenador asignado.';
    }
}

function aplicarEmailPrincipalDesdeUsuario(emailUsuario) 
{
    const filas = Array.from(listaEmails.querySelectorAll('.dynamic-row'));
    const emailPrevio = autocompletadoUsuario?.email || '';

    if (!emailUsuario) 
    {
        if (emailPrevio) 
        {
            const filaAuto = filas.find(
                (row) => row.dataset.autoUsuario === '1'
                    && row.querySelector('.eml-email').value.trim().toLowerCase() === emailPrevio.toLowerCase()
            );
            if (filaAuto) 
            {
                filaAuto.querySelector('.eml-email').value = '';
                delete filaAuto.dataset.autoUsuario;
            }
        }
        return;
    }

    const filaExistente = filas.find(
        (row) => row.querySelector('.eml-email').value.trim().toLowerCase() === emailUsuario.toLowerCase()
    );
    if (filaExistente) 
    {
        filaExistente.querySelector('.eml-principal').checked = true;
        return;
    }

    if (emailPrevio) 
    {
        const filaAuto = filas.find(
            (row) => row.dataset.autoUsuario === '1'
                && row.querySelector('.eml-email').value.trim().toLowerCase() === emailPrevio.toLowerCase()
        );
        if (filaAuto) 
        {
            filaAuto.querySelector('.eml-email').value = emailUsuario;
            filaAuto.querySelector('.eml-principal').checked = true;
            return;
        }
    }

    const filasVacias = filas.filter((row) => row.querySelector('.eml-email').value.trim() === '');
    const filaVacia = filasVacias.find((row) => row.querySelector('.eml-principal').checked) || filasVacias[0];
    if (filaVacia) 
    {
        filaVacia.querySelector('.eml-email').value = emailUsuario;
        filaVacia.querySelector('.eml-principal').checked = true;
        filaVacia.dataset.autoUsuario = '1';
        return;
    }

    agregarFilaEmail(null, emailUsuario, 'Personal', 1);
    const nuevaFila = listaEmails.lastElementChild;
    if (nuevaFila) 
    {
        nuevaFila.dataset.autoUsuario = '1';
    }
}

function autocompletarDatosDesdeUsuario() 
{
    const selectUsuario = obtenerSelectUsuario();
    if (!selectUsuario) return;

    const idUsuario = selectUsuario.value ? Number(selectUsuario.value) : null;
    const inputNombre = document.getElementById('nombre');
    const inputApellido = document.getElementById('apellido');

    if (!idUsuario) 
    {
        if (autocompletadoUsuario) 
        {
            if (inputNombre.value.trim() === autocompletadoUsuario.nombre) inputNombre.value = '';
            if (inputApellido.value.trim() === autocompletadoUsuario.apellido) inputApellido.value = '';
            aplicarEmailPrincipalDesdeUsuario('');
            autocompletadoUsuario = null;
        }
        return;
    }

    const usr = usuariosCache.find((u) => Number(u.id_usuario) === idUsuario);
    if (!usr) return;

    const nombreUsr = (usr.nombre || '').trim();
    const apellidoUsr = (usr.apellido || '').trim();
    const emailUsr = (usr.email || '').trim();

    if (!inputNombre.value.trim() || inputNombre.value.trim() === (autocompletadoUsuario?.nombre || '')) 
    {
        inputNombre.value = nombreUsr;
    }
    if (!inputApellido.value.trim() || inputApellido.value.trim() === (autocompletadoUsuario?.apellido || '')) 
    {
        inputApellido.value = apellidoUsr;
    }

    const esCreacion = !document.getElementById('id_entrenador').value;
    const tieneSoloFilaVacia = Array.from(listaEmails.querySelectorAll('.dynamic-row')).every(
        (row) => row.querySelector('.eml-email').value.trim() === ''
    );
    if (esCreacion || tieneSoloFilaVacia || autocompletadoUsuario) 
    {
        aplicarEmailPrincipalDesdeUsuario(emailUsr);
    }

    autocompletadoUsuario = {
        nombre: nombreUsr,
        apellido: apellidoUsr,
        email: emailUsr,
    };
}

// Cargar listado general
async function cargarEntrenadores() 
{
    try 
    {
        const res = await fetch(API_ENTRENADORES_URL, { credentials: 'same-origin' });
        if (res.status === 401) 
        {
            window.location.replace('login.html');
            return;
        }
        if (!res.ok) throw new Error('Error al cargar datos');
        const data = await res.json();

        tablaEntrenadores.innerHTML = '';
        if (!Array.isArray(data) || data.length === 0) 
        {
            tablaEntrenadores.innerHTML = '<tr><td colspan="7" class="text-center">No hay registros activos.</td></tr>';
            return;
        }

        data.forEach((ent) => {
            const tr = document.createElement('tr');

            const tdCedula = document.createElement('td');
            const strongCedula = document.createElement('strong');
            strongCedula.textContent = formatearCedula(ent.nacionalidad, ent.dni);
            tdCedula.appendChild(strongCedula);

            const tdNombre = document.createElement('td');
            tdNombre.textContent = `${ent.nombre} ${ent.apellido}`;

            const tdFecha = document.createElement('td');
            tdFecha.textContent = formatearFecha(ent.fecha_contratacion);

            const tdTel = document.createElement('td');
            const tel = ent.telefono_principal
                ? formatearTelefono(ent.telefono_principal.slice(0, 4), ent.telefono_principal.slice(4))
                : null;
            if (tel) 
            {
                tdTel.textContent = tel;
            } 
            else 
            {
                tdTel.appendChild(crearCeldaMuted('Sin teléfono'));
            }

            const tdEmail = document.createElement('td');
            if (ent.email_principal) 
            {
                tdEmail.textContent = ent.email_principal;
            } 
            else 
            {
                tdEmail.appendChild(crearCeldaMuted('Sin correo'));
            }

            const tdUsuario = document.createElement('td');
            if (ent.usuario_vinculado) 
            {
                tdUsuario.textContent = ent.usuario_vinculado;
            } 
            else 
            {
                tdUsuario.appendChild(crearCeldaMuted('Sin vinculación'));
            }

            const tdAcciones = document.createElement('td');
            tdAcciones.className = 'text-center';

            const btnEditar = document.createElement('button');
            btnEditar.type = 'button';
            btnEditar.className = 'btn btn-sm btn-edit';
            btnEditar.dataset.permiso = 'entrenadores:escribir';
            btnEditar.textContent = 'Editar';
            btnEditar.addEventListener('click', () => editarEntrenador(ent.id_entrenador));

            const btnEliminar = document.createElement('button');
            btnEliminar.type = 'button';
            btnEliminar.className = 'btn btn-sm btn-delete';
            btnEliminar.dataset.permiso = 'entrenadores:escribir';
            btnEliminar.textContent = 'Eliminar';
            btnEliminar.addEventListener('click', () => eliminarEntrenador(ent.id_entrenador, ent.usuario_vinculado));

            tdAcciones.appendChild(btnEditar);
            tdAcciones.appendChild(btnEliminar);

            tr.appendChild(tdCedula);
            tr.appendChild(tdNombre);
            tr.appendChild(tdFecha);
            tr.appendChild(tdTel);
            tr.appendChild(tdEmail);
            tr.appendChild(tdUsuario);
            tr.appendChild(tdAcciones);

            tablaEntrenadores.appendChild(tr);
        });

        if (typeof aplicarPermisosUI === 'function' && window.usuarioActual) 
        {
            aplicarPermisosUI(window.usuarioActual);
        }
    } 
    catch (err) 
    {
        tablaEntrenadores.innerHTML = '<tr><td colspan="7" class="text-center" style="color:red">Error al cargar datos.</td></tr>';
    }
}

// Abrir Modal para Crear o Editar
async function abrirModal(datos = null) 
{
    formEntrenador.reset();
    listaTelefonos.innerHTML = '';
    listaEmails.innerHTML = '';
    autocompletadoUsuario = null;

    await cargarCatalogos();

    if (datos) 
    {
        modalTitulo.textContent = 'Editar Entrenador';
        document.getElementById('id_entrenador').value = datos.id_entrenador;
        document.getElementById('nacionalidad').value = datos.nacionalidad || 'V';
        document.getElementById('dni').value = datos.dni;
        document.getElementById('fecha_contratacion').value = datos.fecha_contratacion || '';
        document.getElementById('nombre').value = datos.nombre;
        document.getElementById('apellido').value = datos.apellido;

        poblarSelectUsuarios(datos.id_usuario_vinculado, datos.id_entrenador);

        if (datos.telefonos && datos.telefonos.length > 0) 
        {
            datos.telefonos.forEach((t) => agregarFilaTelefono(t.id_telefono_entrenador, t.codigo_area, t.numero, t.tipo, t.es_principal));
        } 
        else 
        {
            agregarFilaTelefono(null, '', '', 'Móvil', 1);
        }

        if (datos.emails && datos.emails.length > 0) 
        {
            datos.emails.forEach((e) => agregarFilaEmail(e.id_email_entrenador, e.email, e.tipo, e.es_principal));
        } 
        else 
        {
            agregarFilaEmail(null, '', 'Personal', 1);
        }
    } 
    else 
    {
        modalTitulo.textContent = 'Registrar Entrenador';
        document.getElementById('id_entrenador').value = '';
        poblarSelectUsuarios();
        agregarFilaTelefono(null, '', '', 'Móvil', 1);
        agregarFilaEmail(null, '', 'Personal', 1);
    }

    modal.classList.add('active');
}

function cerrarModal() 
{
    modal.classList.remove('active');
}

// Helpers para inputs dinámicos de teléfonos
function agregarFilaTelefono(id = null, codigo = '', numero = '', tipo = 'Móvil', esPrincipal = 0) 
{
    const div = document.createElement('div');
    div.className = 'dynamic-row';
    if (id) div.dataset.id = id;

    const inputCodigo = document.createElement('input');
    inputCodigo.type = 'text';
    inputCodigo.className = 'tel-codigo solo-digitos';
    inputCodigo.setAttribute('list', 'codigos-area');
    inputCodigo.inputMode = 'numeric';
    inputCodigo.maxLength = 4;
    inputCodigo.pattern = '0\\d{3}';
    inputCodigo.title = 'Código de área de 4 dígitos (Ej: 0414)';
    inputCodigo.placeholder = '0414';
    inputCodigo.required = true;
    inputCodigo.value = codigo;

    const inputNumero = document.createElement('input');
    inputNumero.type = 'text';
    inputNumero.className = 'tel-numero solo-digitos';
    inputNumero.inputMode = 'numeric';
    inputNumero.maxLength = 7;
    inputNumero.pattern = '\\d{7}';
    inputNumero.title = 'Número de 7 dígitos';
    inputNumero.placeholder = '1234567';
    inputNumero.required = true;
    inputNumero.value = numero;

    const selectTipo = document.createElement('select');
    selectTipo.className = 'tel-tipo';
    ['Móvil', 'Personal', 'Trabajo', 'Emergencia'].forEach((opcion) => {
        const opt = document.createElement('option');
        opt.value = opcion;
        opt.textContent = opcion;
        if (tipo === opcion) opt.selected = true;
        selectTipo.appendChild(opt);
    });

    const labelPrincipal = document.createElement('label');
    const radio = document.createElement('input');
    radio.type = 'radio';
    radio.name = 'tel_principal';
    radio.className = 'tel-principal';
    radio.checked = Number(esPrincipal) === 1;
    labelPrincipal.appendChild(radio);
    labelPrincipal.appendChild(document.createTextNode(' Principal'));

    const btnQuitar = document.createElement('button');
    btnQuitar.type = 'button';
    btnQuitar.className = 'btn btn-sm btn-delete';
    btnQuitar.textContent = '✕';
    btnQuitar.addEventListener('click', () => div.remove());

    div.appendChild(inputCodigo);
    div.appendChild(inputNumero);
    div.appendChild(selectTipo);
    div.appendChild(labelPrincipal);
    div.appendChild(btnQuitar);

    listaTelefonos.appendChild(div);
}

// Helpers para inputs dinámicos de emails
function agregarFilaEmail(id = null, email = '', tipo = 'Personal', esPrincipal = 0) 
{
    const div = document.createElement('div');
    div.className = 'dynamic-row';
    if (id) div.dataset.id = id;

    const inputEmail = document.createElement('input');
    inputEmail.type = 'email';
    inputEmail.className = 'eml-email';
    inputEmail.placeholder = 'correo@ejemplo.com';
    inputEmail.required = true;
    inputEmail.value = email;

    const selectTipo = document.createElement('select');
    selectTipo.className = 'eml-tipo';
    ['Personal', 'Institucional', 'Alternativo'].forEach((opcion) => {
        const opt = document.createElement('option');
        opt.value = opcion;
        opt.textContent = opcion;
        if (tipo === opcion) opt.selected = true;
        selectTipo.appendChild(opt);
    });

    const labelPrincipal = document.createElement('label');
    const radio = document.createElement('input');
    radio.type = 'radio';
    radio.name = 'eml_principal';
    radio.className = 'eml-principal';
    radio.checked = Number(esPrincipal) === 1;
    labelPrincipal.appendChild(radio);
    labelPrincipal.appendChild(document.createTextNode(' Principal'));

    const btnQuitar = document.createElement('button');
    btnQuitar.type = 'button';
    btnQuitar.className = 'btn btn-sm btn-delete';
    btnQuitar.textContent = '✕';
    btnQuitar.addEventListener('click', () => div.remove());

    div.appendChild(inputEmail);
    div.appendChild(selectTipo);
    div.appendChild(labelPrincipal);
    div.appendChild(btnQuitar);

    listaEmails.appendChild(div);
}

// Cargar y abrir formulario en modo edición
async function editarEntrenador(id) 
{
    try 
    {
        const res = await fetch(`${API_ENTRENADORES_URL}?id=${id}`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        const data = await res.json();
        if (!res.ok) throw new Error(data.error || 'No se pudo obtener el registro');
        await abrirModal(data);
    } 
    catch (err) 
    {
        alert(err.message);
    }
}

// Guardar (POST o PUT)
async function guardarEntrenador(e) 
{
    e.preventDefault();

    const id = document.getElementById('id_entrenador').value;
    const metodo = id ? 'PUT' : 'POST';

    // Recolectar teléfonos
    const telefonos = [];
    document.querySelectorAll('#lista-telefonos .dynamic-row').forEach((row) => {
        const num = row.querySelector('.tel-numero').value.trim();
        if (num) 
        {
            telefonos.push({
                id_telefono_entrenador: row.dataset.id ? parseInt(row.dataset.id, 10) : null,
                codigo_area: row.querySelector('.tel-codigo').value.trim(),
                numero: num,
                tipo: row.querySelector('.tel-tipo').value,
                es_principal: row.querySelector('.tel-principal').checked ? 1 : 0,
            });
        }
    });

    // Recolectar emails
    const emails = [];
    document.querySelectorAll('#lista-emails .dynamic-row').forEach((row) => {
        const eml = row.querySelector('.eml-email').value.trim();
        if (eml) 
        {
            emails.push({
                id_email_entrenador: row.dataset.id ? parseInt(row.dataset.id, 10) : null,
                email: eml,
                tipo: row.querySelector('.eml-tipo').value,
                es_principal: row.querySelector('.eml-principal').checked ? 1 : 0,
            });
        }
    });

    const payload = {
        id_entrenador: id ? parseInt(id, 10) : null,
        nacionalidad: document.getElementById('nacionalidad').value,
        dni: document.getElementById('dni').value.trim(),
        fecha_contratacion: document.getElementById('fecha_contratacion').value,
        nombre: document.getElementById('nombre').value.trim(),
        apellido: document.getElementById('apellido').value.trim(),
        telefonos,
        emails,
    };

    const selectUsuario = obtenerSelectUsuario();
    if (selectUsuario) 
    {
        payload.id_usuario_vinculado = selectUsuario.value ? parseInt(selectUsuario.value, 10) : null;
    }

    try 
    {
        const res = await fetch(API_ENTRENADORES_URL, {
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
        cargarEntrenadores();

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
async function eliminarEntrenador(id, usuarioVinculado = null) 
{
    const avisoVinculo = usuarioVinculado
        ? `\n\nEl usuario vinculado ("${usuarioVinculado}") quedará sin entrenador asignado.`
        : '';
    if (!confirm(`¿Estás seguro de eliminar este entrenador? (Esta acción aplicará borrado lógico)${avisoVinculo}`)) return;

    try 
    {
        const res = await fetch(`${API_ENTRENADORES_URL}?id=${id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
        });
        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'No se pudo eliminar');

        await cargarCatalogos();
        cargarEntrenadores();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}
