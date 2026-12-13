<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

// Valores permitidos para la nacionalidad
const NACIONALIDADES = ['V', 'E'];

// Valida una fecha con formato YYYY-MM-DD. Devuelve el objeto DateTimeImmutable o null si es inválida.
function parsearFechaIso(string $fecha): ?DateTimeImmutable
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) 
    {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $fecha);
    if (!$dt || $dt->format('Y-m-d') !== $fecha) 
    {
        return null;
    }
    return $dt;
}

// Valida nacionalidad y cédula opcionales del jugador.
function validarDocumentoOpcional(array $data): ?string
{
    $dni = trim((string)($data['dni'] ?? ''));
    if ($dni === '') 
    {
        return null;
    }

    $nacionalidad = strtoupper(trim((string)($data['nacionalidad'] ?? '')));
    if (!in_array($nacionalidad, NACIONALIDADES, true)) 
    {
        return 'La nacionalidad debe ser V o E cuando se ingresa una cédula';
    }
    if (!preg_match('/^\d{5,10}$/', $dni)) 
    {
        return 'La cédula debe contener solo dígitos (entre 5 y 10)';
    }
    return null;
}

// Valida los campos obligatorios y fechas del jugador.
function validarDatosJugador(array $data): ?string
{
    if ((int)($data['id_representante'] ?? 0) <= 0) 
    {
        return 'Debe seleccionar un representante válido';
    }
    if ((int)($data['id_categoria'] ?? 0) <= 0) 
    {
        return 'Debe seleccionar una categoría válida';
    }
    if ((int)($data['id_estado_jugador'] ?? 0) <= 0) 
    {
        return 'Debe seleccionar un estado válido';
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

    $fechaNacStr = trim((string)($data['fecha_nacimiento'] ?? ''));
    $fechaNac = parsearFechaIso($fechaNacStr);
    if ($fechaNac === null) 
    {
        return 'La fecha de nacimiento es obligatoria y debe tener formato YYYY-MM-DD';
    }

    $hoy = new DateTimeImmutable('today');
    if ($fechaNac > $hoy) 
    {
        return 'La fecha de nacimiento no puede ser futura';
    }

    $fechaIngStr = trim((string)($data['fecha_ingreso'] ?? ''));
    $fechaIng = parsearFechaIso($fechaIngStr);
    if ($fechaIng === null) 
    {
        return 'La fecha de ingreso es obligatoria y debe tener formato YYYY-MM-DD';
    }

    if ($fechaIng < $fechaNac) 
    {
        return 'La fecha de ingreso no puede ser anterior a la fecha de nacimiento';
    }

    return null;
}

// Verifica que representante, categoría y estado existan y estén activos.
function validarReferenciasActivas(PDO $pdo, int $idRep, int $idCat, int $idEst): ?string
{
    $stmtRep = $pdo->prepare("SELECT id_representante FROM representantes WHERE id_representante = :id AND borrado_en IS NULL LIMIT 1");
    $stmtRep->execute([':id' => $idRep]);
    if (!$stmtRep->fetch()) 
    {
        return 'El representante seleccionado no existe o está inactivo';
    }

    $stmtCat = $pdo->prepare("SELECT id_categoria FROM categorias WHERE id_categoria = :id AND borrado_en IS NULL LIMIT 1");
    $stmtCat->execute([':id' => $idCat]);
    if (!$stmtCat->fetch()) 
    {
        return 'La categoría seleccionada no existe o está inactiva';
    }

    $stmtEst = $pdo->prepare("SELECT id_estado_jugador FROM estados_jugador WHERE id_estado_jugador = :id AND borrado_en IS NULL LIMIT 1");
    $stmtEst->execute([':id' => $idEst]);
    if (!$stmtEst->fetch()) 
    {
        return 'El estado seleccionado no existe o está inactivo';
    }

    return null;
}

// Verifica unicidad de (nacionalidad, dni) cuando el jugador posee cédula.
function validarUnicidadDocumentoJugador(PDO $pdo, ?string $nacionalidad, ?string $dni, ?int $idExcluir = null): ?string
{
    if ($nacionalidad === null || $dni === null) 
    {
        return null;
    }

    $sql = "SELECT id_jugador, borrado_en FROM jugadores WHERE nacionalidad = :nac AND dni = :dni";
    $params = [
        ':nac' => $nacionalidad,
        ':dni' => $dni,
    ];
    if ($idExcluir !== null) 
    {
        $sql .= " AND id_jugador != :id";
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
            return 'Ya existe un jugador eliminado con esa cédula';
        }
        return 'Ya existe un jugador registrado con esa cédula';
    }

    return null;
}

$metodo = $_SERVER['REQUEST_METHOD'];

// Proteger endpoints: GET para cualquier autenticado; escritura solo Administrador o Asistente
$usuarioSesion = requerirAutenticacion();
if (in_array($metodo, ['POST', 'PUT', 'DELETE'], true)) 
{
    $usuarioSesion = requerirRol(['Administrador', 'Asistente']);
}
$id_usuario_sesion = (int)$usuarioSesion['id_usuario'];

try 
{
    switch ($metodo) 
    {
        // Leer (Catálogos, detalle único o listado general)
        case 'GET':
            if (isset($_GET['catalogos'])) 
            {
                $representantes = $pdo->query(
                    "SELECT id_representante, nacionalidad, dni, nombre, apellido
                     FROM representantes
                     WHERE borrado_en IS NULL
                     ORDER BY nombre ASC, apellido ASC"
                )->fetchAll();

                $categorias = $pdo->query(
                    "SELECT id_categoria, nombre, edad_min, edad_max
                     FROM categorias
                     WHERE borrado_en IS NULL
                     ORDER BY edad_min ASC, nombre ASC"
                )->fetchAll();

                $estados = $pdo->query(
                    "SELECT id_estado_jugador, nombre
                     FROM estados_jugador
                     WHERE borrado_en IS NULL
                     ORDER BY id_estado_jugador ASC"
                )->fetchAll();

                echo json_encode([
                    'representantes' => $representantes,
                    'categorias'     => $categorias,
                    'estados'        => $estados,
                ]);
                break;
            }

            if (isset($_GET['id'])) 
            {
                $id = (int)$_GET['id'];
                $stmt = $pdo->prepare(
                    "SELECT id_jugador, id_representante, id_categoria, id_estado_jugador,
                            nacionalidad, dni, nombre, apellido, fecha_nacimiento, fecha_ingreso,
                            creado_en, modificado_en
                     FROM jugadores
                     WHERE id_jugador = :id AND borrado_en IS NULL
                     LIMIT 1"
                );
                $stmt->execute([':id' => $id]);
                $jugador = $stmt->fetch();

                if (!$jugador) 
                {
                    http_response_code(404);
                    echo json_encode(['error' => 'Jugador no encontrado']);
                    exit;
                }

                echo json_encode($jugador);
            } 
            else 
            {
                $sql = "SELECT j.id_jugador, j.id_representante, j.id_categoria, j.id_estado_jugador,
                               j.nacionalidad, j.dni, j.nombre, j.apellido, j.fecha_nacimiento, j.fecha_ingreso,
                               CONCAT(r.nombre, ' ', r.apellido) AS representante_nombre_completo,
                               r.nacionalidad AS representante_nacionalidad,
                               r.dni AS representante_dni,
                               c.nombre AS categoria_nombre,
                               e.nombre AS estado_nombre
                        FROM jugadores j
                        LEFT JOIN representantes r ON j.id_representante = r.id_representante AND r.borrado_en IS NULL
                        LEFT JOIN categorias c ON j.id_categoria = c.id_categoria AND c.borrado_en IS NULL
                        LEFT JOIN estados_jugador e ON j.id_estado_jugador = e.id_estado_jugador AND e.borrado_en IS NULL
                        WHERE j.borrado_en IS NULL
                        ORDER BY j.id_jugador DESC";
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

            $errorValidacion = validarDatosJugador($data) ?? validarDocumentoOpcional($data);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $idRep = (int)$data['id_representante'];
            $idCat = (int)$data['id_categoria'];
            $idEst = (int)$data['id_estado_jugador'];
            $dniTrim = trim((string)($data['dni'] ?? ''));
            $nacionalidad = $dniTrim !== '' ? strtoupper(trim((string)$data['nacionalidad'])) : null;
            $dni = $dniTrim !== '' ? $dniTrim : null;
            $nombre = trim((string)$data['nombre']);
            $apellido = trim((string)$data['apellido']);
            $fechaNacimiento = trim((string)$data['fecha_nacimiento']);
            $fechaIngreso = trim((string)$data['fecha_ingreso']);

            $errorRefs = validarReferenciasActivas($pdo, $idRep, $idCat, $idEst);
            if ($errorRefs !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorRefs]);
                exit;
            }

            $errorUnicidad = validarUnicidadDocumentoJugador($pdo, $nacionalidad, $dni);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "INSERT INTO jugadores
                 (id_representante, id_categoria, id_estado_jugador, nacionalidad, dni, nombre, apellido, fecha_nacimiento, fecha_ingreso)
                 VALUES
                 (:id_rep, :id_cat, :id_est, :nacionalidad, :dni, :nombre, :apellido, :fecha_nacimiento, :fecha_ingreso)"
            );
            $stmt->execute([
                ':id_rep'           => $idRep,
                ':id_cat'           => $idCat,
                ':id_est'           => $idEst,
                ':nacionalidad'     => $nacionalidad,
                ':dni'              => $dni,
                ':nombre'           => $nombre,
                ':apellido'         => $apellido,
                ':fecha_nacimiento' => $fechaNacimiento,
                ':fecha_ingreso'    => $fechaIngreso,
            ]);
            $idNuevo = (int)$pdo->lastInsertId();

            registrarLog($pdo, $id_usuario_sesion, 'jugadores', $idNuevo, 'INSERT');

            $pdo->commit();
            http_response_code(201);
            echo json_encode(['mensaje' => 'Jugador registrado con éxito', 'id' => $idNuevo]);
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

            $id = (int)($data['id_jugador'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID de jugador inválido']);
                exit;
            }

            $stmtExiste = $pdo->prepare("SELECT id_jugador FROM jugadores WHERE id_jugador = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Jugador no encontrado']);
                exit;
            }

            $errorValidacion = validarDatosJugador($data) ?? validarDocumentoOpcional($data);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $idRep = (int)$data['id_representante'];
            $idCat = (int)$data['id_categoria'];
            $idEst = (int)$data['id_estado_jugador'];
            $dniTrim = trim((string)($data['dni'] ?? ''));
            $nacionalidad = $dniTrim !== '' ? strtoupper(trim((string)$data['nacionalidad'])) : null;
            $dni = $dniTrim !== '' ? $dniTrim : null;
            $nombre = trim((string)$data['nombre']);
            $apellido = trim((string)$data['apellido']);
            $fechaNacimiento = trim((string)$data['fecha_nacimiento']);
            $fechaIngreso = trim((string)$data['fecha_ingreso']);

            $errorRefs = validarReferenciasActivas($pdo, $idRep, $idCat, $idEst);
            if ($errorRefs !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorRefs]);
                exit;
            }

            $errorUnicidad = validarUnicidadDocumentoJugador($pdo, $nacionalidad, $dni, $id);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE jugadores
                 SET id_representante = :id_rep,
                     id_categoria = :id_cat,
                     id_estado_jugador = :id_est,
                     nacionalidad = :nacionalidad,
                     dni = :dni,
                     nombre = :nombre,
                     apellido = :apellido,
                     fecha_nacimiento = :fecha_nacimiento,
                     fecha_ingreso = :fecha_ingreso
                 WHERE id_jugador = :id AND borrado_en IS NULL"
            );
            $stmt->execute([
                ':id_rep'           => $idRep,
                ':id_cat'           => $idCat,
                ':id_est'           => $idEst,
                ':nacionalidad'     => $nacionalidad,
                ':dni'              => $dni,
                ':nombre'           => $nombre,
                ':apellido'         => $apellido,
                ':fecha_nacimiento' => $fechaNacimiento,
                ':fecha_ingreso'    => $fechaIngreso,
                ':id'               => $id,
            ]);

            registrarLog($pdo, $id_usuario_sesion, 'jugadores', $id, 'UPDATE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Jugador actualizado con éxito']);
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

            $stmtExiste = $pdo->prepare("SELECT id_jugador FROM jugadores WHERE id_jugador = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Jugador no encontrado']);
                exit;
            }

            // Verificar que no posea pagos activos asociados
            $stmtPagos = $pdo->prepare("SELECT 1 FROM pagos WHERE id_jugador = :id AND borrado_en IS NULL LIMIT 1");
            $stmtPagos->execute([':id' => $id]);
            if ($stmtPagos->fetch()) 
            {
                http_response_code(409);
                echo json_encode(['error' => 'No se puede eliminar este jugador porque tiene pagos activos registrados']);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE jugadores SET borrado_en = NOW() WHERE id_jugador = :id AND borrado_en IS NULL"
            );
            $stmt->execute([':id' => $id]);

            registrarLog($pdo, $id_usuario_sesion, 'jugadores', $id, 'SOFT_DELETE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Jugador eliminado correctamente']);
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
