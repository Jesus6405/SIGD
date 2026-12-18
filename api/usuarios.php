<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

$metodo = $_SERVER['REQUEST_METHOD'];

// Proteger endpoints según permisos dinámicos del módulo usuarios
$requiereEscritura = in_array($metodo, ['POST', 'PUT', 'DELETE'], true);
$usuarioSesion = requerirPermiso($pdo, 'usuarios', $requiereEscritura);
$id_usuario_sesion = (int)$usuarioSesion['id_usuario'];
$sesionTieneAccesoTotal = !empty($usuarioSesion['acceso_total']);

// Valida los campos principales de un usuario.
// En creación ($esCreacion = true), la contraseña es obligatoria.
function validarUsuarioDatos(array $data, bool $esCreacion): ?string
{
    $idRol = (int)($data['id_rol_usuario'] ?? 0);
    if ($idRol <= 0) 
    {
        return 'Debe seleccionar un rol válido';
    }

    $usuario = trim((string)($data['usuario'] ?? ''));
    if (!preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $usuario)) 
    {
        return 'El usuario debe tener entre 3 y 50 caracteres (solo letras, números, punto, guión o guión bajo)';
    }

    $nombre = trim((string)($data['nombre'] ?? ''));
    if ($nombre === '' || mb_strlen($nombre) > 50) 
    {
        return 'El nombre es obligatorio (máximo 50 caracteres)';
    }

    $apellido = trim((string)($data['apellido'] ?? ''));
    if ($apellido === '' || mb_strlen($apellido) > 50) 
    {
        return 'El apellido es obligatorio (máximo 50 caracteres)';
    }

    $email = trim((string)($data['email'] ?? ''));
    if ($email === '' || mb_strlen($email) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) 
    {
        return 'Debe ingresar un correo electrónico válido (máximo 100 caracteres)';
    }

    $clave = (string)($data['clave'] ?? '');
    if ($esCreacion) 
    {
        if (mb_strlen($clave) < 6) 
        {
            return 'La contraseña es obligatoria y debe tener al menos 6 caracteres';
        }
    } 
    elseif ($clave !== '' && mb_strlen($clave) < 6) 
    {
        return 'La nueva contraseña debe tener al menos 6 caracteres';
    }

    return null;
}

// Verifica que el rol exista y esté activo, devolviendo sus datos o null.
function obtenerRolActivo(PDO $pdo, int $idRol): ?array
{
    $stmt = $pdo->prepare("SELECT id_rol_usuario, nombre, acceso_total FROM roles_usuario WHERE id_rol_usuario = :id AND borrado_en IS NULL LIMIT 1");
    $stmt->execute([':id' => $idRol]);
    $rol = $stmt->fetch();
    return $rol ?: null;
}

// Valida la vinculación opcional con un entrenador activo y disponible.
function validarEntrenadorDisponible(PDO $pdo, ?int $idEntrenador, ?int $idUsuarioExcluir = null): ?string
{
    if ($idEntrenador === null) 
    {
        return null;
    }

    $stmtEnt = $pdo->prepare("SELECT id_entrenador FROM entrenadores WHERE id_entrenador = :id AND borrado_en IS NULL LIMIT 1");
    $stmtEnt->execute([':id' => $idEntrenador]);
    if (!$stmtEnt->fetch()) 
    {
        return 'El entrenador seleccionado no existe o está inactivo';
    }

    $sqlDup = "SELECT id_usuario FROM usuarios WHERE id_entrenador = :id_ent";
    $params = [':id_ent' => $idEntrenador];
    if ($idUsuarioExcluir !== null) 
    {
        $sqlDup .= " AND id_usuario != :id_usr";
        $params[':id_usr'] = $idUsuarioExcluir;
    }
    $sqlDup .= " LIMIT 1";

    $stmtDup = $pdo->prepare($sqlDup);
    $stmtDup->execute($params);
    if ($stmtDup->fetch()) 
    {
        return 'El entrenador seleccionado ya se encuentra vinculado a otro usuario';
    }

    return null;
}

// Verifica unicidad de usuario y email (excluyendo opcionalmente un id_usuario).
function validarUnicidadUsuarioEmail(PDO $pdo, string $usuario, string $email, ?int $idUsuarioExcluir = null): ?string
{
    $sql = "SELECT id_usuario, usuario, email FROM usuarios WHERE (usuario = :usuario OR email = :email)";
    $params = [
        ':usuario' => $usuario,
        ':email'   => $email,
    ];
    if ($idUsuarioExcluir !== null) 
    {
        $sql .= " AND id_usuario != :id_usr";
        $params[':id_usr'] = $idUsuarioExcluir;
    }
    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $existente = $stmt->fetch();

    if ($existente) 
    {
        if (strcasecmp($existente['usuario'], $usuario) === 0) 
        {
            return 'El nombre de usuario ya está en uso';
        }
        return 'El correo electrónico ya está registrado';
    }

    return null;
}

try 
{
    switch ($metodo) 
    {
        case 'GET':
            if (isset($_GET['catalogos'])) 
            {
                $sqlRoles = "SELECT id_rol_usuario, nombre, descripcion, acceso_total
                             FROM roles_usuario
                             WHERE borrado_en IS NULL";
                if (!$sesionTieneAccesoTotal) 
                {
                    $sqlRoles .= " AND acceso_total = 0";
                }
                $sqlRoles .= " ORDER BY id_rol_usuario ASC";
                $roles = $pdo->query($sqlRoles)->fetchAll();

                $entrenadores = $pdo->query(
                    "SELECT e.id_entrenador, e.nacionalidad, e.dni, e.nombre, e.apellido,
                            u.id_usuario AS id_usuario_vinculado,
                            (SELECT ee.email
                             FROM emails_entrenador ee
                             WHERE ee.id_entrenador = e.id_entrenador AND ee.borrado_en IS NULL
                             ORDER BY ee.es_principal DESC, ee.id_email_entrenador ASC
                             LIMIT 1) AS email_principal
                     FROM entrenadores e
                     LEFT JOIN usuarios u ON u.id_entrenador = e.id_entrenador AND u.borrado_en IS NULL
                     WHERE e.borrado_en IS NULL
                     ORDER BY e.nombre ASC, e.apellido ASC"
                )->fetchAll();

                echo json_encode([
                    'roles'        => $roles,
                    'entrenadores' => $entrenadores,
                ]);
                break;
            }

            if (isset($_GET['id'])) 
            {
                $id = (int)$_GET['id'];
                $stmt = $pdo->prepare(
                    "SELECT u.id_usuario, u.id_rol_usuario, e.id_entrenador, u.usuario, u.nombre, u.apellido, u.email,
                            u.creado_en, u.modificado_en,
                            r.nombre AS rol_nombre
                     FROM usuarios u
                     INNER JOIN roles_usuario r ON u.id_rol_usuario = r.id_rol_usuario
                     LEFT JOIN entrenadores e ON u.id_entrenador = e.id_entrenador AND e.borrado_en IS NULL
                     WHERE u.id_usuario = :id AND u.borrado_en IS NULL
                     LIMIT 1"
                );
                $stmt->execute([':id' => $id]);
                $usr = $stmt->fetch();

                if (!$usr) {
                    http_response_code(404);
                    echo json_encode(['error' => 'Usuario no encontrado']);
                    exit;
                }

                echo json_encode($usr);
            } 
            else 
            {
                $sql = "SELECT u.id_usuario, u.id_rol_usuario, e.id_entrenador, u.usuario, u.nombre, u.apellido, u.email,
                               u.creado_en,
                               r.nombre AS rol_nombre,
                               e.nacionalidad AS entrenador_nacionalidad,
                               e.dni AS entrenador_dni,
                               CONCAT(e.nombre, ' ', e.apellido) AS entrenador_nombre_completo
                        FROM usuarios u
                        INNER JOIN roles_usuario r ON u.id_rol_usuario = r.id_rol_usuario
                        LEFT JOIN entrenadores e ON u.id_entrenador = e.id_entrenador AND e.borrado_en IS NULL
                        WHERE u.borrado_en IS NULL
                        ORDER BY u.id_usuario DESC";
                $stmt = $pdo->query($sql);
                echo json_encode($stmt->fetchAll());
            }
            break;

        case 'POST':
            $data = json_decode(file_get_contents('php://input'), true);
            if (!is_array($data)) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'Cuerpo de petición inválido']);
                exit;
            }

            $errorValidacion = validarUsuarioDatos($data, true);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $idRol = (int)$data['id_rol_usuario'];
            $idEntrenador = !empty($data['id_entrenador']) ? (int)$data['id_entrenador'] : null;
            $usuario = trim((string)$data['usuario']);
            $nombre = trim((string)$data['nombre']);
            $apellido = trim((string)$data['apellido']);
            $email = trim((string)$data['email']);
            $claveHash = password_hash((string)$data['clave'], PASSWORD_DEFAULT);

            $rolDestino = obtenerRolActivo($pdo, $idRol);
            if ($rolDestino === null) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'El rol seleccionado no existe o está inactivo']);
                exit;
            }
            if (!empty($rolDestino['acceso_total']) && !$sesionTieneAccesoTotal) 
            {
                http_response_code(403);
                echo json_encode(['error' => 'Solo un rol con acceso total puede asignar un rol con acceso total']);
                exit;
            }
            if ($id === $id_usuario_sesion && $idRol !== (int)$usrActual['id_rol_usuario']) 
            {
                http_response_code(400);
                echo json_encode([
                    'error' => !empty($usrActual['rol_actual_acceso_total'])
                        ? 'No puedes modificar tu propio rol de administrador; solo otro administrador puede hacerlo.'
                        : 'No puedes modificar el rol de tu propio usuario en sesión.'
                ]);
                exit;
            }

            $errorEntrenador = validarEntrenadorDisponible($pdo, $idEntrenador);
            if ($errorEntrenador !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorEntrenador]);
                exit;
            }

            $errorUnicidad = validarUnicidadUsuarioEmail($pdo, $usuario, $email);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO usuarios (id_rol_usuario, id_entrenador, usuario, clave, nombre, apellido, email)
                 VALUES (:id_rol, :id_ent, :usuario, :clave, :nombre, :apellido, :email)"
            );
            $stmt->execute([
                ':id_rol'   => $idRol,
                ':id_ent'   => $idEntrenador,
                ':usuario'  => $usuario,
                ':clave'    => $claveHash,
                ':nombre'   => $nombre,
                ':apellido' => $apellido,
                ':email'    => $email,
            ]);
            $idNuevo = (int)$pdo->lastInsertId();

            registrarLog($pdo, $id_usuario_sesion, 'usuarios', $idNuevo, 'INSERT');

            $pdo->commit();
            http_response_code(201);
            echo json_encode(['mensaje' => 'Usuario registrado con éxito', 'id' => $idNuevo]);
            break;

        case 'PUT':
            $data = json_decode(file_get_contents('php://input'), true);
            if (!is_array($data)) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'Cuerpo de petición inválido']);
                exit;
            }

            $id = (int)($data['id_usuario'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID de usuario inválido']);
                exit;
            }

            $stmtExiste = $pdo->prepare(
                "SELECT u.id_usuario, u.id_rol_usuario, r.acceso_total AS rol_actual_acceso_total
                 FROM usuarios u
                 INNER JOIN roles_usuario r ON u.id_rol_usuario = r.id_rol_usuario
                 WHERE u.id_usuario = :id AND u.borrado_en IS NULL
                 LIMIT 1"
            );
            $stmtExiste->execute([':id' => $id]);
            $usrActual = $stmtExiste->fetch();
            if (!$usrActual) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Usuario no encontrado']);
                exit;
            }
            if (!empty($usrActual['rol_actual_acceso_total']) && !$sesionTieneAccesoTotal) 
            {
                http_response_code(403);
                echo json_encode(['error' => 'Solo un rol con acceso total puede modificar cuentas con acceso total']);
                exit;
            }

            $errorValidacion = validarUsuarioDatos($data, false);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $idRol = (int)$data['id_rol_usuario'];
            $idEntrenador = !empty($data['id_entrenador']) ? (int)$data['id_entrenador'] : null;
            $usuario = trim((string)$data['usuario']);
            $nombre = trim((string)$data['nombre']);
            $apellido = trim((string)$data['apellido']);
            $email = trim((string)$data['email']);
            $claveNueva = (string)($data['clave'] ?? '');

            $rolDestino = obtenerRolActivo($pdo, $idRol);
            if ($rolDestino === null) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'El rol seleccionado no existe o está inactivo']);
                exit;
            }
            if (!empty($rolDestino['acceso_total']) && !$sesionTieneAccesoTotal) 
            {
                http_response_code(403);
                echo json_encode(['error' => 'Solo un rol con acceso total puede asignar un rol con acceso total']);
                exit;
            }
            if ($id === $id_usuario_sesion && $idRol !== (int)$usrActual['id_rol_usuario']) 
            {
                http_response_code(400);
                echo json_encode([
                    'error' => !empty($usrActual['rol_actual_acceso_total'])
                        ? 'No puedes modificar tu propio rol de administrador; solo otro administrador puede hacerlo.'
                        : 'No puedes modificar el rol de tu propio usuario en sesión.'
                ]);
                exit;
            }

            $errorEntrenador = validarEntrenadorDisponible($pdo, $idEntrenador, $id);
            if ($errorEntrenador !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorEntrenador]);
                exit;
            }

            $errorUnicidad = validarUnicidadUsuarioEmail($pdo, $usuario, $email, $id);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $pdo->beginTransaction();

            $paramsUpdate = [
                ':id_rol'   => $idRol,
                ':id_ent'   => $idEntrenador,
                ':usuario'  => $usuario,
                ':nombre'   => $nombre,
                ':apellido' => $apellido,
                ':email'    => $email,
                ':id'       => $id,
            ];

            if ($claveNueva !== '') 
            {
                $sqlUpdate = "UPDATE usuarios
                              SET id_rol_usuario = :id_rol, id_entrenador = :id_ent, usuario = :usuario,
                                  clave = :clave, nombre = :nombre, apellido = :apellido, email = :email
                              WHERE id_usuario = :id AND borrado_en IS NULL";
                $paramsUpdate[':clave'] = password_hash($claveNueva, PASSWORD_DEFAULT);
            } 
            else 
            {
                $sqlUpdate = "UPDATE usuarios
                              SET id_rol_usuario = :id_rol, id_entrenador = :id_ent, usuario = :usuario,
                                  nombre = :nombre, apellido = :apellido, email = :email
                              WHERE id_usuario = :id AND borrado_en IS NULL";
            }

            $stmt = $pdo->prepare($sqlUpdate);
            $stmt->execute($paramsUpdate);

            registrarLog($pdo, $id_usuario_sesion, 'usuarios', $id, 'UPDATE');

            $pdo->commit();

            // Sincronizar datos y permisos en sesión si el usuario editó su propia cuenta
            if ($id === $id_usuario_sesion) 
            {
                sincronizarSesionUsuario($pdo, $id_usuario_sesion);
            }

            echo json_encode(['mensaje' => 'Usuario actualizado con éxito']);
            break;

        case 'DELETE':
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID inválido']);
                exit;
            }

            if ($id === $id_usuario_sesion) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'No puedes eliminar tu propio usuario en sesión']);
                exit;
            }

            $stmtExiste = $pdo->prepare(
                "SELECT u.id_usuario, u.id_rol_usuario, r.acceso_total AS rol_actual_acceso_total
                 FROM usuarios u
                 INNER JOIN roles_usuario r ON u.id_rol_usuario = r.id_rol_usuario
                 WHERE u.id_usuario = :id AND u.borrado_en IS NULL
                 LIMIT 1"
            );
            $stmtExiste->execute([':id' => $id]);
            $usrActual = $stmtExiste->fetch();
            if (!$usrActual) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Usuario no encontrado']);
                exit;
            }
            if (!empty($usrActual['rol_actual_acceso_total']) && !$sesionTieneAccesoTotal) 
            {
                http_response_code(403);
                echo json_encode(['error' => 'Solo un rol con acceso total puede eliminar cuentas con acceso total']);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE usuarios
                 SET borrado_en = NOW(), id_entrenador = NULL
                 WHERE id_usuario = :id AND borrado_en IS NULL"
            );
            $stmt->execute([':id' => $id]);

            registrarLog($pdo, $id_usuario_sesion, 'usuarios', $id, 'SOFT_DELETE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Usuario eliminado correctamente']);
            break;

        default:
            http_response_code(405);
            echo json_encode(['error' => 'Método HTTP no permitido']);
            break;
    }
} 
catch (\PDOException $e) 
{
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['error' => 'Error de Base de Datos: ' . $e->getMessage()]);
}
