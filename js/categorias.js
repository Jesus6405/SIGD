const API_CATEGORIAS_URL = 'api/categorias.php';

// Elementos del DOM
const tablaCategorias = document.getElementById('tabla-categorias');
const modalCategoria = document.getElementById('modal-categoria');
const formCategoria = document.getElementById('form-categoria');
const modalTitulo = document.getElementById('modal-titulo');
const inputNombre = document.getElementById('nombre');
const inputEdadMin = document.getElementById('edad_min');
const inputEdadMax = document.getElementById('edad_max');
const listaEntrenadores = document.getElementById('lista-entrenadores');
const hintEntrenadores = document.getElementById('hint-entrenadores');
const btnAddEntrenador = document.getElementById('btn-add-entrenador');

let catalogosCache = { entrenadores: [], roles_entrenador: [] };

// Event Listeners
document.getElementById('btn-nuevo')?.addEventListener('click', () => abrirModal());
document.getElementById('btn-cerrar-modal').addEventListener('click', cerrarModal);
document.getElementById('btn-cancelar').addEventListener('click', cerrarModal);
btnAddEntrenador.addEventListener('click', () => agregarFilaEntrenador());
formCategoria.addEventListener('submit', guardarCategoria);

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;
    cargarCategorias();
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

async function cargarCatalogos() 
{
    try 
    {
        const res = await fetch(`${API_CATEGORIAS_URL}?catalogos=1`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('No se pudieron cargar los catálogos');
        catalogosCache = await res.json();
    } 
    catch (err) 
    {
        catalogosCache = { entrenadores: [], roles_entrenador: [] };
    }

    const hayEntrenadores = (catalogosCache.entrenadores || []).length > 0;
    const hayRoles = (catalogosCache.roles_entrenador || []).length > 0;

    if (!hayEntrenadores) 
    {
        hintEntrenadores.textContent = 'No hay entrenadores activos registrados para asignar.';
    } 
    else if (!hayRoles) 
    {
        hintEntrenadores.textContent = 'No hay roles de entrenador activos en el catálogo.';
    } 
    else 
    {
        hintEntrenadores.textContent = 'Opcional. Asigna entrenadores y su rol en la categoría.';
    }
}

// Helpers para filas dinámicas de cuerpo técnico
function agregarFilaEntrenador(idEntrenador = '', idRolEntrenador = '') 
{
    const div = document.createElement('div');
    div.className = 'dynamic-row';

    const selectEnt = document.createElement('select');
    selectEnt.className = 'cat-entrenador';
    selectEnt.required = true;
    selectEnt.style.flex = '2';

    const optVacioEnt = document.createElement('option');
    optVacioEnt.value = '';
    optVacioEnt.textContent = 'Seleccione entrenador...';
    selectEnt.appendChild(optVacioEnt);

    (catalogosCache.entrenadores || []).forEach((ent) => {
        const opt = document.createElement('option');
        opt.value = String(ent.id_entrenador);
        opt.textContent = `${ent.nombre} ${ent.apellido} (${ent.nacionalidad}-${ent.dni})`;
        if (String(ent.id_entrenador) === String(idEntrenador)) 
        {
            opt.selected = true;
        }
        selectEnt.appendChild(opt);
    });

    const selectRol = document.createElement('select');
    selectRol.className = 'cat-rol-entrenador';
    selectRol.required = true;
    selectRol.style.flex = '1.5';

    const optVacioRol = document.createElement('option');
    optVacioRol.value = '';
    optVacioRol.textContent = 'Seleccione rol...';
    selectRol.appendChild(optVacioRol);

    (catalogosCache.roles_entrenador || []).forEach((rol) => {
        const opt = document.createElement('option');
        opt.value = String(rol.id_rol_entrenador);
        opt.textContent = rol.nombre;
        if (String(rol.id_rol_entrenador) === String(idRolEntrenador)) 
        {
            opt.selected = true;
        }
        selectRol.appendChild(opt);
    });

    const btnQuitar = document.createElement('button');
    btnQuitar.type = 'button';
    btnQuitar.className = 'btn btn-sm btn-delete';
    btnQuitar.textContent = '✕';
    btnQuitar.addEventListener('click', () => div.remove());

    div.appendChild(selectEnt);
    div.appendChild(selectRol);
    div.appendChild(btnQuitar);

    listaEntrenadores.appendChild(div);
}

// Cargar listado general
async function cargarCategorias() 
{
    try 
    {
        const res = await fetch(API_CATEGORIAS_URL, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('Error al cargar datos');

        const data = await res.json();
        tablaCategorias.innerHTML = '';

        if (!Array.isArray(data) || data.length === 0) 
        {
            tablaCategorias.innerHTML = '<tr><td colspan="5" class="text-center">No hay registros activos.</td></tr>';
            return;
        }

        data.forEach((cat) => {
            const tr = document.createElement('tr');

            const tdNombre = document.createElement('td');
            const strongNombre = document.createElement('strong');
            strongNombre.textContent = cat.nombre;
            tdNombre.appendChild(strongNombre);

            const tdRango = document.createElement('td');
            const badgeRango = document.createElement('span');
            badgeRango.className = 'badge-codigo';
            badgeRango.textContent = `${cat.edad_min} - ${cat.edad_max} años`;
            tdRango.appendChild(badgeRango);

            const tdJugadores = document.createElement('td');
            tdJugadores.className = 'text-center';
            const totalJug = Number(cat.total_jugadores) || 0;
            const spanJug = document.createElement('span');
            spanJug.className = totalJug > 0
                ? 'badge-estado badge-estado-activo'
                : 'badge-estado badge-estado-inactivo';
            spanJug.textContent = String(totalJug);
            tdJugadores.appendChild(spanJug);

            const tdStaff = document.createElement('td');
            if (cat.cuerpo_tecnico) 
            {
                tdStaff.textContent = cat.cuerpo_tecnico;
            } 
            else 
            {
                tdStaff.appendChild(crearCeldaMuted('Sin asignar'));
            }

            const tdAcciones = document.createElement('td');
            tdAcciones.className = 'text-center';

            const btnEditar = document.createElement('button');
            btnEditar.type = 'button';
            btnEditar.className = 'btn btn-sm btn-edit';
            btnEditar.dataset.permiso = 'categorias:escribir';
            btnEditar.textContent = 'Editar';
            btnEditar.addEventListener('click', () => editarCategoria(cat.id_categoria));

            const btnEliminar = document.createElement('button');
            btnEliminar.type = 'button';
            btnEliminar.className = 'btn btn-sm btn-delete';
            btnEliminar.dataset.permiso = 'categorias:escribir';
            btnEliminar.textContent = 'Eliminar';
            btnEliminar.addEventListener('click', () => eliminarCategoria(cat.id_categoria));

            tdAcciones.appendChild(btnEditar);
            tdAcciones.appendChild(btnEliminar);

            tr.appendChild(tdNombre);
            tr.appendChild(tdRango);
            tr.appendChild(tdJugadores);
            tr.appendChild(tdStaff);
            tr.appendChild(tdAcciones);

            tablaCategorias.appendChild(tr);
        });

        if (typeof aplicarPermisosUI === 'function' && window.usuarioActual) 
        {
            aplicarPermisosUI(window.usuarioActual);
        }
    } 
    catch (err) 
    {
        tablaCategorias.innerHTML = '<tr><td colspan="5" class="text-center" style="color:red">Error al cargar datos.</td></tr>';
    }
}

// Abrir Modal para Crear o Editar
async function abrirModal(datos = null) 
{
    formCategoria.reset();
    listaEntrenadores.innerHTML = '';
    await cargarCatalogos();

    if (datos) 
    {
        modalTitulo.textContent = 'Editar Categoría';
        document.getElementById('id_categoria').value = datos.id_categoria;
        inputNombre.value = datos.nombre || '';
        inputEdadMin.value = datos.edad_min ?? '';
        inputEdadMax.value = datos.edad_max ?? '';

        if (Array.isArray(datos.entrenadores) && datos.entrenadores.length > 0) 
        {
            datos.entrenadores.forEach((asig) => {
                agregarFilaEntrenador(asig.id_entrenador, asig.id_rol_entrenador);
            });
        }
    } 
    else 
    {
        modalTitulo.textContent = 'Registrar Categoría';
        document.getElementById('id_categoria').value = '';
    }

    modalCategoria.classList.add('active');
}

function cerrarModal() 
{
    modalCategoria.classList.remove('active');
}

// Cargar y abrir formulario en modo edición
async function editarCategoria(id) 
{
    try 
    {
        const res = await fetch(`${API_CATEGORIAS_URL}?id=${id}`, { credentials: 'same-origin' });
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
async function guardarCategoria(e) 
{
    e.preventDefault();

    const edadMin = parseInt(inputEdadMin.value, 10);
    const edadMax = parseInt(inputEdadMax.value, 10);
    if (edadMin > edadMax) 
    {
        alert('Error: La edad mínima no puede ser mayor que la edad máxima.');
        return;
    }

    const entrenadores = [];
    const claves = new Set();
    let hayDuplicado = false;

    document.querySelectorAll('#lista-entrenadores .dynamic-row').forEach((row) => {
        const idEnt = parseInt(row.querySelector('.cat-entrenador').value, 10) || 0;
        const idRol = parseInt(row.querySelector('.cat-rol-entrenador').value, 10) || 0;
        if (idEnt > 0 && idRol > 0) 
        {
            const clave = `${idEnt}-${idRol}`;
            if (claves.has(clave)) 
            {
                hayDuplicado = true;
            }
            claves.add(clave);
            entrenadores.push({
                id_entrenador: idEnt,
                id_rol_entrenador: idRol,
            });
        }
    });

    if (hayDuplicado) 
    {
        alert('Error: No puedes asignar al mismo entrenador con el mismo rol más de una vez en la categoría.');
        return;
    }

    const id = document.getElementById('id_categoria').value;
    const metodo = id ? 'PUT' : 'POST';

    const payload = {
        id_categoria: id ? parseInt(id, 10) : null,
        nombre: inputNombre.value.trim(),
        edad_min: edadMin,
        edad_max: edadMax,
        entrenadores,
    };

    try 
    {
        const res = await fetch(API_CATEGORIAS_URL, {
            method: metodo,
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'Ocurrió un error');

        cerrarModal();
        cargarCategorias();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}

// Borrado Lógico (DELETE)
async function eliminarCategoria(id) 
{
    if (!confirm('¿Estás seguro de eliminar esta categoría? (Esta acción aplicará borrado lógico)')) return;

    try 
    {
        const res = await fetch(`${API_CATEGORIAS_URL}?id=${id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'No se pudo eliminar');

        cargarCategorias();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}
