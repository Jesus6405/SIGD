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

// Consulta en base de datos los datos actuales del usuario, su rol y sus permisos por módulo.
// Devuelve null si el usuario o su rol fueron eliminados.
function construirDatosSesionUsuario(PDO $pdo, int $idUsuario): ?array
{
    $stmt = $pdo->prepare(
        "SELECT u.id_usuario, u.id_rol_usuario, e.id_entrenador, u.usuario, u.nombre, u.apellido,
                r.nombre AS rol, r.acceso_total
         FROM usuarios u
         INNER JOIN roles_usuario r ON u.id_rol_usuario = r.id_rol_usuario
         LEFT JOIN entrenadores e ON u.id_entrenador = e.id_entrenador AND e.borrado_en IS NULL
         WHERE u.id_usuario = :id
           AND u.borrado_en IS NULL
           AND r.borrado_en IS NULL
         LIMIT 1"
    );
    $stmt->execute([':id' => $idUsuario]);
    $user = $stmt->fetch();

    if (!$user) 
    {
        return null;
    }

    $accesoTotal = !empty($user['acceso_total']);
    $permisos = [];
    $rutaInicio = null;

    if ($accesoTotal) 
    {
        $stmtMod = $pdo->query(
            "SELECT clave, ruta
             FROM modulos
             WHERE borrado_en IS NULL
             ORDER BY orden ASC, id_modulo ASC"
        );
        foreach ($stmtMod->fetchAll() as $mod) 
        {
            $permisos[$mod['clave']] = [
                'leer'     => true,
                'escribir' => true,
            ];
            if ($rutaInicio === null) 
            {
                $rutaInicio = $mod['ruta'];
            }
        }
    } 
    else 
    {
        $stmtPerm = $pdo->prepare(
            "SELECT m.clave, m.ruta, rm.puede_escribir
             FROM rol_modulo rm
             INNER JOIN modulos m ON rm.id_modulo = m.id_modulo
             WHERE rm.id_rol_usuario = :id_rol
               AND rm.borrado_en IS NULL
               AND m.borrado_en IS NULL
             ORDER BY m.orden ASC, m.id_modulo ASC"
        );
        $stmtPerm->execute([':id_rol' => (int)$user['id_rol_usuario']]);
        foreach ($stmtPerm->fetchAll() as $perm) 
        {
            $permisos[$perm['clave']] = [
                'leer'     => true,
                'escribir' => !empty($perm['puede_escribir']),
            ];
            if ($rutaInicio === null) 
            {
                $rutaInicio = $perm['ruta'];
            }
        }
    }

    return [
        'id_usuario'     => (int)$user['id_usuario'],
        'id_rol_usuario' => (int)$user['id_rol_usuario'],
        'usuario'        => $user['usuario'],
        'nombre'         => $user['nombre'],
        'apellido'       => $user['apellido'],
        'rol'            => $user['rol'],
        'acceso_total'   => $accesoTotal,
        'id_entrenador'  => $user['id_entrenador'] !== null ? (int)$user['id_entrenador'] : null,
        'permisos'       => $permisos,
        'ruta_inicio'    => $rutaInicio,
    ];
}

// Refresca $_SESSION['usuario'] con los permisos vigentes en BD.
function sincronizarSesionUsuario(PDO $pdo, int $idUsuario): ?array
{
    $datos = construirDatosSesionUsuario($pdo, $idUsuario);
    if ($datos === null) 
    {
        $_SESSION = [];
        return null;
    }

    $_SESSION['usuario'] = $datos;
    return $datos;
}

// Evalúa si el arreglo de sesión del usuario tiene acceso de lectura o escritura al módulo indicado.
function tienePermisoModulo(array $usuario, string $claveModulo, bool $requiereEscritura = false): bool
{
    if (!empty($usuario['acceso_total'])) 
    {
        return true;
    }

    $perm = $usuario['permisos'][$claveModulo] ?? null;
    if (!is_array($perm)) 
    {
        return false;
    }

    return $requiereEscritura ? !empty($perm['escribir']) : !empty($perm['leer']);
}

// Verifica autenticación vigente y permiso por módulo (lectura o escritura).
// Responde HTTP 401 si la sesión ya no es válida o HTTP 403 si carece del permiso.
function requerirPermiso(PDO $pdo, string $claveModulo, bool $requiereEscritura = false): array
{
    $usuarioSesion = requerirAutenticacion();
    $usuarioActual = sincronizarSesionUsuario($pdo, (int)$usuarioSesion['id_usuario']);

    if ($usuarioActual === null) 
    {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Sesión inválida o usuario inactivo.']);
        exit;
    }

    if (!tienePermisoModulo($usuarioActual, $claveModulo, $requiereEscritura)) 
    {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Acceso denegado. No tiene permisos suficientes para esta operación.']);
        exit;
    }

    return $usuarioActual;
}

// Verifica que el usuario autenticado posea alguno de los roles permitidos (compatibilidad).
function requerirRol(array $rolesPermitidos): array
{
    $usuario = requerirAutenticacion();

    if (!empty($usuario['acceso_total']) || in_array($usuario['rol'] ?? '', $rolesPermitidos, true)) 
    {
        return $usuario;
    }

    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Acceso denegado. No tiene permisos suficientes para esta operación.']);
    exit;
}
