<?php
header('Content-Type: application/json; charset=utf-8');
require_once '../config/conexion.php';
require_once '../config/auth.php';

// Valida y formatea un número decimal positivo dentro de la precisión esperada.
function parsearDecimalPositivo($valor, int $maxEnteros, int $maxDecimales): ?string
{
    if ($valor === null || is_bool($valor)) 
    {
        return null;
    }

    $str = trim((string)$valor);
    if ($str === '') 
    {
        return null;
    }

    $patron = '/^\d{1,' . $maxEnteros . '}(\.\d{1,' . $maxDecimales . '})?$/';
    if (!preg_match($patron, $str)) 
    {
        return null;
    }

    if ((float)$str <= 0) 
    {
        return null;
    }

    return number_format((float)$str, $maxDecimales, '.', '');
}

// Valida una fecha y hora en formatos ISO/MySQL comunes y la normaliza a 'Y-m-d H:i:s'.
function parsearFechaHoraPago(?string $fecha): ?string
{
    $str = trim((string)$fecha);
    if ($str === '') 
    {
        return null;
    }

    $formatos = ['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d\TH:i:s', 'Y-m-d\TH:i'];
    foreach ($formatos as $fmt) 
    {
        $dt = DateTimeImmutable::createFromFormat($fmt, $str);
        if ($dt && $dt->format($fmt) === $str) 
        {
            return $dt->format('Y-m-d H:i:s');
        }
    }

    return null;
}

// Valida un entero de cuota dentro del rango TINYINT positivo (1..127).
function parsearCuota($valor): ?int
{
    if (is_bool($valor) || filter_var($valor, FILTER_VALIDATE_INT) === false) 
    {
        return null;
    }
    $num = (int)$valor;
    return ($num >= 1 && $num <= 127) ? $num : null;
}

// Valida los campos principales del pago.
function validarDatosPago(array $data, bool $esCreacion): ?string
{
    if ((int)($data['id_jugador'] ?? 0) <= 0) 
    {
        return 'Debe seleccionar un jugador válido';
    }
    if ((int)($data['id_concepto_pago'] ?? 0) <= 0) 
    {
        return 'Debe seleccionar un concepto de pago válido';
    }
    if ((int)($data['id_moneda'] ?? 0) <= 0) 
    {
        return 'Debe seleccionar una moneda válida';
    }
    if ((int)($data['id_metodo_pago'] ?? 0) <= 0) 
    {
        return 'Debe seleccionar un método de pago válido';
    }

    if (parsearDecimalPositivo($data['monto'] ?? null, 8, 2) === null) 
    {
        return 'El monto es obligatorio, debe ser mayor a 0 y tener máximo 2 decimales';
    }

    $tasaRaw = $data['tasa_cambio'] ?? null;
    if ($tasaRaw !== null && trim((string)$tasaRaw) !== '') 
    {
        if (parsearDecimalPositivo($tasaRaw, 6, 4) === null) 
        {
            return 'La tasa de cambio debe ser mayor a 0 y tener máximo 4 decimales';
        }
    }

    $numCuota = parsearCuota($data['numero_cuota'] ?? 1);
    $totalCuotas = parsearCuota($data['total_cuotas'] ?? 1);
    if ($numCuota === null || $totalCuotas === null) 
    {
        return 'Las cuotas deben ser números enteros entre 1 y 127';
    }
    if ($numCuota > $totalCuotas) 
    {
        return 'El número de cuota no puede ser mayor al total de cuotas';
    }

    $referencia = trim((string)($data['referencia'] ?? ''));
    if (mb_strlen($referencia) > 50) 
    {
        return 'La referencia no puede superar los 50 caracteres';
    }

    $fechaRaw = trim((string)($data['fecha_pago'] ?? ''));
    if ($fechaRaw !== '') 
    {
        if (parsearFechaHoraPago($fechaRaw) === null) 
        {
            return 'La fecha de pago no tiene un formato válido';
        }
    } 
    elseif (!$esCreacion) 
    {
        return 'La fecha de pago es obligatoria';
    }

    return null;
}

// Escapa comodines de LIKE usando backslash como carácter de escape.
function escaparLikePagos(string $texto): string
{
    return strtr($texto, [
        '\\' => '\\\\',
        '%'  => '\\%',
        '_'  => '\\_',
    ]);
}

// Verifica que jugador, concepto, moneda y método existan y estén activos.
function validarReferenciasPago(PDO $pdo, int $idJugador, int $idConcepto, int $idMoneda, int $idMetodo): ?string
{
    $checks = [
        ['tabla' => 'jugadores',      'pk' => 'id_jugador',       'id' => $idJugador,  'msg' => 'El jugador seleccionado no existe o está inactivo'],
        ['tabla' => 'conceptos_pago', 'pk' => 'id_concepto_pago', 'id' => $idConcepto, 'msg' => 'El concepto de pago seleccionado no existe o está inactivo'],
        ['tabla' => 'monedas',        'pk' => 'id_moneda',        'id' => $idMoneda,   'msg' => 'La moneda seleccionada no existe o está inactiva'],
        ['tabla' => 'metodos_pago',   'pk' => 'id_metodo_pago',   'id' => $idMetodo,   'msg' => 'El método de pago seleccionado no existe o está inactivo'],
    ];

    foreach ($checks as $chk) 
    {
        $stmt = $pdo->prepare("SELECT {$chk['pk']} FROM {$chk['tabla']} WHERE {$chk['pk']} = :id AND borrado_en IS NULL LIMIT 1");
        $stmt->execute([':id' => $chk['id']]);
        if (!$stmt->fetch()) 
        {
            return $chk['msg'];
        }
    }

    return null;
}

// Analiza el historial de pagos activos para un jugador y concepto y detecta si existe un plan con cuotas faltantes.
function analizarPlanCuotas(PDO $pdo, int $idJugador, int $idConcepto, bool $bloquearFilas = false, ?int $idExcluir = null): ?array
{
    $sql = "SELECT id_pago, id_moneda, monto, tasa_cambio, numero_cuota, total_cuotas, fecha_pago
            FROM pagos
            WHERE id_jugador = :id_jugador
              AND id_concepto_pago = :id_concepto
              AND borrado_en IS NULL";
    $params = [
        ':id_jugador'  => $idJugador,
        ':id_concepto' => $idConcepto,
    ];

    if ($idExcluir !== null) 
    {
        $sql .= " AND id_pago != :id_excluir";
        $params[':id_excluir'] = $idExcluir;
    }

    $sql .= " ORDER BY fecha_pago ASC, id_pago ASC";
    if ($bloquearFilas) 
    {
        $sql .= " FOR UPDATE";
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $filas = $stmt->fetchAll();

    $planActivo = null;

    foreach ($filas as $fila) 
    {
        $num = (int)$fila['numero_cuota'];
        $total = (int)$fila['total_cuotas'];

        if ($total <= 1) 
        {
            continue;
        }

        if (
            $planActivo === null ||
            $planActivo['total_cuotas'] !== $total ||
            isset($planActivo['cuotas_pagadas'][$num])
        ) 
        {
            $planActivo = [
                'total_cuotas'   => $total,
                'cuotas_pagadas' => [],
                'ultimo_pago'    => $fila,
            ];
        }

        $planActivo['cuotas_pagadas'][$num] = true;
        $planActivo['ultimo_pago'] = $fila;

        if (count($planActivo['cuotas_pagadas']) >= $total) 
        {
            $completo = true;
            for ($i = 1; $i <= $total; $i++) 
            {
                if (!isset($planActivo['cuotas_pagadas'][$i])) 
                {
                    $completo = false;
                    break;
                }
            }
            if ($completo) 
            {
                $planActivo = null;
            }
        }
    }

    if ($planActivo === null) 
    {
        return null;
    }

    $total = $planActivo['total_cuotas'];
    $cuotasPagadas = array_keys($planActivo['cuotas_pagadas']);
    sort($cuotasPagadas, SORT_NUMERIC);

    $cuotasFaltantes = [];
    for ($i = 1; $i <= $total; $i++) 
    {
        if (!isset($planActivo['cuotas_pagadas'][$i])) 
        {
            $cuotasFaltantes[] = $i;
        }
    }

    if (empty($cuotasFaltantes)) 
    {
        return null;
    }

    $ultimo = $planActivo['ultimo_pago'];
    $monedaInfo = ['codigo' => null, 'simbolo' => null];
    $stmtMon = $pdo->prepare("SELECT codigo, simbolo FROM monedas WHERE id_moneda = :id AND borrado_en IS NULL LIMIT 1");
    $stmtMon->execute([':id' => (int)$ultimo['id_moneda']]);
    $monRow = $stmtMon->fetch();
    if ($monRow) 
    {
        $monedaInfo = $monRow;
    }

    return [
        'id_jugador'         => $idJugador,
        'id_concepto_pago'   => $idConcepto,
        'total_cuotas'       => $total,
        'cuotas_pagadas'     => $cuotasPagadas,
        'cuotas_faltantes'   => $cuotasFaltantes,
        'cantidad_pagadas'   => count($cuotasPagadas),
        'cantidad_faltantes' => count($cuotasFaltantes),
        'siguiente_cuota'    => $cuotasFaltantes[0],
        'ultimo_pago'        => [
            'id_pago'        => (int)$ultimo['id_pago'],
            'numero_cuota'   => (int)$ultimo['numero_cuota'],
            'total_cuotas'   => (int)$ultimo['total_cuotas'],
            'monto'          => $ultimo['monto'],
            'tasa_cambio'    => $ultimo['tasa_cambio'],
            'id_moneda'      => (int)$ultimo['id_moneda'],
            'moneda_codigo'  => $monedaInfo['codigo'],
            'moneda_simbolo' => $monedaInfo['simbolo'],
            'fecha_pago'     => $ultimo['fecha_pago'],
        ],
    ];
}

$metodo = $_SERVER['REQUEST_METHOD'];

// Proteger endpoints según permisos dinámicos del módulo pagos
$requiereEscritura = in_array($metodo, ['POST', 'PUT', 'DELETE'], true);
$usuarioSesion = requerirPermiso($pdo, 'pagos', $requiereEscritura);
$id_usuario_sesion = (int)$usuarioSesion['id_usuario'];

try 
{
    switch ($metodo) 
    {
        // Leer (Catálogos, plan de cuotas pendiente, detalle único o listado general)
        case 'GET':
            if (isset($_GET['pendiente_cuota'])) 
            {
                $idJugador = (int)($_GET['id_jugador'] ?? 0);
                $idConcepto = (int)($_GET['id_concepto_pago'] ?? 0);

                if ($idJugador <= 0 || $idConcepto <= 0) 
                {
                    http_response_code(400);
                    echo json_encode(['error' => 'Debe indicar jugador y concepto de pago']);
                    exit;
                }

                $plan = analizarPlanCuotas($pdo, $idJugador, $idConcepto);
                echo json_encode([
                    'tiene_plan_pendiente' => $plan !== null,
                    'plan'                 => $plan,
                ]);
                break;
            }

            if (isset($_GET['anios'])) 
            {
                $aniosRows = $pdo->query(
                    "SELECT DISTINCT YEAR(fecha_pago) AS anio
                     FROM pagos
                     WHERE borrado_en IS NULL AND fecha_pago IS NOT NULL
                     ORDER BY anio DESC"
                )->fetchAll();

                $anios = array_map(fn($row) => (int)$row['anio'], $aniosRows);
                echo json_encode(['anios' => $anios]);
                break;
            }

            if (isset($_GET['catalogos'])) 
            {
                $jugadores = $pdo->query(
                    "SELECT j.id_jugador, j.nacionalidad, j.dni, j.nombre, j.apellido,
                            c.nombre AS categoria_nombre
                     FROM jugadores j
                     LEFT JOIN categorias c ON j.id_categoria = c.id_categoria AND c.borrado_en IS NULL
                     WHERE j.borrado_en IS NULL
                     ORDER BY j.nombre ASC, j.apellido ASC"
                )->fetchAll();

                $conceptos = $pdo->query(
                    "SELECT id_concepto_pago, nombre
                     FROM conceptos_pago
                     WHERE borrado_en IS NULL
                     ORDER BY nombre ASC"
                )->fetchAll();

                $monedas = $pdo->query(
                    "SELECT id_moneda, codigo, nombre, simbolo
                     FROM monedas
                     WHERE borrado_en IS NULL
                     ORDER BY codigo ASC"
                )->fetchAll();

                $metodos = $pdo->query(
                    "SELECT id_metodo_pago, nombre
                     FROM metodos_pago
                     WHERE borrado_en IS NULL
                     ORDER BY nombre ASC"
                )->fetchAll();

                echo json_encode([
                    'jugadores' => $jugadores,
                    'conceptos' => $conceptos,
                    'monedas'   => $monedas,
                    'metodos'   => $metodos,
                ]);
                break;
            }

            if (isset($_GET['id'])) 
            {
                $id = (int)$_GET['id'];
                $stmt = $pdo->prepare(
                    "SELECT id_pago, id_jugador, id_concepto_pago, id_moneda, id_metodo_pago,
                            monto, tasa_cambio, numero_cuota, total_cuotas, referencia, fecha_pago,
                            creado_en, modificado_en
                     FROM pagos
                     WHERE id_pago = :id AND borrado_en IS NULL
                     LIMIT 1"
                );
                $stmt->execute([':id' => $id]);
                $pago = $stmt->fetch();

                if (!$pago) 
                {
                    http_response_code(404);
                    echo json_encode(['error' => 'Pago no encontrado']);
                    exit;
                }

                echo json_encode($pago);
            } 
            else 
            {
                $mesRaw = trim((string)($_GET['mes'] ?? ''));
                $anioRaw = trim((string)($_GET['anio'] ?? ''));

                $mes = null;
                $anio = null;

                // Permitir formato YYYY-MM en ?mes= como alternativa compatible
                if ($mesRaw !== '' && preg_match('/^(\d{4})-(\d{2})$/', $mesRaw, $m)) 
                {
                    $anio = (int)$m[1];
                    $mes = (int)$m[2];
                } 
                else 
                {
                    if ($mesRaw !== '') 
                    {
                        if (filter_var($mesRaw, FILTER_VALIDATE_INT) === false) 
                        {
                            http_response_code(400);
                            echo json_encode(['error' => 'Mes de filtro inválido']);
                            exit;
                        }
                        $mes = (int)$mesRaw;
                    }
                    if ($anioRaw !== '') 
                    {
                        if (filter_var($anioRaw, FILTER_VALIDATE_INT) === false) 
                        {
                            http_response_code(400);
                            echo json_encode(['error' => 'Año de filtro inválido']);
                            exit;
                        }
                        $anio = (int)$anioRaw;
                    }
                }

                if ($mes !== null && ($mes < 1 || $mes > 12)) 
                {
                    http_response_code(400);
                    echo json_encode(['error' => 'El mes debe estar entre 1 y 12']);
                    exit;
                }

                if ($anio !== null && ($anio < 1900 || $anio > 2100)) 
                {
                    http_response_code(400);
                    echo json_encode(['error' => 'Año de filtro fuera de rango válido']);
                    exit;
                }

                $condiciones = ['p.borrado_en IS NULL'];
                $params = [];

                if ($anio !== null && $mes !== null) 
                {
                    $inicio = sprintf('%04d-%02d-01 00:00:00', $anio, $mes);
                    $fin = (new DateTimeImmutable($inicio))->modify('+1 month')->format('Y-m-d H:i:s');
                    $condiciones[] = 'p.fecha_pago >= :fecha_inicio AND p.fecha_pago < :fecha_fin';
                    $params[':fecha_inicio'] = $inicio;
                    $params[':fecha_fin'] = $fin;
                } 
                elseif ($anio !== null) 
                {
                    $condiciones[] = 'p.fecha_pago >= :fecha_inicio AND p.fecha_pago < :fecha_fin';
                    $params[':fecha_inicio'] = sprintf('%04d-01-01 00:00:00', $anio);
                    $params[':fecha_fin'] = sprintf('%04d-01-01 00:00:00', $anio + 1);
                } 
                elseif ($mes !== null) 
                {
                    $condiciones[] = 'MONTH(p.fecha_pago) = :mes';
                    $params[':mes'] = $mes;
                }

                $busqueda = trim((string)($_GET['busqueda'] ?? ''));
                if ($busqueda !== '') 
                {
                    $patron = '%' . escaparLikePagos(mb_substr($busqueda, 0, 100)) . '%';
                    $camposBusqueda = [
                        'j.nombre',
                        'j.apellido',
                        "CONCAT(j.nombre, ' ', j.apellido)",
                        'j.dni',
                        "CONCAT(j.nacionalidad, '-', j.dni)",
                        'cp.nombre',
                        'mp.nombre',
                        'm.codigo',
                        'p.referencia',
                        'CAST(p.monto AS CHAR)',
                    ];
                    $orParts = [];
                    foreach ($camposBusqueda as $idx => $campoSql) 
                    {
                        $ph = ':busq_' . $idx;
                        $orParts[] = "{$campoSql} LIKE {$ph} ESCAPE '\\\\'";
                        $params[$ph] = $patron;
                    }
                    $condiciones[] = '(' . implode(' OR ', $orParts) . ')';
                }

                $whereSql = implode(' AND ', $condiciones);

                $sql = "SELECT p.id_pago, p.id_jugador, p.id_concepto_pago, p.id_moneda, p.id_metodo_pago,
                               p.monto, p.tasa_cambio, p.numero_cuota, p.total_cuotas, p.referencia, p.fecha_pago,
                               CONCAT(j.nombre, ' ', j.apellido) AS jugador_nombre_completo,
                               j.nacionalidad AS jugador_nacionalidad,
                               j.dni AS jugador_dni,
                               cp.nombre AS concepto_nombre,
                               m.codigo AS moneda_codigo,
                               m.simbolo AS moneda_simbolo,
                               mp.nombre AS metodo_nombre
                        FROM pagos p
                        LEFT JOIN jugadores j ON p.id_jugador = j.id_jugador AND j.borrado_en IS NULL
                        LEFT JOIN conceptos_pago cp ON p.id_concepto_pago = cp.id_concepto_pago AND cp.borrado_en IS NULL
                        LEFT JOIN monedas m ON p.id_moneda = m.id_moneda AND m.borrado_en IS NULL
                        LEFT JOIN metodos_pago mp ON p.id_metodo_pago = mp.id_metodo_pago AND mp.borrado_en IS NULL
                        WHERE {$whereSql}
                        ORDER BY p.fecha_pago DESC, p.id_pago DESC";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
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

            $errorValidacion = validarDatosPago($data, true);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $idJugador = (int)$data['id_jugador'];
            $idConcepto = (int)$data['id_concepto_pago'];
            $idMoneda = (int)$data['id_moneda'];
            $idMetodo = (int)$data['id_metodo_pago'];

            $errorRefs = validarReferenciasPago($pdo, $idJugador, $idConcepto, $idMoneda, $idMetodo);
            if ($errorRefs !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorRefs]);
                exit;
            }

            $monto = parsearDecimalPositivo($data['monto'], 8, 2);
            $tasaRaw = trim((string)($data['tasa_cambio'] ?? ''));
            $tasaCambio = $tasaRaw !== '' ? parsearDecimalPositivo($tasaRaw, 6, 4) : null;
            $numeroCuota = parsearCuota($data['numero_cuota'] ?? 1);
            $totalCuotas = parsearCuota($data['total_cuotas'] ?? 1);
            $refTrim = trim((string)($data['referencia'] ?? ''));
            $referencia = $refTrim !== '' ? $refTrim : null;
            $fechaRaw = trim((string)($data['fecha_pago'] ?? ''));
            $fechaPago = $fechaRaw !== '' ? parsearFechaHoraPago($fechaRaw) : date('Y-m-d H:i:s');

            $pdo->beginTransaction();

            // Verificar concurrencia y evitar duplicar planes de cuotas o cuotas ya pagadas
            $planPendiente = analizarPlanCuotas($pdo, $idJugador, $idConcepto, true);
            if ($planPendiente !== null) 
            {
                $cuotaYaPagada = in_array($numeroCuota, $planPendiente['cuotas_pagadas'], true);
                if ($totalCuotas === $planPendiente['total_cuotas'] && $cuotaYaPagada) 
                {
                    $pdo->rollBack();
                    http_response_code(409);
                    echo json_encode([
                        'error'          => "La cuota {$numeroCuota} de {$totalCuotas} ya fue registrada para este jugador y concepto. La siguiente cuota pendiente es la {$planPendiente['siguiente_cuota']} de {$totalCuotas}.",
                        'codigo'         => 'CUOTA_DUPLICADA',
                        'plan_pendiente' => $planPendiente,
                    ]);
                    exit;
                }

                if ($totalCuotas !== $planPendiente['total_cuotas'] && empty($data['confirmar_nuevo_plan'])) 
                {
                    $pdo->rollBack();
                    http_response_code(409);
                    echo json_encode([
                        'error'          => "Ya existe un plan de cuotas pendiente para este jugador y concepto (siguiente cuota: {$planPendiente['siguiente_cuota']} de {$planPendiente['total_cuotas']}). Autorrellena la cuota pendiente o confirma si deseas registrar un plan distinto.",
                        'codigo'         => 'PLAN_PENDIENTE_EXISTENTE',
                        'plan_pendiente' => $planPendiente,
                    ]);
                    exit;
                }
            }

            $stmt = $pdo->prepare(
                "INSERT INTO pagos
                 (id_jugador, id_concepto_pago, id_moneda, id_metodo_pago, monto, tasa_cambio, numero_cuota, total_cuotas, referencia, fecha_pago)
                 VALUES
                 (:id_jugador, :id_concepto, :id_moneda, :id_metodo, :monto, :tasa_cambio, :numero_cuota, :total_cuotas, :referencia, :fecha_pago)"
            );
            $stmt->execute([
                ':id_jugador'   => $idJugador,
                ':id_concepto'  => $idConcepto,
                ':id_moneda'    => $idMoneda,
                ':id_metodo'    => $idMetodo,
                ':monto'        => $monto,
                ':tasa_cambio'  => $tasaCambio,
                ':numero_cuota' => $numeroCuota,
                ':total_cuotas' => $totalCuotas,
                ':referencia'   => $referencia,
                ':fecha_pago'   => $fechaPago,
            ]);
            $idNuevo = (int)$pdo->lastInsertId();

            registrarLog($pdo, $id_usuario_sesion, 'pagos', $idNuevo, 'INSERT');

            $pdo->commit();
            http_response_code(201);
            echo json_encode(['mensaje' => 'Pago registrado con éxito', 'id' => $idNuevo]);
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

            $id = (int)($data['id_pago'] ?? 0);
            if ($id <= 0) 
            {
                http_response_code(400);
                echo json_encode(['error' => 'ID de pago inválido']);
                exit;
            }

            $stmtExiste = $pdo->prepare("SELECT id_pago FROM pagos WHERE id_pago = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Pago no encontrado']);
                exit;
            }

            $errorValidacion = validarDatosPago($data, false);
            if ($errorValidacion !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorValidacion]);
                exit;
            }

            $idJugador = (int)$data['id_jugador'];
            $idConcepto = (int)$data['id_concepto_pago'];
            $idMoneda = (int)$data['id_moneda'];
            $idMetodo = (int)$data['id_metodo_pago'];

            $errorRefs = validarReferenciasPago($pdo, $idJugador, $idConcepto, $idMoneda, $idMetodo);
            if ($errorRefs !== null) 
            {
                http_response_code(400);
                echo json_encode(['error' => $errorRefs]);
                exit;
            }

            $monto = parsearDecimalPositivo($data['monto'], 8, 2);
            $tasaRaw = trim((string)($data['tasa_cambio'] ?? ''));
            $tasaCambio = $tasaRaw !== '' ? parsearDecimalPositivo($tasaRaw, 6, 4) : null;
            $numeroCuota = parsearCuota($data['numero_cuota'] ?? 1);
            $totalCuotas = parsearCuota($data['total_cuotas'] ?? 1);
            $refTrim = trim((string)($data['referencia'] ?? ''));
            $referencia = $refTrim !== '' ? $refTrim : null;
            $fechaPago = parsearFechaHoraPago((string)$data['fecha_pago']);

            $pdo->beginTransaction();

            // Evitar que al editar un pago quede duplicada una cuota de un plan activo
            $planPendiente = analizarPlanCuotas($pdo, $idJugador, $idConcepto, true, $id);
            if (
                $planPendiente !== null &&
                $totalCuotas === $planPendiente['total_cuotas'] &&
                in_array($numeroCuota, $planPendiente['cuotas_pagadas'], true)
            ) 
            {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode([
                    'error'          => "Ya existe otro pago registrado para la cuota {$numeroCuota} de {$totalCuotas} en este jugador y concepto.",
                    'codigo'         => 'CUOTA_DUPLICADA',
                    'plan_pendiente' => $planPendiente,
                ]);
                exit;
            }

            $stmt = $pdo->prepare(
                "UPDATE pagos
                 SET id_jugador = :id_jugador,
                     id_concepto_pago = :id_concepto,
                     id_moneda = :id_moneda,
                     id_metodo_pago = :id_metodo,
                     monto = :monto,
                     tasa_cambio = :tasa_cambio,
                     numero_cuota = :numero_cuota,
                     total_cuotas = :total_cuotas,
                     referencia = :referencia,
                     fecha_pago = :fecha_pago
                 WHERE id_pago = :id AND borrado_en IS NULL"
            );
            $stmt->execute([
                ':id_jugador'   => $idJugador,
                ':id_concepto'  => $idConcepto,
                ':id_moneda'    => $idMoneda,
                ':id_metodo'    => $idMetodo,
                ':monto'        => $monto,
                ':tasa_cambio'  => $tasaCambio,
                ':numero_cuota' => $numeroCuota,
                ':total_cuotas' => $totalCuotas,
                ':referencia'   => $referencia,
                ':fecha_pago'   => $fechaPago,
                ':id'           => $id,
            ]);

            registrarLog($pdo, $id_usuario_sesion, 'pagos', $id, 'UPDATE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Pago actualizado con éxito']);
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

            $stmtExiste = $pdo->prepare("SELECT id_pago FROM pagos WHERE id_pago = :id AND borrado_en IS NULL LIMIT 1");
            $stmtExiste->execute([':id' => $id]);
            if (!$stmtExiste->fetch()) 
            {
                http_response_code(404);
                echo json_encode(['error' => 'Pago no encontrado']);
                exit;
            }

            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "UPDATE pagos SET borrado_en = NOW() WHERE id_pago = :id AND borrado_en IS NULL"
            );
            $stmt->execute([':id' => $id]);

            registrarLog($pdo, $id_usuario_sesion, 'pagos', $id, 'SOFT_DELETE');

            $pdo->commit();
            echo json_encode(['mensaje' => 'Pago eliminado correctamente']);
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
