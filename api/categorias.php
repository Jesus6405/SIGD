<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

// Convierte y valida una edad en rango TINYINT no negativo (0..127).
function parsearEdad($valor): ?int
{
    if ($valor === null || $valor === '' || is_bool($valor) || filter_var($valor, FILTER_VALIDATE_INT) === false) 
    {
        return null;
    }
    $edad = (int)$valor;
    return ($edad >= 0 && $edad <= 127) ? $edad : null;
}

// Valida nombre y rango de edades de la categoría.
function validarDatosCategoria(array $data): ?string
{
    $nombre = trim((string)($data['nombre'] ?? ''));
    if ($nombre === '' || mb_strlen($nombre) > 30) 
    {
        return 'El nombre de la categoría es obligatorio (máximo 30 caracteres)';
    }

    $edadMin = parsearEdad($data['edad_min'] ?? null);
    if ($edadMin === null) 
    {
        return 'La edad mínima es obligatoria y debe ser un entero entre 0 y 127';
    }

    $edadMax = parsearEdad($data['edad_max'] ?? null);
    if ($edadMax === null) 
    {
        return 'La edad máxima es obligatoria y debe ser un entero entre 0 y 127';
    }

    if ($edadMin > $edadMax) 
    {
        return 'La edad mínima no puede ser mayor que la edad máxima';
    }

    return null;
}

// Verifica que no exista otra categoría con el mismo nombre (incluyendo borrados por índice UNIQUE).
function validarUnicidadNombreCategoria(PDO $pdo, string $nombre, ?int $idExcluir = null): ?string
{
    $sql = "SELECT id_categoria, borrado_en FROM categorias WHERE nombre = :nombre";
    $params = [':nombre' => $nombre];

    if ($idExcluir !== null) 
    {
        $sql .= " AND id_categoria != :id";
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
            return "Ya existe una categoría eliminada con el nombre '{$nombre}'";
        }
        return "Ya existe una categoría registrada con el nombre '{$nombre}'";
    }

    return null;
}

// Normaliza y valida las asignaciones de cuerpo técnico (id_entrenador, id_rol_entrenador).
function validarYNormalizarCuerpoTecnico(PDO $pdo, array $asignaciones): array
{
    $normalizadas = [];
    $clavesVistas = [];

    $stmtEnt = $pdo->prepare("SELECT id_entrenador FROM entrenadores WHERE id_entrenador = :id AND borrado_en IS NULL LIMIT 1");
    $stmtRol = $pdo->prepare("SELECT id_rol_entrenador FROM roles_entrenador WHERE id_rol_entrenador = :id AND borrado_en IS NULL LIMIT 1");

    foreach ($asignaciones as $asig) 
    {
        if (!is_array($asig)) 
        {
            return ['error' => 'Formato inválido en asignación de cuerpo técnico', 'items' => []];
        }

        $idEnt = (int)($asig['id_entrenador'] ?? 0);
        $idRol = (int)($asig['id_rol_entrenador'] ?? 0);

        if ($idEnt === 0 && $idRol === 0) 
        {
            continue;
        }
        if ($idEnt <= 0 || $idRol <= 0) 
        {
            return ['error' => 'Cada asignación del cuerpo técnico debe seleccionar un entrenador y un rol', 'items' => []];
        }

        $clave = "{$idEnt}-{$idRol}";
        if (isset($clavesVistas[$clave])) 
        {
            return ['error' => 'No puede asignar al mismo entrenador con el mismo rol más de una vez en la categoría', 'items' => []];
        }
        $clavesVistas[$clave] = true;

        $stmtEnt->execute([':id' => $idEnt]);
        if (!$stmtEnt->fetch()) 
        {
            return ['error' => 'Uno de los entrenadores seleccionados no existe o está inactivo', 'items' => []];
        }

        $stmtRol->execute([':id' => $idRol]);
        if (!$stmtRol->fetch()) 
        {
            return ['error' => 'Uno de los roles de entrenador seleccionados no existe o está inactivo', 'items' => []];
        }

        $normalizadas[] = [
            'id_entrenador'     => $idEnt,
            'id_rol_entrenador' => $idRol,
        ];
    }

    return ['error' => null, 'items' => $normalizadas];
}

// Sincroniza las asignaciones en categoria_entrenador preservando borrado lógico y reactivando claves previas.
function sincronizarCuerpoTecnico(PDO $pdo, int $idCategoria, array $asignaciones): void
{
    $stmtActivos = $pdo->prepare(
        "SELECT id_entrenador, id_rol_entrenador
         FROM categoria_entrenador
         WHERE id_categoria = :id_cat AND borrado_en IS NULL"
    );
    $stmtActivos->execute([':id_cat' => $idCategoria]);
    $activos = $stmtActivos->fetchAll();

    $activosMapa = [];
    foreach ($activos as $row) 
    {
        $clave = $row['id_entrenador'] . '-' . $row['id_rol_entrenador'];
        $activosMapa[$clave] = $row;
    }

    $nuevosMapa = [];
    foreach ($asignaciones as $item) 
    {
        $clave = $item['id_entrenador'] . '-' . $item['id_rol_entrenador'];
        $nuevosMapa[$clave] = $item;
    }

    $stmtSoftDelete = $pdo->prepare(
        "UPDATE categoria_entrenador
         SET borrado_en = NOW()
         WHERE id_categoria = :id_cat
           AND id_entrenador = :id_ent
           AND id_rol_entrenador = :id_rol
           AND borrado_en IS NULL"
    );
    foreach ($activosMapa as $clave => $row) 
    {
        if (!isset($nuevosMapa[$clave])) 
        {
            $stmtSoftDelete->execute([
                ':id_cat' => $idCategoria,
                ':id_ent' => (int)$row['id_entrenador'],
                ':id_rol' => (int)$row['id_rol_entrenador'],
            ]);
        }
    }

    $stmtUpsert = $pdo->prepare(
        "INSERT INTO categoria_entrenador (id_categoria, id_entrenador, id_rol_entrenador, borrado_en)
         VALUES (:id_cat, :id_ent, :id_rol, NULL)
         ON DUPLICATE KEY UPDATE borrado_en = NULL"
    );
    foreach ($nuevosMapa as $clave => $item) 
    {
        if (!isset($activosMapa[$clave])) 
        {
            $stmtUpsert->execute([
                ':id_cat' => $idCategoria,
                ':id_ent' => $item['id_entrenador'],
                ':id_rol' => $item['id_rol_entrenador'],
            ]);
        }
    }
}

$metodo = $_SERVER['REQUEST_METHOD'];

// Proteger endpoints: GET para cualquier autenticado; escritura solo Administrador
$usuarioSesion = requerirAutenticacion();
if (in_array($metodo, ['POST', 'PUT', 'DELETE'], true)) 
{
    $usuarioSesion = requerirRol(['Administrador']);
}
$id_usuario_sesion = (int)$usuarioSesion['id_usuario'];

try 
{
    switch ($metodo) 
    {
        // Leer (Catálogos de cuerpo técnico, detalle único o listado general)
        case 'GET':
            if (isset($_GET['catalogos'])) 
            {
                $entrenadores = $pdo->query(
                    "SELECT id_entrenador, nacionalidad, dni, nombre, apellido
                     FROM entrenadores
                     WHERE borrado_en IS NULL
                     ORDER BY nombre ASC, apellido ASC"
                )->fetchAll();

                $roles = $pdo->query(
                    "SELECT id_rol_entrenador, nombre, descripcion
                     FROM roles_entrenador
                     WHERE borrado_en IS NULL
                     ORDER BY id_rol_entrenador ASC"
                )->fetchAll();

                echo json_encode([
                    'entrenadores'     => $entrenadores,
                    'roles_entrenador' => $roles,
                ]);
                break;
            }

            if (isset($_GET['id'])) 
            {
                $id = (int)$_GET['id'];
                $stmt = $pdo->prepare(
                    "SELECT id_categoria, nombre, edad_min, edad_max, creado_en, modificado_en
                     FROM categorias
                     WHERE id_categoria = :id AND borrado_en IS NULL
                     LIMIT 1"
                );
                $stmt->execute([':id' => $id]);
                $categoria = $stmt->fetch();

                if (!$categoria) 
                {
                    http_response_code(404);
                    echo json_encode(['error' => 'Categoría no encontrada']);
                    exit;
                }

                $stmtStaff = $pdo->prepare(
                    "SELECT ce.id_entrenador, ce.id_rol_entrenador,
                            CONCAT(e.nombre, ' ', e.apellido) AS entrenador_nombre,
                            e.nacionalidad, e.dni,
                            re.nombre AS rol_nombre
                     FROM categoria_entrenador ce
                     INNER JOIN entrenadores e ON ce.id_entrenador = e.id_entrenador
                     INNER JOIN roles_entrenador re ON ce.id_rol_entrenador = re.id_rol_entrenador
                     WHERE ce.id_categoria = :id
                       AND ce.borrado_en IS NULL
                       AND e.borrado_en IS NULL
                       AND re.borrado_en IS NULL
                     ORDER BY re.id_rol_entrenador ASC, e.nombre ASC, e.apellido ASC"
                );
                $stmtStaff->execute([':id' => $id]);
                $categoria['entrenadores'] = $stmtStaff->fetchAll();

                echo json_encode($categoria);
            } 
            else 
            {
                $sql = "SELECT c.id_categoria, c.nombre, c.edad_min, c.edad_max,
                               (SELECT COUNT(*)
                                FROM jugadores j
                                WHERE j.id_categoria = c.id_categoria AND j.borrado_en IS NULL) AS total_jugadores,
                               (SELECT GROUP_CONCAT(
                                           CONCAT(e.nombre, ' ', e.apellido, ' (', re.nombre, ')')
                                           ORDER BY re.id_rol_entrenador ASC, e.nombre ASC
                                           SEPARATOR ', '
                                       )
                                FROM categoria_entrenador ce
                                INNER JOIN entrenadores e ON ce.id_entrenador = e.id_entrenador
                                INNER JOIN roles_entrenador re ON ce.id_rol_entrenador = re.id_rol_entrenador
                                WHERE ce.id_categoria = c.id_categoria
                                  AND ce.borrado_en IS NULL
                                  AND e.borrado_en IS NULL
                                  AND re.borrado_en IS NULL) AS cuerpo_tecnico
                        FROM categorias c
                        WHERE c.borrado_en IS NULL
                        ORDER BY c.edad_min ASC, c.edad_max ASC, c.nombre ASC";
                $stmt = $pdo->query($sql);
                echo json_encode($stmt->fetchAll());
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

            $errorValidacion = validarDatosCategoria($data);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $nombre = trim((string)$data['nombre']);
            $edadMin = parsearEdad($data['edad_min']);
            $edadMax = parsearEdad($data['edad_max']);

            $errorUnicidad = validarUnicidadNombreCategoria($pdo, $nombre);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $resStaff = validarYNormalizarCuerpoTecnico($pdo, (array)($data['entrenadores'] ?? []));
            if ($resStaff['error'] !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $resStaff['error']]);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO categorias (nombre, edad_min, edad_max)
                 VALUES (:nombre, :edad_min, :edad_max)"
            );
            $stmt->execute([
                ':nombre'   => $nombre,
                ':edad_min' => $edadMin,
                ':edad_max' => $edadMax,
            ]);
            $idNuevo = (int)$pdo->lastInsertId();

            if (!empty($resStaff['items'])) 
            {
                sincronizarCuerpoTecnico($pdo, $idNuevo, $resStaff['items']);
            }

            registrarLog($pdo, $id_usuario_sesion, 'categorias', $idNuevo, 'INSERT');

            $pdo->commit();
            http_response_code(201);
            echo json_encode(['mensaje' => 'Categoría registrada con éxito', 'id' => $idNuevo]);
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

            $id = (int)($data['id_categoria'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID de categoría inválido']);
                exit;
            }

            $stmtExiste = $pdo->prepare("SELECT id_categoria FROM categorias WHERE id_categoria = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Categoría no encontrada']);
                exit;
            }

            $errorValidacion = validarDatosCategoria($data);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $nombre = trim((string)$data['nombre']);
            $edadMin = parsearEdad($data['edad_min']);
            $edadMax = parsearEdad($data['edad_max']);

            $errorUnicidad = validarUnicidadNombreCategoria($pdo, $nombre, $id);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $gestionarStaff = isset($data['entrenadores']) && is_array($data['entrenadores']);
            $resStaff = $gestionarStaff
                ? validarYNormalizarCuerpoTecnico($pdo, $data['entrenadores'])
                : ['error' => null, 'items' => []];

            if ($resStaff['error'] !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $resStaff['error']]);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE categorias
                 SET nombre = :nombre, edad_min = :edad_min, edad_max = :edad_max
                 WHERE id_categoria = :id AND borrado_en IS NULL"
            );
            $stmt->execute([
                ':nombre'   => $nombre,
                ':edad_min' => $edadMin,
                ':edad_max' => $edadMax,
                ':id'       => $id,
            ]);

            if ($gestionarStaff) 
            {
                sincronizarCuerpoTecnico($pdo, $id, $resStaff['items']);
            }

            registrarLog($pdo, $id_usuario_sesion, 'categorias', $id, 'UPDATE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Categoría actualizada con éxito']);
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

            $stmtExiste = $pdo->prepare("SELECT id_categoria FROM categorias WHERE id_categoria = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Categoría no encontrada']);
                exit;
            }

            // Verificar que no posea jugadores activos asignados
            $stmtJug = $pdo->prepare("SELECT 1 FROM jugadores WHERE id_categoria = :id AND borrado_en IS NULL LIMIT 1");
            $stmtJug->execute([':id' => $id]);
            if ($stmtJug->fetch()) 
            {
                http_response_code(409);
                echo json_encode(['error' => 'No se puede eliminar esta categoría porque tiene jugadores activos asociados']);
                exit;
            }

            $pdo->beginTransaction();

            $pdo->prepare("UPDATE categorias SET borrado_en = NOW() WHERE id_categoria = :id AND borrado_en IS NULL")
                ->execute([':id' => $id]);

            $pdo->prepare("UPDATE categoria_entrenador SET borrado_en = NOW() WHERE id_categoria = :id AND borrado_en IS NULL")
                ->execute([':id' => $id]);

            registrarLog($pdo, $id_usuario_sesion, 'categorias', $id, 'SOFT_DELETE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Categoría eliminada correctamente']);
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
