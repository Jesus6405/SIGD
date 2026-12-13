const API_JUGADORES_URL = 'api/jugadores.php';

// Elementos del DOM
const tablaJugadores = document.getElementById('tabla-jugadores');
const modalJugador = document.getElementById('modal-jugador');
const formJugador = document.getElementById('form-jugador');
const modalTitulo = document.getElementById('modal-titulo');
const selectRepresentante = document.getElementById('id_representante');
const selectCategoria = document.getElementById('id_categoria');
const selectEstado = document.getElementById('id_estado_jugador');
const inputFechaNac = document.getElementById('fecha_nacimiento');
const inputFechaIng = document.getElementById('fecha_ingreso');
const hintEdad = document.getElementById('hint-edad');
const hintCategoria = document.getElementById('hint-categoria');
const hintRepresentante = document.getElementById('hint-representante');

let catalogosCache = { representantes: [], categorias: [], estados: [] };

// Event Listeners
document.getElementById('btn-nuevo')?.addEventListener('click', () => abrirModal());
document.getElementById('btn-cerrar-modal').addEventListener('click', cerrarModal);
document.getElementById('btn-cancelar').addEventListener('click', cerrarModal);
formJugador.addEventListener('submit', guardarJugador);

// Restringir a solo dígitos el campo de cédula
formJugador.addEventListener('input', (e) => {
    if (e.target.classList.contains('solo-digitos')) 
    {
        e.target.value = e.target.value.replace(/\D/g, '');
    }
});

inputFechaNac.addEventListener('change', () => actualizarSugerenciaEdadCategoria(true));
selectCategoria.addEventListener('change', () => actualizarSugerenciaEdadCategoria(false));

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;
    cargarJugadores();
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

// Formateo de cédula: ('V', '30123456') => 'V-30.123.456'
function formatearCedula(nacionalidad, dni) 
{
    if (!dni) return null;
    const conPuntos = String(dni).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return `${nacionalidad || 'V'}-${conPuntos}`;
}

// Formateo de fecha ISO: '2014-05-14' => '14/05/2014'
function formatearFecha(fechaIso) 
{
    if (!fechaIso || !String(fechaIso).includes('-')) return '-';
    const [anio, mes, dia] = String(fechaIso).split('-');
    if (!anio || !mes || !dia) return fechaIso;
    return `${dia}/${mes}/${anio}`;
}

// Fecha actual local en formato YYYY-MM-DD
function fechaLocalHoy() 
{
    const hoy = new Date();
    const anio = hoy.getFullYear();
    const mes = String(hoy.getMonth() + 1).padStart(2, '0');
    const dia = String(hoy.getDate()).padStart(2, '0');
    return `${anio}-${mes}-${dia}`;
}

// Calcula la edad actual en años a partir de YYYY-MM-DD
function calcularEdad(fechaIso) 
{
    if (!fechaIso || !/^\d{4}-\d{2}-\d{2}$/.test(fechaIso)) return null;
    const [anio, mes, dia] = fechaIso.split('-').map(Number);
    const hoy = new Date();
    const nacimiento = new Date(anio, mes - 1, dia);
    if (nacimiento > hoy) return null;

    let edad = hoy.getFullYear() - anio;
    const difMes = (hoy.getMonth() + 1) - mes;
    if (difMes < 0 || (difMes === 0 && hoy.getDate() < dia)) 
    {
        edad -= 1;
    }
    return edad >= 0 ? edad : null;
}

function claseBadgeEstado(estadoNombre) 
{
    const nombre = String(estadoNombre || '').trim().toLowerCase();
    if (nombre === 'activo') return 'badge-estado badge-estado-activo';
    if (nombre === 'inactivo') return 'badge-estado badge-estado-inactivo';
    if (nombre === 'lesionado') return 'badge-estado badge-estado-lesionado';
    if (nombre === 'suspendido') return 'badge-estado badge-estado-suspendido';
    return 'badge-estado';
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
        const res = await fetch(`${API_JUGADORES_URL}?catalogos=1`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('No se pudieron cargar los catálogos');
        catalogosCache = await res.json();
    } 
    catch (err) 
    {
        catalogosCache = { representantes: [], categorias: [], estados: [] };
    }
}

function poblarSelectRepresentantes(idSeleccionado = '') 
{
    const reps = catalogosCache.representantes || [];
    selectRepresentante.innerHTML = '<option value="">Seleccione un representante...</option>';

    reps.forEach((rep) => {
        const opt = document.createElement('option');
        opt.value = String(rep.id_representante);
        opt.textContent = `${rep.nombre} ${rep.apellido} (${rep.nacionalidad}-${rep.dni})`;
        if (String(rep.id_representante) === String(idSeleccionado)) 
        {
            opt.selected = true;
        }
        selectRepresentante.appendChild(opt);
    });

    if (hintRepresentante) 
    {
        hintRepresentante.textContent = reps.length > 0
            ? 'Representante legal o tutor del jugador.'
            : 'No hay representantes activos registrados.';
    }
}

function poblarSelectCategorias(idSeleccionado = '') 
{
    const cats = catalogosCache.categorias || [];
    selectCategoria.innerHTML = '<option value="">Seleccione una categoría...</option>';

    cats.forEach((cat) => {
        const opt = document.createElement('option');
        opt.value = String(cat.id_categoria);
        opt.textContent = `${cat.nombre} (${cat.edad_min} - ${cat.edad_max} años)`;
        if (String(cat.id_categoria) === String(idSeleccionado)) 
        {
            opt.selected = true;
        }
        selectCategoria.appendChild(opt);
    });

    if (hintCategoria) 
    {
        hintCategoria.textContent = cats.length > 0
            ? 'Categoría deportiva asignada.'
            : 'No hay categorías activas registradas.';
    }
}

function poblarSelectEstados(idSeleccionado = '', esNuevo = false) 
{
    const estados = catalogosCache.estados || [];
    selectEstado.innerHTML = '<option value="">Seleccione un estado...</option>';

    estados.forEach((est) => {
        const opt = document.createElement('option');
        opt.value = String(est.id_estado_jugador);
        opt.textContent = est.nombre;

        if (idSeleccionado !== '' && idSeleccionado !== null && String(est.id_estado_jugador) === String(idSeleccionado)) 
        {
            opt.selected = true;
        } 
        else if (esNuevo && String(est.nombre).toLowerCase() === 'activo') 
        {
            opt.selected = true;
        }
        selectEstado.appendChild(opt);
    });
}

function actualizarSugerenciaEdadCategoria(autoseleccionar = false) 
{
    const fechaNac = inputFechaNac.value;
    const edad = calcularEdad(fechaNac);
    const cats = catalogosCache.categorias || [];

    if (!fechaNac) 
    {
        hintEdad.textContent = 'Ingresa la fecha para calcular la edad.';
    } 
    else if (edad === null) 
    {
        hintEdad.textContent = 'La fecha de nacimiento no puede ser futura.';
    } 
    else 
    {
        hintEdad.textContent = `Edad calculada: ${edad} ${edad === 1 ? 'año' : 'años'}.`;
    }

    if (autoseleccionar && edad !== null && !selectCategoria.value) 
    {
        const coincidente = cats.find(
            (c) => edad >= Number(c.edad_min) && edad <= Number(c.edad_max)
        );
        if (coincidente) 
        {
            selectCategoria.value = String(coincidente.id_categoria);
        }
    }

    if (cats.length === 0) 
    {
        hintCategoria.textContent = 'No hay categorías activas registradas.';
        return;
    }

    if (selectCategoria.value && edad !== null) 
    {
        const catSel = cats.find((c) => String(c.id_categoria) === String(selectCategoria.value));
        if (catSel && (edad < Number(catSel.edad_min) || edad > Number(catSel.edad_max))) 
        {
            hintCategoria.textContent = `Nota: la edad (${edad} años) está fuera del rango sugerido (${catSel.edad_min}-${catSel.edad_max} años).`;
            return;
        }
    }

    hintCategoria.textContent = 'Categoría deportiva asignada.';
}

// Cargar listado general
async function cargarJugadores() 
{
    try 
    {
        const res = await fetch(API_JUGADORES_URL, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('Error al cargar datos');

        const data = await res.json();
        tablaJugadores.innerHTML = '';

        if (!Array.isArray(data) || data.length === 0) 
        {
            tablaJugadores.innerHTML = '<tr><td colspan="7" class="text-center">No hay registros activos.</td></tr>';
            return;
        }

        data.forEach((jug) => {
            const tr = document.createElement('tr');

            const tdCedula = document.createElement('td');
            const cedula = formatearCedula(jug.nacionalidad, jug.dni);
            if (cedula) 
            {
                const strongCed = document.createElement('strong');
                strongCed.textContent = cedula;
                tdCedula.appendChild(strongCed);
            } 
            else 
            {
                tdCedula.appendChild(crearCeldaMuted('Sin cédula'));
            }

            const tdNombre = document.createElement('td');
            tdNombre.textContent = `${jug.nombre} ${jug.apellido}`;

            const tdNacimiento = document.createElement('td');
            const edad = calcularEdad(jug.fecha_nacimiento);
            const fechaFmt = formatearFecha(jug.fecha_nacimiento);
            tdNacimiento.textContent = edad !== null ? `${fechaFmt} (${edad} años)` : fechaFmt;

            const tdCategoria = document.createElement('td');
            if (jug.categoria_nombre) 
            {
                tdCategoria.textContent = jug.categoria_nombre;
            } 
            else 
            {
                tdCategoria.appendChild(crearCeldaMuted('Sin categoría'));
            }

            const tdRepresentante = document.createElement('td');
            if (jug.representante_nombre_completo) 
            {
                tdRepresentante.textContent = jug.representante_dni
                    ? `${jug.representante_nombre_completo} (${jug.representante_nacionalidad}-${jug.representante_dni})`
                    : jug.representante_nombre_completo;
            } 
            else 
            {
                tdRepresentante.appendChild(crearCeldaMuted('Sin representante'));
            }

            const tdEstado = document.createElement('td');
            const spanEstado = document.createElement('span');
            spanEstado.className = claseBadgeEstado(jug.estado_nombre);
            spanEstado.textContent = jug.estado_nombre || 'Sin estado';
            tdEstado.appendChild(spanEstado);

            const tdAcciones = document.createElement('td');
            tdAcciones.className = 'text-center';

            const btnEditar = document.createElement('button');
            btnEditar.type = 'button';
            btnEditar.className = 'btn btn-sm btn-edit';
            btnEditar.dataset.roles = 'Administrador,Asistente';
            btnEditar.textContent = 'Editar';
            btnEditar.addEventListener('click', () => editarJugador(jug.id_jugador));

            const btnEliminar = document.createElement('button');
            btnEliminar.type = 'button';
            btnEliminar.className = 'btn btn-sm btn-delete';
            btnEliminar.dataset.roles = 'Administrador,Asistente';
            btnEliminar.textContent = 'Eliminar';
            btnEliminar.addEventListener('click', () => eliminarJugador(jug.id_jugador));

            tdAcciones.appendChild(btnEditar);
            tdAcciones.appendChild(btnEliminar);

            tr.appendChild(tdCedula);
            tr.appendChild(tdNombre);
            tr.appendChild(tdNacimiento);
            tr.appendChild(tdCategoria);
            tr.appendChild(tdRepresentante);
            tr.appendChild(tdEstado);
            tr.appendChild(tdAcciones);

            tablaJugadores.appendChild(tr);
        });

        if (typeof aplicarPermisosUI === 'function' && window.usuarioActual) 
        {
            aplicarPermisosUI(window.usuarioActual.rol);
        }
    } 
    catch (err) 
    {
        tablaJugadores.innerHTML = '<tr><td colspan="7" class="text-center" style="color:red">Error al cargar datos.</td></tr>';
    }
}

// Abrir Modal para Crear o Editar
async function abrirModal(datos = null) 
{
    formJugador.reset();
    await cargarCatalogos();

    if (datos) 
    {
        modalTitulo.textContent = 'Editar Jugador';
        document.getElementById('id_jugador').value = datos.id_jugador;
        document.getElementById('nacionalidad').value = datos.nacionalidad || 'V';
        document.getElementById('dni').value = datos.dni || '';
        document.getElementById('nombre').value = datos.nombre || '';
        document.getElementById('apellido').value = datos.apellido || '';
        inputFechaNac.value = datos.fecha_nacimiento || '';
        inputFechaIng.value = datos.fecha_ingreso || '';

        poblarSelectRepresentantes(datos.id_representante);
        poblarSelectCategorias(datos.id_categoria);
        poblarSelectEstados(datos.id_estado_jugador, false);
        actualizarSugerenciaEdadCategoria(false);
    } 
    else 
    {
        modalTitulo.textContent = 'Registrar Jugador';
        document.getElementById('id_jugador').value = '';
        document.getElementById('nacionalidad').value = 'V';
        inputFechaIng.value = fechaLocalHoy();

        poblarSelectRepresentantes();
        poblarSelectCategorias();
        poblarSelectEstados('', true);
        actualizarSugerenciaEdadCategoria(false);
    }

    modalJugador.classList.add('active');
}

function cerrarModal() 
{
    modalJugador.classList.remove('active');
}

// Cargar y abrir formulario en modo edición
async function editarJugador(id) 
{
    try 
    {
        const res = await fetch(`${API_JUGADORES_URL}?id=${id}`, { credentials: 'same-origin' });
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
async function guardarJugador(e) 
{
    e.preventDefault();

    const id = document.getElementById('id_jugador').value;
    const metodo = id ? 'PUT' : 'POST';
    const dniValor = document.getElementById('dni').value.trim();

    const payload = {
        id_jugador: id ? parseInt(id, 10) : null,
        id_representante: parseInt(selectRepresentante.value, 10) || 0,
        id_categoria: parseInt(selectCategoria.value, 10) || 0,
        id_estado_jugador: parseInt(selectEstado.value, 10) || 0,
        nacionalidad: dniValor ? document.getElementById('nacionalidad').value : null,
        dni: dniValor || null,
        nombre: document.getElementById('nombre').value.trim(),
        apellido: document.getElementById('apellido').value.trim(),
        fecha_nacimiento: inputFechaNac.value,
        fecha_ingreso: inputFechaIng.value,
    };

    try 
    {
        const res = await fetch(API_JUGADORES_URL, {
            method: metodo,
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'Ocurrió un error');

        cerrarModal();
        cargarJugadores();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}

// Borrado Lógico (DELETE)
async function eliminarJugador(id) 
{
    if (!confirm('¿Estás seguro de eliminar este jugador? (Esta acción aplicará borrado lógico)')) return;

    try 
    {
        const res = await fetch(`${API_JUGADORES_URL}?id=${id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'No se pudo eliminar');

        cargarJugadores();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}
