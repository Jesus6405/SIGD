const API_DASHBOARD_URL = 'api/dashboard.php';

const MESES_ES = [
    '', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
    'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
];

const dashboardSubtitulo = document.getElementById('dashboard-subtitulo');
const contenedorTarjetas = document.getElementById('dashboard-tarjetas');
const dashboardVacio = document.getElementById('dashboard-vacio');
const panelUltimosPagos = document.getElementById('panel-ultimos-pagos');
const tablaUltimosPagos = document.getElementById('tabla-ultimos-pagos');
const panelCategorias = document.getElementById('panel-categorias');
const tablaResumenCategorias = document.getElementById('tabla-resumen-categorias');

document.addEventListener('DOMContentLoaded', async () => {
    const usuario = window.sesionVerificada ? await window.sesionVerificada : null;
    if (!usuario) return;
    cargarDashboard(usuario);
});

function formatearFechaCorta(fechaMysql) 
{
    if (!fechaMysql) return '-';
    const fecha = String(fechaMysql).trim().split(/[ T]/)[0] || '';
    const [anio, mes, dia] = fecha.split('-');
    if (!anio || !mes || !dia) return fechaMysql;
    return `${dia}/${mes}/${anio}`;
}

function formatearMonto(valor) 
{
    const num = Number(valor);
    if (!Number.isFinite(num)) return '0,00';
    return num.toLocaleString('es-VE', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });
}

function renderizarTarjetas(tarjetas) 
{
    contenedorTarjetas.innerHTML = '';

    if (!Array.isArray(tarjetas) || tarjetas.length === 0) 
    {
        contenedorTarjetas.hidden = true;
        dashboardVacio.hidden = false;
        return;
    }

    contenedorTarjetas.hidden = false;
    dashboardVacio.hidden = true;

    tarjetas.forEach((t) => {
        const card = document.createElement('a');
        card.href = t.ruta || 'index.html';
        card.className = `stat-card stat-card-${t.color || 'blue'}`;

        const top = document.createElement('div');
        const titulo = document.createElement('div');
        titulo.className = 'stat-card-title';
        titulo.textContent = t.titulo;

        const valor = document.createElement('div');
        valor.className = 'stat-card-value';
        valor.textContent = t.valor;

        top.appendChild(titulo);
        top.appendChild(valor);

        const detalle = document.createElement('div');
        detalle.className = 'stat-card-detail';
        detalle.textContent = t.detalle || '';

        card.appendChild(top);
        card.appendChild(detalle);
        contenedorTarjetas.appendChild(card);
    });
}

function renderizarUltimosPagos(pagos) 
{
    if (!Array.isArray(pagos)) 
    {
        panelUltimosPagos.hidden = true;
        return;
    }

    panelUltimosPagos.hidden = false;
    tablaUltimosPagos.innerHTML = '';

    if (pagos.length === 0) 
    {
        tablaUltimosPagos.innerHTML = '<tr><td colspan="4" class="text-center">Sin pagos registrados aún.</td></tr>';
        return;
    }

    pagos.forEach((p) => {
        const tr = document.createElement('tr');

        const tdFecha = document.createElement('td');
        tdFecha.textContent = formatearFechaCorta(p.fecha_pago);

        const tdJugador = document.createElement('td');
        tdJugador.textContent = p.jugador_nombre || '-';

        const tdConcepto = document.createElement('td');
        tdConcepto.textContent = p.concepto_nombre || '-';

        const tdMonto = document.createElement('td');
        const strong = document.createElement('strong');
        const prefijo = p.moneda_simbolo ? `${p.moneda_simbolo} ` : '';
        const sufijo = p.moneda_codigo ? ` ${p.moneda_codigo}` : '';
        strong.textContent = `${prefijo}${formatearMonto(p.monto)}${sufijo}`;
        tdMonto.appendChild(strong);

        tr.appendChild(tdFecha);
        tr.appendChild(tdJugador);
        tr.appendChild(tdConcepto);
        tr.appendChild(tdMonto);
        tablaUltimosPagos.appendChild(tr);
    });
}

function renderizarResumenCategorias(categorias) 
{
    if (!Array.isArray(categorias)) 
    {
        panelCategorias.hidden = true;
        return;
    }

    panelCategorias.hidden = false;
    tablaResumenCategorias.innerHTML = '';

    if (categorias.length === 0) 
    {
        tablaResumenCategorias.innerHTML = '<tr><td colspan="3" class="text-center">Sin categorías activas.</td></tr>';
        return;
    }

    categorias.forEach((c) => {
        const tr = document.createElement('tr');

        const tdNombre = document.createElement('td');
        const strong = document.createElement('strong');
        strong.textContent = c.nombre;
        tdNombre.appendChild(strong);

        const tdRango = document.createElement('td');
        tdRango.textContent = `${c.edad_min} - ${c.edad_max} años`;

        const tdTotal = document.createElement('td');
        tdTotal.className = 'text-center';
        const total = Number(c.total_jugadores) || 0;
        const badge = document.createElement('span');
        badge.className = total > 0 ? 'badge-estado badge-estado-activo' : 'badge-estado badge-estado-inactivo';
        badge.textContent = String(total);
        tdTotal.appendChild(badge);

        tr.appendChild(tdNombre);
        tr.appendChild(tdRango);
        tr.appendChild(tdTotal);
        tablaResumenCategorias.appendChild(tr);
    });
}

async function cargarDashboard(usuario) 
{
    try 
    {
        const res = await fetch(API_DASHBOARD_URL, { credentials: 'same-origin' });
        if (res.status === 401) 
        {
            window.location.replace('login.html');
            return;
        }
        if (!res.ok) throw new Error('Error al cargar resumen');

        const data = await res.json();
        const mesNombre = MESES_ES[Number(data.periodo?.mes)] || '';
        const anio = data.periodo?.anio || '';
        const nombreUsuario = `${usuario.nombre} ${usuario.apellido}`.trim();

        dashboardSubtitulo.textContent = mesNombre && anio
            ? `Bienvenido, ${nombreUsuario} · Resumen de ${mesNombre} ${anio}`
            : `Bienvenido, ${nombreUsuario} · Resumen general del club`;

        renderizarTarjetas(data.tarjetas);
        renderizarUltimosPagos(data.ultimos_pagos);
        renderizarResumenCategorias(data.resumen_categorias);
    } 
    catch (err) 
    {
        dashboardSubtitulo.textContent = 'No se pudo cargar el resumen del club.';
    }
}
