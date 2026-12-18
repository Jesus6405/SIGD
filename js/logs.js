const API_LOGS_URL = 'api/logs.php';

const LOGS_UI = {
    auditoria: {
        titulo: 'Auditoría de Operaciones',
        placeholderBusqueda: 'Buscar usuario, tabla, IP o ID...',
        etiquetaAccionDefault: 'Todas las operaciones',
        columnas: [
            { texto: 'Fecha y Hora' },
            { texto: 'Usuario' },
            { texto: 'Operación' },
            { texto: 'Tabla Afectada' },
            { texto: 'ID Registro', clase: 'text-center' },
            { texto: 'IP' },
        ],
    },
    acceso: {
        titulo: 'Historial de Accesos',
        placeholderBusqueda: 'Buscar usuario, evento, IP o navegador...',
        etiquetaAccionDefault: 'Todos los eventos',
        columnas: [
            { texto: 'Fecha y Hora' },
            { texto: 'Usuario' },
            { texto: 'Evento' },
            { texto: 'IP' },
            { texto: 'Navegador / Cliente' },
        ],
    },
};

const tablaHead = document.getElementById('tabla-head');
const tablaLogs = document.getElementById('tabla-logs');
const logsTitulo = document.getElementById('logs-titulo');
const logsResumen = document.getElementById('logs-resumen');
const inputBusqueda = document.getElementById('filtro-busqueda');
const selectUsuario = document.getElementById('filtro-usuario');
const selectTabla = document.getElementById('filtro-tabla');
const selectAccion = document.getElementById('filtro-accion');
const inputDesde = document.getElementById('filtro-desde');
const inputHasta = document.getElementById('filtro-hasta');
const btnLimpiarFiltros = document.getElementById('btn-limpiar-filtros');
const selectLimite = document.getElementById('filtro-limite');
const btnPrevPagina = document.getElementById('btn-prev-pagina');
const btnNextPagina = document.getElementById('btn-next-pagina');
const paginacionInfo = document.getElementById('paginacion-info');
const btnRefrescar = document.getElementById('btn-refrescar');
const tabBotones = document.querySelectorAll('#logs-tabs .catalog-tab');

let tipoActual = 'auditoria';
let paginaActual = 1;
let totalPaginasActual = 1;
let timerBusqueda = null;
let catalogosCache = { usuarios: [], tablas: [], operaciones: [], eventos: [] };

tabBotones.forEach((btn) => {
    btn.addEventListener('click', () => {
        const tipo = btn.dataset.tipo;
        if (tipo && LOGS_UI[tipo] && tipo !== tipoActual) 
        {
            seleccionarTipoLog(tipo);
        }
    });
});

inputBusqueda.addEventListener('input', () => {
    clearTimeout(timerBusqueda);
    timerBusqueda = setTimeout(() => {
        paginaActual = 1;
        cargarLogs();
    }, 250);
});

[selectUsuario, selectTabla, selectAccion, inputDesde, inputHasta].forEach((ctrl) => {
    ctrl.addEventListener('change', () => {
        paginaActual = 1;
        cargarLogs();
    });
});

selectLimite.addEventListener('change', () => {
    paginaActual = 1;
    cargarLogs();
});

btnLimpiarFiltros.addEventListener('click', limpiarFiltros);
btnRefrescar.addEventListener('click', async () => {
    await cargarCatalogos();
    cargarLogs();
});

btnPrevPagina.addEventListener('click', () => {
    if (paginaActual > 1) 
    {
        paginaActual -= 1;
        cargarLogs();
    }
});

btnNextPagina.addEventListener('click', () => {
    if (paginaActual < totalPaginasActual) 
    {
        paginaActual += 1;
        cargarLogs();
    }
});

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;

    await cargarCatalogos();
    actualizarVistaTipo();
    cargarLogs();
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
        window.location.replace(window.usuarioActual?.ruta_inicio || 'index.html');
        return true;
    }
    return false;
}

function crearTextoMuted(texto) 
{
    const span = document.createElement('span');
    span.style.color = '#94a3b8';
    span.textContent = texto;
    return span;
}

function formatearFechaHora(valor) 
{
    if (!valor) return '-';
    const normalizada = String(valor).replace(' ', 'T');
    const fecha = new Date(normalizada);
    if (Number.isNaN(fecha.getTime())) return String(valor);
    return fecha.toLocaleString('es-VE', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
    });
}

function claseBadgeAccion(accion) 
{
    const clave = String(accion || '').toUpperCase();
    if (['INSERT', 'LOGIN_EXITOSO', 'EMAIL_VERIFICADO', 'RECUPERACION_EXITOSA'].includes(clave)) 
    {
        return 'badge-estado badge-estado-activo';
    }
    if (['UPDATE', 'LOGIN_NO_VERIFICADO', 'RESEND_VERIFICACION'].includes(clave)) 
    {
        return 'badge-estado badge-estado-lesionado';
    }
    if (['SOFT_DELETE', 'LOGIN_FALLIDO'].includes(clave)) 
    {
        return 'badge-estado badge-estado-suspendido';
    }
    if (['LOGOUT', 'RECUPERACION_SOLICITADA'].includes(clave)) 
    {
        return 'badge-estado badge-estado-inactivo';
    }
    return 'badge-estado';
}

function poblarSelectOpciones(selectEl, items, textoDefault, obtenerValor = (i) => i, obtenerEtiqueta = (i) => i) 
{
    const valorPrevio = selectEl.value;
    selectEl.innerHTML = '';

    const optDefault = document.createElement('option');
    optDefault.value = '';
    optDefault.textContent = textoDefault;
    selectEl.appendChild(optDefault);

    items.forEach((item) => {
        const opt = document.createElement('option');
        opt.value = String(obtenerValor(item));
        opt.textContent = String(obtenerEtiqueta(item));
        selectEl.appendChild(opt);
    });

    const existePrevio = Array.from(selectEl.options).some((opt) => opt.value === valorPrevio);
    selectEl.value = existePrevio ? valorPrevio : '';
}

async function cargarCatalogos() 
{
    try 
    {
        const res = await fetch(`${API_LOGS_URL}?catalogos=1`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;
        if (!res.ok) return;

        const data = await res.json();
        catalogosCache = {
            usuarios: Array.isArray(data.usuarios) ? data.usuarios : [],
            tablas: Array.isArray(data.tablas) ? data.tablas : [],
            operaciones: Array.isArray(data.operaciones) ? data.operaciones : [],
            eventos: Array.isArray(data.eventos) ? data.eventos : [],
        };

        poblarSelectOpciones(
            selectUsuario,
            catalogosCache.usuarios,
            'Todos los usuarios',
            (u) => u.id_usuario,
            (u) => {
                const nombre = `${u.nombre || ''} ${u.apellido || ''}`.trim();
                const base = nombre ? `${u.usuario} - ${nombre}` : u.usuario;
                return u.borrado_en ? `${base} (Eliminado)` : base;
            }
        );

        poblarSelectOpciones(selectTabla, catalogosCache.tablas, 'Todas las tablas');
        poblarSelectAcciones();
    } 
    catch (err) 
    {
        // Mantener catálogos actuales si falla una recarga
    }
}

function poblarSelectAcciones() 
{
    const cfg = LOGS_UI[tipoActual];
    const lista = tipoActual === 'auditoria' ? catalogosCache.operaciones : catalogosCache.eventos;
    poblarSelectOpciones(selectAccion, lista, cfg.etiquetaAccionDefault);
}

function actualizarVistaTipo() 
{
    const cfg = LOGS_UI[tipoActual];
    logsTitulo.textContent = cfg.titulo;
    inputBusqueda.placeholder = cfg.placeholderBusqueda;
    selectTabla.hidden = tipoActual !== 'auditoria';

    if (tipoActual !== 'auditoria') 
    {
        selectTabla.value = '';
    }

    poblarSelectAcciones();
    renderizarCabecera();
}

function seleccionarTipoLog(tipo) 
{
    tipoActual = tipo;
    paginaActual = 1;

    tabBotones.forEach((btn) => {
        const activo = btn.dataset.tipo === tipo;
        btn.classList.toggle('active', activo);
        btn.setAttribute('aria-selected', activo ? 'true' : 'false');
    });

    selectAccion.value = '';
    actualizarVistaTipo();
    cargarLogs();
}

function renderizarCabecera() 
{
    const columnas = LOGS_UI[tipoActual].columnas;
    tablaHead.innerHTML = '';
    const tr = document.createElement('tr');

    columnas.forEach((col) => {
        const th = document.createElement('th');
        th.textContent = col.texto;
        if (col.clase) th.className = col.clase;
        tr.appendChild(th);
    });

    tablaHead.appendChild(tr);
}

function hayFiltrosActivos() 
{
    return Boolean(
        inputBusqueda.value.trim()
        || selectUsuario.value
        || (tipoActual === 'auditoria' && selectTabla.value)
        || selectAccion.value
        || inputDesde.value
        || inputHasta.value
    );
}

function limpiarFiltros() 
{
    inputBusqueda.value = '';
    selectUsuario.value = '';
    selectTabla.value = '';
    selectAccion.value = '';
    inputDesde.value = '';
    inputHasta.value = '';
    paginaActual = 1;
    cargarLogs();
}

function construirCeldaUsuario(reg, esAcceso) 
{
    const td = document.createElement('td');

    if (reg.usuario) 
    {
        const strong = document.createElement('strong');
        strong.textContent = reg.usuario;
        td.appendChild(strong);

        const nombreCompleto = `${reg.nombre || ''} ${reg.apellido || ''}`.trim();
        if (nombreCompleto || reg.usuario_borrado) 
        {
            const sub = document.createElement('span');
            sub.className = 'log-subtext';
            sub.textContent = reg.usuario_borrado
                ? `${nombreCompleto || 'Usuario'} (Eliminado)`
                : nombreCompleto;
            td.appendChild(sub);
        }
        return td;
    }

    if (esAcceso && reg.usuario_intentado) 
    {
        const strong = document.createElement('strong');
        strong.textContent = reg.usuario_intentado;
        td.appendChild(strong);

        const sub = document.createElement('span');
        sub.className = 'log-subtext';
        sub.textContent = 'Usuario no registrado';
        td.appendChild(sub);
        return td;
    }

    td.appendChild(crearTextoMuted('Sistema / Anónimo'));
    return td;
}

function construirFilaAuditoria(reg) 
{
    const tr = document.createElement('tr');

    const tdFecha = document.createElement('td');
    tdFecha.textContent = formatearFechaHora(reg.fecha_registro);

    const tdUsuario = construirCeldaUsuario(reg, false);

    const tdOperacion = document.createElement('td');
    const badgeOp = document.createElement('span');
    badgeOp.className = claseBadgeAccion(reg.operacion);
    badgeOp.textContent = reg.operacion;
    tdOperacion.appendChild(badgeOp);

    const tdTabla = document.createElement('td');
    const badgeTabla = document.createElement('span');
    badgeTabla.className = 'badge-codigo';
    badgeTabla.textContent = reg.tabla_afectada;
    tdTabla.appendChild(badgeTabla);

    const tdIdReg = document.createElement('td');
    tdIdReg.className = 'text-center';
    tdIdReg.textContent = `#${reg.id_registro_afectado}`;

    const tdIp = document.createElement('td');
    if (reg.ip) 
    {
        tdIp.textContent = reg.ip;
    } 
    else 
    {
        tdIp.appendChild(crearTextoMuted('No registrada'));
    }

    tr.appendChild(tdFecha);
    tr.appendChild(tdUsuario);
    tr.appendChild(tdOperacion);
    tr.appendChild(tdTabla);
    tr.appendChild(tdIdReg);
    tr.appendChild(tdIp);

    return tr;
}

function construirFilaAcceso(reg) 
{
    const tr = document.createElement('tr');

    const tdFecha = document.createElement('td');
    tdFecha.textContent = formatearFechaHora(reg.fecha_registro);

    const tdUsuario = construirCeldaUsuario(reg, true);

    const tdEvento = document.createElement('td');
    const badgeEv = document.createElement('span');
    badgeEv.className = claseBadgeAccion(reg.evento);
    badgeEv.textContent = reg.evento;
    tdEvento.appendChild(badgeEv);

    const tdIp = document.createElement('td');
    tdIp.textContent = reg.ip || '-';

    const tdUa = document.createElement('td');
    if (reg.user_agent) 
    {
        const divUa = document.createElement('div');
        divUa.className = 'log-user-agent';
        divUa.title = reg.user_agent;
        divUa.textContent = reg.user_agent;
        tdUa.appendChild(divUa);
    } 
    else 
    {
        tdUa.appendChild(crearTextoMuted('No especificado'));
    }

    tr.appendChild(tdFecha);
    tr.appendChild(tdUsuario);
    tr.appendChild(tdEvento);
    tr.appendChild(tdIp);
    tr.appendChild(tdUa);

    return tr;
}

function actualizarPaginacion(pagina, totalPaginas, totalRegistros) 
{
    paginaActual = pagina;
    totalPaginasActual = Math.max(1, totalPaginas);

    const etiqueta = totalRegistros === 1 ? 'registro' : 'registros';
    paginacionInfo.textContent = `Página ${paginaActual} de ${totalPaginasActual} (${totalRegistros} ${etiqueta})`;
    btnPrevPagina.disabled = paginaActual <= 1;
    btnNextPagina.disabled = paginaActual >= totalPaginasActual;
}

async function cargarLogs() 
{
    const columnasCount = LOGS_UI[tipoActual].columnas.length;
    btnLimpiarFiltros.hidden = !hayFiltrosActivos();

    const params = new URLSearchParams({
        tipo: tipoActual,
        pagina: String(paginaActual),
        limite: selectLimite.value || '50',
    });

    const busqueda = inputBusqueda.value.trim();
    if (busqueda) params.set('busqueda', busqueda);
    if (selectUsuario.value) params.set('id_usuario', selectUsuario.value);
    if (inputDesde.value) params.set('fecha_desde', inputDesde.value);
    if (inputHasta.value) params.set('fecha_hasta', inputHasta.value);

    if (tipoActual === 'auditoria') 
    {
        if (selectTabla.value) params.set('tabla', selectTabla.value);
        if (selectAccion.value) params.set('operacion', selectAccion.value);
    } 
    else 
    {
        if (selectAccion.value) params.set('evento', selectAccion.value);
    }

    try 
    {
        const res = await fetch(`${API_LOGS_URL}?${params.toString()}`, { credentials: 'same-origin' });
        if (await manejarRespuestaAuth(res)) return;

        const data = await res.json();
        if (!res.ok) 
        {
            throw new Error(data.error || 'Error al cargar los registros de logs');
        }

        const registros = Array.isArray(data.registros) ? data.registros : [];
        const total = Number(data.total || 0);
        const pagina = Number(data.pagina || 1);
        const totalPaginas = Number(data.total_paginas || 1);

        logsResumen.textContent = total === 0
            ? 'No se encontraron registros con los criterios seleccionados.'
            : `Mostrando ${registros.length} de ${total} ${total === 1 ? 'registro encontrado' : 'registros encontrados'}.`;

        actualizarPaginacion(pagina, totalPaginas, total);
        tablaLogs.innerHTML = '';

        if (registros.length === 0) 
        {
            const tr = document.createElement('tr');
            const td = document.createElement('td');
            td.colSpan = columnasCount;
            td.className = 'text-center';
            td.textContent = 'No hay registros para mostrar.';
            tr.appendChild(td);
            tablaLogs.appendChild(tr);
            return;
        }

        const construirFila = tipoActual === 'auditoria' ? construirFilaAuditoria : construirFilaAcceso;
        registros.forEach((reg) => {
            tablaLogs.appendChild(construirFila(reg));
        });
    } 
    catch (err) 
    {
        logsResumen.textContent = err.message || 'No se pudieron consultar los logs.';
        tablaLogs.innerHTML = '';
        const tr = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = columnasCount;
        td.className = 'text-center';
        td.style.color = '#b91c1c';
        td.textContent = err.message || 'Error al cargar datos.';
        tr.appendChild(td);
        tablaLogs.appendChild(tr);
        actualizarPaginacion(1, 1, 0);
    }
}
