const API_PAGOS_URL = 'api/pagos.php';

// Elementos del DOM
const tablaPagos = document.getElementById('tabla-pagos');
const resumenPagos = document.getElementById('resumen-pagos');
const modalPago = document.getElementById('modal-pago');
const formPago = document.getElementById('form-pago');
const modalTitulo = document.getElementById('modal-titulo');
const selectJugador = document.getElementById('id_jugador');
const selectConcepto = document.getElementById('id_concepto_pago');
const selectMoneda = document.getElementById('id_moneda');
const selectMetodo = document.getElementById('id_metodo_pago');
const inputMonto = document.getElementById('monto');
const inputTasaCambio = document.getElementById('tasa_cambio');
const inputNumeroCuota = document.getElementById('numero_cuota');
const inputTotalCuotas = document.getElementById('total_cuotas');
const inputReferencia = document.getElementById('referencia');
const inputFechaPago = document.getElementById('fecha_pago');
const hintJugador = document.getElementById('hint-jugador');
const hintTasa = document.getElementById('hint-tasa');

let catalogosCache = { jugadores: [], conceptos: [], monedas: [], metodos: [] };

// Event Listeners
document.getElementById('btn-nuevo')?.addEventListener('click', () => abrirModal());
document.getElementById('btn-cerrar-modal').addEventListener('click', cerrarModal);
document.getElementById('btn-cancelar').addEventListener('click', cerrarModal);
formPago.addEventListener('submit', guardarPago);
selectMoneda.addEventListener('change', actualizarHintTasa);
inputMonto.addEventListener('input', actualizarHintTasa);
inputTasaCambio.addEventListener('input', actualizarHintTasa);

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;
    cargarPagos();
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
        window.location.replace('index.html');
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

function formatearMonto(valor, decimales = 2) 
{
    const num = Number(valor);
    if (!Number.isFinite(num)) return '0,00';
    return num.toLocaleString('es-VE', {
        minimumFractionDigits: decimales,
        maximumFractionDigits: decimales,
    });
}

// Fecha y hora local actual para <input type="datetime-local">: YYYY-MM-DDTHH:MM
function fechaHoraLocalActual() 
{
    const ahora = new Date();
    const anio = ahora.getFullYear();
    const mes = String(ahora.getMonth() + 1).padStart(2, '0');
    const dia = String(ahora.getDate()).padStart(2, '0');
    const hora = String(ahora.getHours()).padStart(2, '0');
    const min = String(ahora.getMinutes()).padStart(2, '0');
    return `${anio}-${mes}-${dia}T${hora}:${min}`;
}

// Convierte 'YYYY-MM-DD HH:MM:SS' a 'YYYY-MM-DDTHH:MM'
function aInputDatetimeLocal(fechaMysql) 
{
    if (!fechaMysql) return fechaHoraLocalActual();
    return String(fechaMysql).trim().replace(' ', 'T').slice(0, 16);
}

// Formatea 'YYYY-MM-DD HH:MM:SS' a 'DD/MM/YYYY HH:MM'
function formatearFechaHora(fechaMysql) 
{
    if (!fechaMysql) return '-';
    const partes = String(fechaMysql).trim().split(/[ T]/);
    const fecha = partes[0] || '';
    const hora = (partes[1] || '').slice(0, 5);
    const [anio, mes, dia] = fecha.split('-');
    if (!anio || !mes || !dia) return fechaMysql;
    return hora ? `${dia}/${mes}/${anio} ${hora}` : `${dia}/${mes}/${anio}`;
}

async function cargarCatalogos() 
{
    try 
    {
        const res = await fetch(`${API_PAGOS_URL}?catalogos=1`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('No se pudieron cargar los catálogos');
        catalogosCache = await res.json();
    } 
    catch (err) 
    {
        catalogosCache = { jugadores: [], conceptos: [], monedas: [], metodos: [] };
    }
}

function poblarSelectJugadores(idSeleccionado = '') 
{
    const jugadores = catalogosCache.jugadores || [];
    selectJugador.innerHTML = '<option value="">Seleccione un jugador...</option>';

    jugadores.forEach((jug) => {
        const opt = document.createElement('option');
        opt.value = String(jug.id_jugador);
        const infoExtra = [
            jug.dni ? `${jug.nacionalidad}-${jug.dni}` : 'Sin cédula',
            jug.categoria_nombre || null,
        ].filter(Boolean).join(' · ');
        opt.textContent = `${jug.nombre} ${jug.apellido} (${infoExtra})`;
        if (String(jug.id_jugador) === String(idSeleccionado)) 
        {
            opt.selected = true;
        }
        selectJugador.appendChild(opt);
    });

    if (hintJugador) 
    {
        hintJugador.textContent = jugadores.length > 0
            ? 'Jugador al que corresponde el pago.'
            : 'No hay jugadores activos registrados.';
    }
}

function poblarSelectSimple(selectEl, items, pkCampo, textoVacio, etiquetaFn, idSeleccionado = '') 
{
    selectEl.innerHTML = `<option value="">${textoVacio}</option>`;
    (items || []).forEach((item) => {
        const opt = document.createElement('option');
        opt.value = String(item[pkCampo]);
        opt.textContent = etiquetaFn(item);
        if (String(item[pkCampo]) === String(idSeleccionado)) 
        {
            opt.selected = true;
        }
        selectEl.appendChild(opt);
    });
}

function actualizarHintTasa() 
{
    const monedaSel = (catalogosCache.monedas || []).find(
        (m) => String(m.id_moneda) === String(selectMoneda.value)
    );
    const monto = parseFloat(inputMonto.value);
    const tasa = parseFloat(inputTasaCambio.value);

    if (monedaSel && String(monedaSel.codigo).toUpperCase() === 'USD') 
    {
        hintTasa.textContent = 'Opcional para pagos en USD.';
        return;
    }

    if (Number.isFinite(monto) && monto > 0 && Number.isFinite(tasa) && tasa > 0) 
    {
        const equiv = monto / tasa;
        hintTasa.textContent = `Referencia equivalente a tasa: $${formatearMonto(equiv, 2)} USD.`;
        return;
    }

    hintTasa.textContent = 'Opcional. Tasa de cambio aplicada si aplica.';
}

function actualizarResumenPagos(pagos) 
{
    if (!Array.isArray(pagos) || pagos.length === 0) 
    {
        resumenPagos.textContent = '0 pagos registrados.';
        return;
    }

    const totalesPorMoneda = {};
    pagos.forEach((p) => {
        const codigo = p.moneda_codigo || 'OTRA';
        const simbolo = p.moneda_simbolo || '';
        if (!totalesPorMoneda[codigo]) 
        {
            totalesPorMoneda[codigo] = { simbolo, total: 0 };
        }
        totalesPorMoneda[codigo].total += Number(p.monto) || 0;
    });

    const resumenMonedas = Object.entries(totalesPorMoneda)
        .map(([codigo, info]) => `${codigo}: ${info.simbolo} ${formatearMonto(info.total, 2)}`.trim())
        .join(' · ');

    resumenPagos.textContent = `${pagos.length} ${pagos.length === 1 ? 'pago registrado' : 'pagos registrados'} · ${resumenMonedas}`;
}

// Cargar listado general
async function cargarPagos() 
{
    try 
    {
        const res = await fetch(API_PAGOS_URL, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('Error al cargar datos');

        const data = await res.json();
        tablaPagos.innerHTML = '';

        if (!Array.isArray(data) || data.length === 0) 
        {
            actualizarResumenPagos([]);
            tablaPagos.innerHTML = '<tr><td colspan="7" class="text-center">No hay registros activos.</td></tr>';
            return;
        }

        actualizarResumenPagos(data);

        data.forEach((pago) => {
            const tr = document.createElement('tr');

            const tdFecha = document.createElement('td');
            tdFecha.textContent = formatearFechaHora(pago.fecha_pago);

            const tdJugador = document.createElement('td');
            if (pago.jugador_nombre_completo) 
            {
                const strongJug = document.createElement('strong');
                strongJug.textContent = pago.jugador_nombre_completo;
                tdJugador.appendChild(strongJug);
                if (pago.jugador_dni) 
                {
                    const divDoc = document.createElement('div');
                    divDoc.className = 'form-hint';
                    divDoc.textContent = `${pago.jugador_nacionalidad}-${pago.jugador_dni}`;
                    tdJugador.appendChild(divDoc);
                }
            } 
            else 
            {
                tdJugador.appendChild(crearCeldaMuted('Jugador no disponible'));
            }

            const tdConcepto = document.createElement('td');
            tdConcepto.textContent = pago.concepto_nombre || '-';

            const tdCuota = document.createElement('td');
            tdCuota.className = 'text-center';
            const badgeCuota = document.createElement('span');
            badgeCuota.className = 'badge-codigo';
            badgeCuota.textContent = `${pago.numero_cuota} / ${pago.total_cuotas}`;
            tdCuota.appendChild(badgeCuota);

            const tdMetodo = document.createElement('td');
            const spanMetodo = document.createElement('div');
            spanMetodo.textContent = pago.metodo_nombre || '-';
            tdMetodo.appendChild(spanMetodo);
            if (pago.referencia) 
            {
                const divRef = document.createElement('div');
                divRef.className = 'form-hint';
                divRef.textContent = `Ref: ${pago.referencia}`;
                tdMetodo.appendChild(divRef);
            }

            const tdMonto = document.createElement('td');
            const strongMonto = document.createElement('strong');
            const prefijo = pago.moneda_simbolo ? `${pago.moneda_simbolo} ` : '';
            const sufijo = pago.moneda_codigo ? ` (${pago.moneda_codigo})` : '';
            strongMonto.textContent = `${prefijo}${formatearMonto(pago.monto, 2)}${sufijo}`;
            tdMonto.appendChild(strongMonto);
            if (pago.tasa_cambio !== null && pago.tasa_cambio !== undefined && Number(pago.tasa_cambio) > 0) 
            {
                const divTasa = document.createElement('div');
                divTasa.className = 'form-hint';
                divTasa.textContent = `Tasa: ${formatearMonto(pago.tasa_cambio, 4)}`;
                tdMonto.appendChild(divTasa);
            }

            const tdAcciones = document.createElement('td');
            tdAcciones.className = 'text-center';

            const btnEditar = document.createElement('button');
            btnEditar.type = 'button';
            btnEditar.className = 'btn btn-sm btn-edit';
            btnEditar.dataset.roles = 'Administrador,Asistente';
            btnEditar.textContent = 'Editar';
            btnEditar.addEventListener('click', () => editarPago(pago.id_pago));

            const btnEliminar = document.createElement('button');
            btnEliminar.type = 'button';
            btnEliminar.className = 'btn btn-sm btn-delete';
            btnEliminar.dataset.roles = 'Administrador,Asistente';
            btnEliminar.textContent = 'Eliminar';
            btnEliminar.addEventListener('click', () => eliminarPago(pago.id_pago));

            tdAcciones.appendChild(btnEditar);
            tdAcciones.appendChild(btnEliminar);

            tr.appendChild(tdFecha);
            tr.appendChild(tdJugador);
            tr.appendChild(tdConcepto);
            tr.appendChild(tdCuota);
            tr.appendChild(tdMetodo);
            tr.appendChild(tdMonto);
            tr.appendChild(tdAcciones);

            tablaPagos.appendChild(tr);
        });

        if (typeof aplicarPermisosUI === 'function' && window.usuarioActual) 
        {
            aplicarPermisosUI(window.usuarioActual.rol);
        }
    } 
    catch (err) 
    {
        resumenPagos.textContent = 'No se pudo cargar el resumen.';
        tablaPagos.innerHTML = '<tr><td colspan="7" class="text-center" style="color:red">Error al cargar datos.</td></tr>';
    }
}

// Abrir Modal para Crear o Editar
async function abrirModal(datos = null) 
{
    formPago.reset();
    await cargarCatalogos();

    if (datos) 
    {
        modalTitulo.textContent = 'Editar Pago';
        document.getElementById('id_pago').value = datos.id_pago;

        poblarSelectJugadores(datos.id_jugador);
        poblarSelectSimple(selectConcepto, catalogosCache.conceptos, 'id_concepto_pago', 'Seleccione un concepto...', (c) => c.nombre, datos.id_concepto_pago);
        poblarSelectSimple(selectMoneda, catalogosCache.monedas, 'id_moneda', 'Seleccione una moneda...', (m) => `${m.codigo} - ${m.nombre} (${m.simbolo})`, datos.id_moneda);
        poblarSelectSimple(selectMetodo, catalogosCache.metodos, 'id_metodo_pago', 'Seleccione un método...', (mp) => mp.nombre, datos.id_metodo_pago);

        inputMonto.value = datos.monto ?? '';
        inputTasaCambio.value = datos.tasa_cambio ?? '';
        inputNumeroCuota.value = datos.numero_cuota ?? 1;
        inputTotalCuotas.value = datos.total_cuotas ?? 1;
        inputReferencia.value = datos.referencia ?? '';
        inputFechaPago.value = aInputDatetimeLocal(datos.fecha_pago);
    } 
    else 
    {
        modalTitulo.textContent = 'Registrar Pago';
        document.getElementById('id_pago').value = '';

        poblarSelectJugadores();
        poblarSelectSimple(selectConcepto, catalogosCache.conceptos, 'id_concepto_pago', 'Seleccione un concepto...', (c) => c.nombre);
        poblarSelectSimple(selectMoneda, catalogosCache.monedas, 'id_moneda', 'Seleccione una moneda...', (m) => `${m.codigo} - ${m.nombre} (${m.simbolo})`);
        poblarSelectSimple(selectMetodo, catalogosCache.metodos, 'id_metodo_pago', 'Seleccione un método...', (mp) => mp.nombre);

        inputNumeroCuota.value = 1;
        inputTotalCuotas.value = 1;
        inputFechaPago.value = fechaHoraLocalActual();
    }

    actualizarHintTasa();
    modalPago.classList.add('active');
}

function cerrarModal() 
{
    modalPago.classList.remove('active');
}

// Cargar y abrir formulario en modo edición
async function editarPago(id) 
{
    try 
    {
        const res = await fetch(`${API_PAGOS_URL}?id=${id}`, { credentials: 'same-origin' });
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
async function guardarPago(e) 
{
    e.preventDefault();

    const numeroCuota = parseInt(inputNumeroCuota.value, 10);
    const totalCuotas = parseInt(inputTotalCuotas.value, 10);
    if (numeroCuota > totalCuotas) 
    {
        alert('Error: El número de cuota no puede ser mayor al total de cuotas.');
        return;
    }

    const id = document.getElementById('id_pago').value;
    const metodo = id ? 'PUT' : 'POST';

    const payload = {
        id_pago: id ? parseInt(id, 10) : null,
        id_jugador: parseInt(selectJugador.value, 10) || 0,
        id_concepto_pago: parseInt(selectConcepto.value, 10) || 0,
        id_moneda: parseInt(selectMoneda.value, 10) || 0,
        id_metodo_pago: parseInt(selectMetodo.value, 10) || 0,
        monto: inputMonto.value.trim(),
        tasa_cambio: inputTasaCambio.value.trim() || null,
        numero_cuota: numeroCuota,
        total_cuotas: totalCuotas,
        referencia: inputReferencia.value.trim(),
        fecha_pago: inputFechaPago.value,
    };

    try 
    {
        const res = await fetch(API_PAGOS_URL, {
            method: metodo,
            headers: { 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify(payload),
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'Ocurrió un error');

        cerrarModal();
        cargarPagos();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}

// Borrado Lógico (DELETE)
async function eliminarPago(id) 
{
    if (!confirm('¿Estás seguro de eliminar este pago? (Esta acción aplicará borrado lógico)')) return;

    try 
    {
        const res = await fetch(`${API_PAGOS_URL}?id=${id}`, {
            method: 'DELETE',
            credentials: 'same-origin',
        });

        if (await manejarRespuestaAuth(res)) return;

        const resultado = await res.json();
        if (!res.ok) throw new Error(resultado.error || 'No se pudo eliminar');

        cargarPagos();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}
