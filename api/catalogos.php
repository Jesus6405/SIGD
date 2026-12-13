<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

// Configuración centralizada de las tablas de parámetros y catálogos
const CATALOGOS_CONFIG = [
    'monedas' => [
        'tabla'        => 'monedas',
        'pk'           => 'id_moneda',
        'etiqueta'     => 'Moneda',
        'tiene_codigo' => true,
        'max_nombre'   => 30,
        'orden'        => 'codigo ASC',
        'dependencias' => [
            ['tabla' => 'pagos', 'fk' => 'id_moneda', 'mensaje' => 'No se puede eliminar esta moneda porque tiene pagos activos asociados'],
        ],
    ],
    'conceptos_pago' => [
        'tabla'        => 'conceptos_pago',
        'pk'           => 'id_concepto_pago',
        'etiqueta'     => 'Concepto de pago',
        'tiene_codigo' => false,
        'max_nombre'   => 50,
        'orden'        => 'nombre ASC',
        'dependencias' => [
            ['tabla' => 'pagos', 'fk' => 'id_concepto_pago', 'mensaje' => 'No se puede eliminar este concepto porque tiene pagos activos asociados'],
        ],
    ],
    'metodos_pago' => [
        'tabla'        => 'metodos_pago',
        'pk'           => 'id_metodo_pago',
        'etiqueta'     => 'Método de pago',
        'tiene_codigo' => false,
        'max_nombre'   => 50,
        'orden'        => 'nombre ASC',
        'dependencias' => [
            ['tabla' => 'pagos', 'fk' => 'id_metodo_pago', 'mensaje' => 'No se puede eliminar este método porque tiene pagos activos asociados'],
        ],
    ],
    'estados_jugador' => [
        'tabla'        => 'estados_jugador',
        'pk'           => 'id_estado_jugador',
        'etiqueta'     => 'Estado de jugador',
        'tiene_codigo' => false,
        'max_nombre'   => 30,
        'orden'        => 'id_estado_jugador ASC',
        'dependencias' => [
            ['tabla' => 'jugadores', 'fk' => 'id_estado_jugador', 'mensaje' => 'No se puede eliminar este estado porque tiene jugadores activos asociados'],
        ],
    ],
    'roles_entrenador' => [
        'tabla'        => 'roles_entrenador',
        'pk'           => 'id_rol_entrenador',
        'etiqueta'     => 'Rol de entrenador',
        'tiene_codigo' => false,
        'max_nombre'   => 50,
        'orden'        => 'id_rol_entrenador ASC',
        'dependencias' => [
            ['tabla' => 'categoria_entrenador', 'fk' => 'id_rol_entrenador', 'mensaje' => 'No se puede eliminar este rol porque está asignado a categorías activas'],
        ],
    ],
];

// Obtiene la configuración de un catálogo o responde HTTP 400 si no existe.
function obtenerConfigCatalogo(string $tipo): array
{
    if ($tipo === '' || !isset(CATALOGOS_CONFIG[$tipo])) 
    {
        http_response_code(400);
        echo json_encode(['error' => 'Tipo de catálogo no válido']);
        exit;
    }
    return CATALOGOS_CONFIG[$tipo];
}

// Valida los campos según el tipo de catálogo. Devuelve el mensaje de error o null.
function validarDatosCatalogo(array $config, array $data): ?string
{
    $maxNombre = $config['max_nombre'];
    $nombre = trim((string)($data['nombre'] ?? ''));

    if ($nombre === '' || mb_strlen($nombre) > $maxNombre) 
    {
        return "El nombre es obligatorio (máximo {$maxNombre} caracteres)";
    }

    if ($config['tiene_codigo']) 
    {
        $codigo = strtoupper(trim((string)($data['codigo'] ?? '')));
        if (!preg_match('/^[A-Z0-9]{1,5}$/', $codigo)) 
        {
            return 'El código debe contener entre 1 y 5 caracteres alfanuméricos (Ej: USD, VES)';
        }

        $simbolo = trim((string)($data['simbolo'] ?? ''));
        if ($simbolo === '' || mb_strlen($simbolo) > 5) 
        {
            return 'El símbolo es obligatorio (máximo 5 caracteres)';
        }
    } 
    else 
    {
        $descripcion = trim((string)($data['descripcion'] ?? ''));
        if (mb_strlen($descripcion) > 150) 
        {
            return 'La descripción no puede superar los 150 caracteres';
        }
    }

    return null;
}

// Verifica unicidad del campo clave del catálogo (codigo en monedas, nombre en los demás).
function validarUnicidadCatalogo(PDO $pdo, array $config, array $valores, ?int $idExcluir = null): ?string
{
    $tabla = $config['tabla'];
    $pk = $config['pk'];
    $campoUnico = $config['tiene_codigo'] ? 'codigo' : 'nombre';
    $valorUnico = $valores[$campoUnico];
    $etiquetaCampo = $config['tiene_codigo'] ? 'código' : 'nombre';

    $sql = "SELECT {$pk}, borrado_en FROM {$tabla} WHERE {$campoUnico} = :valor";
    $params = [':valor' => $valorUnico];

    if ($idExcluir !== null) 
    {
        $sql .= " AND {$pk} != :id";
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
            return "Ya existe un registro eliminado con el {$etiquetaCampo} '{$valorUnico}'";
        }
        return "Ya existe un registro con el {$etiquetaCampo} '{$valorUnico}'";
    }

    return null;
}

// Construye los campos normalizados listos para INSERT/UPDATE.
function normalizarValoresCatalogo(array $config, array $data): array
{
    if ($config['tiene_codigo']) 
    {
        return [
            'codigo'  => strtoupper(trim((string)$data['codigo'])),
            'nombre'  => trim((string)$data['nombre']),
            'simbolo' => trim((string)$data['simbolo']),
        ];
    }

    $descripcion = trim((string)($data['descripcion'] ?? ''));
    return [
        'nombre'      => trim((string)$data['nombre']),
        'descripcion' => $descripcion !== '' ? $descripcion : null,
    ];
}

// Verifica si existen registros activos que dependan de este elemento del catálogo.
function verificarDependenciasCatalogo(PDO $pdo, array $config, int $id): ?string
{
    foreach ($config['dependencias'] as $dep) 
    {
        $stmt = $pdo->prepare(
            "SELECT 1 FROM {$dep['tabla']} WHERE {$dep['fk']} = :id AND borrado_en IS NULL LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        if ($stmt->fetch()) 
        {
            return $dep['mensaje'];
        }
    }
    return null;
}

$metodo = $_SERVER['REQUEST_METHOD'];

// Proteger endpoints: GET para cualquier usuario autenticado (consumo en selects); escritura solo Administrador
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
        // Leer (Todos los catálogos, listado por tipo o registro individual)
        case 'GET':
            if (isset($_GET['todos'])) 
            {
                $resultado = [];
                foreach (CATALOGOS_CONFIG as $clave => $cfg) 
                {
                    $cols = $cfg['tiene_codigo']
                        ? "{$cfg['pk']}, codigo, nombre, simbolo"
                        : "{$cfg['pk']}, nombre, descripcion";
                    $stmt = $pdo->query(
                        "SELECT {$cols} FROM {$cfg['tabla']} WHERE borrado_en IS NULL ORDER BY {$cfg['orden']}"
                    );
                    $resultado[$clave] = $stmt->fetchAll();
                }
                echo json_encode($resultado);
                break;
            }

            $tipo = trim((string)($_GET['tipo'] ?? ''));
            $config = obtenerConfigCatalogo($tipo);
            $tabla = $config['tabla'];
            $pk = $config['pk'];
            $cols = $config['tiene_codigo']
                ? "{$pk}, codigo, nombre, simbolo, creado_en, modificado_en"
                : "{$pk}, nombre, descripcion, creado_en, modificado_en";

            if (isset($_GET['id'])) 
            {
                $id = (int)$_GET['id'];
                $stmt = $pdo->prepare(
                    "SELECT {$cols} FROM {$tabla} WHERE {$pk} = :id AND borrado_en IS NULL LIMIT 1"
                );
                $stmt->execute([':id' => $id]);
                $item = $stmt->fetch();

                if (!$item) 
                {
                    http_response_code(404);
                    echo json_encode(['error' => "{$config['etiqueta']} no encontrado"]);
                    exit;
                }

                echo json_encode($item);
            } 
            else 
            {
                $stmt = $pdo->query(
                    "SELECT {$cols} FROM {$tabla} WHERE borrado_en IS NULL ORDER BY {$config['orden']}"
                );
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

            $tipo = trim((string)($_GET['tipo'] ?? $data['tipo'] ?? ''));
            $config = obtenerConfigCatalogo($tipo);

            $errorValidacion = validarDatosCatalogo($config, $data);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $valores = normalizarValoresCatalogo($config, $data);
            $errorUnicidad = validarUnicidadCatalogo($pdo, $config, $valores);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $tabla = $config['tabla'];
            $pdo->beginTransaction();

            if ($config['tiene_codigo']) 
            {
                $stmt = $pdo->prepare(
                    "INSERT INTO {$tabla} (codigo, nombre, simbolo) VALUES (:codigo, :nombre, :simbolo)"
                );
                $stmt->execute([
                    ':codigo'  => $valores['codigo'],
                    ':nombre'  => $valores['nombre'],
                    ':simbolo' => $valores['simbolo'],
                ]);
            } 
            else 
            {
                $stmt = $pdo->prepare(
                    "INSERT INTO {$tabla} (nombre, descripcion) VALUES (:nombre, :descripcion)"
                );
                $stmt->execute([
                    ':nombre'      => $valores['nombre'],
                    ':descripcion' => $valores['descripcion'],
                ]);
            }

            $idNuevo = (int)$pdo->lastInsertId();
            registrarLog($pdo, $id_usuario_sesion, $tabla, $idNuevo, 'INSERT');

            $pdo->commit();
            http_response_code(201);
            echo json_encode(['mensaje' => "{$config['etiqueta']} registrado con éxito", 'id' => $idNuevo]);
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

            $tipo = trim((string)($_GET['tipo'] ?? $data['tipo'] ?? ''));
            $config = obtenerConfigCatalogo($tipo);
            $tabla = $config['tabla'];
            $pk = $config['pk'];

            $id = (int)($data['id'] ?? $data[$pk] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID de registro inválido']);
                exit;
            }

            $stmtExiste = $pdo->prepare("SELECT {$pk} FROM {$tabla} WHERE {$pk} = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => "{$config['etiqueta']} no encontrado"]);
                exit;
            }

            $errorValidacion = validarDatosCatalogo($config, $data);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $valores = normalizarValoresCatalogo($config, $data);
            $errorUnicidad = validarUnicidadCatalogo($pdo, $config, $valores, $id);
            if ($errorUnicidad !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorUnicidad]);
                exit;
            }

            $pdo->beginTransaction();

            if ($config['tiene_codigo']) 
            {
                $stmt = $pdo->prepare(
                    "UPDATE {$tabla}
                     SET codigo = :codigo, nombre = :nombre, simbolo = :simbolo
                     WHERE {$pk} = :id AND borrado_en IS NULL"
                );
                $stmt->execute([
                    ':codigo'  => $valores['codigo'],
                    ':nombre'  => $valores['nombre'],
                    ':simbolo' => $valores['simbolo'],
                    ':id'      => $id,
                ]);
            } 
            else 
            {
                $stmt = $pdo->prepare(
                    "UPDATE {$tabla}
                     SET nombre = :nombre, descripcion = :descripcion
                     WHERE {$pk} = :id AND borrado_en IS NULL"
                );
                $stmt->execute([
                    ':nombre'      => $valores['nombre'],
                    ':descripcion' => $valores['descripcion'],
                    ':id'          => $id,
                ]);
            }

            registrarLog($pdo, $id_usuario_sesion, $tabla, $id, 'UPDATE');

            $pdo->commit();
            echo json_encode(['mensaje' => "{$config['etiqueta']} actualizado con éxito"]);
            break;

        // Borrado lógico
        case 'DELETE':
            $tipo = trim((string)($_GET['tipo'] ?? ''));
            $config = obtenerConfigCatalogo($tipo);
            $tabla = $config['tabla'];
            $pk = $config['pk'];

            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID inválido']);
                exit;
            }

            $stmtExiste = $pdo->prepare("SELECT {$pk} FROM {$tabla} WHERE {$pk} = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => "{$config['etiqueta']} no encontrado"]);
                exit;
            }

            $errorDep = verificarDependenciasCatalogo($pdo, $config, $id);
            if ($errorDep !== null) 
            {
                http_response_code(409);
                echo json_encode(['error' => $errorDep]);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE {$tabla} SET borrado_en = NOW() WHERE {$pk} = :id AND borrado_en IS NULL"
            );
            $stmt->execute([':id' => $id]);

            registrarLog($pdo, $id_usuario_sesion, $tabla, $id, 'SOFT_DELETE');

            $pdo->commit();
            echo json_encode(['mensaje' => "{$config['etiqueta']} eliminado correctamente"]);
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
