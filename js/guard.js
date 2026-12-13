const AUTH_GUARD_URL = 'api/auth.php';

// Elimina del DOM cualquier elemento con atributo data-roles cuyo rol permitido no incluya al usuario.
function aplicarPermisosUI(rol) 
{
    const elementos = document.querySelectorAll('[data-roles]');
    elementos.forEach((el) => {
        const rolesPermitidos = el.dataset.roles
            .split(',')
            .map((r) => r.trim())
            .filter(Boolean);

        if (!rolesPermitidos.includes(rol)) {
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

// Marca el enlace activo en el panel lateral según la ruta actual y configura el toggle móvil.
function inicializarSidebar() 
{
    const paginaActual = window.location.pathname.split('/').pop() || 'index.html';
    document.querySelectorAll('.sidebar-nav .nav-link').forEach((link) => {
        const href = link.getAttribute('href');
        if (href === paginaActual) {
            link.classList.add('active');
        } else {
            link.classList.remove('active');
        }
    });

    const sidebar = document.getElementById('sidebar');
    const btnToggle = document.getElementById('btn-toggle-sidebar');
    const overlay = document.getElementById('sidebar-overlay');

    if (sidebar && btnToggle) {
        const cerrarSidebar = () => {
            sidebar.classList.remove('open');
            if (overlay) overlay.classList.remove('active');
        };

        btnToggle.addEventListener('click', () => {
            sidebar.classList.toggle('open');
            if (overlay) overlay.classList.toggle('active');
        });

        if (overlay) {
            overlay.addEventListener('click', cerrarSidebar);
        }
    }
}

// Verifica la sesión activa al cargar la vista protegida.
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

        const pageRoles = document.body.dataset.pageRoles;
        if (pageRoles) {
            const rolesPagina = pageRoles
                .split(',')
                .map((r) => r.trim())
                .filter(Boolean);
            if (rolesPagina.length > 0 && !rolesPagina.includes(data.usuario.rol)) {
                window.location.replace('index.html');
                return null;
            }
        }

        window.usuarioActual = data.usuario;
        renderizarUsuarioHeader(data.usuario);
        aplicarPermisosUI(data.usuario.rol);
        inicializarSidebar();
        document.body.classList.remove('auth-pending');

        return data.usuario;
    } 
    catch (err) 
    {
        window.location.replace('login.html');
        return null;
    }
})();
