<?php
if (session_status() === PHP_SESSION_NONE) 
{
    if (!headers_sent()) 
    {
        session_set_cookie_params([
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_start();
}

// Verifica que exista un usuario autenticado en la sesión.
// Responde HTTP 401 y detiene la ejecución si no está autenticado.
function requerirAutenticacion(): array
{
    if (empty($_SESSION['usuario']) || !is_array($_SESSION['usuario'])) 
    {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'No autenticado. Debe iniciar sesión.']);
        exit;
    }

    return $_SESSION['usuario'];
}

// Verifica que el usuario autenticado posea alguno de los roles permitidos.
// Responde HTTP 403 y detiene la ejecución si el rol no está autorizado.
function requerirRol(array $rolesPermitidos): array
{
    $usuario = requerirAutenticacion();

    if (!in_array($usuario['rol'] ?? '', $rolesPermitidos, true)) 
    {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Acceso denegado. No tiene permisos suficientes para esta operación.']);
        exit;
    }

    return $usuario;
}
