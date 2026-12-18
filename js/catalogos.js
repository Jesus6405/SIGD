const API_CATALOGOS_URL = 'api/catalogos.php';

const CATALOGOS_UI = {
    monedas: {
        pk: 'id_moneda',
        titulo: 'Monedas',
        subtitulo: 'Catálogo de monedas soportadas para el registro de pagos',
        etiquetaSingular: 'Moneda',
        btnNuevo: '+ Nueva Moneda',
        tieneCodigo: true,
        maxNombre: 30,
        placeholderNombre: 'Ej. Dólar Estadounidense',
        columnas: ['Código', 'Símbolo', 'Nombre', 'Acciones'],
    },
    conceptos_pago: {
        pk: 'id_concepto_pago',
        titulo: 'Conceptos de Pago',
        subtitulo: 'Catálogo de conceptos facturables (mensualidades, uniformes, seguros)',
        etiquetaSingular: 'Concepto de Pago',
        btnNuevo: '+ Nuevo Concepto',
        tieneCodigo: false,
        maxNombre: 50,
        placeholderNombre: 'Ej. Mensualidad, Uniforme, Seguro',
        columnas: ['Nombre', 'Descripción', 'Acciones'],
    },
    metodos_pago: {
        pk: 'id_metodo_pago',
        titulo: 'Métodos de Pago',
        subtitulo: 'Catálogo de medios o canales de pago aceptados',
        etiquetaSingular: 'Método de Pago',
        btnNuevo: '+ Nuevo Método',
        tieneCodigo: false,
        maxNombre: 50,
        placeholderNombre: 'Ej. Efectivo, Transferencia, Pago Móvil, Zelle',
        columnas: ['Nombre', 'Descripción', 'Acciones'],
    },
    estados_jugador: {
        pk: 'id_estado_jugador',
        titulo: 'Estados de Jugador',
        subtitulo: 'Catálogo de estados operativos de los jugadores inscritos',
        etiquetaSingular: 'Estado de Jugador',
        btnNuevo: '+ Nuevo Estado',
        tieneCodigo: false,
        maxNombre: 30,
        placeholderNombre: 'Ej. Activo, Inactivo, Lesionado',
        columnas: ['Nombre', 'Descripción', 'Acciones'],
    },
    roles_entrenador: {
        pk: 'id_rol_entrenador',
        titulo: 'Roles de Entrenador',
        subtitulo: 'Catálogo de roles para el cuerpo técnico en cada categoría',
        etiquetaSingular: 'Rol de Entrenador',
        btnNuevo: '+ Nuevo Rol',
        tieneCodigo: false,
        maxNombre: 50,
        placeholderNombre: 'Ej. Principal, Asistente, Preparador Físico',
        columnas: ['Nombre', 'Descripción', 'Acciones'],
    },
};

// Elementos del DOM
const tablaHead = document.getElementById('tabla-head');
const tablaCatalogo = document.getElementById('tabla-catalogo');
const catalogoTitulo = document.getElementById('catalogo-titulo');
const catalogoSubtitulo = document.getElementById('catalogo-subtitulo');
const btnNuevo = document.getElementById('btn-nuevo');
const modalCatalogo = document.getElementById('modal-catalogo');
const formCatalogo = document.getElementById('form-catalogo');
const modalTitulo = document.getElementById('modal-titulo');
const grupoCodigo = document.getElementById('grupo-codigo');
const grupoSimbolo = document.getElementById('grupo-simbolo');
const grupoDescripcion = document.getElementById('grupo-descripcion');
const inputCodigo = document.getElementById('codigo');
const inputSimbolo = document.getElementById('simbolo');
const inputNombre = document.getElementById('nombre');
const inputDescripcion = document.getElementById('descripcion');
const tabBotones = document.querySelectorAll('.catalog-tab');

let catalogoActual = 'monedas';

// Event Listeners
btnNuevo?.addEventListener('click', () => abrirModal());
document.getElementById('btn-cerrar-modal').addEventListener('click', cerrarModal);
document.getElementById('btn-cancelar').addEventListener('click', cerrarModal);
formCatalogo.addEventListener('submit', guardarRegistro);

inputCodigo.addEventListener('input', () => {
    inputCodigo.value = inputCodigo.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
});

tabBotones.forEach((btn) => {
    btn.addEventListener('click', () => {
        const tipo = btn.dataset.tipo;
        if (tipo && CATALOGOS_UI[tipo] && tipo !== catalogoActual) 
        {
            seleccionarCatalogo(tipo);
        }
    });
});

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;

    const params = new URLSearchParams(window.location.search);
    const tipoUrl = params.get('tipo');
    const tipoInicial = tipoUrl && CATALOGOS_UI[tipoUrl] ? tipoUrl : 'monedas';
    seleccionarCatalogo(tipoInicial, false);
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

function renderizarEncabezadoTabla(config) 
{
    tablaHead.innerHTML = '';
    const tr = document.createElement('tr');
    config.columnas.forEach((col, idx) => {
        const th = document.createElement('th');
        th.textContent = col;
        if (idx === config.columnas.length - 1) 
        {
            th.className = 'text-center';
        }
        tr.appendChild(th);
    });
    tablaHead.appendChild(tr);
}

function seleccionarCatalogo(tipo, actualizarUrl = true) 
{
    if (!CATALOGOS_UI[tipo]) return;
    catalogoActual = tipo;
    const config = CATALOGOS_UI[tipo];

    tabBotones.forEach((btn) => {
        const esActivo = btn.dataset.tipo === tipo;
        btn.classList.toggle('active', esActivo);
        btn.setAttribute('aria-selected', esActivo ? 'true' : 'false');
    });

    catalogoTitulo.textContent = config.titulo;
    catalogoSubtitulo.textContent = config.subtitulo;
    if (btnNuevo) 
    {
        btnNuevo.textContent = config.btnNuevo;
    }

    if (actualizarUrl) 
    {
        const url = new URL(window.location.href);
        url.searchParams.set('tipo', tipo);
        window.history.replaceState(null, '', url.toString());
    }

    renderizarEncabezadoTabla(config);
    cargarRegistros();
}

function configurarCamposModal(config) 
{
    inputNombre.maxLength = config.maxNombre;
    inputNombre.placeholder = config.placeholderNombre;

    if (config.tieneCodigo) 
    {
        grupoCodigo.hidden = false;
        grupoSimbolo.hidden = false;
        grupoDescripcion.hidden = true;
        inputCodigo.required = true;
        inputSimbolo.required = true;
    } 
    else 
    {
        grupoCodigo.hidden = true;
        grupoSimbolo.hidden = true;
        grupoDescripcion.hidden = false;
        inputCodigo.required = false;
        inputSimbolo.required = false;
    }
}

// Cargar listado del catálogo activo
async function cargarRegistros() 
{
    const tipoSolicitado = catalogoActual;
    const config = CATALOGOS_UI[tipoSolicitado];
    const colSpan = config.columnas.length;

    tablaCatalogo.innerHTML = `<tr><td colspan="${colSpan}" class="text-center">Cargando registros...</td></tr>`;

    try 
    {
        const res = await fetch(`${API_CATALOGOS_URL}?tipo=${encodeURIComponent(tipoSolicitado)}`, {
            credentials: 'same-origin',
        });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('Error al cargar datos');

        const data = await res.json();
        if (tipoSolicitado !== catalogoActual) return;

        tablaCatalogo.innerHTML = '';
        if (!Array.isArray(data) || data.length === 0) 
        {
            tablaCatalogo.innerHTML = `<tr><td colspan="${colSpan}" class="text-center">No hay registros activos.</td></tr>`;
            return;
        }

        data.forEach((item) => {
            const tr = document.createElement('tr');
            const idRegistro = item[config.pk];

            if (config.tieneCodigo) 
            {
                const tdCodigo = document.createElement('td');
                const badge = document.createElement('span');
                badge.className = 'badge-codigo';
                badge.textContent = item.codigo;
                tdCodigo.appendChild(badge);

                const tdSimbolo = document.createElement('td');
                const strongSimbolo = document.createElement('strong');
                strongSimbolo.textContent = item.simbolo;
                tdSimbolo.appendChild(strongSimbolo);

                const tdNombre = document.createElement('td');
                tdNombre.textContent = item.nombre;

                tr.appendChild(tdCodigo);
                tr.appendChild(tdSimbolo);
                tr.appendChild(tdNombre);
            } 
            else 
            {
                const tdNombre = document.createElement('td');
                const strongNombre = document.createElement('strong');
                strongNombre.textContent = item.nombre;
                tdNombre.appendChild(strongNombre);

                const tdDescripcion = document.createElement('td');
                if (item.descripcion) 
                {
                    tdDescripcion.textContent = item.descripcion;
                } 
                else 
                {
                    tdDescripcion.appendChild(crearCeldaMuted('Sin descripción'));
                }

                tr.appendChild(tdNombre);
                tr.appendChild(tdDescripcion);
            }

            const tdAcciones = document.createElement('td');
            tdAcciones.className = 'text-center';

            const btnEditar = document.createElement('button');
            btnEditar.type = 'button';
            btnEditar.className = 'btn btn-sm btn-edit';
            btnEditar.dataset.permiso = 'catalogos:escribir';
            btnEditar.textContent = 'Editar';
            btnEditar.addEventListener('click', () => editarRegistro(idRegistro));

            const btnEliminar = document.createElement('button');
            btnEliminar.type = 'button';
            btnEliminar.className = 'btn btn-sm btn-delete';
            btnEliminar.dataset.permiso = 'catalogos:escribir';
            btnEliminar.textContent = 'Eliminar';
            btnEliminar.addEventListener('click', () => eliminarRegistro(idRegistro));

            tdAcciones.appendChild(btnEditar);
            tdAcciones.appendChild(btnEliminar);
            tr.appendChild(tdAcciones);

            tablaCatalogo.appendChild(tr);
        });

        if (typeof aplicarPermisosUI === 'function' && window.usuarioActual) 
        {
            aplicarPermisosUI(window.usuarioActual);
        }
    } 
    catch (err) 
    {
        if (tipoSolicitado !== catalogoActual) return;
        tablaCatalogo.innerHTML = `<tr><td colspan="${colSpan}" class="text-center" style="color:red">Error al cargar datos.</td></tr>`;
    }
}

// Abrir Modal para Crear o Editar
function abrirModal(datos = null) 
{
    const config = CATALOGOS_UI[catalogoActual];
    formCatalogo.reset();
    configurarCamposModal(config);

    if (datos) 
    {
        modalTitulo.textContent = `Editar ${config.etiquetaSingular}`;
        document.getElementById('id_registro').value = datos[config.pk];
        inputNombre.value = datos.nombre || '';

        if (config.tieneCodigo) 
        {
            inputCodigo.value = datos.codigo || '';
            inputSimbolo.value = datos.simbolo || '';
        } 
        else 
        {
            inputDescripcion.value = datos.descripcion || '';
        }
    } 
    else 
    {
        modalTitulo.textContent = `Registrar ${config.etiquetaSingular}`;
        document.getElementById('id_registro').value = '';
    }

    modalCatalogo.classList.add('active');
}

function cerrarModal() 
{
    modalCatalogo.classList.remove('active');
}

// Cargar y abrir formulario en modo edición
async function editarRegistro(id) 
{
    try 
    {
        const res = await fetch(`${API_CATALOGOS_URL}?tipo=${encodeURIComponent(catalogoActual)}&id=${id}`, {
            credentials: 'same-origin',
        });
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
async function guardarRegistro(e) 
{
    e.preventDefault();

    const config = CATALOGOS_UI[catalogoActual];
    const id = document.getElementById('id_registro').value;
    const metodo = id ? 'PUT' : 'POST';

    const payload = {
        tipo: catalogoActual,
        id: id ? parseInt(id, 10) : null,
        nombre: inputNombre.value.trim(),
    };

    if (config.tieneCodigo) 
    {
        payload.codigo = inputCodigo.value.trim().toUpperCase();
        payload.simbolo = inputSimbolo.value.trim();
    } 
    else 
    {
        payload.descripcion = inputDescripcion.value.trim();
    }

    try 
    {
        const res = await fetch(`${API_CATALOGOS_URL}?tipo=${encodeURIComponent(catalogoActual)}`, {
            method: metodo,
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'Ocurrió un error');

        cerrarModal();
        cargarRegistros();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}

// Borrado Lógico (DELETE)
async function eliminarRegistro(id) 
{
    const config = CATALOGOS_UI[catalogoActual];
    if (!confirm(`¿Estás seguro de eliminar este registro de ${config.titulo}? (Esta acción aplicará borrado lógico)`)) return;

    try 
    {
        const res = await fetch(`${API_CATALOGOS_URL}?tipo=${encodeURIComponent(catalogoActual)}&id=${id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'No se pudo eliminar');

        cargarRegistros();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}
