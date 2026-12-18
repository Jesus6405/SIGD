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
const alertaCuota = document.getElementById('alerta-cuota-pendiente');
const alertaCuotaTitulo = document.getElementById('alerta-cuota-titulo');
const alertaCuotaTexto = document.getElementById('alerta-cuota-texto');
const btnAplicarCuota = document.getElementById('btn-aplicar-cuota');
const filtroBusqueda = document.getElementById('filtro-busqueda');
const filtroMes = document.getElementById('filtro-mes');
const filtroAnio = document.getElementById('filtro-anio');
const btnMesActual = document.getElementById('btn-mes-actual');
const btnLimpiarFiltro = document.getElementById('btn-limpiar-filtro');

let catalogosCache = { jugadores: [], conceptos: [], monedas: [], metodos: [] };
let planPendienteActual = null;
let consultaCuotaSeq = 0;
let timerBusqueda = null;

// Event Listeners
document.getElementById('btn-nuevo')?.addEventListener('click', () => abrirModal());
document.getElementById('btn-cerrar-modal').addEventListener('click', cerrarModal);
document.getElementById('btn-cancelar').addEventListener('click', cerrarModal);
formPago.addEventListener('submit', guardarPago);
filtroBusqueda.addEventListener('input', () => {
    clearTimeout(timerBusqueda);
    const delay = filtroBusqueda.value.trim() === '' ? 0 : 250;
    timerBusqueda = setTimeout(() => {
        aplicarCambioFiltro();
    }, delay);
});
filtroMes.addEventListener('change', aplicarCambioFiltro);
filtroAnio.addEventListener('change', aplicarCambioFiltro);
btnMesActual.addEventListener('click', seleccionarMesActual);
btnLimpiarFiltro.addEventListener('click', limpiarFiltros);
selectJugador.addEventListener('change', verificarPlanCuotasPendiente);
selectConcepto.addEventListener('change', verificarPlanCuotasPendiente);
btnAplicarCuota.addEventListener('click', aplicarCuotaSugerida);
inputNumeroCuota.addEventListener('input', actualizarEstadoBannerCuota);
inputTotalCuotas.addEventListener('input', actualizarEstadoBannerCuota);
selectMoneda.addEventListener('change', actualizarHintTasa);
inputMonto.addEventListener('input', actualizarHintTasa);
inputTasaCambio.addEventListener('input', actualizarHintTasa);

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;
    await cargarAniosFiltro();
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

function ocultarAlertaCuota() 
{
    consultaCuotaSeq += 1;
    planPendienteActual = null;
    alertaCuota.hidden = true;
    alertaCuota.classList.remove('alert-suggestion-applied');
    alertaCuotaTexto.textContent = '';
}

function actualizarEstadoBannerCuota() 
{
    if (!planPendienteActual) return;

    const esSugerida =
        Number(inputNumeroCuota.value) === Number(planPendienteActual.siguiente_cuota) &&
        Number(inputTotalCuotas.value) === Number(planPendienteActual.total_cuotas);

    if (esSugerida) 
    {
        alertaCuota.classList.add('alert-suggestion-applied');
        alertaCuotaTitulo.textContent = `Cuota ${planPendienteActual.siguiente_cuota} de ${planPendienteActual.total_cuotas} aplicada`;
        btnAplicarCuota.hidden = true;
    } 
    else 
    {
        alertaCuota.classList.remove('alert-suggestion-applied');
        alertaCuotaTitulo.textContent = 'Plan de cuotas pendiente detectado';
        btnAplicarCuota.hidden = false;
    }
}

function mostrarAlertaCuota(plan) 
{
    planPendienteActual = plan;

    const pagadasStr = (plan.cuotas_pagadas || []).join(', ');
    const faltantesTxt = plan.cantidad_faltantes === 1 ? 'falta 1 cuota' : `faltan ${plan.cantidad_faltantes} cuotas`;
    let detalleUltimo = '';

    if (plan.ultimo_pago) 
    {
        const simbolo = plan.ultimo_pago.moneda_simbolo ? `${plan.ultimo_pago.moneda_simbolo} ` : '';
        const codigo = plan.ultimo_pago.moneda_codigo ? ` (${plan.ultimo_pago.moneda_codigo})` : '';
        detalleUltimo = ` Último registro: cuota ${plan.ultimo_pago.numero_cuota}/${plan.ultimo_pago.total_cuotas} por ${simbolo}${formatearMonto(plan.ultimo_pago.monto, 2)}${codigo} el ${formatearFechaHora(plan.ultimo_pago.fecha_pago)}.`;
    }

    alertaCuotaTexto.textContent = `Ya se registró la cuota ${pagadasStr} de ${plan.total_cuotas} para este concepto (${faltantesTxt}).${detalleUltimo}`;
    btnAplicarCuota.textContent = `Autorrellenar cuota ${plan.siguiente_cuota} de ${plan.total_cuotas}`;
    alertaCuota.hidden = false;
    actualizarEstadoBannerCuota();
}

function aplicarCuotaSugerida() 
{
    if (!planPendienteActual) return;

    inputNumeroCuota.value = planPendienteActual.siguiente_cuota;
    inputTotalCuotas.value = planPendienteActual.total_cuotas;
    actualizarEstadoBannerCuota();

    if (!inputMonto.value) 
    {
        inputMonto.focus();
    }
}

async function verificarPlanCuotasPendiente() 
{
    const idPagoActual = document.getElementById('id_pago').value;
    if (idPagoActual) 
    {
        ocultarAlertaCuota();
        return;
    }

    const idJugador = parseInt(selectJugador.value, 10) || 0;
    const idConcepto = parseInt(selectConcepto.value, 10) || 0;

    if (idJugador <= 0 || idConcepto <= 0) 
    {
        ocultarAlertaCuota();
        return;
    }

    const seqActual = ++consultaCuotaSeq;

    try 
    {
        const res = await fetch(
            `${API_PAGOS_URL}?pendiente_cuota=1&id_jugador=${idJugador}&id_concepto_pago=${idConcepto}`,
            { credentials: 'same-origin' }
        );
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('No se pudo verificar el estado de cuotas');

        const data = await res.json();
        if (seqActual !== consultaCuotaSeq) return;

        if (data.tiene_plan_pendiente && data.plan) 
        {
            mostrarAlertaCuota(data.plan);
        } 
        else 
        {
            ocultarAlertaCuota();
        }
    } 
    catch (err) 
    {
        if (seqActual === consultaCuotaSeq) 
        {
            ocultarAlertaCuota();
        }
    }
}

function hayFiltroActivo() 
{
    return Boolean(filtroBusqueda.value.trim() || filtroMes.value || filtroAnio.value);
}

function actualizarControlesFiltro() 
{
    btnLimpiarFiltro.hidden = !hayFiltroActivo();
}

function obtenerNombreMes(mesNum) 
{
    const opt = Array.from(filtroMes.options).find((o) => o.value === String(mesNum));
    return opt ? opt.textContent : '';
}

function describirPeriodoActivo() 
{
    const mes = filtroMes.value;
    const anio = filtroAnio.value;
    if (mes && anio) return `${obtenerNombreMes(mes)} ${anio}`;
    if (mes) return `${obtenerNombreMes(mes)} (todos los años)`;
    if (anio) return `Año ${anio}`;
    return '';
}

async function cargarAniosFiltro() 
{
    const anioActual = new Date().getFullYear();
    const seleccionadoPrevio = filtroAnio.value;
    let anios = [anioActual];

    try 
    {
        const res = await fetch(`${API_PAGOS_URL}?anios=1`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (res.ok) 
        {
            const data = await res.json();
            if (Array.isArray(data.anios)) 
            {
                anios = Array.from(new Set([anioActual, ...data.anios.map(Number)])).filter(Boolean);
            }
        }
    } 
    catch (err) 
    {
        // Si falla la consulta de años, mantener al menos el año actual
    }

    anios.sort((a, b) => b - a);
    filtroAnio.innerHTML = '<option value="">Todos</option>';
    anios.forEach((anio) => {
        const opt = document.createElement('option');
        opt.value = String(anio);
        opt.textContent = String(anio);
        if (String(anio) === seleccionadoPrevio) 
        {
            opt.selected = true;
        }
        filtroAnio.appendChild(opt);
    });

    actualizarControlesFiltro();
}

function aplicarCambioFiltro() 
{
    actualizarControlesFiltro();
    cargarPagos();
}

function seleccionarMesActual() 
{
    const hoy = new Date();
    const mes = String(hoy.getMonth() + 1);
    const anio = String(hoy.getFullYear());

    if (!Array.from(filtroAnio.options).some((opt) => opt.value === anio)) 
    {
        const opt = document.createElement('option');
        opt.value = anio;
        opt.textContent = anio;
        filtroAnio.appendChild(opt);
    }

    filtroMes.value = mes;
    filtroAnio.value = anio;
    aplicarCambioFiltro();
}

function limpiarFiltros() 
{
    clearTimeout(timerBusqueda);
    filtroBusqueda.value = '';
    filtroMes.value = '';
    filtroAnio.value = '';
    aplicarCambioFiltro();
}

function actualizarResumenPagos(pagos) 
{
    const periodo = describirPeriodoActivo();
    const busqueda = filtroBusqueda.value.trim();
    const etiquetas = [
        periodo,
        busqueda ? `Búsqueda: "${busqueda}"` : '',
    ].filter(Boolean);
    const prefijoFiltro = etiquetas.length > 0 ? `[${etiquetas.join(' · ')}] ` : '';

    if (!Array.isArray(pagos) || pagos.length === 0) 
    {
        resumenPagos.textContent = etiquetas.length > 0
            ? `${prefijoFiltro}0 pagos encontrados con los filtros aplicados.`
            : '0 pagos registrados.';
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

    resumenPagos.textContent = `${prefijoFiltro}${pagos.length} ${pagos.length === 1 ? 'pago registrado' : 'pagos registrados'} · ${resumenMonedas}`;
}

// Cargar listado general (aplicando búsqueda y filtro por mes/año si están activos)
async function cargarPagos() 
{
    try 
    {
        const params = new URLSearchParams();
        const busqueda = filtroBusqueda.value.trim();
        if (busqueda) params.set('busqueda', busqueda);
        if (filtroMes.value) params.set('mes', filtroMes.value);
        if (filtroAnio.value) params.set('anio', filtroAnio.value);
        const query = params.toString() ? `?${params.toString()}` : '';

        const res = await fetch(`${API_PAGOS_URL}${query}`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) throw new Error('Error al cargar datos');

        const data = await res.json();
        tablaPagos.innerHTML = '';

        if (!Array.isArray(data) || data.length === 0) 
        {
            actualizarResumenPagos([]);
            const msgVacio = hayFiltroActivo()
                ? 'No hay pagos que coincidan con los filtros seleccionados.'
                : 'No hay registros activos.';
            tablaPagos.innerHTML = `<tr><td colspan="7" class="text-center">${msgVacio}</td></tr>`;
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
            btnEditar.dataset.permiso = 'pagos:escribir';
            btnEditar.textContent = 'Editar';
            btnEditar.addEventListener('click', () => editarPago(pago.id_pago));

            const btnEliminar = document.createElement('button');
            btnEliminar.type = 'button';
            btnEliminar.className = 'btn btn-sm btn-delete';
            btnEliminar.dataset.permiso = 'pagos:escribir';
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
            aplicarPermisosUI(window.usuarioActual);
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
    ocultarAlertaCuota();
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
    let confirmarNuevoPlan = false;

    if (!id && planPendienteActual) 
    {
        const cuotaYaPagada = (planPendienteActual.cuotas_pagadas || []).includes(numeroCuota);
        if (totalCuotas === Number(planPendienteActual.total_cuotas) && cuotaYaPagada) 
        {
            alert(`La cuota ${numeroCuota} de ${totalCuotas} ya fue registrada para este jugador y concepto. Usa "Autorrellenar cuota ${planPendienteActual.siguiente_cuota} de ${totalCuotas}" para continuar el plan.`);
            return;
        }

        if (totalCuotas !== Number(planPendienteActual.total_cuotas)) 
        {
            const confirmar = confirm(
                `Este jugador ya tiene un plan pendiente para este concepto (siguiente cuota: ${planPendienteActual.siguiente_cuota} de ${planPendienteActual.total_cuotas}).\n\n¿Deseas registrar este pago como un plan distinto (${numeroCuota}/${totalCuotas}) en lugar de completar el plan pendiente?`
            );
            if (!confirmar) return;
            confirmarNuevoPlan = true;
        }
    }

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
        confirmar_nuevo_plan: confirmarNuevoPlan,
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
        if (!res.ok) 
        {
            if (res.status === 409 && resultado.plan_pendiente && !id) 
            {
                mostrarAlertaCuota(resultado.plan_pendiente);
            }
            throw new Error(resultado.error || 'Ocurrió un error');
        }

        cerrarModal();
        await cargarAniosFiltro();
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

        await cargarAniosFiltro();
        cargarPagos();
    } 
    catch (err) 
    {
        alert('Error: ' + err.message);
    }
}
