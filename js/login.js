const AUTH_API_URL = 'api/auth.php';

document.addEventListener('DOMContentLoaded', () => {
    const formLogin = document.getElementById('form-login');
    const inputUsuario = document.getElementById('usuario');
    const inputClave = document.getElementById('clave');
    const errorBox = document.getElementById('login-error');
    const btnLogin = document.getElementById('btn-login');

    function mostrarError(mensaje) 
    {
        errorBox.textContent = mensaje;
        errorBox.hidden = false;
    }

    function ocultarError() 
    {
        errorBox.textContent = '';
        errorBox.hidden = true;
    }

    async function verificarSesionActiva() {
        try 
        {
            const res = await fetch(`${AUTH_API_URL}?accion=verificar`, {
                credentials: 'same-origin',
            });
            if (res.ok) {
                const data = await res.json();
                if (data.autenticado && data.usuario) {
                    window.location.replace(data.usuario.ruta_inicio || 'index.html');
                }
            }
        } 
        catch (err) 
        {
            // Si falla la verificación de red, permanecer en el formulario de login
        }
    }

    formLogin.addEventListener('submit', async (e) => {
        e.preventDefault();
        ocultarError();

        const usuario = inputUsuario.value.trim();
        const clave = inputClave.value;

        if (!usuario || !clave) 
        {
            mostrarError('Por favor, ingresa tu usuario y contraseña.');
            return;
        }

        btnLogin.disabled = true;
        btnLogin.textContent = 'Iniciando sesión...';

        try 
        {
            const res = await fetch(`${AUTH_API_URL}?accion=login`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ usuario, clave }),
            });

            let data = {};
            try 
            {
                data = await res.json();
            } 
            catch (parseErr) 
            {
                data = {};
            }

            if (!res.ok) 
            {
                mostrarError(data.error || 'No se pudo iniciar sesión. Verifica tus credenciales.');
                return;
            }

            window.location.replace(data.usuario?.ruta_inicio || 'index.html');
        } 
        catch (err) 
        {
            mostrarError('Error de conexión con el servidor. Intenta nuevamente.');
        } 
        finally 
        {
            btnLogin.disabled = false;
            btnLogin.textContent = 'Iniciar Sesión';
        }
    });

    verificarSesionActiva();
});
