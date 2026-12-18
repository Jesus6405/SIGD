<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

// Valida nombre y descripción del rol de usuario.
function validarDatosRol(array $data): ?string
{
    $nombre = trim((string)($data['nombre'] ?? ''));
    if ($nombre === '' || mb_strlen($nombre) > 50) 
    {
        return 'El nombre del rol es obligatorio (máximo 50 caracteres)';
    }

    $descripcion = trim((string)($data['descripcion'] ?? ''));
    if (mb_strlen($descripcion) > 150) 
    {
        return 'La descripción no puede superar los 150 caracteres';
    }

    return null;
}

// Verifica unicidad del nombre del rol (incluyendo registros con borrado lógico por el índice UNIQUE).
function validarUnicidadNombreRol(PDO $pdo, string $nombre, ?int $idExcluir = null): ?string
{
    $sql = "SELECT id_rol_usuario, borrado_en FROM roles_usuario WHERE nombre = :nombre";
    $params = [':nombre' => $nombre];

    if ($idExcluir !== null) 
    {
        $sql .= " AND id_rol_usuario != :id";
        $params[':id'] = $idExcluir;
    }
    $sql .= " LIMIT 1";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $existente = $stmt->fetch();

    if ($existente) 
    {
        if ($existente['borrado_en'] !== null) 
        {
            return "Ya existe un rol eliminado con el nombre '{$nombre}'";
        }
        return "Ya existe un rol registrado con el nombre '{$nombre}'";
    }

    return null;
}

// Valida y normaliza el arreglo de permisos por módulo enviado desde el cliente.
function validarYNormalizarPermisos(PDO $pdo, array $permisos): array
{
    $stmtMod = $pdo->query("SELECT id_modulo, clave FROM modulos WHERE borrado_en IS NULL");
    $modulosValidos = [];
    foreach ($stmtMod->fetchAll() as $mod) 
    {
        $modulosValidos[(int)$mod['id_modulo']] = $mod['clave'];
    }

    $normalizados = [];
    foreach ($permisos as $item) 
    {
        if (!is_array($item)) 
        {
            return ['error' => 'Formato inválido en la lista de permisos', 'items' => []];
        }

        $idModulo = (int)($item['id_modulo'] ?? 0);
        if ($idModulo <= 0 || !isset($modulosValidos[$idModulo])) 
        {
            return ['error' => 'Uno de los módulos seleccionados no existe o está inactivo', 'items' => []];
        }

        $puedeEscribir = !empty($item['puede_escribir']) ? 1 : 0;
        $normalizados[$idModulo] = [
            'id_modulo'      => $idModulo,
            'clave'          => $modulosValidos[$idModulo],
            'puede_escribir' => $puedeEscribir,
        ];
    }

    return ['error' => null, 'items' => $normalizados];
}

// Sincroniza rol_modulo para un rol (soft delete a los retirados y upsert a los asignados).
function sincronizarPermisosRol(PDO $pdo, int $idRol, array $permisosPorModulo, bool $accesoTotal): void
{
    if ($accesoTotal) 
    {
        $pdo->prepare("UPDATE rol_modulo SET borrado_en = NOW() WHERE id_rol_usuario = :id AND borrado_en IS NULL")
            ->execute([':id' => $idRol]);
        return;
    }

    $stmtActivos = $pdo->prepare(
        "SELECT id_modulo, puede_escribir
         FROM rol_modulo
         WHERE id_rol_usuario = :id AND borrado_en IS NULL"
    );
    $stmtActivos->execute([':id' => $idRol]);

    $activosMapa = [];
    foreach ($stmtActivos->fetchAll() as $row) 
    {
        $activosMapa[(int)$row['id_modulo']] = (int)$row['puede_escribir'];
    }

    $stmtSoftDelete = $pdo->prepare(
        "UPDATE rol_modulo
         SET borrado_en = NOW()
         WHERE id_rol_usuario = :id_rol AND id_modulo = :id_mod AND borrado_en IS NULL"
    );
    foreach ($activosMapa as $idMod => $puedeEscribirActual) 
    {
        if (!isset($permisosPorModulo[$idMod])) 
        {
            $stmtSoftDelete->execute([
                ':id_rol' => $idRol,
                ':id_mod' => $idMod,
            ]);
        }
    }

    $stmtUpsert = $pdo->prepare(
        "INSERT INTO rol_modulo (id_rol_usuario, id_modulo, puede_escribir, borrado_en)
         VALUES (:id_rol, :id_mod, :puede_escribir, NULL)
         ON DUPLICATE KEY UPDATE puede_escribir = :puede_escribir_upd, borrado_en = NULL"
    );
    foreach ($permisosPorModulo as $idMod => $item) 
    {
        if (!isset($activosMapa[$idMod]) || $activosMapa[$idMod] !== $item['puede_escribir']) 
        {
            $stmtUpsert->execute([
                ':id_rol'             => $idRol,
                ':id_mod'             => $idMod,
                ':puede_escribir'     => $item['puede_escribir'],
                ':puede_escribir_upd' => $item['puede_escribir'],
            ]);
        }
    }
}

// Cuenta cuántos roles activos distintos al indicado poseen acceso_total = 1.
function contarOtrosRolesAccesoTotal(PDO $pdo, int $idExcluir): int
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total
         FROM roles_usuario
         WHERE acceso_total = 1 AND borrado_en IS NULL AND id_rol_usuario != :id"
    );
    $stmt->execute([':id' => $idExcluir]);
    $row = $stmt->fetch();
    return $row ? (int)$row['total'] : 0;
}

$metodo = $_SERVER['REQUEST_METHOD'];

// Proteger endpoints según permisos dinámicos del módulo roles_usuario
$requiereEscritura = in_array($metodo, ['POST', 'PUT', 'DELETE'], true);
$usuarioSesion = requerirPermiso($pdo, 'roles_usuario', $requiereEscritura);
$id_usuario_sesion = (int)$usuarioSesion['id_usuario'];
$id_rol_sesion = (int)$usuarioSesion['id_rol_usuario'];
$sesionTieneAccesoTotal = !empty($usuarioSesion['acceso_total']);

try 
{
    switch ($metodo) 
    {
        // Leer (Catálogo de módulos, detalle de un rol o listado general)
        case 'GET':
            if (isset($_GET['catalogos'])) 
            {
                $modulos = $pdo->query(
                    "SELECT id_modulo, clave, nombre, descripcion, ruta, orden
                     FROM modulos
                     WHERE borrado_en IS NULL
                     ORDER BY orden ASC, id_modulo ASC"
                )->fetchAll();

                echo json_encode(['modulos' => $modulos]);
                break;
            }

            if (isset($_GET['id'])) 
            {
                $id = (int)$_GET['id'];
                $stmt = $pdo->prepare(
                    "SELECT id_rol_usuario, nombre, descripcion, acceso_total, creado_en, modificado_en
                     FROM roles_usuario
                     WHERE id_rol_usuario = :id AND borrado_en IS NULL
                     LIMIT 1"
                );
                $stmt->execute([':id' => $id]);
                $rol = $stmt->fetch();

                if (!$rol) 
                {
                    http_response_code(404);
                    echo json_encode(['error' => 'Rol no encontrado']);
                    exit;
                }

                $rol['acceso_total'] = !empty($rol['acceso_total']);

                $stmtPerm = $pdo->prepare(
                    "SELECT rm.id_modulo, m.clave, m.nombre, rm.puede_escribir
                     FROM rol_modulo rm
                     INNER JOIN modulos m ON rm.id_modulo = m.id_modulo
                     WHERE rm.id_rol_usuario = :id
                       AND rm.borrado_en IS NULL
                       AND m.borrado_en IS NULL
                     ORDER BY m.orden ASC, m.id_modulo ASC"
                );
                $stmtPerm->execute([':id' => $id]);
                $permisos = [];
                foreach ($stmtPerm->fetchAll() as $p) 
                {
                    $permisos[] = [
                        'id_modulo'      => (int)$p['id_modulo'],
                        'clave'          => $p['clave'],
                        'nombre'         => $p['nombre'],
                        'puede_escribir' => !empty($p['puede_escribir']),
                    ];
                }
                $rol['permisos'] = $permisos;

                echo json_encode($rol);
            } 
            else 
            {
                $roles = $pdo->query(
                    "SELECT r.id_rol_usuario, r.nombre, r.descripcion, r.acceso_total,
                            (SELECT COUNT(*)
                             FROM usuarios u
                             WHERE u.id_rol_usuario = r.id_rol_usuario AND u.borrado_en IS NULL) AS total_usuarios
                     FROM roles_usuario r
                     WHERE r.borrado_en IS NULL
                     ORDER BY r.acceso_total DESC, r.id_rol_usuario ASC"
                )->fetchAll();

                $permisosRaw = $pdo->query(
                    "SELECT rm.id_rol_usuario, rm.id_modulo, m.clave, m.nombre, rm.puede_escribir
                     FROM rol_modulo rm
                     INNER JOIN modulos m ON rm.id_modulo = m.id_modulo
                     WHERE rm.borrado_en IS NULL AND m.borrado_en IS NULL
                     ORDER BY m.orden ASC, m.id_modulo ASC"
                )->fetchAll();

                $permisosPorRol = [];
                foreach ($permisosRaw as $p) 
                {
                    $idRol = (int)$p['id_rol_usuario'];
                    $permisosPorRol[$idRol][] = [
                        'id_modulo'      => (int)$p['id_modulo'],
                        'clave'          => $p['clave'],
                        'nombre'         => $p['nombre'],
                        'puede_escribir' => !empty($p['puede_escribir']),
                    ];
                }

                foreach ($roles as &$r) 
                {
                    $idRol = (int)$r['id_rol_usuario'];
                    $r['acceso_total'] = !empty($r['acceso_total']);
                    $r['total_usuarios'] = (int)$r['total_usuarios'];
                    $r['permisos'] = $permisosPorRol[$idRol] ?? [];
                }
                unset($r);

                echo json_encode($roles);
            }
            break;

        // Crear
        case 'POST':
            $data = json_decode(file_get_contents('php://input'), true);
            if (!is_array($data)) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'Cuerpo de petición inválido']);
                exit;
            }

            $errorValidacion = validarDatosRol($data);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $nombre = trim((string)$data['nombre']);
            $descripcionTrim = trim((string)($data['descripcion'] ?? ''));
            $descripcion = $descripcionTrim !== '' ? $descripcionTrim : null;
            $accesoTotal = !empty($data['acceso_total']);

            if ($accesoTotal && !$sesionTieneAccesoTotal) 
            {
                http_response_code(403);
                echo json_encode(['error' => 'Solo un rol con acceso total puede crear roles con acceso total']);
                exit;
            }

            $errorUnicidad = validarUnicidadNombreRol($pdo, $nombre);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $resPermisos = $accesoTotal
                ? ['error' => null, 'items' => []]
                : validarYNormalizarPermisos($pdo, (array)($data['permisos'] ?? []));

            if ($resPermisos['error'] !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $resPermisos['error']]);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO roles_usuario (nombre, descripcion, acceso_total)
                 VALUES (:nombre, :descripcion, :acceso_total)"
            );
            $stmt->execute([
                ':nombre'       => $nombre,
                ':descripcion'  => $descripcion,
                ':acceso_total' => $accesoTotal ? 1 : 0,
            ]);
            $idNuevo = (int)$pdo->lastInsertId();

            sincronizarPermisosRol($pdo, $idNuevo, $resPermisos['items'], $accesoTotal);
            registrarLog($pdo, $id_usuario_sesion, 'roles_usuario', $idNuevo, 'INSERT');

            $pdo->commit();
            http_response_code(201);
            echo json_encode(['mensaje' => 'Rol registrado con éxito', 'id' => $idNuevo]);
            break;

        // Actualizar
        case 'PUT':
            $data = json_decode(file_get_contents('php://input'), true);
            if (!is_array($data)) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'Cuerpo de petición inválido']);
                exit;
            }

            $id = (int)($data['id_rol_usuario'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID de rol inválido']);
                exit;
            }

            $stmtExiste = $pdo->prepare(
                "SELECT id_rol_usuario, acceso_total
                 FROM roles_usuario
                 WHERE id_rol_usuario = :id AND borrado_en IS NULL
                 LIMIT 1"
            );
            $stmtExiste->execute([':id' => $id]);
            $rolActual = $stmtExiste->fetch();

            if (!$rolActual) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Rol no encontrado']);
                exit;
            }

            $errorValidacion = validarDatosRol($data);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $nombre = trim((string)$data['nombre']);
            $descripcionTrim = trim((string)($data['descripcion'] ?? ''));
            $descripcion = $descripcionTrim !== '' ? $descripcionTrim : null;
            $eraAccesoTotal = !empty($rolActual['acceso_total']);
            $accesoTotal = array_key_exists('acceso_total', $data)
                ? !empty($data['acceso_total'])
                : $eraAccesoTotal;

            if (($eraAccesoTotal || $accesoTotal) && !$sesionTieneAccesoTotal) 
            {
                http_response_code(403);
                echo json_encode(['error' => 'Solo un rol con acceso total puede modificar o asignar acceso total']);
                exit;
            }

            if ($eraAccesoTotal && !$accesoTotal) 
            {
                if ($id === $id_rol_sesion) 
                {
                    http_response_code(400);
                    echo json_encode(['error' => 'No puedes retirar el acceso total de tu propio rol en sesión']);
                    exit;
                }
                if (contarOtrosRolesAccesoTotal($pdo, $id) === 0) 
                {
                    http_response_code(400);
                    echo json_encode(['error' => 'Debe existir al menos un rol activo con acceso total']);
                    exit;
                }
            }

            $errorUnicidad = validarUnicidadNombreRol($pdo, $nombre, $id);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $resPermisos = $accesoTotal
                ? ['error' => null, 'items' => []]
                : validarYNormalizarPermisos($pdo, (array)($data['permisos'] ?? []));

            if ($resPermisos['error'] !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $resPermisos['error']]);
                exit;
            }

            // Si el usuario edita su propio rol sin acceso total, impedir que pierda gestión sobre roles_usuario
            if ($id === $id_rol_sesion && !$accesoTotal) 
            {
                $mantieneGestionRoles = false;
                foreach ($resPermisos['items'] as $item) 
                {
                    if ($item['clave'] === 'roles_usuario' && $item['puede_escribir'] === 1) 
                    {
                        $mantieneGestionRoles = true;
                        break;
                    }
                }
                if (!$mantieneGestionRoles) 
                {
                    http_response_code(400);
                    echo json_encode(['error' => 'No puedes retirar el permiso de gestión de Roles a tu propio rol en sesión']);
                    exit;
                }
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE roles_usuario
                 SET nombre = :nombre, descripcion = :descripcion, acceso_total = :acceso_total
                 WHERE id_rol_usuario = :id AND borrado_en IS NULL"
            );
            $stmt->execute([
                ':nombre'       => $nombre,
                ':descripcion'  => $descripcion,
                ':acceso_total' => $accesoTotal ? 1 : 0,
                ':id'           => $id,
            ]);

            sincronizarPermisosRol($pdo, $id, $resPermisos['items'], $accesoTotal);
            registrarLog($pdo, $id_usuario_sesion, 'roles_usuario', $id, 'UPDATE');

            $pdo->commit();

            $sesionActualizada = false;
            if ($id === $id_rol_sesion) 
            {
                sincronizarSesionUsuario($pdo, $id_usuario_sesion);
                $sesionActualizada = true;
            }

            echo json_encode([
                'mensaje'            => 'Rol actualizado con éxito',
                'sesion_actualizada' => $sesionActualizada,
            ]);
            break;

        // Borrado lógico
        case 'DELETE':
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID inválido']);
                exit;
            }

            if ($id === $id_rol_sesion) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'No puedes eliminar el rol asignado a tu usuario en sesión']);
                exit;
            }

            $stmtExiste = $pdo->prepare(
                "SELECT id_rol_usuario, acceso_total
                 FROM roles_usuario
                 WHERE id_rol_usuario = :id AND borrado_en IS NULL
                 LIMIT 1"
            );
            $stmtExiste->execute([':id' => $id]);
            $rolActual = $stmtExiste->fetch();

            if (!$rolActual) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Rol no encontrado']);
                exit;
            }

            if (!empty($rolActual['acceso_total'])) 
            {
                if (!$sesionTieneAccesoTotal) 
                {
                    http_response_code(403);
                    echo json_encode(['error' => 'Solo un rol con acceso total puede eliminar otro rol con acceso total']);
                    exit;
                }
                if (contarOtrosRolesAccesoTotal($pdo, $id) === 0) 
                {
                    http_response_code(400);
                    echo json_encode(['error' => 'No se puede eliminar el único rol activo con acceso total']);
                    exit;
                }
            }

            $stmtUsr = $pdo->prepare("SELECT 1 FROM usuarios WHERE id_rol_usuario = :id AND borrado_en IS NULL LIMIT 1");
            $stmtUsr->execute([':id' => $id]);
            if ($stmtUsr->fetch()) 
            {
                http_response_code(409);
                echo json_encode(['error' => 'No se puede eliminar este rol porque tiene usuarios activos asignados']);
                exit;
            }

            $pdo->beginTransaction();

            $pdo->prepare("UPDATE roles_usuario SET borrado_en = NOW() WHERE id_rol_usuario = :id AND borrado_en IS NULL")
                ->execute([':id' => $id]);

            $pdo->prepare("UPDATE rol_modulo SET borrado_en = NOW() WHERE id_rol_usuario = :id AND borrado_en IS NULL")
                ->execute([':id' => $id]);

            registrarLog($pdo, $id_usuario_sesion, 'roles_usuario', $id, 'SOFT_DELETE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Rol eliminado correctamente']);
            break;

        default:
            http_response_code(405);
            echo json_encode(['error' => 'Método HTTP no permitido']);
            break;
    }
} 
catch (\PDOException $e) 
{
    if ($pdo->inTransaction()) 
    {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['error' => 'Error de Base de Datos: ' . $e->getMessage()]);
}
