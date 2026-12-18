const API_URL = 'api/representantes.php';

// Elementos del DOM
const tablaRepresentantes = document.getElementById('tabla-representantes');
const modal = document.getElementById('modal-representante');
const formRepresentante = document.getElementById('form-representante');
const modalTitulo = document.getElementById('modal-titulo');
const listaTelefonos = document.getElementById('lista-telefonos');
const listaEmails = document.getElementById('lista-emails');

// Event Listeners
document.getElementById('btn-nuevo')?.addEventListener('click', () => abrirModal());
document.getElementById('btn-cerrar-modal').addEventListener('click', cerrarModal);
document.getElementById('btn-cancelar').addEventListener('click', cerrarModal);
document.getElementById('btn-add-tel').addEventListener('click', () => agregarFilaTelefono());
document.getElementById('btn-add-eml').addEventListener('click', () => agregarFilaEmail());
formRepresentante.addEventListener('submit', guardarRepresentante);

// Restringir a solo dígitos los campos marcados con .solo-digitos (cédula, código de área y número)
formRepresentante.addEventListener('input', (e) => {
    if (e.target.classList.contains('solo-digitos')) 
    {
        e.target.value = e.target.value.replace(/\D/g, '');
    }
});

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;
    cargarRepresentantes();
});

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

// Cargar listado general
async function cargarRepresentantes() 
{
    try 
    {
        const res = await fetch(API_URL, { credentials: 'same-origin' });
        if (res.status === 401) {
            window.location.replace('login.html');
            return;
        }
        if (!res.ok) throw new Error('Error al cargar datos');
        const data = await res.json();

        tablaRepresentantes.innerHTML = '';
        if (data.length === 0) 
        {
            tablaRepresentantes.innerHTML = '<tr><td colspan="6" class="text-center">No hay registros activos.</td></tr>';
            return;
        }

        data.forEach(rep => {
            const tr = document.createElement('tr');
            // telefono_principal llega como código + número concatenados (11 dígitos)
            const tel = rep.telefono_principal 
                ? formatearTelefono(rep.telefono_principal.slice(0, 4), rep.telefono_principal.slice(4)) 
                : null;
            tr.innerHTML = `
                <td><strong>${formatearCedula(rep.nacionalidad, rep.dni)}</strong></td>
                <td>${rep.nombre} ${rep.apellido}</td>
                <td>${tel || '<span style="color:#94a3b8">Sin teléfono</span>'}</td>
                <td>${rep.email_principal || '<span style="color:#94a3b8">Sin correo</span>'}</td>
                <td>${rep.direccion || '-'}</td>
                <td class="text-center">
                    <button class="btn btn-sm btn-edit" data-permiso="representantes:escribir" onclick="editarRepresentante(${rep.id_representante})">Editar</button>
                    <button class="btn btn-sm btn-delete" data-permiso="representantes:escribir" onclick="eliminarRepresentante(${rep.id_representante})">Eliminar</button>
                </td>
            `;
            tablaRepresentantes.appendChild(tr);
        });

        if (typeof aplicarPermisosUI === 'function' && window.usuarioActual) {
            aplicarPermisosUI(window.usuarioActual);
        }
    } 
    catch (err) 
    {
        tablaRepresentantes.innerHTML = '<tr><td colspan="6" class="text-center" style="color:red">Error al cargar datos.</td></tr>';
    }
}

// Abrir Modal para Crear o Editar
function abrirModal(datos = null) 
{
    formRepresentante.reset();
    listaTelefonos.innerHTML = '';
    listaEmails.innerHTML = '';

    if (datos) 
    {
        modalTitulo.textContent = 'Editar Representante';
        document.getElementById('id_representante').value = datos.id_representante;
        document.getElementById('nacionalidad').value = datos.nacionalidad || 'V';
        document.getElementById('dni').value = datos.dni;
        document.getElementById('nombre').value = datos.nombre;
        document.getElementById('apellido').value = datos.apellido;
        document.getElementById('direccion').value = datos.direccion || '';

        // Teléfonos
        if (datos.telefonos && datos.telefonos.length > 0) 
        {
            datos.telefonos.forEach(t => agregarFilaTelefono(t.id_telefono_representante, t.codigo_area, t.numero, t.tipo, t.es_principal));
        } 
        else 
        {
            agregarFilaTelefono();
        }

        // Emails
        if (datos.emails && datos.emails.length > 0) 
        {
            datos.emails.forEach(e => agregarFilaEmail(e.id_email_representante, e.email, e.tipo, e.es_principal));
        } 
        else 
        {
            agregarFilaEmail();
        }
    } 
    else 
    {
        modalTitulo.textContent = 'Registrar Representante';
        document.getElementById('id_representante').value = '';
        agregarFilaTelefono();
        agregarFilaEmail();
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
    div.innerHTML = `
        <input type="text" class="tel-codigo solo-digitos" list="codigos-area" inputmode="numeric" maxlength="4" pattern="0\\d{3}" title="Código de área de 4 dígitos (Ej: 0414)" placeholder="0414" value="${codigo}" required>
        <input type="text" class="tel-numero solo-digitos" inputmode="numeric" maxlength="7" pattern="\\d{7}" title="Número de 7 dígitos" placeholder="1234567" value="${numero}" required>
        <select class="tel-tipo">
            <option value="Móvil" ${tipo === 'Móvil' ? 'selected' : ''}>Móvil</option>
            <option value="Habitación" ${tipo === 'Habitación' ? 'selected' : ''}>Habitación</option>
            <option value="Trabajo" ${tipo === 'Trabajo' ? 'selected' : ''}>Trabajo</option>
            <option value="Emergencia" ${tipo === 'Emergencia' ? 'selected' : ''}>Emergencia</option>
        </select>
        <label><input type="radio" name="tel_principal" class="tel-principal" ${esPrincipal == 1 ? 'checked' : ''}> Principal</label>
        <button type="button" class="btn btn-sm btn-delete" onclick="this.parentElement.remove()">✕</button>
    `;
    listaTelefonos.appendChild(div);
}

// Helpers para inputs dinámicos de emails
function agregarFilaEmail(id = null, email = '', tipo = 'Personal', esPrincipal = 0) {
    const div = document.createElement('div');
    div.className = 'dynamic-row';
    if (id) div.dataset.id = id;
    div.innerHTML = `
        <input type="email" class="eml-email" placeholder="correo@ejemplo.com" value="${email}" required>
        <select class="eml-tipo">
            <option value="Personal" ${tipo === 'Personal' ? 'selected' : ''}>Personal</option>
            <option value="Trabajo" ${tipo === 'Trabajo' ? 'selected' : ''}>Trabajo</option>
            <option value="Alternativo" ${tipo === 'Alternativo' ? 'selected' : ''}>Alternativo</option>
        </select>
        <label><input type="radio" name="eml_principal" class="eml-principal" ${esPrincipal == 1 ? 'checked' : ''}> Principal</label>
        <button type="button" class="btn btn-sm btn-delete" onclick="this.parentElement.remove()">✕</button>
    `;
    listaEmails.appendChild(div);
}

// Cargar y abrir formulario en modo edición
async function editarRepresentante(id) {
    try 
    {
        const res = await fetch(`${API_URL}?id=${id}`, { credentials: 'same-origin' });
        if (res.status === 401) {
            window.location.replace('login.html');
            return;
        }
        if (!res.ok) throw new Error('No se pudo obtener el registro');
        const data = await res.json();
        abrirModal(data);
    } 
    catch (err) 
    {
        alert(err.message);
    }
}

// Guardar (POST o PUT)
async function guardarRepresentante(e) 
{
    e.preventDefault();

    const id = document.getElementById('id_representante').value;
    const metodo = id ? 'PUT' : 'POST';

    // Recolectar teléfonos
    const telefonos = [];
    document.querySelectorAll('#lista-telefonos .dynamic-row').forEach(row => {
        const num = row.querySelector('.tel-numero').value.trim();
        if (num) 
        {
            telefonos.push({
                id_telefono_representante: row.dataset.id ? parseInt(row.dataset.id) : null,
                codigo_area: row.querySelector('.tel-codigo').value.trim(),
                numero: num,
                tipo: row.querySelector('.tel-tipo').value,
                es_principal: row.querySelector('.tel-principal').checked ? 1 : 0
            });
        }
    });

    // Recolectar emails
    const emails = [];
    document.querySelectorAll('#lista-emails .dynamic-row').forEach(row => {
        const eml = row.querySelector('.eml-email').value.trim();
        if (eml) 
        {
            emails.push({
                id_email_representante: row.dataset.id ? parseInt(row.dataset.id) : null,
                email: eml,
                tipo: row.querySelector('.eml-tipo').value,
                es_principal: row.querySelector('.eml-principal').checked ? 1 : 0
            });
        }
    });

    const payload = {
        id_representante: id ? parseInt(id) : null,
        nacionalidad: document.getElementById('nacionalidad').value,
        dni: document.getElementById('dni').value.trim(),
        nombre: document.getElementById('nombre').value.trim(),
        apellido: document.getElementById('apellido').value.trim(),
        direccion: document.getElementById('direccion').value.trim(),
        telefonos: telefonos,
        emails: emails
    };

    try 
    {
        const res = await fetch(API_URL, {
            method: metodo,
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload)
        });

        if (res.status === 401) {
            window.location.replace('login.html');
            return;
        }

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'Ocurrió un error');

        cerrarModal();
        cargarRepresentantes();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}

// Borrado Lógico (DELETE)
async function eliminarRepresentante(id) 
{
    if (!confirm('¿Estás seguro de eliminar este representante? (Esta acción aplicará borrado lógico)')) return;

    try 
    {
        const res = await fetch(`${API_URL}?id=${id}`, {
            method: 'DELETE',
            credentials: 'same-origin'
        });
        if (res.status === 401) {
            window.location.replace('login.html');
            return;
        }
        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'No se pudo eliminar');

        cargarRepresentantes();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}