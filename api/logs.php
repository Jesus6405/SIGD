<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

// Configuración declarativa para consultar logs de auditoría y de acceso de forma uniforme.
const LOGS_CONFIG = [
    'auditoria' => [
        'tabla'      => 'logs_auditoria',
        'pk'         => 'id_log_auditoria',
        'columnas'   => "l.id_log_auditoria, l.id_usuario, l.tabla_afectada, l.id_registro_afectado, l.operacion, l.ip, l.fecha_registro,
                         u.usuario, u.nombre, u.apellido, u.borrado_en AS usuario_borrado",
        'filtros_eq' => [
            'tabla'     => 'l.tabla_afectada',
            'operacion' => 'l.operacion',
        ],
        'campos_busqueda' => [
            'u.usuario',
            'u.nombre',
            'u.apellido',
            'l.tabla_afectada',
            'CAST(l.id_registro_afectado AS CHAR)',
            'l.operacion',
            'l.ip',
        ],
    ],
    'acceso' => [
        'tabla'      => 'logs_acceso',
        'pk'         => 'id_log_acceso',
        'columnas'   => "l.id_log_acceso, l.id_usuario, l.usuario_intentado, l.evento, l.ip, l.user_agent, l.fecha_registro,
                         u.usuario, u.nombre, u.apellido, u.borrado_en AS usuario_borrado",
        'filtros_eq' => [
            'evento' => 'l.evento',
        ],
        'campos_busqueda' => [
            'l.usuario_intentado',
            'u.usuario',
            'u.nombre',
            'u.apellido',
            'l.evento',
            'l.ip',
            'l.user_agent',
        ],
    ],
];

/**
 * Valida una fecha estrictamente en formato YYYY-MM-DD.
 */
function validarFechaLog(string $fecha): bool
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
    return $dt !== false && $dt->format('Y-m-d') === $fecha;
}

/**
 * Escapa comodines de LIKE usando backslash como carácter de escape.
 */
function escaparLike(string $texto): string
{
    return strtr($texto, [
        '\\' => '\\\\',
        '%'  => '\\%',
        '_'  => '\\_',
    ]);
}

/**
 * Obtiene catálogos disponibles para poblar los filtros de la interfaz de logs.
 */
function obtenerCatalogosLogs(PDO $pdo): array
{
    $usuarios = $pdo->query(
        "SELECT id_usuario, usuario, nombre, apellido, borrado_en
         FROM usuarios
         ORDER BY usuario ASC"
    )->fetchAll();

    $tablas = $pdo->query(
        "SELECT DISTINCT tabla_afectada
         FROM logs_auditoria
         WHERE tabla_afectada IS NOT NULL AND tabla_afectada <> ''
         ORDER BY tabla_afectada ASC"
    )->fetchAll(PDO::FETCH_COLUMN);

    $operaciones = $pdo->query(
        "SELECT DISTINCT operacion
         FROM logs_auditoria
         WHERE operacion IS NOT NULL AND operacion <> ''
         ORDER BY operacion ASC"
    )->fetchAll(PDO::FETCH_COLUMN);

    $eventos = $pdo->query(
        "SELECT DISTINCT evento
         FROM logs_acceso
         WHERE evento IS NOT NULL AND evento <> ''
         ORDER BY evento ASC"
    )->fetchAll(PDO::FETCH_COLUMN);

    return [
        'usuarios'    => $usuarios,
        'tablas'      => $tablas,
        'operaciones' => $operaciones,
        'eventos'     => $eventos,
    ];
}

/**
 * Construye cláusulas WHERE y parámetros seguros para el tipo de log solicitado.
 *
 * @return array{where_sql:string, params:array<string,mixed>, error:?string}
 */
function construirFiltrosLogs(array $cfg, array $query): array
{
    $condiciones = [];
    $params = [];

    $idUsuario = isset($query['id_usuario']) && $query['id_usuario'] !== '' ? (int)$query['id_usuario'] : 0;
    if ($idUsuario > 0) 
    {
        $condiciones[] = 'l.id_usuario = :id_usuario';
        $params[':id_usuario'] = $idUsuario;
    }

    $fechaDesde = trim((string)($query['fecha_desde'] ?? ''));
    if ($fechaDesde !== '') 
    {
        if (!validarFechaLog($fechaDesde)) 
        {
            return ['where_sql' => '', 'params' => [], 'error' => 'La fecha inicial debe tener formato YYYY-MM-DD'];
        }
        $condiciones[] = 'l.fecha_registro >= :fecha_desde';
        $params[':fecha_desde'] = $fechaDesde . ' 00:00:00';
    }

    $fechaHasta = trim((string)($query['fecha_hasta'] ?? ''));
    if ($fechaHasta !== '') 
    {
        if (!validarFechaLog($fechaHasta)) 
        {
            return ['where_sql' => '', 'params' => [], 'error' => 'La fecha final debe tener formato YYYY-MM-DD'];
        }
        $condiciones[] = 'l.fecha_registro <= :fecha_hasta';
        $params[':fecha_hasta'] = $fechaHasta . ' 23:59:59';
    }

    if ($fechaDesde !== '' && $fechaHasta !== '' && $fechaDesde > $fechaHasta) 
    {
        return ['where_sql' => '', 'params' => [], 'error' => 'La fecha inicial no puede ser mayor que la fecha final'];
    }

    foreach ($cfg['filtros_eq'] as $paramQuery => $columnaSql) 
    {
        $valor = trim((string)($query[$paramQuery] ?? ''));
        if ($valor !== '') 
        {
            $placeholder = ':' . $paramQuery;
            $condiciones[] = "{$columnaSql} = {$placeholder}";
            $params[$placeholder] = mb_substr($valor, 0, 50);
        }
    }

    $busqueda = trim((string)($query['busqueda'] ?? ''));
    if ($busqueda !== '') 
    {
        $patron = '%' . escaparLike(mb_substr($busqueda, 0, 100)) . '%';
        $orParts = [];
        foreach ($cfg['campos_busqueda'] as $idx => $campoSql) 
        {
            $ph = ':busq_' . $idx;
            $orParts[] = "{$campoSql} LIKE {$ph} ESCAPE '\\\\'";
            $params[$ph] = $patron;
        }
        $condiciones[] = '(' . implode(' OR ', $orParts) . ')';
    }

    $whereSql = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';
    return ['where_sql' => $whereSql, 'params' => $params, 'error' => null];
}

/**
 * Ejecuta la consulta paginada sobre la tabla de logs configurada.
 */
function consultarLogsPaginados(PDO $pdo, string $tipo, array $query): array
{
    $cfg = LOGS_CONFIG[$tipo];
    $filtros = construirFiltrosLogs($cfg, $query);

    if ($filtros['error'] !== null) 
    {
        return ['error' => $filtros['error']];
    }

    $whereSql = $filtros['where_sql'];
    $params = $filtros['params'];
    $fromSql = "FROM {$cfg['tabla']} l LEFT JOIN usuarios u ON l.id_usuario = u.id_usuario";

    $stmtCount = $pdo->prepare("SELECT COUNT(*) AS total {$fromSql} {$whereSql}");
    $stmtCount->execute($params);
    $total = (int)($stmtCount->fetch()['total'] ?? 0);

    $limite = (int)($query['limite'] ?? 50);
    if ($limite < 10) $limite = 10;
    if ($limite > 200) $limite = 200;

    $totalPaginas = $total > 0 ? (int)ceil($total / $limite) : 1;
    $pagina = (int)($query['pagina'] ?? 1);
    if ($pagina < 1) $pagina = 1;
    if ($pagina > $totalPaginas) $pagina = $totalPaginas;

    $offset = ($pagina - 1) * $limite;

    $sqlDatos = "SELECT {$cfg['columnas']}
                 {$fromSql}
                 {$whereSql}
                 ORDER BY l.fecha_registro DESC, l.{$cfg['pk']} DESC
                 LIMIT {$limite} OFFSET {$offset}";
    $stmtDatos = $pdo->prepare($sqlDatos);
    $stmtDatos->execute($params);

    return [
        'error'         => null,
        'tipo'          => $tipo,
        'total'         => $total,
        'pagina'        => $pagina,
        'limite'        => $limite,
        'total_paginas' => $totalPaginas,
        'registros'     => $stmtDatos->fetchAll(),
    ];
}

// Proteger acceso de lectura para administradores y roles con permiso sobre logs
$usuarioSesion = requerirPermiso($pdo, 'logs', false);

$metodo = $_SERVER['REQUEST_METHOD'];
if ($metodo !== 'GET') 
{
    http_response_code(405);
    echo json_encode(['error' => 'Método HTTP no permitido. Los registros de logs son de solo lectura.']);
    exit;
}

try 
{
    if (isset($_GET['catalogos'])) 
    {
        echo json_encode(obtenerCatalogosLogs($pdo));
        exit;
    }

    $tipo = trim((string)($_GET['tipo'] ?? 'auditoria'));
    if (!isset(LOGS_CONFIG[$tipo])) 
    {
        http_response_code(400);
        echo json_encode(['error' => 'Tipo de log inválido. Use "auditoria" o "acceso".']);
        exit;
    }

    $resultado = consultarLogsPaginados($pdo, $tipo, $_GET);
    if ($resultado['error'] !== null) 
    {
        http_response_code(400);
        echo json_encode(['error' => $resultado['error']]);
        exit;
    }

    unset($resultado['error']);
    echo json_encode($resultado);
} 
catch (\PDOException $e) 
{
    http_response_code(500);
    echo json_encode(['error' => 'Error de Base de Datos: ' . $e->getMessage()]);
}
