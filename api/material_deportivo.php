<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

// Convierte y valida un entero no negativo (>= 0). Devuelve null si el valor es inválido.
function parsearEnteroNoNegativo($valor): ?int
{
    if ($valor === null || $valor === '') 
    {
        return 0;
    }
    if (is_bool($valor) || filter_var($valor, FILTER_VALIDATE_INT) === false) 
    {
        return null;
    }
    $num = (int)$valor;
    return $num >= 0 ? $num : null;
}

// Valida nombre, descripción y cantidades del material deportivo.
function validarDatosMaterial(array $data): ?string
{
    $nombre = trim((string)($data['nombre'] ?? ''));
    if ($nombre === '' || mb_strlen($nombre) > 50) 
    {
        return 'El nombre del material es obligatorio (máximo 50 caracteres)';
    }

    $descripcion = trim((string)($data['descripcion'] ?? ''));
    if (mb_strlen($descripcion) > 150) 
    {
        return 'La descripción no puede superar los 150 caracteres';
    }

    if (parsearEnteroNoNegativo($data['cantidad_buen_estado'] ?? 0) === null) 
    {
        return 'La cantidad en buen estado debe ser un número entero mayor o igual a 0';
    }

    if (parsearEnteroNoNegativo($data['cantidad_reemplazar'] ?? 0) === null) 
    {
        return 'La cantidad por reemplazar debe ser un número entero mayor o igual a 0';
    }

    return null;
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
        // Leer (Detalle único o listado general)
        case 'GET':
            if (isset($_GET['id'])) 
            {
                $id = (int)$_GET['id'];
                $stmt = $pdo->prepare(
                    "SELECT id_material, nombre, descripcion, cantidad_buen_estado, cantidad_reemplazar,
                            (cantidad_buen_estado + cantidad_reemplazar) AS cantidad_total,
                            creado_en, modificado_en
                     FROM material_deportivo
                     WHERE id_material = :id AND borrado_en IS NULL
                     LIMIT 1"
                );
                $stmt->execute([':id' => $id]);
                $material = $stmt->fetch();

                if (!$material) 
                {
                    http_response_code(404);
                    echo json_encode(['error' => 'Material deportivo no encontrado']);
                    exit;
                }

                echo json_encode($material);
            } 
            else 
            {
                $sql = "SELECT id_material, nombre, descripcion, cantidad_buen_estado, cantidad_reemplazar,
                               (cantidad_buen_estado + cantidad_reemplazar) AS cantidad_total,
                               creado_en, modificado_en
                        FROM material_deportivo
                        WHERE borrado_en IS NULL
                        ORDER BY id_material DESC";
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

            $errorValidacion = validarDatosMaterial($data);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $nombre = trim((string)$data['nombre']);
            $descripcionTrim = trim((string)($data['descripcion'] ?? ''));
            $descripcion = $descripcionTrim !== '' ? $descripcionTrim : null;
            $cantBuenEstado = parsearEnteroNoNegativo($data['cantidad_buen_estado'] ?? 0);
            $cantReemplazar = parsearEnteroNoNegativo($data['cantidad_reemplazar'] ?? 0);

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO material_deportivo (nombre, descripcion, cantidad_buen_estado, cantidad_reemplazar)
                 VALUES (:nombre, :descripcion, :buen_estado, :reemplazar)"
            );
            $stmt->execute([
                ':nombre'      => $nombre,
                ':descripcion' => $descripcion,
                ':buen_estado' => $cantBuenEstado,
                ':reemplazar'  => $cantReemplazar,
            ]);
            $idNuevo = (int)$pdo->lastInsertId();

            registrarLog($pdo, $id_usuario_sesion, 'material_deportivo', $idNuevo, 'INSERT');

            $pdo->commit();
            http_response_code(201);
            echo json_encode(['mensaje' => 'Material deportivo registrado con éxito', 'id' => $idNuevo]);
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

            $id = (int)($data['id_material'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID de material inválido']);
                exit;
            }

            $stmtExiste = $pdo->prepare("SELECT id_material FROM material_deportivo WHERE id_material = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Material deportivo no encontrado']);
                exit;
            }

            $errorValidacion = validarDatosMaterial($data);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $nombre = trim((string)$data['nombre']);
            $descripcionTrim = trim((string)($data['descripcion'] ?? ''));
            $descripcion = $descripcionTrim !== '' ? $descripcionTrim : null;
            $cantBuenEstado = parsearEnteroNoNegativo($data['cantidad_buen_estado'] ?? 0);
            $cantReemplazar = parsearEnteroNoNegativo($data['cantidad_reemplazar'] ?? 0);

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE material_deportivo
                 SET nombre = :nombre,
                     descripcion = :descripcion,
                     cantidad_buen_estado = :buen_estado,
                     cantidad_reemplazar = :reemplazar
                 WHERE id_material = :id AND borrado_en IS NULL"
            );
            $stmt->execute([
                ':nombre'      => $nombre,
                ':descripcion' => $descripcion,
                ':buen_estado' => $cantBuenEstado,
                ':reemplazar'  => $cantReemplazar,
                ':id'          => $id,
            ]);

            registrarLog($pdo, $id_usuario_sesion, 'material_deportivo', $id, 'UPDATE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Material deportivo actualizado con éxito']);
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

            $stmtExiste = $pdo->prepare("SELECT id_material FROM material_deportivo WHERE id_material = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Material deportivo no encontrado']);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE material_deportivo SET borrado_en = NOW() WHERE id_material = :id AND borrado_en IS NULL"
            );
            $stmt->execute([':id' => $id]);

            registrarLog($pdo, $id_usuario_sesion, 'material_deportivo', $id, 'SOFT_DELETE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Material deportivo eliminado correctamente']);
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
