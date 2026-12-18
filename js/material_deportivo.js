const API_MATERIAL_URL = 'api/material_deportivo.php';

// Elementos del DOM
const tablaMaterial = document.getElementById('tabla-material');
const resumenInventario = document.getElementById('resumen-inventario');
const modalMaterial = document.getElementById('modal-material');
const formMaterial = document.getElementById('form-material');
const modalTitulo = document.getElementById('modal-titulo');
const inputNombre = document.getElementById('nombre');
const inputDescripcion = document.getElementById('descripcion');
const inputBuenEstado = document.getElementById('cantidad_buen_estado');
const inputReemplazar = document.getElementById('cantidad_reemplazar');
const hintTotalModal = document.getElementById('hint-total-modal');

// Event Listeners
document.getElementById('btn-nuevo')?.addEventListener('click', () => abrirModal());
document.getElementById('btn-cerrar-modal').addEventListener('click', cerrarModal);
document.getElementById('btn-cancelar').addEventListener('click', cerrarModal);
formMaterial.addEventListener('submit', guardarMaterial);
inputBuenEstado.addEventListener('input', actualizarTotalModal);
inputReemplazar.addEventListener('input', actualizarTotalModal);

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;
    cargarMateriales();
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

function actualizarTotalModal() 
{
    const buenEstado = Math.max(0, parseInt(inputBuenEstado.value, 10) || 0);
    const reemplazar = Math.max(0, parseInt(inputReemplazar.value, 10) || 0);
    hintTotalModal.textContent = `Total de unidades: ${buenEstado + reemplazar}`;
}

function actualizarResumenInventario(items) 
{
    let totalBuenEstado = 0;
    let totalReemplazar = 0;

    items.forEach((item) => {
        totalBuenEstado += Number(item.cantidad_buen_estado) || 0;
        totalReemplazar += Number(item.cantidad_reemplazar) || 0;
    });

    const totalGeneral = totalBuenEstado + totalReemplazar;
    resumenInventario.textContent = `${items.length} ${items.length === 1 ? 'ítem registrado' : 'ítems registrados'} · ${totalBuenEstado} en buen estado · ${totalReemplazar} por reemplazar · ${totalGeneral} unidades totales`;
}

// Cargar listado general
async function cargarMateriales() 
{
    try 
    {
        const res = await fetch(API_MATERIAL_URL, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('Error al cargar datos');

        const data = await res.json();
        tablaMaterial.innerHTML = '';

        if (!Array.isArray(data) || data.length === 0) 
        {
            actualizarResumenInventario([]);
            tablaMaterial.innerHTML = '<tr><td colspan="6" class="text-center">No hay registros activos.</td></tr>';
            return;
        }

        actualizarResumenInventario(data);

        data.forEach((mat) => {
            const tr = document.createElement('tr');
            const buenEstado = Number(mat.cantidad_buen_estado) || 0;
            const reemplazar = Number(mat.cantidad_reemplazar) || 0;
            const total = buenEstado + reemplazar;

            const tdNombre = document.createElement('td');
            const strongNombre = document.createElement('strong');
            strongNombre.textContent = mat.nombre;
            tdNombre.appendChild(strongNombre);

            const tdDescripcion = document.createElement('td');
            if (mat.descripcion) 
            {
                tdDescripcion.textContent = mat.descripcion;
            } 
            else 
            {
                tdDescripcion.appendChild(crearCeldaMuted('Sin descripción'));
            }

            const tdBuenEstado = document.createElement('td');
            tdBuenEstado.className = 'text-center';
            const badgeBuenEstado = document.createElement('span');
            badgeBuenEstado.className = 'badge-estado badge-estado-activo';
            badgeBuenEstado.textContent = String(buenEstado);
            tdBuenEstado.appendChild(badgeBuenEstado);

            const tdReemplazar = document.createElement('td');
            tdReemplazar.className = 'text-center';
            const badgeReemplazar = document.createElement('span');
            badgeReemplazar.className = reemplazar > 0
                ? 'badge-estado badge-estado-lesionado'
                : 'badge-estado badge-estado-inactivo';
            badgeReemplazar.textContent = String(reemplazar);
            tdReemplazar.appendChild(badgeReemplazar);

            const tdTotal = document.createElement('td');
            tdTotal.className = 'text-center';
            const strongTotal = document.createElement('strong');
            strongTotal.textContent = String(total);
            tdTotal.appendChild(strongTotal);

            const tdAcciones = document.createElement('td');
            tdAcciones.className = 'text-center';

            const btnEditar = document.createElement('button');
            btnEditar.type = 'button';
            btnEditar.className = 'btn btn-sm btn-edit';
            btnEditar.dataset.permiso = 'material_deportivo:escribir';
            btnEditar.textContent = 'Editar';
            btnEditar.addEventListener('click', () => editarMaterial(mat.id_material));

            const btnEliminar = document.createElement('button');
            btnEliminar.type = 'button';
            btnEliminar.className = 'btn btn-sm btn-delete';
            btnEliminar.dataset.permiso = 'material_deportivo:escribir';
            btnEliminar.textContent = 'Eliminar';
            btnEliminar.addEventListener('click', () => eliminarMaterial(mat.id_material));

            tdAcciones.appendChild(btnEditar);
            tdAcciones.appendChild(btnEliminar);

            tr.appendChild(tdNombre);
            tr.appendChild(tdDescripcion);
            tr.appendChild(tdBuenEstado);
            tr.appendChild(tdReemplazar);
            tr.appendChild(tdTotal);
            tr.appendChild(tdAcciones);

            tablaMaterial.appendChild(tr);
        });

        if (typeof aplicarPermisosUI === 'function' && window.usuarioActual) 
        {
            aplicarPermisosUI(window.usuarioActual);
        }
    } 
    catch (err) 
    {
        resumenInventario.textContent = 'No se pudo cargar el resumen de inventario.';
        tablaMaterial.innerHTML = '<tr><td colspan="6" class="text-center" style="color:red">Error al cargar datos.</td></tr>';
    }
}

// Abrir Modal para Crear o Editar
function abrirModal(datos = null) 
{
    formMaterial.reset();

    if (datos) 
    {
        modalTitulo.textContent = 'Editar Material Deportivo';
        document.getElementById('id_material').value = datos.id_material;
        inputNombre.value = datos.nombre || '';
        inputDescripcion.value = datos.descripcion || '';
        inputBuenEstado.value = datos.cantidad_buen_estado ?? 0;
        inputReemplazar.value = datos.cantidad_reemplazar ?? 0;
    } 
    else 
    {
        modalTitulo.textContent = 'Registrar Material Deportivo';
        document.getElementById('id_material').value = '';
        inputBuenEstado.value = 0;
        inputReemplazar.value = 0;
    }

    actualizarTotalModal();
    modalMaterial.classList.add('active');
}

function cerrarModal() 
{
    modalMaterial.classList.remove('active');
}

// Cargar y abrir formulario en modo edición
async function editarMaterial(id) 
{
    try 
    {
        const res = await fetch(`${API_MATERIAL_URL}?id=${id}`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;

        const data = await res.json();
        if (!res.ok) throw new Error(data.error || 'No se pudo obtener el registro');

        abrirModal(data);
    } 
    catch (err) 
    {
        alert(err.message);
    }
}

// Guardar (POST o PUT)
async function guardarMaterial(e) 
{
    e.preventDefault();

    const id = document.getElementById('id_material').value;
    const metodo = id ? 'PUT' : 'POST';

    const payload = {
        id_material: id ? parseInt(id, 10) : null,
        nombre: inputNombre.value.trim(),
        descripcion: inputDescripcion.value.trim(),
        cantidad_buen_estado: parseInt(inputBuenEstado.value, 10),
        cantidad_reemplazar: parseInt(inputReemplazar.value, 10),
    };

    try 
    {
        const res = await fetch(API_MATERIAL_URL, {
            method: metodo,
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'Ocurrió un error');

        cerrarModal();
        cargarMateriales();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}

// Borrado Lógico (DELETE)
async function eliminarMaterial(id) 
{
    if (!confirm('¿Estás seguro de eliminar este material deportivo? (Esta acción aplicará borrado lógico)')) return;

    try 
    {
        const res = await fetch(`${API_MATERIAL_URL}?id=${id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'No se pudo eliminar');

        cargarMateriales();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}
