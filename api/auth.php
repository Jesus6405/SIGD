<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

// Registra un evento de acceso (LOGIN_EXITOSO, LOGIN_FALLIDO, LOGOUT) en logs_acceso.
function registrarLogAcceso(PDO $pdo, ?int $idUsuario, string $usuarioIntentado, string $evento): void
{
    $ip = substr($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', 0, 45);
    $userAgent = isset($_SERVER['HTTP_USER_AGENT']) ? substr((string)$_SERVER['HTTP_USER_AGENT'], 0, 255) : null;

    $stmt = $pdo->prepare(
        "INSERT INTO logs_acceso (id_usuario, usuario_intentado, evento, ip, user_agent)
         VALUES (:id_usuario, :usuario_intentado, :evento, :ip, :user_agent)"
    );
    $stmt->execute([
        ':id_usuario'        => $idUsuario,
        ':usuario_intentado' => mb_substr($usuarioIntentado, 0, 50),
        ':evento'            => mb_substr($evento, 0, 30),
        ':ip'                => $ip,
        ':user_agent'        => $userAgent,
    ]);
}

$accion = $_GET['accion'] ?? '';
$metodo = $_SERVER['REQUEST_METHOD'];

try 
{
    switch ($accion) 
    {
        case 'login':
            if ($metodo !== 'POST') 
            {
                http_response_code(405);
                echo json_encode(['error' => 'Método HTTP no permitido']);
                exit;
            }

            $data = json_decode(file_get_contents('php://input'), true);
            $usuarioInput = trim((string)($data['usuario'] ?? ''));
            $claveInput = (string)($data['clave'] ?? '');

            if ($usuarioInput === '' || $claveInput === '') 
            {
                http_response_code(400);
                echo json_encode(['error' => 'Debe ingresar usuario y contraseña']);
                exit;
            }

            $stmt = $pdo->prepare(
                "SELECT u.id_usuario, e.id_entrenador, u.usuario, u.clave, u.nombre, u.apellido, r.nombre AS rol
                 FROM usuarios u
                 INNER JOIN roles_usuario r ON u.id_rol_usuario = r.id_rol_usuario
                 LEFT JOIN entrenadores e ON u.id_entrenador = e.id_entrenador AND e.borrado_en IS NULL
                 WHERE u.usuario = :usuario
                   AND u.borrado_en IS NULL
                   AND r.borrado_en IS NULL
                 LIMIT 1"
            );
            $stmt->execute([':usuario' => $usuarioInput]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($claveInput, $user['clave'])) 
            {
                $idUsuarioLog = $user ? (int)$user['id_usuario'] : null;
                registrarLogAcceso($pdo, $idUsuarioLog, $usuarioInput, 'LOGIN_FALLIDO');

                http_response_code(401);
                echo json_encode(['error' => 'Usuario o contraseña incorrectos']);
                exit;
            }

            session_regenerate_id(true);

            $datosUsuario = sincronizarSesionUsuario($pdo, (int)$user['id_usuario']);
            if ($datosUsuario === null) 
            {
                http_response_code(401);
                echo json_encode(['error' => 'No se pudo cargar la sesión del usuario']);
                exit;
            }

            registrarLogAcceso($pdo, $datosUsuario['id_usuario'], $datosUsuario['usuario'], 'LOGIN_EXITOSO');

            http_response_code(200);
            echo json_encode([
                'mensaje' => 'Inicio de sesión exitoso',
                'usuario' => $datosUsuario,
            ]);
            break;

        case 'verificar':
            if ($metodo !== 'GET') 
            {
                http_response_code(405);
                echo json_encode(['error' => 'Método HTTP no permitido']);
                exit;
            }

            if (empty($_SESSION['usuario']) || !is_array($_SESSION['usuario'])) 
            {
                http_response_code(401);
                echo json_encode([
                    'autenticado' => false,
                    'error'       => 'No hay una sesión activa',
                ]);
                exit;
            }

            $usuarioActual = sincronizarSesionUsuario($pdo, (int)$_SESSION['usuario']['id_usuario']);
            if ($usuarioActual === null) 
            {
                http_response_code(401);
                echo json_encode([
                    'autenticado' => false,
                    'error'       => 'La sesión ha expirado o el usuario fue desactivado',
                ]);
                exit;
            }

            http_response_code(200);
            echo json_encode([
                'autenticado' => true,
                'usuario'     => $usuarioActual,
            ]);
            break;

        case 'logout':
            if ($metodo !== 'POST') 
            {
                http_response_code(405);
                echo json_encode(['error' => 'Método HTTP no permitido']);
                exit;
            }

            if (!empty($_SESSION['usuario']) && is_array($_SESSION['usuario'])) 
            {
                $usuarioActivo = $_SESSION['usuario'];
                registrarLogAcceso(
                    $pdo,
                    (int)$usuarioActivo['id_usuario'],
                    (string)$usuarioActivo['usuario'],
                    'LOGOUT'
                );
            }

            $_SESSION = [];
            if (ini_get('session.use_cookies')) 
            {
                $params = session_get_cookie_params();
                setcookie(
                    session_name(),
                    '',
                    time() - 42000,
                    $params['path'],
                    $params['domain'],
                    $params['secure'],
                    $params['httponly']
                );
            }
            session_destroy();

            http_response_code(200);
            echo json_encode(['mensaje' => 'Sesión cerrada correctamente']);
            break;

        default:
            http_response_code(400);
            echo json_encode(['error' => 'Acción de autenticación no válida']);
            break;
    }
}
catch (\PDOException $e) 
{
    http_response_code(500);
    echo json_encode(['error' => 'Error de Base de Datos: ' . $e->getMessage()]);
}
