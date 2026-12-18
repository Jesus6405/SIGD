const AUTH_GUARD_URL = 'api/auth.php';

// Evalúa si el usuario autenticado posee permiso de lectura o escritura sobre un módulo.
function tienePermiso(claveModulo, requiereEscritura = false, usuario = window.usuarioActual) 
{
    if (!usuario) return false;
    if (usuario.acceso_total) return true;
    const perm = usuario.permisos && usuario.permisos[claveModulo];
    if (!perm) return false;
    return requiereEscritura ? Boolean(perm.escribir) : Boolean(perm.leer);
}

// Elimina del DOM cualquier elemento cuyo atributo data-permiso (o data-roles legado) no cumpla el usuario.
function aplicarPermisosUI(usuarioORol) 
{
    const usuario = (usuarioORol && typeof usuarioORol === 'object')
        ? usuarioORol
        : window.usuarioActual;

    document.querySelectorAll('[data-permiso]').forEach((el) => {
        const valor = (el.dataset.permiso || '').trim();
        if (!valor) return;
        const partes = valor.split(':').map((p) => p.trim());
        const modulo = partes[0];
        const accion = partes[1] || 'leer';
        const requiereEscritura = accion === 'escribir';

        if (!tienePermiso(modulo, requiereEscritura, usuario)) 
        {
            el.remove();
        }
    });

    const rolNombre = typeof usuarioORol === 'string' ? usuarioORol : (usuario?.rol || '');
    document.querySelectorAll('[data-roles]').forEach((el) => {
        const rolesPermitidos = el.dataset.roles
            .split(',')
            .map((r) => r.trim())
            .filter(Boolean);

        if (!usuario?.acceso_total && !rolesPermitidos.includes(rolNombre)) 
        {
            el.remove();
        }
    });
}

// Cierra la sesión actual en el backend y redirige a la pantalla de login.
async function cerrarSesion() 
{
    try 
    {
        await fetch(`${AUTH_GUARD_URL}?accion=logout`, {
            method: 'POST',
            credentials: 'same-origin',
        });
    } 
    finally 
    {
        window.location.replace('login.html');
    }
}

// Renderiza el nombre completo, rol y botón de cierre de sesión en el encabezado.
function renderizarUsuarioHeader(usuario) 
{
    let contenedor = document.getElementById('user-session-info');
    if (!contenedor) 
    {
        const header = document.querySelector('header.main-header') || document.querySelector('header');
        if (!header) return;
        contenedor = document.createElement('div');
        contenedor.id = 'user-session-info';
        contenedor.className = 'user-session';
        header.appendChild(contenedor);
    }

    contenedor.innerHTML = '';

    const meta = document.createElement('div');
    meta.className = 'user-meta';

    const nombreEl = document.createElement('span');
    nombreEl.className = 'user-name';
    nombreEl.textContent = `${usuario.nombre} ${usuario.apellido}`.trim();

    const rolEl = document.createElement('span');
    rolEl.className = 'user-role';
    rolEl.textContent = usuario.rol;

    meta.appendChild(nombreEl);
    meta.appendChild(rolEl);

    const btnLogout = document.createElement('button');
    btnLogout.type = 'button';
    btnLogout.id = 'btn-logout';
    btnLogout.className = 'btn btn-logout';
    btnLogout.textContent = 'Cerrar Sesión';
    btnLogout.addEventListener('click', cerrarSesion);

    contenedor.appendChild(meta);
    contenedor.appendChild(btnLogout);
}

// Muestra un aviso limpio cuando un rol autenticado no tiene ningún módulo asignado.
function mostrarSinModulosAsignados(usuario) 
{
    window.usuarioActual = usuario;
    renderizarUsuarioHeader(usuario);
    aplicarPermisosUI(usuario);
    inicializarSidebar();

    const mainContent = document.querySelector('.main-content .container') || document.body;
    const tabla = mainContent.querySelector('.table-card');
    if (tabla) 
    {
        tabla.innerHTML = '';
        const aviso = document.createElement('div');
        aviso.style.padding = '32px';
        aviso.style.textAlign = 'center';
        aviso.style.color = '#475569';
        aviso.textContent = 'Tu rol actual no tiene módulos asignados. Contacta a un administrador.';
        tabla.appendChild(aviso);
    }

    document.body.classList.remove('auth-pending');
}

// Marca el enlace activo en el panel lateral según la ruta actual y configura el toggle móvil.
function inicializarSidebar() 
{
    const paginaActual = window.location.pathname.split('/').pop() || 'index.html';
    document.querySelectorAll('.sidebar-nav .nav-link').forEach((link) => {
        const href = link.getAttribute('href');
        if (href === paginaActual) 
        {
            link.classList.add('active');
        } 
        else 
        {
            link.classList.remove('active');
        }
    });

    const sidebar = document.getElementById('sidebar');
    const btnToggle = document.getElementById('btn-toggle-sidebar');
    const overlay = document.getElementById('sidebar-overlay');

    if (sidebar && btnToggle) 
    {
        const cerrarSidebar = () => {
            sidebar.classList.remove('open');
            if (overlay) overlay.classList.remove('active');
        };

        btnToggle.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            if (overlay) overlay.classList.toggle('active');
        });

        if (overlay) 
        {
            overlay.addEventListener('click', cerrarSidebar);
        }
    }
}

// Verifica la sesión activa y el permiso sobre el módulo de la vista actual.
// Si responde 401 (o no autenticado), redirige inmediatamente a login.html.
window.sesionVerificada = (async function verificarSesionProtegida() {
    if (document.readyState === 'loading') 
    {
        await new Promise((resolve) => document.addEventListener('DOMContentLoaded', resolve, { once: true }));
    }

    try 
    {
        const res = await fetch(`${AUTH_GUARD_URL}?accion=verificar`, {
            credentials: 'same-origin',
        });

        if (res.status === 401 || !res.ok) 
        {
            window.location.replace('login.html');
            return null;
        }

        const data = await res.json();
        if (!data.autenticado || !data.usuario) 
        {
            window.location.replace('login.html');
            return null;
        }

        const usuario = data.usuario;
        const paginaActual = window.location.pathname.split('/').pop() || 'index.html';
        const pageModulo = document.body.dataset.pageModulo;

        if (pageModulo && !tienePermiso(pageModulo, false, usuario)) 
        {
            if (usuario.ruta_inicio && usuario.ruta_inicio !== paginaActual) 
            {
                window.location.replace(usuario.ruta_inicio);
                return null;
            }
            mostrarSinModulosAsignados(usuario);
            return null;
        }

        const pageRoles = document.body.dataset.pageRoles;
        if (pageRoles) 
        {
            const rolesPagina = pageRoles
                .split(',')
                .map((r) => r.trim())
                .filter(Boolean);
            if (!usuario.acceso_total && rolesPagina.length > 0 && !rolesPagina.includes(usuario.rol)) 
            {
                window.location.replace(usuario.ruta_inicio || 'index.html');
                return null;
            }
        }

        window.usuarioActual = usuario;
        renderizarUsuarioHeader(usuario);
        aplicarPermisosUI(usuario);
        inicializarSidebar();
        document.body.classList.remove('auth-pending');

        return usuario;
    } 
    catch (err) 
    {
        window.location.replace('login.html');
        return null;
    }
})();
